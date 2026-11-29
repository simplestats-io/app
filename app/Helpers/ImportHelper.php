<?php

namespace App\Helpers;

use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Exceptions\NoTypeDetectedException;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Maatwebsite\Excel\Helpers\FileTypeDetector;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class ImportHelper
{
    private const int CHUNK_BYTES = 1024 * 1024;

    /**
     * Fathom writes NUL bytes for an unknown country, and the spreadsheet reader rejects such a
     * CSV as invalid. The bytes carry no data, so they are removed from the uploaded file. The
     * cleaned copy replaces the upload only once it is complete.
     */
    public static function stripNulBytes(UploadedFile $file): void
    {
        $path = $file->getRealPath();
        $input = fopen($path, 'rb') ?: throw new RuntimeException("Cannot read the upload [{$path}].");
        $hasNulBytes = false;

        while (! feof($input) && ! $hasNulBytes) {
            $hasNulBytes = str_contains((string) fread($input, self::CHUNK_BYTES), "\0");
        }

        if (! $hasNulBytes) {
            fclose($input);

            return;
        }

        $cleanedPath = $path.'.cleaned';
        $cleaned = fopen($cleanedPath, 'wb') ?: throw new RuntimeException("Cannot write [{$cleanedPath}].");
        rewind($input);

        try {
            while (! feof($input)) {
                $chunk = str_replace("\0", '', (string) fread($input, self::CHUNK_BYTES));

                if (fwrite($cleaned, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException("Cannot write [{$cleanedPath}].");
                }
            }
        } finally {
            fclose($input);
            fclose($cleaned);
        }

        if (! rename($cleanedPath, $path)) {
            throw new RuntimeException("Cannot replace the upload [{$path}].");
        }
    }

    public static function countImportRows(UploadedFile $file): int
    {
        $reader = IOFactory::createReader(FileTypeDetector::detect($file));

        if (! method_exists($reader, 'listWorksheetInfo')) {
            throw new NoTypeDetectedException;
        }

        return max(0, $reader->listWorksheetInfo($file->getRealPath())[0]['totalRows'] - 1);
    }

    public static function getImportFields(string|UploadedFile $file): array
    {
        return Excel::toArray(new HeadingRowImport, $file)[0][0];
    }
}
