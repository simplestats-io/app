<?php

namespace App\Jobs;

use App\Concerns\HasStatsTracking;
use App\Contracts\StatsImporter;
use App\Contracts\StreamsImportFile;
use App\Exceptions\ImportCanceledException;
use App\Helpers\AppHelper;
use App\Imports\Fathom\FathomApi;
use App\Imports\Fathom\FathomImport;
use App\Mail\DataImportCanceled;
use App\Mail\DataImportCompleted;
use App\Mail\DataImportError;
use App\Mail\DataImportFailed;
use App\Models\DataImport;
use App\Services\StatsAggregationsService;
use App\Services\StatsService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Junges\TrackableJobs\TrackableJob;
use Maatwebsite\Excel\Facades\Excel;
use SensitiveParameter;
use Throwable;

/**
 * Encrypted in the queue, because a Fathom import can carry the user's Fathom API key. The
 * key lives only in this job: it is never written to the data import, the tracked job or a log.
 */
class ProcessDataImportJob extends TrackableJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // do not retry on failure
    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(
        public DataImport $dataImport,
        public string $filepath,
        #[SensitiveParameter] public ?string $fathomApiKey = null,
        public ?string $fathomSiteId = null,
    ) {
        $this->onQueue('low');

        parent::__construct();
    }

    public function trackableKey(): ?string
    {
        return (string) $this->dataImport->getKey();
    }

    public function trackableType(): ?string
    {
        return $this->dataImport->getMorphClass();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // make auth stuff work in this dispatched/context-less job
        // bind team scope to the import's team, not the user's current_team_id
        // (the user may belong to multiple teams and have switched in the frontend)
        Context::add('team_id', $this->dataImport->team_id);
        auth()->setUser($this->dataImport->createdBy);

        // ppl mostly import data without UTC, so to make validation work, we need to apply timezone directly...
        AppHelper::ensureTeamTimezone();

        // As this job uses the Trackable trait, we already track the output of these jobs,
        // and as we do not retry those, there is no need to also store it in the failed jobs table.
        config()->set('queue.failed.driver');

        $importer = $this->dataImport->type->getImporter($this->dataImport);

        if ($importer instanceof FathomImport && $this->fathomApiKey && $this->fathomSiteId) {
            $importer->useApi(new FathomApi($this->fathomApiKey, $this->fathomSiteId));
        }

        // without it every row runs one firstOrCreate() per track/location/device column,
        // with it each distinct value is looked up once per import
        $modelClass = $importer->getModelClass();
        $cachesLookups = in_array(HasStatsTracking::class, class_uses_recursive($modelClass), true);
        $previousCacheLookups = $cachesLookups && $modelClass::$cacheTrackingLookups;

        if ($cachesLookups) {
            $modelClass::$cacheTrackingLookups = true;
        }

        try {
            $importer instanceof StreamsImportFile
                ? $importer->import($this->filepath)
                : Excel::import($importer, $this->filepath);
            $this->processPostImport($importer);
            Mail::to($this->dataImport->createdBy->email)->queue(new DataImportCompleted($this->dataImport));
        } catch (Throwable $e) {
            $this->processPostImport($importer);
            $this->trackedJob->setOutput(['message' => $e->getMessage()]);

            // higher exceptions must be listed before Throwable, else it's always true
            match (true) {
                $e instanceof ImportCanceledException => Mail::to($this->dataImport->createdBy->email)->queue(new DataImportCanceled($this->dataImport)),
                $e instanceof ValidationException => Mail::to($this->dataImport->createdBy->email)->queue(new DataImportFailed($this->dataImport)),
                $e instanceof Throwable => Mail::to($this->dataImport->createdBy->email)->queue(new DataImportError($this->dataImport)),
            };

            throw $e;
        } finally {
            // the worker process outlives this job, so later jobs must not see the flag or stale ids
            if ($cachesLookups) {
                $modelClass::$cacheTrackingLookups = $previousCacheLookups;
                $modelClass::flushTrackingLookupCache();
            }

            resolve(StatsService::class)->recalculateStatsStartingAt();
            $this->invalidateStatsAggregations($importer);
            Storage::delete($this->filepath);
        }
    }

    private function processPostImport(StatsImporter $importer): void
    {
        $importer->updateProgress();

        $this->trackedJob->finished_at = now();
    }

    private function invalidateStatsAggregations(StatsImporter $importer): void
    {
        $modelClass = $importer->getModelClass();

        // unguarded() instead of unguard()/reguard(): reguard() would undo the app-wide
        // Model::unguard() for every later job of this worker process.
        $stat = $modelClass::unguarded(fn (): object => new $modelClass([
            'team_id' => $this->dataImport->team_id,
            'project_id' => $this->dataImport->project_id,
            'time' => $importer->getLowestImportedDate(),
        ]));

        resolve(StatsAggregationsService::class)->invalidateByStatsUpdate($stat);
    }
}
