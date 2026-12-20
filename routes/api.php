<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use App\Models\Pengukuran;
use App\Models\GarduInduk;
use App\Models\User;
use App\Imports\MasterDataImport;
use App\Imports\PengukuranImport;
use App\Models\Penyulang;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;


$updateDashboardSummary = function ($penyulangId) {

    $data = DB::table('pengukuran as pg')
        ->join('penyulang as p', 'p.id', '=', 'pg.penyulang_id')
        ->join('trafo as t', 't.id', '=', 'p.trafo_id')
        ->join('ulp', 'ulp.id', '=', 'p.ulp_id')
        ->join('unit_pelayanan as up3', 'up3.id', '=', 'ulp.unit_pelayanan_id')
        ->where('p.id', $penyulangId)
        ->selectRaw('
            p.id as penyulang_id,
            t.id as trafo_id,
            up3.id as up3_id,

            SUM(
                CASE
                    WHEN TIME(pg.jam) BETWEEN "06:00:00" AND "17:59:59"
                    THEN pg.arus
                    ELSE 0
                END
            ) AS total_arus_siang,

            SUM(
                CASE
                    WHEN TIME(pg.jam) BETWEEN "06:00:00" AND "17:59:59"
                    THEN pg.beban_mw
                    ELSE 0
                END
            ) AS total_mw_siang,

            SUM(
                CASE
                    WHEN TIME(pg.jam) >= "18:00:00"
                         OR TIME(pg.jam) < "06:00:00"
                    THEN pg.arus
                    ELSE 0
                END
            ) AS total_arus_malam,

            SUM(
                CASE
                    WHEN TIME(pg.jam) >= "18:00:00"
                         OR TIME(pg.jam) < "06:00:00"
                    THEN pg.beban_mw
                    ELSE 0
                END
            ) AS total_mw_malam,

            SUM(pg.beban_mw) AS total_beban,
            MAX(pg.beban_mw) AS puncak_beban,
            MIN(pg.beban_mw) AS beban_terendah,
            AVG(pg.beban_mw) AS rata_rata
        ')
        ->groupBy('p.id', 't.id', 'up3.id')
        ->first();

    if (!$data) {
        DB::table('dashboard_summary_penyulang')
            ->where('penyulang_id', $penyulangId)
            ->delete();

        return;
    }

    DB::table('dashboard_summary_penyulang')->updateOrInsert(
        [
            'penyulang_id' => $data->penyulang_id,
        ],
        [
            'trafo_id' => $data->trafo_id,
            'up3_id' => $data->up3_id,
            'total_arus_siang' => $data->total_arus_siang,
            'total_mw_siang' => $data->total_mw_siang,
            'total_arus_malam' => $data->total_arus_malam,
            'total_mw_malam' => $data->total_mw_malam,
            'total_beban' => $data->total_beban,
            'puncak_beban' => $data->puncak_beban,
            'beban_terendah' => $data->beban_terendah,
            'rata_rata' => $data->rata_rata,
            'updated_at' => now(),
        ]
    );
};

Route::get('/pengukuran', function (Request $request) {
   $query = Pengukuran::with('penyulang.trafo.garduInduk');

    // Date
    $query->when($request->filled('tanggal'), fn ($q) =>
        $q->whereDate('tanggal', $request->tanggal)
    );

    // Penyulang
    $query->when($request->filled('penyulang_id'), fn ($q) =>
        $q->where('penyulang_id', $request->penyulang_id)
    );

    // Trafo
    $query->when($request->filled('trafo_id'), fn ($q) =>
        $q->whereHas('penyulang', fn ($p) =>
            $p->where('trafo_id', $request->trafo_id)
        )
    );

    // Gardu Induk
    $query->when($request->filled('gardu_induk_id'), fn ($q) =>
        $q->whereHas('penyulang.trafo', fn ($t) =>
            $t->where('gardu_induk_id', $request->gardu_induk_id)
        )
    );

    // UP3 (by name, matching what the frontend currently sends)
    $query->when($request->filled('up3'), fn ($q) =>
        $q->whereHas('penyulang.trafo.garduInduk.ulp.unitPelayanan', fn ($u) =>
            $u->where('nama', $request->up3)
        )
    );

    return response()->json(
        $query->orderBy('tanggal')->orderBy('jam')->get()
    );
});

Route::post('/pengukuran', function (Request $request) use ($updateDashboardSummary) {
    $validated = $request->validate([
        'penyulang_id' => 'required|exists:penyulang,id',
        'tanggal' => 'required|date',
        'jam' => 'required',
        'arus' => 'required|numeric',
        'tegangan' => 'required|numeric',
    ]);

    $bebanMw =
        $validated['arus'] *
        $validated['tegangan'] *
        1.73 *
        0.9 *
        0.001;

    $pengukuran = Pengukuran::create([
        'penyulang_id' => $validated['penyulang_id'],
        'tanggal' => $validated['tanggal'],
        'jam' => $validated['jam'],
        'arus' => $validated['arus'],
        'tegangan' => $validated['tegangan'],
        'beban_mw' => $bebanMw,
    ]);

    $updateDashboardSummary($validated['penyulang_id']);

    $pengukuran->load(
        'penyulang.trafo.garduInduk'
    );

    return response()->json([
        'message' => 'Data pengukuran berhasil disimpan',
        'data' => $pengukuran,
    ], 201);
});

Route::get('/pengukuran/export', function (Request $request) {
        $validated = $request->validate([
        'tanggal_mulai'   => ['required', 'date_format:Y-m-d'],
        'tanggal_selesai' => [
            'required', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai',
            function ($attr, $value, $fail) use ($request) {
                if (Carbon::parse($request->tanggal_mulai)->diffInDays($value) > 31) {
                    $fail('Rentang tanggal maksimal 31 hari.');
                }
            },
        ],
        'up3_id'          => ['nullable', 'integer'],
        'gardu_induk_id'  => ['nullable', 'integer'],
        'trafo_id'        => ['nullable', 'integer'],
        'penyulang_id'    => ['nullable', 'integer'],
    ]);

    $query = Pengukuran::with('penyulang.trafo.garduInduk')
        ->whereDate('tanggal', '>=', $validated['tanggal_mulai'])
        ->whereDate('tanggal', '<=', $validated['tanggal_selesai'])
        ->when($request->penyulang_id, fn ($q, $v) => $q->where('penyulang_id', $v))
        ->when($request->trafo_id, fn ($q, $v) =>
            $q->whereHas('penyulang', fn ($p) => $p->where('trafo_id', $v)))
        ->when($request->gardu_induk_id, fn ($q, $v) =>
            $q->whereHas('penyulang.trafo', fn ($t) => $t->where('gardu_induk_id', $v)))
        ->when($request->up3_id, fn ($q, $v) =>
            $q->whereHas('penyulang.trafo.garduInduk.ulp', fn ($u) => $u->where('unit_pelayanan_id', $v)))
        ->orderBy('tanggal')
        ->orderBy('jam');

    $filename = $validated['tanggal_mulai'] === $validated['tanggal_selesai']
        ? "data-beban-penyulang-{$validated['tanggal_mulai']}.csv"
        : "data-beban-penyulang-{$validated['tanggal_mulai']}_sd_{$validated['tanggal_selesai']}.csv";


        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8 correctly

            fputcsv($out, ['Gardu Induk', 'Trafo', 'Penyulang', 'Tanggal', 'Jam', 'Arus (A)', 'Tegangan', 'Beban (MW)']);

            foreach ($query->lazy(500) as $item) {
                fputcsv($out, [
                    $item->penyulang->trafo->garduInduk->nama,
                    $item->penyulang->trafo->nama,
                    $item->penyulang->nama,
                    substr($item->tanggal, 0, 10),
                    substr($item->jam, 0, 5),
                    $item->arus,
                    $item->tegangan,
                    $item->beban_mw,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    });

Route::put('/pengukuran/{id}', function (Request $request, $id) use ($updateDashboardSummary) {
    $pengukuran = Pengukuran::findOrFail($id);

    $validated = $request->validate([
        'arus' => 'required|numeric',
        'tegangan' => 'required|numeric',
    ]);

    $bebanMw =
        $validated['arus'] *
        $validated['tegangan'] *
        1.73 *
        0.9 *
        0.001;

    $pengukuran->update([
        'arus' => $validated['arus'],
        'tegangan' => $validated['tegangan'],
        'beban_mw' => $bebanMw,
    ]);

    $updateDashboardSummary($pengukuran->penyulang_id);

    $pengukuran->load(
        'penyulang.trafo.garduInduk'
    );

    return response()->json([
        'message' => 'Data pengukuran berhasil diperbarui',
        'data' => $pengukuran,
    ]);
});

Route::get('/gardu-induk', function () {
    $gardu = GarduInduk::with([
        'ulp.unitPelayanan.provinsi',
        'trafo.penyulang'
    ])->get();

    return response()->json($gardu);
});

Route::get('/provinsi', function () {
    $provinsi = App\Models\Provinsi::with([
        'unitPelayanan'
    ])->get();

    return response()->json($provinsi);
});

Route::get('/dashboard', function (Request $request) {

    /*
    |--------------------------------------------------------------------------
    | TYPE / PERIODE
    |--------------------------------------------------------------------------
    |
    | Default:
    | /api/dashboard
    | = all time
    |
    | Bulanan:
    | /api/dashboard?type=bulanan&bulan=11&tahun=2026
    |
    */

    $type = $request->input('type', 'all');

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TYPE
    |--------------------------------------------------------------------------
    */

    if (!in_array($type, ['all', 'bulanan'])) {

        return response()->json([
            'message' => 'Type yang tersedia: all, bulanan'
        ], 422);
    }


    /*
    |--------------------------------------------------------------------------
    | FILTER PERIODE
    |--------------------------------------------------------------------------
    */

    $startDate = null;
    $endDate = null;

    if ($type === 'bulanan') {

        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');

        if (
            !$bulan ||
            !$tahun ||
            !is_numeric($bulan) ||
            !is_numeric($tahun) ||
            (int) $bulan < 1 ||
            (int) $bulan > 12
        ) {

            return response()->json([
                'message' => 'Untuk type=bulanan, bulan dan tahun wajib diisi.'
            ], 422);
        }

        try {

            $date = \Carbon\Carbon::createFromDate(
                (int) $tahun,
                (int) $bulan,
                1
            );

            $startDate = $date
                ->copy()
                ->startOfMonth()
                ->toDateString();

            $endDate = $date
                ->copy()
                ->endOfMonth()
                ->toDateString();

        } catch (\Throwable $e) {

            return response()->json([
                'message' => 'Bulan atau tahun tidak valid.'
            ], 422);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | TABEL PENYULANG
    |--------------------------------------------------------------------------
    |
    | 1 penyulang = 1 baris
    |
    | BP Siang:
    | MAX(arus) 06:00 - 17:59
    |
    | BP Malam:
    | MAX(arus) 18:00 - 05:59
    |
    */

    $query = DB::table('pengukuran')
        ->join(
            'penyulang',
            'pengukuran.penyulang_id',
            '=',
            'penyulang.id'
        )
        ->join(
            'trafo',
            'penyulang.trafo_id',
            '=',
            'trafo.id'
        )
        ->join(
            'gardu_induk',
            'trafo.gardu_induk_id',
            '=',
            'gardu_induk.id'
        )
        ->join(
            'ulp',
            'penyulang.ulp_id',
            '=',
            'ulp.id'
        )
        ->join(
            'unit_pelayanan',
            'ulp.unit_pelayanan_id',
            '=',
            'unit_pelayanan.id'
        );


    /*
    |--------------------------------------------------------------------------
    | FILTER TANGGAL
    |--------------------------------------------------------------------------
    */

    if ($type === 'bulanan') {

        $query->whereBetween(
            'pengukuran.tanggal',
            [$startDate, $endDate]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | QUERY TABEL PENYULANG
    |--------------------------------------------------------------------------
    */

    $rekapPenyulang = $query
        ->selectRaw('
            penyulang.id as penyulang_id,
            penyulang.nama as nama,

            trafo.id as trafo_id,
            trafo.nama as trafo_nama,

            gardu_induk.id as gardu_induk_id,
            gardu_induk.nama as gardu_induk_nama,

            ulp.id as ulp_id,
            ulp.nama as ulp_nama,

            unit_pelayanan.id as up3_id,
            unit_pelayanan.nama as up3_nama,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "06:00:00"
                     AND pengukuran.jam < "18:00:00"
                    THEN pengukuran.arus
                END
            ) as bp_siang,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "18:00:00"
                      OR pengukuran.jam < "06:00:00"
                    THEN pengukuran.arus
                END
            ) as bp_malam
        ')
        ->groupBy(
            'penyulang.id',
            'penyulang.nama',

            'trafo.id',
            'trafo.nama',

            'gardu_induk.id',
            'gardu_induk.nama',

            'ulp.id',
            'ulp.nama',

            'unit_pelayanan.id',
            'unit_pelayanan.nama'
        )
        ->orderByDesc('bp_siang')
        ->get()
        ->map(function ($row) {

            return [
                'penyulang_id' => $row->penyulang_id,
                'nama' => $row->nama,

                'trafo_id' => $row->trafo_id,
                'trafo_nama' => $row->trafo_nama,

                'gardu_induk_id' => $row->gardu_induk_id,
                'gardu_induk_nama' => $row->gardu_induk_nama,

                'ulp_id' => $row->ulp_id,
                'ulp_nama' => $row->ulp_nama,

                'up3_id' => $row->up3_id,
                'up3_nama' => $row->up3_nama,

                'bp_siang' => (float) ($row->bp_siang ?? 0),
                'bp_malam' => (float) ($row->bp_malam ?? 0),
            ];
        })
        ->values();


        $trendQuery = DB::table('pengukuran')
    ->join(
        'penyulang',
        'pengukuran.penyulang_id',
        '=',
        'penyulang.id'
    );

    if ($type === 'bulanan') {
        $trendQuery->whereBetween(
            'pengukuran.tanggal',
            [$startDate, $endDate]
        );
    }

    $peakPenyulangPerHari = $trendQuery
        ->selectRaw('
            pengukuran.tanggal as tanggal,
            penyulang.id as penyulang_id,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "06:00:00"
                    AND pengukuran.jam < "18:00:00"
                    THEN pengukuran.beban_mw
                END
            ) as peak_siang,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "18:00:00"
                    OR pengukuran.jam < "06:00:00"
                    THEN pengukuran.beban_mw
                END
            ) as peak_malam
        ')
        ->groupBy(
            'pengukuran.tanggal',
            'penyulang.id'
        );

    $trendHarian = DB::query()
        ->fromSub(
            $peakPenyulangPerHari,
            'peak_penyulang'
        )
        ->selectRaw('
            tanggal,
            SUM(peak_siang) as siang,
            SUM(peak_malam) as malam
        ')
        ->groupBy('tanggal')
        ->orderBy('tanggal')
        ->get()
        ->map(function ($row) {
            return [
                'tanggal' => $row->tanggal,
                'siang' => (float) ($row->siang ?? 0),
                'malam' => (float) ($row->malam ?? 0),
            ];
        })
        ->values();

    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    return response()->json([
        'type' => $type,

        'periode' => $type === 'all'
            ? [
                'jenis' => 'all',
                'tanggal_awal' => null,
                'tanggal_akhir' => null,
            ]
            : [
                'jenis' => 'bulanan',
                'bulan' => (int) $request->bulan,
                'tahun' => (int) $request->tahun,
                'tanggal_awal' => $startDate,
                'tanggal_akhir' => $endDate,
            ],

        'rekapPenyulang' => $rekapPenyulang,

        'trendHarian' => $trendHarian,
]);
});

Route::get('/dashboard/ringkasan', function (Request $request) {

    /*
    |--------------------------------------------------------------------------
    | FILTER
    |--------------------------------------------------------------------------
    */

    $provinsiId   = $request->input('provinsi_id');
    $up3Id        = $request->input('up3_id');
    $garduIndukId = $request->input('gardu_induk_id');
    $trafoId      = $request->input('trafo_id');
    $penyulangId  = $request->input('penyulang_id');

    $adaDetailFilter =
        !empty($garduIndukId) ||
        !empty($trafoId) ||
        !empty($penyulangId);


    /*
    |--------------------------------------------------------------------------
    | HELPER BASE QUERY
    |--------------------------------------------------------------------------
    */

    $createSummaryQuery = function () {

        return DB::table('dashboard_summary_jam as ds')
            ->join(
                'penyulang as p',
                'p.id',
                '=',
                'ds.penyulang_id'
            )
            ->join(
                'trafo as t',
                't.id',
                '=',
                'ds.trafo_id'
            )
            ->join(
                'gardu_induk as gi',
                'gi.id',
                '=',
                't.gardu_induk_id'
            )
            ->join(
                'unit_pelayanan as up3',
                'up3.id',
                '=',
                'ds.up3_id'
            );
    };


    /*
    |--------------------------------------------------------------------------
    | HELPER FILTER
    |--------------------------------------------------------------------------
    */

    $applySummaryFilter = function ($query) use (
        $provinsiId,
        $up3Id,
        $garduIndukId,
        $trafoId,
        $penyulangId
    ) {

        if (!empty($provinsiId)) {
            $query->where(
                'up3.provinsi_id',
                $provinsiId
            );
        }

        if (!empty($up3Id)) {
            $query->where(
                'ds.up3_id',
                $up3Id
            );
        }

        if (!empty($garduIndukId)) {
            $query->where(
                'gi.id',
                $garduIndukId
            );
        }

        if (!empty($trafoId)) {
            $query->where(
                't.id',
                $trafoId
            );
        }

        if (!empty($penyulangId)) {
            $query->where(
                'p.id',
                $penyulangId
            );
        }

        return $query;
    };


    /*
    |--------------------------------------------------------------------------
    | 1. TREND + STATISTIK + REKAP UP3
    |--------------------------------------------------------------------------
    |
    | Jika tidak ada filter GI / Trafo / Penyulang:
    |
    |   dashboard_summary_up3_jam
    |
    | dibaca SEKALI.
    |
    | Hasilnya dipakai bersama untuk:
    | - statistik
    | - trend siang
    | - trend malam
    | - trend harian
    | - rekap UP3
    |
    */


    $trendPerJam = collect();


    if (!$adaDetailFilter) {

        /*
        |--------------------------------------------------------------------------
        | SUMMARY UP3
        |--------------------------------------------------------------------------
        */

        $trendUp3Query = DB::table(
            'dashboard_summary_up3_jam as ds'
        )
            ->join(
                'unit_pelayanan as up3',
                'up3.id',
                '=',
                'ds.up3_id'
            );

        if (!empty($provinsiId)) {
            $trendUp3Query->where(
                'up3.provinsi_id',
                $provinsiId
            );
        }

        if (!empty($up3Id)) {
            $trendUp3Query->where(
                'ds.up3_id',
                $up3Id
            );
        }


        /*
        |--------------------------------------------------------------------------
        | AMBIL SEKALI
        |--------------------------------------------------------------------------
        */

        $trendPerJam = $trendUp3Query
            ->select(
                'ds.tanggal',
                'ds.jam',
                'ds.up3_id',
                'up3.nama as up3_nama',
                'ds.total_beban'
            )
            ->orderBy('ds.tanggal')
            ->orderBy('ds.jam')
            ->get();


    } else {

        /*
        |--------------------------------------------------------------------------
        | FILTER DETAIL
        |--------------------------------------------------------------------------
        |
        | Kalau GI / Trafo / Penyulang dipilih,
        | summary UP3 tidak cukup.
        |
        */

        $detailQuery = $createSummaryQuery();

        $applySummaryFilter(
            $detailQuery
        );

        $trendPerJam = $detailQuery
            ->selectRaw('
                ds.tanggal,
                ds.jam,
                ds.up3_id,
                up3.nama as up3_nama,
                SUM(ds.total_beban) AS total_beban
            ')
            ->groupBy(
                'ds.tanggal',
                'ds.jam',
                'ds.up3_id',
                'up3.nama'
            )
            ->orderBy('ds.tanggal')
            ->orderBy('ds.jam')
            ->get();
    }


    /*
    |--------------------------------------------------------------------------
    | STATISTIK PER JAM
    |--------------------------------------------------------------------------
    */

    $statistikPerJam = $trendPerJam
        ->groupBy(function ($item) {

            return $item->tanggal
                . '|'
                . $item->jam;

        })
        ->map(function ($items) {

            return (object) [

                'tanggal' =>
                    $items->first()->tanggal,

                'jam' =>
                    $items->first()->jam,

                'total_beban' =>
                    $items->sum('total_beban'),
            ];

        })
        ->values();


    /*
    |--------------------------------------------------------------------------
    | STATISTIK SIANG
    |--------------------------------------------------------------------------
    */

    $statistikSiang = $statistikPerJam
        ->filter(function ($item) {

            return $item->jam >= '07:00:00'
                && $item->jam <= '17:00:00';

        })
        ->pluck('total_beban');


    /*
    |--------------------------------------------------------------------------
    | STATISTIK MALAM
    |--------------------------------------------------------------------------
    */

    $statistikMalam = $statistikPerJam
        ->filter(function ($item) {

            return $item->jam >= '18:00:00'
                || $item->jam <= '06:00:00';

        })
        ->pluck('total_beban');


    /*
    |--------------------------------------------------------------------------
    | STATISTIK
    |--------------------------------------------------------------------------
    */

    $statistik = [

        'siang' => [

            'puncak' =>
                $statistikSiang->max() ?? 0,

            'terendah' =>
                $statistikSiang->min() ?? 0,

            'rataRata' =>
                $statistikSiang->avg() ?? 0,
        ],

        'malam' => [

            'puncak' =>
                $statistikMalam->max() ?? 0,

            'terendah' =>
                $statistikMalam->min() ?? 0,

            'rataRata' =>
                $statistikMalam->avg() ?? 0,
        ],
    ];


    /*
    |--------------------------------------------------------------------------
    | TREND SIANG
    |--------------------------------------------------------------------------
    */

    $trendSiang = $trendPerJam
        ->filter(function ($item) {

            return $item->jam >= '07:00:00'
                && $item->jam <= '17:00:00';

        })
        ->groupBy('tanggal')
        ->map(function ($items, $tanggal) {

            $result = [
                'tanggal' => $tanggal,
            ];

            foreach (
                $items->groupBy('up3_nama')
                as $up3Nama => $up3Items
            ) {

                $result[$up3Nama] =
                    (float) $up3Items->max(
                        'total_beban'
                    );
            }

            return $result;

        })
        ->values();


    /*
    |--------------------------------------------------------------------------
    | TREND MALAM
    |--------------------------------------------------------------------------
    */

    $trendMalam = $trendPerJam
        ->filter(function ($item) {

            return $item->jam >= '18:00:00'
                || $item->jam <= '06:00:00';

        })
        ->groupBy('tanggal')
        ->map(function ($items, $tanggal) {

            $result = [
                'tanggal' => $tanggal,
            ];

            foreach (
                $items->groupBy('up3_nama')
                as $up3Nama => $up3Items
            ) {

                $result[$up3Nama] =
                    (float) $up3Items->max(
                        'total_beban'
                    );
            }

            return $result;

        })
        ->values();


    /*
    |--------------------------------------------------------------------------
    | TREND HARIAN
    |--------------------------------------------------------------------------
    */

    $trendHarian = $statistikPerJam
        ->groupBy('tanggal')
        ->map(function ($items, $tanggal) {

            $puncakSiang = $items
                ->filter(function ($item) {

                    return $item->jam >= '07:00:00'
                        && $item->jam <= '17:00:00';

                })
                ->max('total_beban');


            $puncakMalam = $items
                ->filter(function ($item) {

                    return $item->jam >= '18:00:00'
                        || $item->jam <= '06:00:00';

                })
                ->max('total_beban');


            return [

                'tanggal' => $tanggal,

                'siang' =>
                    $puncakSiang !== null
                        ? (float) $puncakSiang
                        : null,

                'malam' =>
                    $puncakMalam !== null
                        ? (float) $puncakMalam
                        : null,
            ];

        })
        ->values();


    /*
    |--------------------------------------------------------------------------
    | 2. REKAP UP3
    |--------------------------------------------------------------------------
    |
    | JIKA TIDAK ADA FILTER DETAIL:
    |
    | Tidak perlu scan dashboard_summary_jam.
    |
    | Langsung gunakan dashboard_summary_up3_jam
    | yang sudah kita ambil di atas.
    |
    */

    if (!$adaDetailFilter) {

        $rekapUp3 = $trendPerJam
            ->groupBy('up3_id')
            ->map(function ($items) {

                $first = $items->first();

                $siang = $items
                    ->filter(function ($item) {

                        return $item->jam >= '07:00:00'
                            && $item->jam <= '17:00:00';

                    })
                    ->pluck('total_beban');

                $malam = $items
                    ->filter(function ($item) {

                        return $item->jam >= '18:00:00'
                            || $item->jam <= '06:00:00';

                    })
                    ->pluck('total_beban');


                return (object) [

                    'up3_id' =>
                        $first->up3_id,

                    'nama' =>
                        $first->up3_nama,

                    /*
                    |--------------------------------------------------------------------------
                    | UP3 sudah merupakan total beban UP3 per jam.
                    |--------------------------------------------------------------------------
                    */

                    'arus_siang' =>
                        0,

                    'mw_siang' =>
                        (float) ($siang->max() ?? 0),

                    'arus_malam' =>
                        0,

                    'mw_malam' =>
                        (float) ($malam->max() ?? 0),

                    'avg_siang' =>
                        (float) ($siang->avg() ?? 0),

                    'avg_malam' =>
                        (float) ($malam->avg() ?? 0),

                    'rata_rata' =>
                        (
                            ($siang->avg() ?? 0) +
                            ($malam->avg() ?? 0)
                        ) / 2,
                ];

            })
            ->sortByDesc('mw_siang')
            ->values();


    } else {

        /*
        |--------------------------------------------------------------------------
        | FILTER DETAIL
        |--------------------------------------------------------------------------
        */

        $rekapUp3Query = $createSummaryQuery();

        $applySummaryFilter(
            $rekapUp3Query
        );


        $rekapUp3PerJam = $rekapUp3Query
            ->selectRaw('
                up3.id as up3_id,
                up3.nama,
                ds.tanggal,
                ds.jam,
                SUM(ds.total_beban) AS beban_jam,
                SUM(ds.total_arus) AS arus_jam
            ')
            ->groupBy(
                'up3.id',
                'up3.nama',
                'ds.tanggal',
                'ds.jam'
            );


        $rekapUp3Rows = DB::query()
            ->fromSub(
                $rekapUp3PerJam,
                'x'
            )
            ->select(
                'x.up3_id',
                'x.nama',

                DB::raw("
                    MAX(
                        CASE
                            WHEN x.jam >= '07:00:00'
                             AND x.jam <= '17:00:00'
                            THEN x.arus_jam
                        END
                    ) AS arus_siang
                "),

                DB::raw("
                    MAX(
                        CASE
                            WHEN x.jam >= '07:00:00'
                             AND x.jam <= '17:00:00'
                            THEN x.beban_jam
                        END
                    ) AS mw_siang
                "),

                DB::raw("
                    MAX(
                        CASE
                            WHEN x.jam >= '18:00:00'
                              OR x.jam <= '06:00:00'
                            THEN x.arus_jam
                        END
                    ) AS arus_malam
                "),

                DB::raw("
                    MAX(
                        CASE
                            WHEN x.jam >= '18:00:00'
                              OR x.jam <= '06:00:00'
                            THEN x.beban_jam
                        END
                    ) AS mw_malam
                "),

                DB::raw("
                    AVG(
                        CASE
                            WHEN x.jam >= '07:00:00'
                             AND x.jam <= '17:00:00'
                            THEN x.beban_jam
                        END
                    ) AS avg_siang
                "),

                DB::raw("
                    AVG(
                        CASE
                            WHEN x.jam >= '18:00:00'
                              OR x.jam <= '06:00:00'
                            THEN x.beban_jam
                        END
                    ) AS avg_malam
                ")
            )
            ->groupBy(
                'x.up3_id',
                'x.nama'
            )
            ->get();


        $rekapUp3 = $rekapUp3Rows
            ->map(function ($item) {

                $item->arus_siang =
                    (float) ($item->arus_siang ?? 0);

                $item->mw_siang =
                    (float) ($item->mw_siang ?? 0);

                $item->arus_malam =
                    (float) ($item->arus_malam ?? 0);

                $item->mw_malam =
                    (float) ($item->mw_malam ?? 0);

                $item->avg_siang =
                    (float) ($item->avg_siang ?? 0);

                $item->avg_malam =
                    (float) ($item->avg_malam ?? 0);

                $item->rata_rata =
                    (
                        $item->avg_siang +
                        $item->avg_malam
                    ) / 2;

                return $item;

            })
            ->sortByDesc('mw_siang')
            ->values();
    }


    /*
    |--------------------------------------------------------------------------
    | TABEL UP3
    |--------------------------------------------------------------------------
    */

    $tabelUp3Rows = $rekapUp3
        ->map(function ($item) {

            return (object) [

                'up3_id' =>
                    $item->up3_id,

                'nama' =>
                    $item->nama,

                'mw_siang' =>
                    (float) (
                        $item->mw_siang
                        ?? 0
                    ),

                'mw_malam' =>
                    (float) (
                        $item->mw_malam
                        ?? 0
                    ),

                'avg_siang' =>
                    (float) (
                        $item->avg_siang
                        ?? 0
                    ),

                'avg_malam' =>
                    (float) (
                        $item->avg_malam
                        ?? 0
                    ),
            ];

        });


    $tabelUp3Siang = $tabelUp3Rows
        ->sortByDesc('mw_siang')
        ->values();


    $tabelUp3Malam = $tabelUp3Rows
        ->sortByDesc('mw_malam')
        ->values();

/*
|--------------------------------------------------------------------------
| 3. REKAP PENYULANG + TRAFO + ULP
|--------------------------------------------------------------------------
|
| Untuk kondisi TANPA filter detail:
|
| dashboard_summary_jam hanya dibaca SEKALI.
|
| Dari satu stream data ini kita hitung:
| - penyulang
| - trafo
| - ULP
|
| Jadi tidak ada 3x GROUP BY besar di MariaDB.
|
*/


/*
|--------------------------------------------------------------------------
| MASTER DATA
|--------------------------------------------------------------------------
*/

$penyulangMaster = DB::table('penyulang as p')
    ->join(
        'trafo as t',
        't.id',
        '=',
        'p.trafo_id'
    )
    ->join(
        'gardu_induk as gi',
        'gi.id',
        '=',
        't.gardu_induk_id'
    )
    ->join(
        'ulp',
        'ulp.id',
        '=',
        'p.ulp_id'
    )
    ->join(
        'unit_pelayanan as up3',
        'up3.id',
        '=',
        'ulp.unit_pelayanan_id'
    )
    ->select(
        'p.id as penyulang_id',
        'p.nama as penyulang_nama',

        't.id as trafo_id',
        't.nama as trafo_nama',
        't.mva as kapasitas',

        'gi.id as gardu_induk_id',
        'gi.nama as gardu_induk_nama',

        'ulp.id as ulp_id',
        'ulp.nama as ulp_nama',

        'up3.id as up3_id',
        'up3.nama as up3_nama'
    );


$applyMasterFilter = function ($query) use (
    $provinsiId,
    $up3Id,
    $garduIndukId,
    $trafoId,
    $penyulangId
) {

    if (!empty($provinsiId)) {

        $query->where(
            'up3.provinsi_id',
            $provinsiId
        );
    }

    if (!empty($up3Id)) {

        $query->where(
            'up3.id',
            $up3Id
        );
    }

    if (!empty($garduIndukId)) {

        $query->where(
            'gi.id',
            $garduIndukId
        );
    }

    if (!empty($trafoId)) {

        $query->where(
            't.id',
            $trafoId
        );
    }

    if (!empty($penyulangId)) {

        $query->where(
            'p.id',
            $penyulangId
        );
    }

    return $query;
};


$penyulangMasterRows = $applyMasterFilter(
    $penyulangMaster
)->get();


/*
|--------------------------------------------------------------------------
| MAP MASTER
|--------------------------------------------------------------------------
*/

$masterByPenyulang = [];

foreach ($penyulangMasterRows as $master) {

    $masterByPenyulang[
        $master->penyulang_id
    ] = $master;
}


/*
|--------------------------------------------------------------------------
| CONTAINER AGGREGATE
|--------------------------------------------------------------------------
*/

$penyulangAgg = [];

$trafoAgg = [];

$ulpAgg = [];


/*
|--------------------------------------------------------------------------
| QUERY DETAIL
|--------------------------------------------------------------------------
|
| Hanya SATU kali membaca dashboard_summary_jam.
|
| Tidak ada JOIN besar.
| Tidak ada GROUP BY besar.
|
*/

$detailSummaryQuery = DB::table(
    'dashboard_summary_jam as ds'
)
    ->select(
        'ds.tanggal',
        'ds.jam',
        'ds.penyulang_id',
        'ds.total_arus',
        'ds.total_beban'
    );


/*
|--------------------------------------------------------------------------
| FILTER LANGSUNG KE SUMMARY
|--------------------------------------------------------------------------
*/

if (!empty($up3Id)) {

    $detailSummaryQuery->where(
        'ds.up3_id',
        $up3Id
    );
}

if (!empty($trafoId)) {

    $detailSummaryQuery->where(
        'ds.trafo_id',
        $trafoId
    );
}

if (!empty($penyulangId)) {

    $detailSummaryQuery->where(
        'ds.penyulang_id',
        $penyulangId
    );
}


/*
|--------------------------------------------------------------------------
| FILTER PROVINSI / GI
|--------------------------------------------------------------------------
|
| Hanya digunakan jika memang diperlukan.
|
*/

if (!empty($provinsiId)) {

    $detailSummaryQuery
        ->join(
            'unit_pelayanan as up3_filter',
            'up3_filter.id',
            '=',
            'ds.up3_id'
        )
        ->where(
            'up3_filter.provinsi_id',
            $provinsiId
        );
}

if (!empty($garduIndukId)) {

    $detailSummaryQuery
        ->join(
            'trafo as t_filter',
            't_filter.id',
            '=',
            'ds.trafo_id'
        )
        ->where(
            't_filter.gardu_induk_id',
            $garduIndukId
        );
}


/*
|--------------------------------------------------------------------------
| STREAM DATA
|--------------------------------------------------------------------------
|
| cursor() supaya 719 ribu row tidak dimasukkan sekaligus
| ke memory Laravel Collection.
|
*/

foreach ($detailSummaryQuery->cursor() as $row) {

    $master =
        $masterByPenyulang[
            $row->penyulang_id
        ] ?? null;


    /*
    |--------------------------------------------------------------------------
    | MASTER TIDAK DITEMUKAN
    |--------------------------------------------------------------------------
    */

    if (!$master) {
        continue;
    }


    $beban =
        (float) $row->total_beban;

    $arus =
        (float) $row->total_arus;


    $tanggal =
        (string) $row->tanggal;

    $jam =
        (string) $row->jam;


    $isSiang =
        $jam >= '07:00:00'
        && $jam <= '17:00:00';

    $isMalam =
        $jam >= '18:00:00'
        || $jam <= '06:00:00';


    /*
    |--------------------------------------------------------------------------
    | KEY JAM
    |--------------------------------------------------------------------------
    */

    $jamKey =
        $tanggal
        . '|'
        . $jam;


    /*
    |--------------------------------------------------------------------------
    | PENYULANG
    |--------------------------------------------------------------------------
    */

    $penyulangKey =
        $master->penyulang_id;


    if (!isset($penyulangAgg[$penyulangKey])) {

        $penyulangAgg[$penyulangKey] = [

            'penyulang_id' =>
                $master->penyulang_id,

            'nama' =>
                $master->penyulang_nama,

            'trafo_id' =>
                $master->trafo_id,

            'trafo_nama' =>
                $master->trafo_nama,

            'gardu_induk_id' =>
                $master->gardu_induk_id,

            'gardu_induk_nama' =>
                $master->gardu_induk_nama,

            'ulp_id' =>
                $master->ulp_id,

            'ulp_nama' =>
                $master->ulp_nama,

            'up3_id' =>
                $master->up3_id,

            'up3_nama' =>
                $master->up3_nama,

            'bebanSiang' => null,
            'bebanMalam' => null,
            'total_beban' => null,

            'sum_beban' => 0,
            'count_beban' => 0,
        ];
    }


    $pa =
        &$penyulangAgg[$penyulangKey];


    $pa['sum_beban'] += $beban;

    $pa['count_beban']++;


    if (
        $pa['total_beban'] === null
        || $beban > $pa['total_beban']
    ) {

        $pa['total_beban'] =
            $beban;
    }


    if (
        $isSiang
        && (
            $pa['bebanSiang'] === null
            || $beban > $pa['bebanSiang']
        )
    ) {

        $pa['bebanSiang'] =
            $beban;
    }


    if (
        $isMalam
        && (
            $pa['bebanMalam'] === null
            || $beban > $pa['bebanMalam']
        )
    ) {

        $pa['bebanMalam'] =
            $beban;
    }


    /*
    |--------------------------------------------------------------------------
    | TRAFO
    |--------------------------------------------------------------------------
    |
    | Kita perlu menjumlahkan semua penyulang
    | pada tanggal + jam yang sama.
    |
    */

    $trafoKey =
        $master->trafo_id;


    if (!isset($trafoAgg[$trafoKey])) {

        $trafoAgg[$trafoKey] = [

            'trafo_id' =>
                $master->trafo_id,

            'nama' =>
                $master->trafo_nama,

            'kapasitas' =>
                (float) $master->kapasitas,

            'hours' => [],
        ];
    }


    if (
        !isset(
            $trafoAgg[$trafoKey]['hours'][$jamKey]
        )
    ) {

        $trafoAgg[$trafoKey]['hours'][$jamKey] =
            0;
    }


    $trafoAgg[$trafoKey]['hours'][$jamKey]
        += $beban;


    /*
    |--------------------------------------------------------------------------
    | ULP
    |--------------------------------------------------------------------------
    |
    | Sama:
    | jumlahkan semua penyulang ULP
    | pada tanggal + jam yang sama.
    |
    */

    $ulpKey =
        $master->ulp_id;


    if (!isset($ulpAgg[$ulpKey])) {

        $ulpAgg[$ulpKey] = [

            'ulp_id' =>
                $master->ulp_id,

            'nama' =>
                $master->ulp_nama,

            'hours' => [],
        ];
    }


    if (
        !isset(
            $ulpAgg[$ulpKey]['hours'][$jamKey]
        )
    ) {

        $ulpAgg[$ulpKey]['hours'][$jamKey] = [

            'beban' => 0,
            'arus' => 0,
        ];
    }


    $ulpAgg[$ulpKey]['hours'][$jamKey]['beban']
        += $beban;

    $ulpAgg[$ulpKey]['hours'][$jamKey]['arus']
        += $arus;
}


/*
|--------------------------------------------------------------------------
| REKAP PENYULANG
|--------------------------------------------------------------------------
*/

$rekapPenyulang = collect(
    array_values($penyulangAgg)
)
    ->map(function ($item) {

        $item['bebanSiang'] =
            (float) (
                $item['bebanSiang'] ?? 0
            );

        $item['bebanMalam'] =
            (float) (
                $item['bebanMalam'] ?? 0
            );

        $item['total_beban'] =
            (float) (
                $item['total_beban'] ?? 0
            );

        $item['rataRata'] =
            $item['count_beban'] > 0
                ? $item['sum_beban']
                    / $item['count_beban']
                : 0;

        unset(
            $item['sum_beban'],
            $item['count_beban']
        );

        return (object) $item;

    })
    ->sortByDesc('total_beban')
    ->take(10)
    ->values();


/*
|--------------------------------------------------------------------------
| REKAP TRAFO
|--------------------------------------------------------------------------
*/

$rekapTrafoSemua = collect(
    array_values($trafoAgg)
)
    ->map(function ($item) {

        $hours =
            collect(
                $item['hours']
            );

        $bebanTertinggi =
            $hours->max() ?? 0;

        $rataRata =
            $hours->avg() ?? 0;

        $kapasitasMva =
            (float) $item['kapasitas'];

        $kapasitasMw =
            $kapasitasMva * 0.9;


        return (object) [

            'trafo_id' =>
                $item['trafo_id'],

            'nama' =>
                $item['nama'],

            'kapasitas' =>
                $kapasitasMva,

            'bebanTertinggi' =>
                round(
                    (float) $bebanTertinggi,
                    2
                ),

            'rataRata' =>
                round(
                    (float) $rataRata,
                    2
                ),

            'kapasitasMw' =>
                round(
                    $kapasitasMw,
                    2
                ),

            'persentase' =>
                $kapasitasMw > 0
                    ? round(
                        (
                            $bebanTertinggi
                            / $kapasitasMw
                        ) * 100,
                        2
                    )
                    : 0,
        ];

    })
    ->sortByDesc('bebanTertinggi')
    ->values();


/*
|--------------------------------------------------------------------------
| TOP 10 TRAFO
|--------------------------------------------------------------------------
*/

$rekapTrafo = $rekapTrafoSemua
    ->take(10)
    ->values();


/*
|--------------------------------------------------------------------------
| PERSENTASE KAPASITAS TRAFO
|--------------------------------------------------------------------------
*/

$persentaseKapasitasTrafo = collect([

    [
        'kategori' => '>80%',
        'jumlah' =>
            $rekapTrafoSemua
                ->filter(function ($item) {

                    return $item->persentase > 80;
                })
                ->count(),
    ],

    [
        'kategori' => '70–80%',
        'jumlah' =>
            $rekapTrafoSemua
                ->filter(function ($item) {

                    return $item->persentase >= 70
                        && $item->persentase <= 80;
                })
                ->count(),
    ],

    [
        'kategori' => '50–70%',
        'jumlah' =>
            $rekapTrafoSemua
                ->filter(function ($item) {

                    return $item->persentase >= 50
                        && $item->persentase < 70;
                })
                ->count(),
    ],

    [
        'kategori' => '<50%',
        'jumlah' =>
            $rekapTrafoSemua
                ->filter(function ($item) {

                    return $item->persentase < 50;
                })
                ->count(),
    ],

]);


/*
|--------------------------------------------------------------------------
| REKAP ULP
|--------------------------------------------------------------------------
*/

$rekapUlp = collect(
    array_values($ulpAgg)
)
    ->map(function ($item) {

        $siangBeban = [];
        $malamBeban = [];

        $siangArus = [];
        $malamArus = [];


        foreach (
            $item['hours']
            as $jamKey => $hour
        ) {

            $parts =
                explode('|', $jamKey);

            $jam =
                $parts[1] ?? '00:00:00';


            if (
                $jam >= '07:00:00'
                && $jam <= '17:00:00'
            ) {

                $siangBeban[] =
                    $hour['beban'];

                $siangArus[] =
                    $hour['arus'];
            }


            if (
                $jam >= '18:00:00'
                || $jam <= '06:00:00'
            ) {

                $malamBeban[] =
                    $hour['beban'];

                $malamArus[] =
                    $hour['arus'];
            }
        }


        $bebanSiang =
            !empty($siangBeban)
                ? max($siangBeban)
                : 0;

        $bebanMalam =
            !empty($malamBeban)
                ? max($malamBeban)
                : 0;

        $arusSiang =
            !empty($siangArus)
                ? max($siangArus)
                : 0;

        $arusMalam =
            !empty($malamArus)
                ? max($malamArus)
                : 0;

        $rataRataSiang =
            !empty($siangBeban)
                ? array_sum($siangBeban)
                    / count($siangBeban)
                : 0;

        $rataRataMalam =
            !empty($malamBeban)
                ? array_sum($malamBeban)
                    / count($malamBeban)
                : 0;


        return (object) [

            'ulp_id' =>
                $item['ulp_id'],

            'nama' =>
                $item['nama'],

            'arusSiang' =>
                (float) $arusSiang,

            'bebanSiang' =>
                (float) $bebanSiang,

            'arusMalam' =>
                (float) $arusMalam,

            'bebanMalam' =>
                (float) $bebanMalam,

            'rataRataSiang' =>
                (float) $rataRataSiang,

            'rataRataMalam' =>
                (float) $rataRataMalam,

            'rataRata' =>
                (
                    $rataRataSiang
                    + $rataRataMalam
                ) / 2,
        ];

    })
    ->sortByDesc('bebanSiang')
    ->take(10)
    ->values();


/*
|--------------------------------------------------------------------------
| RESPONSE
|--------------------------------------------------------------------------
*/

return response()->json([

    'statistik' =>
        $statistik,

    'trendSiang' =>
        $trendSiang,

    'trendMalam' =>
        $trendMalam,

    'trendHarian' =>
        $trendHarian,

    'rekapUp3' =>
        $rekapUp3,

    'tabelUp3Siang' =>
        $tabelUp3Siang,

    'tabelUp3Malam' =>
        $tabelUp3Malam,

    'rekapPenyulang' =>
        $rekapPenyulang,

    'rekapTrafo' =>
        $rekapTrafo,

    'rekapUlp' =>
        $rekapUlp,

    'persentaseKapasitasTrafo' =>
        $persentaseKapasitasTrafo,
]);
    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    return response()->json([

        'statistik' =>
            $statistik,

        'trendSiang' =>
            $trendSiang,

        'trendMalam' =>
            $trendMalam,

        'trendHarian' =>
            $trendHarian,

        'rekapUp3' =>
            $rekapUp3,

        'tabelUp3Siang' =>
            $tabelUp3Siang,

        'tabelUp3Malam' =>
            $tabelUp3Malam,

        'rekapPenyulang' =>
            $rekapPenyulang,

        'rekapTrafo' =>
            $rekapTrafo,

        'rekapUlp' =>
            $rekapUlp,

        'persentaseKapasitasTrafo' =>
            $persentaseKapasitasTrafo,
    ]);
});

Route::get('/dashboard-trend-test', function (Request $request) {

    /*
    |--------------------------------------------------------------------------
    | TYPE / PERIODE
    |--------------------------------------------------------------------------
    */

    $type = $request->input('type', 'all');

    if (!in_array($type, ['all', 'bulanan'])) {

        return response()->json([
            'message' => 'Type yang tersedia: all, bulanan'
        ], 422);
    }


    /*
    |--------------------------------------------------------------------------
    | FILTER TANGGAL
    |--------------------------------------------------------------------------
    */

    $startDate = null;
    $endDate = null;

    if ($type === 'bulanan') {

        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');

        if (
            !$bulan ||
            !$tahun ||
            !is_numeric($bulan) ||
            !is_numeric($tahun) ||
            (int) $bulan < 1 ||
            (int) $bulan > 12
        ) {

            return response()->json([
                'message' => 'Untuk type=bulanan, bulan dan tahun wajib diisi.'
            ], 422);
        }

        try {

            $date = \Carbon\Carbon::createFromDate(
                (int) $tahun,
                (int) $bulan,
                1
            );

            $startDate = $date
                ->copy()
                ->startOfMonth()
                ->toDateString();

            $endDate = $date
                ->copy()
                ->endOfMonth()
                ->toDateString();

        } catch (\Throwable $e) {

            return response()->json([
                'message' => 'Bulan atau tahun tidak valid.'
            ], 422);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | QUERY PEAK PER PENYULANG PER HARI
    |--------------------------------------------------------------------------
    |
    | Tahap pertama:
    |
    | tanggal + penyulang
    |
    | lalu cari MAX(MW) masing-masing penyulang
    |
    */

    $query = DB::table('pengukuran')
        ->join(
            'penyulang',
            'pengukuran.penyulang_id',
            '=',
            'penyulang.id'
        );


    /*
    |--------------------------------------------------------------------------
    | FILTER PERIODE
    |--------------------------------------------------------------------------
    */

    if ($type === 'bulanan') {

        $query->whereBetween(
            'pengukuran.tanggal',
            [$startDate, $endDate]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | PEAK PENYULANG PER TANGGAL
    |--------------------------------------------------------------------------
    */

    $peakPenyulangPerHari = $query
        ->selectRaw('
            pengukuran.tanggal as tanggal,
            penyulang.id as penyulang_id,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "06:00:00"
                     AND pengukuran.jam < "18:00:00"
                    THEN pengukuran.beban_mw
                END
            ) as peak_siang,

            MAX(
                CASE
                    WHEN pengukuran.jam >= "18:00:00"
                      OR pengukuran.jam < "06:00:00"
                    THEN pengukuran.beban_mw
                END
            ) as peak_malam
        ')
        ->groupBy(
            'pengukuran.tanggal',
            'penyulang.id'
        );


    /*
    |--------------------------------------------------------------------------
    | SUM PEAK SELURUH PENYULANG PER HARI
    |--------------------------------------------------------------------------
    */

    $trendHarian = DB::query()
        ->fromSub(
            $peakPenyulangPerHari,
            'peak_penyulang'
        )
        ->selectRaw('
            tanggal,

            SUM(peak_siang) as siang,
            SUM(peak_malam) as malam
        ')
        ->groupBy('tanggal')
        ->orderBy('tanggal')
        ->get()
        ->map(function ($row) {

            return [
                'tanggal' => $row->tanggal,

                'siang' => (float) ($row->siang ?? 0),

                'malam' => (float) ($row->malam ?? 0),
            ];
        })
        ->values();


    /*
    |--------------------------------------------------------------------------
    | RESPONSE
    |--------------------------------------------------------------------------
    */

    return response()->json([
        'type' => $type,

        'periode' => $type === 'all'
            ? [
                'jenis' => 'all',
                'tanggal_awal' => null,
                'tanggal_akhir' => null,
            ]
            : [
                'jenis' => 'bulanan',
                'bulan' => (int) $request->bulan,
                'tahun' => (int) $request->tahun,
                'tanggal_awal' => $startDate,
                'tanggal_akhir' => $endDate,
            ],

        'trendHarian' => $trendHarian,
    ]);
});

Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'email'    => ['required', 'email'],
        'password' => ['required'],
    ]);

    if (! Auth::attempt($credentials)) {
        return response()->json(['message' => 'Email atau password salah'], 422);
    }

    $user = Auth::user();

    return response()->json([
        'token' => $user->createToken('web')->plainTextToken,
        'user'  => $user,
    ]);
});

Route::post('/logout', function (Request $request) {
    $request->user()->currentAccessToken()->delete();

    return response()->noContent();
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user()->only(['id', 'name', 'email']);
});

Route::post('/change-password', function (Request $request) {
    $request->validate([
        'email'            => ['required', 'email'],
        'current_password' => ['required'],
        'password'         => ['required', 'confirmed', 'different:current_password', PasswordRule::min(8)],
    ]);

    $user = User::where('email', $request->email)->first();

    // One message for both "no such email" and "wrong password"
    if (! $user || ! Hash::check($request->current_password, $user->password)) {
        return response()->json([
            'message' => 'Email atau password lama salah.',
            'errors'  => ['current_password' => ['Email atau password lama salah.']],
        ], 422);
    }

    $user->forceFill([
        'password'             => Hash::make($request->password),
        'must_change_password' => false,
    ])->save();

    $user->tokens()->delete(); // sign out every device

    return response()->json(['message' => 'Password berhasil diubah.']);
})->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->prefix('import')->group(function () {

    $rules = ['file' => ['required', 'file', 'mimes:xlsx', 'max:51200']]; // 50 MB

    // POST /api/import/master-data
    Route::post('/master-data', function (Request $request) use ($rules) {
        $request->validate($rules);

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getRealPath());

            DB::transaction(function () use ($spreadsheet) {
                foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
                    $rows = $worksheet->toArray(null, true, true, false);

                    if (empty($rows)) {
                        continue;
                    }

                    (new MasterDataImport(trim($worksheet->getTitle())))
                        ->collection(collect($rows));
                }
            });

            $spreadsheet->disconnectWorksheets();
        } catch (Throwable $e) {
            report($e);
            return response()->json(['message' => 'Import gagal: ' . $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Import master data selesai']);
    });

    // POST /api/import/pengukuran/preview  (replaces check:pengukuran)
    Route::post('/pengukuran/preview', function (Request $request) use ($rules) {
        $request->validate($rules);

        $mapping = Penyulang::with('trafo')->get()
            ->filter(fn ($p) => $p->trafo)
            ->mapWithKeys(fn ($p) => [
                strtolower(trim($p->trafo->nama) . '|' . trim($p->nama)) => $p->id,
            ]);

        $reader = new Xlsx();
        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new class implements IReadFilter {
            public function readCell($column, $row, $worksheetName = ''): bool
            {
                return $row <= 11;
            }
        });

        $sheet = $reader->load($request->file('file')->getRealPath())->getSheet(0);

        $rows = [];
        for ($row = 2; $row <= 11; $row++) {
            $trafo     = trim((string) $sheet->getCell("A{$row}")->getValue());
            $penyulang = trim((string) $sheet->getCell("B{$row}")->getValue());

            if ($trafo === '' && $penyulang === '') {
                continue;
            }

            $id = $mapping[strtolower("{$trafo}|{$penyulang}")] ?? null;

            $rows[] = [
                'row'          => $row,
                'trafo'        => $trafo,
                'penyulang'    => $penyulang,
                'tanggal'      => $sheet->getCell("C{$row}")->getValue(),
                'jam'          => $sheet->getCell("D{$row}")->getValue(),
                'arus'         => $sheet->getCell("E{$row}")->getValue(),
                'tegangan'     => $sheet->getCell("F{$row}")->getValue(),
                'beban_mw'     => $sheet->getCell("G{$row}")->getValue(),
                'penyulang_id' => $id,
                'found'        => $id !== null,
            ];
        }

        return response()->json(['rows' => $rows]);
    });

    // POST /api/import/pengukuran
    Route::post('/pengukuran', function (Request $request) use ($rules) {
        $request->validate($rules);

        try {
            Excel::import(new PengukuranImport, $request->file('file'));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['message' => 'Import gagal: ' . $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Import pengukuran selesai']);
    });
});
