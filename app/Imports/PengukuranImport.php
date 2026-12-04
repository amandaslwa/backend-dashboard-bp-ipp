<?php

namespace App\Imports;

use App\Models\Penyulang;
use App\Models\Pengukuran;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PengukuranImport implements
    ToCollection,
    WithHeadingRow,
    WithChunkReading
{
    protected array $penyulangMap = [];

    public function __construct()
    {
        $this->penyulangMap = Penyulang::with('trafo')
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
    }

    public function collection(Collection $rows): void
    {
        $data = [];

        foreach ($rows as $row) {

            /*
            * Excel:
            *
            * Trafo     → trafo
            * Penyulang → penyulang
            * Tanggal   → tanggal
            * Jam       → jam
            * Arus      → arus
            * Tegangan  → tegangan
            * Beban MW  → beban_mw
            */

            if (
                empty($row['trafo']) ||
                empty($row['penyulang']) ||
                $row['tanggal'] === null ||
                $row['tanggal'] === '' ||
                $row['jam'] === null ||
                $row['jam'] === ''
            ) {
                continue;
            }

            $trafoNama = trim((string) $row['trafo']);
            $penyulangNama = trim((string) $row['penyulang']);

            $key = strtolower(
                $trafoNama . '|' . $penyulangNama
            );

            $penyulangId = $this->penyulangMap[$key] ?? null;

            if (!$penyulangId) {
                echo "TIDAK DITEMUKAN: {$trafoNama} — {$penyulangNama}\n";
                continue;
            }

            // =========================
            // KONVERSI TANGGAL
            // =========================

            $tanggal = $row['tanggal'];

            if (is_numeric($tanggal)) {
                $tanggal = ExcelDate::excelToDateTimeObject(
                    $tanggal
                )->format('Y-m-d');
            } else {
                $tanggal = date(
                    'Y-m-d',
                    strtotime($tanggal)
                );
            }

            // =========================
            // KONVERSI JAM
            // =========================

            $jam = $row['jam'];

            if (is_numeric($jam)) {
                $jam = ExcelDate::excelToDateTimeObject(
                    $jam
                )->format('H:i:s');
            } else {
                $jam = date(
                    'H:i:s',
                    strtotime($jam)
                );
            }

            // =========================
            // DATA
            // =========================

            $data[] = [
                'penyulang_id' => $penyulangId,
                'tanggal'      => $tanggal,
                'jam'          => $jam,
                'arus'         => $row['arus'] ?? null,
                'tegangan'     => $row['tegangan'] ?? null,
                'beban_mw'     => $row['beban_mw'] ?? null,
            ];
        }

        // =========================
        // UPSERT BATCH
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
    }

    public function chunkSize(): int
    {
        return 1000;
    }
}