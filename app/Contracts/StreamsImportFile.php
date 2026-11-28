<?php

namespace App\Contracts;

/**
 * An importer that reads its file itself instead of being run through Laravel Excel.
 */
interface StreamsImportFile
{
    /**
     * @param  string  $filepath  the path of the file on the default disk
     */
    public function import(string $filepath): void;
}
