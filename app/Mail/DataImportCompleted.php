<?php

namespace App\Mail;

use App\Concerns\RetriesDelivery;
use App\Models\DataImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DataImportCompleted extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public DataImport $dataImport
    ) {}

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $subject = ucfirst($this->dataImport->type->value).' '.__('Data Import Completed');

        return $this->markdown('emails.data-import-completed')->subject($subject);
    }
}
