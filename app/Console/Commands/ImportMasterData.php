<?php

namespace App\Console\Commands;

use App\Imports\MasterDataImport;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportMasterData extends Command
{
    protected $signature = 'import:master-data';

    protected $description = 'Import master data dari Excel';

    public function handle(): int
    {
        $file = base_path('Beban Penyulang.xlsx');

        if (!file_exists($file)) {
            $this->error('File Excel tidak ditemukan:');
            $this->error($file);

            return self::FAILURE;
        }

        $this->info('Membaca file Excel...');

        $spreadsheet = IOFactory::load($file);

        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {

            $sheetName = trim($worksheet->getTitle());

            $this->info("Memproses sheet: {$sheetName}");

            $rows = $worksheet->toArray(
                null,
                true,
                true,
                false
            );

            if (empty($rows)) {
                $this->warn("Sheet {$sheetName} kosong, dilewati.");
                continue;
            }

            $import = new MasterDataImport($sheetName);

            $import->collection(
                collect($rows)
            );
        }

        $this->newLine();
        $this->info('=================================');
        $this->info('Import master data selesai!');
        $this->info('=================================');

        return self::SUCCESS;
    }
}