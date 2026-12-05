<?php

namespace App\Console\Commands;

use App\Models\Penyulang;
use App\Models\Pengukuran;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class TestPengukuranImport extends Command
{
    protected $signature = 'test:pengukuran {file}';

    protected $description = 'Test import 1000 baris pertama data pengukuran';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (!file_exists($file)) {
            $this->error("File tidak ditemukan: {$file}");
            return self::FAILURE;
        }

        $this->info('Mulai test import 1000 baris pertama...');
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
        // READER
        // =========================

        $reader = new Xlsx();

        $sheetNames = $reader->listWorksheetNames($file);

        if (empty($sheetNames)) {
            $this->error('Sheet tidak ditemukan.');
            return self::FAILURE;
        }

        $sheetName = $sheetNames[0];

        $this->info("Sheet: {$sheetName}");

        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly($sheetName);

        // Header + 1000 data
        $reader->setReadFilter(
            new class implements IReadFilter {

                public function readCell(
                    $column,
                    $row,
                    $worksheetName = ''
                ): bool {
                    return $row <= 1001;
                }
            }
        );

        $spreadsheet = $reader->load($file);

        $sheet = $spreadsheet->getSheet(0);

        // =========================
        // IMPORT
        // =========================

        $data = [];
        $berhasil = 0;
        $gagal = 0;

        for ($row = 2; $row <= 1001; $row++) {

            $trafo = trim(
                (string) $sheet->getCell("A{$row}")->getValue()
            );

            $penyulang = trim(
                (string) $sheet->getCell("B{$row}")->getValue()
            );

            $tanggalRaw = $sheet->getCell("C{$row}")->getValue();
            $jamRaw = $sheet->getCell("D{$row}")->getValue();

            $arus = $sheet->getCell("E{$row}")->getValue();
            $tegangan = $sheet->getCell("F{$row}")->getValue();
            $bebanMw = $sheet->getCell("G{$row}")->getValue();

            if (
                $trafo === '' ||
                $penyulang === '' ||
                $tanggalRaw === null ||
                $jamRaw === null
            ) {
                continue;
            }

            $key = strtolower(
                $trafo . '|' . $penyulang
            );

            $penyulangId = $mapping[$key] ?? null;

            if (!$penyulangId) {

                $gagal++;

                $this->warn(
                    "TIDAK DITEMUKAN: {$trafo} — {$penyulang}"
                );

                continue;
            }

            // =========================
            // TANGGAL
            // =========================

            if (is_numeric($tanggalRaw)) {

                $tanggal = ExcelDate::excelToDateTimeObject(
                    $tanggalRaw
                )->format('Y-m-d');

            } else {

                $tanggal = date(
                    'Y-m-d',
                    strtotime($tanggalRaw)
                );
            }

            // =========================
            // JAM
            // =========================

            if (is_numeric($jamRaw)) {

                $jam = ExcelDate::excelToDateTimeObject(
                    $jamRaw
                )->format('H:i:s');

            } else {

                $jam = date(
                    'H:i:s',
                    strtotime($jamRaw)
                );
            }

            $data[] = [
                'penyulang_id' => $penyulangId,
                'tanggal'      => $tanggal,
                'jam'          => $jam,
                'arus'         => $arus,
                'tegangan'     => $tegangan,
                'beban_mw'     => $bebanMw,
            ];

            $berhasil++;
        }

        // =========================
        // INSERT
        // =========================

        if (!empty($data)) {

            Pengukuran::upsert(
                $data,
                [
                    'penyulang_id',
                    'tanggal',
                    'jam',
                ],
                [
                    'arus',
                    'tegangan',
                    'beban_mw',
                ]
            );
        }

        // =========================
        // CLEANUP
        // =========================

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $this->newLine();

        $this->info("Berhasil diproses : {$berhasil}");
        $this->info("Tidak ditemukan   : {$gagal}");
        $this->info(
            'Total pengukuran DB: ' . Pengukuran::count()
        );

        $this->newLine();

        $this->info('Test import selesai.');

        return self::SUCCESS;
    }
}
