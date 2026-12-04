<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use App\Models\GarduInduk;
use App\Models\Trafo;
use App\Models\Penyulang;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $giPrabumulih = GarduInduk::create([
            'nama' => 'Prabumulih',
            'kode' => 'GI-PBM',
        ]);

        $trafoPBM1 = $giPrabumulih->trafo()->create([
            'nama' => 'Trafo 1',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoPBM1->penyulang()->createMany([
            ['nama' => 'Cut Mutia'],
            ['nama' => 'Cut Nyak Dhien'],
            ['nama' => 'Dewi Sartika'],
            ['nama' => 'Herlina'],
            ['nama' => 'Teuku Umar'],
            ['nama' => 'Pattimura'],
            ['nama' => 'Diponegoro'],
        ]);

        $trafoPBM2 = $giPrabumulih->trafo()->create([
            'nama' => 'Trafo 2',
            'kapasitas' => 30,
            'tegangan' => '150/20 kV',
        ]);

        $trafoPBM2->penyulang()->createMany([
            ['nama' => 'Express Kartini'],
            ['nama' => 'Fatmawati'],
            ['nama' => 'Hasanudin'],
        ]);

        $trafoPBM3 = $giPrabumulih->trafo()->create([
            'nama' => 'Trafo 3',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoPBM3->penyulang()->create([
            'nama' => 'Dewantara',
        ]);

        $giSimpangTiga = GarduInduk::create([
            'nama' => 'Simpang Tiga',
            'kode' => 'GI-STG',
        ]);

        $trafoSTG1 = $giSimpangTiga->trafo()->create([
            'nama' => 'Trafo 1',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoSTG1->penyulang()->createMany([
            ['nama' => 'Dieng'],
            ['nama' => 'Kinibalu'],
            ['nama' => 'Kelud'],
            ['nama' => 'Seminung'],
            ['nama' => 'Galunggung'],
            ['nama' => 'Dempo'],
        ]);

        $trafoSTG2 = $giSimpangTiga->trafo()->create([
            'nama' => 'Trafo 2',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoSTG2->penyulang()->createMany([
            ['nama' => 'Krakatau'],
            ['nama' => 'Merapi'],
            ['nama' => 'Semeru'],
            ['nama' => 'Kawi'],
            ['nama' => 'Kerinci'],
            ['nama' => 'Bromo'],
        ]);

        $trafoSTG3 = $giSimpangTiga->trafo()->create([
            'nama' => 'Trafo 3',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoSTG3->penyulang()->createMany([
            ['nama' => 'Merbabu'],
            ['nama' => 'Rinjani'],
            ['nama' => 'Singgalang'],
        ]);

        $giKayuAgung = GarduInduk::create([
            'nama' => 'Kayu Agung',
            'kode' => 'GI-KYA',
        ]);

        $trafoKYA1 = $giKayuAgung->trafo()->create([
            'nama' => 'Trafo 1',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoKYA1->penyulang()->createMany([
            ['nama' => 'Sanur'],
            ['nama' => 'Pangandaran'],
            ['nama' => 'Carita'],
            ['nama' => 'Jimbaran'],
            ['nama' => 'Ancol'],
            ['nama' => 'Anyer'],
            ['nama' => 'Parangtritis'],
            ['nama' => 'Sukamade'],
        ]);

        $giGumawang = GarduInduk::create([
            'nama' => 'Gumawang',
            'kode' => 'GI-GMW',
        ]);

        $trafoGMW1 = $giGumawang->trafo()->create([
            'nama' => 'Trafo 1',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);

        $trafoGMW1->penyulang()->createMany([
            ['nama' => 'Kencur'],
            ['nama' => 'Laos'],
            ['nama' => 'Jahe'],
            ['nama' => 'Serai'],
            ['nama' => 'Salam'],
        ]);

        $trafoGMW2 = $giGumawang->trafo()->create([
            'nama' => 'Trafo 2',
            'kapasitas' => 30,
            'tegangan' => '150/20 kV',
        ]);

        $trafoGMW2->penyulang()->createMany([
            ['nama' => 'Cabe'],
            ['nama' => 'Ketumbar'],
            ['nama' => 'Merica'],
        ]);

        $trafoGMW3 = $giGumawang->trafo()->create([
            'nama' => 'Trafo 3',
            'kapasitas' => 30,
            'tegangan' => '150/20 kV',
        ]);

        $trafoGMW3->penyulang()->createMany([
            ['nama' => 'Selasih'],
            ['nama' => 'Bawang'],
        ]);

        $giDipasena = GarduInduk::create([
            'nama' => 'Dipasena',
            'kode' => 'GI-DPS',
        ]);

        $trafoDPS1 = $giDipasena->trafo()->create([
            'nama' => 'Trafo 1',
            'kapasitas' => 60,
            'tegangan' => '150/20 kV',
        ]);
        
        $trafoDPS1->penyulang()->create([
            ['nama' => 'DPS 14'],
        ]);

        $this->call(PengukuranSeeder::class);
    }
}
