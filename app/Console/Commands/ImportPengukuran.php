<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\PengukuranImport;

class ImportPengukuran extends Command
{
    protected $signature = 'import:pengukuran {file}';

    protected $description = 'Import data pengukuran dari Excel secara batch';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (!file_exists($file)) {
            $this->error("File tidak ditemukan: {$file}");
            return self::FAILURE;
        }

        $this->info("Mulai import: {$file}");
        $this->info("Mohon tunggu...");

        Excel::import(
            new PengukuranImport,
            $file
        );

        $this->info("Import selesai!");

        return self::SUCCESS;
    }
}