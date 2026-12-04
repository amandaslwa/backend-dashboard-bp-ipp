<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Penyulang;
use App\Models\Pengukuran;

class PengukuranSeeder extends Seeder
{
    public function run(): void
    {
        $tanggal = '2026-11-19';

        $data = [
            'Cut Mutia' => [
                ['10:00', 733, 24.20],
                ['11:00', 720, 24.10],
                ['12:00', 728, 24.20],
                ['13:00', 710, 24.00],
            ],

            'Cut Nyak Dhien' => [
                ['10:00', 650, 24.10],
                ['11:00', 640, 24.20],
                ['12:00', 645, 24.10],
                ['13:00', 630, 24.00],
            ],

            'Dewi Sartika' => [
                ['10:00', 800, 24.20],
                ['11:00', 810, 24.10],
                ['12:00', 805, 24.20],
                ['13:00', 790, 24.00],
            ],

            'Herlina' => [
                ['10:00', 520, 24.10],
                ['11:00', 530, 24.20],
                ['12:00', 525, 24.10],
                ['13:00', 510, 24.00],
            ],

            'Teuku Umar' => [
                ['10:00', 670, 24.20],
                ['11:00', 680, 24.10],
                ['12:00', 675, 24.20],
                ['13:00', 660, 24.00],
            ],

            'Pattimura' => [
                ['10:00', 590, 24.10],
                ['11:00', 600, 24.20],
                ['12:00', 595, 24.10],
                ['13:00', 580, 24.00],
            ],

            'Diponegoro' => [
                ['10:00', 740, 24.20],
                ['11:00', 750, 24.10],
                ['12:00', 745, 24.20],
                ['13:00', 730, 24.00],
            ],

            'Express Kartini' => [
                ['10:00', 550, 24.10],
                ['11:00', 560, 24.20],
                ['12:00', 555, 24.10],
                ['13:00', 540, 24.00],
            ],

            'Fatmawati' => [
                ['10:00', 480, 24.20],
                ['11:00', 490, 24.10],
                ['12:00', 485, 24.20],
                ['13:00', 470, 24.00],
            ],

            'Hasanudin' => [
                ['10:00', 450, 24.10],
                ['11:00', 460, 24.20],
                ['12:00', 455, 24.10],
                ['13:00', 440, 24.00],
            ],

            'Dewantara' => [
                ['10:00', 400, 24.20],
                ['11:00', 410, 24.10],
                ['12:00', 405, 24.20],
                ['13:00', 390, 24.00],
            ],

            'Dieng' => [
                ['10:00', 630, 24.10],
                ['11:00', 640, 24.20],
                ['12:00', 635, 24.10],
                ['13:00', 620, 24.00],
            ],

            'Kinibalu' => [
                ['10:00', 570, 24.20],
                ['11:00', 580, 24.10],
                ['12:00', 575, 24.20],
                ['13:00', 560, 24.00],
            ],
        ];

        foreach ($data as $namaPenyulang => $pengukuran) {

            $penyulang = Penyulang::where('nama', $namaPenyulang)->first();

            if (!$penyulang) {
                continue;
            }

            foreach ($pengukuran as $item) {

                $jam = $item[0];
                $arus = $item[1];
                $tegangan = $item[2];

                // Rumus beban MW
                $bebanMw = $arus * $tegangan * 1.73 * 0.9 * 0.001;

                Pengukuran::create([
                    'penyulang_id' => $penyulang->id,
                    'tanggal' => $tanggal,
                    'jam' => $jam,
                    'arus' => $arus,
                    'tegangan' => $tegangan,
                    'beban_mw' => $bebanMw,
                ]);
            }
        }
    }
}