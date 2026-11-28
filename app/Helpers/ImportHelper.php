<?php

namespace App\Helpers;

use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Exceptions\NoTypeDetectedException;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Maatwebsite\Excel\Helpers\FileTypeDetector;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportHelper
{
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
