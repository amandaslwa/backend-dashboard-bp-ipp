<?php

namespace App\Console\Commands;

use App\Models\Penyulang;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class CheckPengukuranImport extends Command
{
    protected $signature = 'check:pengukuran {file}';

    protected $description = 'Cek 10 baris pertama file pengukuran tanpa memasukkan data';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (!file_exists($file)) {
            $this->error("File tidak ditemukan: {$file}");
            return self::FAILURE;
        }

        $this->info("Membaca file...");
        $this->info($file);
        $this->newLine();

        // =========================
        // MAPPING PENYULANG
        // =========================

        $mapping = Penyulang::with('trafo')
            ->get()
            ->filter(fn ($p) => $p->trafo)
            ->mapWithKeys(function ($p) {

                $key = strtolower(
                    trim($p->trafo->nama) . '|' . trim($p->nama)
                );

                return [
                    $key => $p->id
                ];
            })
            ->toArray();

        // =========================
        // AMBIL NAMA SHEET
        // =========================

        $reader = new Xlsx();

        $sheetNames = $reader->listWorksheetNames($file);

        if (empty($sheetNames)) {
            $this->error('Tidak ditemukan sheet pada file Excel.');
            return self::FAILURE;
        }

        $sheetName = $sheetNames[0];

        $this->info("Sheet pertama: {$sheetName}");
        $this->newLine();

        // =========================
        // FILTER HANYA 11 BARIS
        // =========================

        $reader->setReadDataOnly(true);

        $reader->setLoadSheetsOnly($sheetName);

        $reader->setReadFilter(
            new class implements IReadFilter {

                public function readCell(
                    $column,
                    $row,
                    $worksheetName = ''
                ): bool {
                    return $row <= 11;
                }
            }
        );

        // =========================
        // LOAD DATA
        // =========================

        $spreadsheet = $reader->load($file);

        $sheet = $spreadsheet->getSheet(0);

        // =========================
        // HEADER
        // =========================

        $columns = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];

        $headers = [];

        foreach ($columns as $column) {
            $headers[] = $sheet
                ->getCell($column . '1')
                ->getValue();
        }

        $this->info('HEADER:');
        $this->line(implode(' | ', $headers));
        $this->newLine();

        // =========================
        // DATA 10 BARIS PERTAMA
        // =========================

        for ($row = 2; $row <= 11; $row++) {

            $trafo = trim(
                (string) $sheet->getCell("A{$row}")->getValue()
            );

            $penyulang = trim(
                (string) $sheet->getCell("B{$row}")->getValue()
            );

            $tanggal = $sheet->getCell("C{$row}")->getValue();
            $jam = $sheet->getCell("D{$row}")->getValue();
            $arus = $sheet->getCell("E{$row}")->getValue();
            $tegangan = $sheet->getCell("F{$row}")->getValue();
            $bebanMw = $sheet->getCell("G{$row}")->getValue();

            if ($trafo === '' && $penyulang === '') {
                continue;
            }

            $key = strtolower(
                $trafo . '|' . $penyulang
            );

            $penyulangId = $mapping[$key] ?? null;

            $status = $penyulangId
                ? "OK (penyulang_id: {$penyulangId})"
                : "TIDAK DITEMUKAN";

            $this->line(
                "{$row}. {$trafo} | {$penyulang} | {$tanggal} | {$jam} | {$arus} | {$tegangan} | {$bebanMw} → {$status}"
            );
        }

        $this->newLine();

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $this->info(
            'Dry-run selesai. Tidak ada data yang dimasukkan ke database.'
        );

        return self::SUCCESS;
    }
}