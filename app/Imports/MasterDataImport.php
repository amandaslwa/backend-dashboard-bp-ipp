<?php

namespace App\Imports;

use App\Models\GarduInduk;
use App\Models\Trafo;
use App\Models\Penyulang;
use App\Models\Ulp;
use App\Models\UnitPelayanan;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class MasterDataImport implements ToCollection
{
    protected string $up3;

    public function __construct(string $up3)
    {
        $this->up3 = $up3;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows->skip(1) as $row) {

            // Lewati baris yang tidak lengkap
            if (
                empty($row[0]) ||
                empty($row[1]) ||
                empty($row[2]) ||
                empty($row[3]) ||
                empty($row[4]) ||
                empty($row[5])
            ) {
                continue;
            }

            $namaPenyulang = trim($row[0]);
            $namaTrafo = trim($row[1]);
            $mva = $row[2];
            $kapasitas = $row[3];
            $namaGardu = trim($row[4]);
            $namaUlp = trim($row[5]);

            /*
             * UP3
             * Nama sheet Excel digunakan sebagai nama UP3.
             */
            $up3 = UnitPelayanan::firstOrCreate(
                [
                    'nama' => $this->up3,
                ],
                [
                    'kode' => null,
                ]
            );

            /*
             * ULP berada di bawah UP3.
             */
            $ulp = Ulp::firstOrCreate(
                [
                    'unit_pelayanan_id' => $up3->id,
                    'nama' => $namaUlp,
                ]
            );

            /*
             * Gardu Induk
             */
            $gardu = GarduInduk::firstOrCreate(
                [
                    'nama' => $namaGardu,
                ],
                [
                    'kode' => null,
                ]
            );

            /*
             * Hubungkan GI dengan ULP.
             * Karena relasinya many-to-many, gunakan pivot.
             */
            $gardu->ulp()->syncWithoutDetaching([
                $ulp->id,
            ]);

            /*
             * Trafo / TD
             */
            $trafo = Trafo::firstOrCreate(
                [
                    'gardu_induk_id' => $gardu->id,
                    'nama' => $namaTrafo,
                ],
                [
                    'mva' => $mva,
                    'kapasitas' => $kapasitas,
                    'tegangan' => null,
                ]
            );

            /*
             * Update mengikuti Excel terbaru.
             */
            $trafo->update([
                'mva' => $mva,
                'kapasitas' => $kapasitas,
            ]);

            /*
             * Penyulang
             */
            Penyulang::firstOrCreate(
                [
                    'trafo_id' => $trafo->id,
                    'nama' => $namaPenyulang,
                ],
                [
                    'setting_rele' => null,
                ]
            );
        }
    }
}