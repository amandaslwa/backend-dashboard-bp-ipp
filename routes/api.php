<?php

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Models\Pengukuran;
use App\Models\GarduInduk;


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
    $query = Pengukuran::with(
        'penyulang.trafo.garduInduk'
    );

    if ($request->filled('tanggal')) {
        $query->whereDate('tanggal', $request->tanggal);
    }

    $pengukuran = $query
        ->orderBy('tanggal')
        ->orderBy('jam')
        ->get();

    return response()->json($pengukuran);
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

/*
|--------------------------------------------------------------------------
| DASHBOARD (split by data scope)
|--------------------------------------------------------------------------
| GET /api/dashboard/up3        statistik, trend*, rekapUp3, tabelUp3*
| GET /api/dashboard/trafo      rekapTrafo, persentaseKapasitasTrafo
| GET /api/dashboard/penyulang  rekapPenyulang
| GET /api/dashboard/ulp        rekapUlp
|
| Query params (all optional):
|   provinsi_id, up3_id, gardu_induk_id, trafo_id, penyulang_id,
|   tanggal_mulai + tanggal_selesai (Y-m-d, send both or neither)
*/

Route::prefix('dashboard')->group(function () {
    /*
    |----------------------------------------------------------------------
    | SHARED HELPERS (local to this group)
    |----------------------------------------------------------------------
    */

    $isSiang = fn (string $jam): bool => $jam >= '07:00:00' && $jam <= '17:00:00';
    $isMalam = fn (string $jam): bool => $jam >= '18:00:00' || $jam <= '06:00:00';

    $sqlSiang = fn (string $c): string => "({$c} >= '07:00:00' AND {$c} <= '17:00:00')";
    $sqlMalam = fn (string $c): string => "({$c} >= '18:00:00' OR {$c} <= '06:00:00')";

    // Validate + normalise the filters (empty values are dropped)
    $readFilters = function (Request $request): array {
        $f = $request->validate([
            'provinsi_id'     => ['nullable', 'integer'],
            'up3_id'          => ['nullable', 'integer'],
            'gardu_induk_id'  => ['nullable', 'integer'],
            'trafo_id'        => ['nullable', 'integer'],
            'penyulang_id'    => ['nullable', 'integer'],
            'tanggal_mulai'   => ['nullable', 'date_format:Y-m-d', 'required_with:tanggal_selesai'],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d', 'required_with:tanggal_mulai', 'after_or_equal:tanggal_mulai'],
        ]);

        $f = array_filter($f, fn ($v) => $v !== null && $v !== '');
        ksort($f);

        return $f;
    };

    // Cache per endpoint + filters. Call Cache::increment('dashboard:version')
    // after data changes to refresh every cached dashboard at once.
    $cached = function (string $name, array $f, Closure $build) {
        $version = Cache::get('dashboard:version', 1);
        $key = "dashboard:{$name}:{$version}:" . md5(json_encode($f));

        return Cache::remember($key, now()->addMinutes(5), $build);
    };

    // Which penyulang match the filters (small query, keyed by penyulang_id)
    $master = function (array $f) {
        $q = DB::table('penyulang as p')
            ->join('trafo as t', 't.id', '=', 'p.trafo_id')
            ->join('gardu_induk as gi', 'gi.id', '=', 't.gardu_induk_id')
            ->join('ulp', 'ulp.id', '=', 'p.ulp_id')
            ->join('unit_pelayanan as up3', 'up3.id', '=', 'ulp.unit_pelayanan_id')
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

        if (isset($f['provinsi_id']))    $q->where('up3.provinsi_id', $f['provinsi_id']);
        if (isset($f['up3_id']))         $q->where('up3.id', $f['up3_id']);
        if (isset($f['gardu_induk_id'])) $q->where('gi.id', $f['gardu_induk_id']);
        if (isset($f['trafo_id']))       $q->where('t.id', $f['trafo_id']);
        if (isset($f['penyulang_id']))   $q->where('p.id', $f['penyulang_id']);

        return $q->get()->keyBy('penyulang_id');
    };

    // Date range on the "ds" alias
    $applyDate = function ($query, array $f) {
        if (isset($f['tanggal_mulai'], $f['tanggal_selesai'])) {
            $query->whereBetween('ds.tanggal', [$f['tanggal_mulai'], $f['tanggal_selesai']]);
        }

        return $query;
    };

    // dashboard_summary_jam limited to the matching penyulang + date range
    $summary = fn (array $f, array $ids) => $applyDate(
        DB::table('dashboard_summary_jam as ds')->whereIn('ds.penyulang_id', $ids),
        $f
    );

    // One row per tanggal, one key per UP3 holding its peak load
    $pivotTrend = fn (Collection $rows) => $rows
        ->groupBy('tanggal')
        ->map(function ($items, $tanggal) {
            $result = ['tanggal' => $tanggal];

            foreach ($items->groupBy('up3_nama') as $nama => $up3Items) {
                $result[$nama] = (float) $up3Items->max('total_beban');
            }

            return $result;
        })
        ->values();

    Route::get('/up3', function (Request $request) use (
        $readFilters, $cached, $master, $applyDate, $isSiang, $isMalam, $pivotTrend
    ) {
        $f = $readFilters($request);

        $data = $cached('up3', $f, function () use (
            $f, $master, $applyDate, $isSiang, $isMalam, $pivotTrend
        ) {
            $adaDetailFilter = isset($f['gardu_induk_id'])
                || isset($f['trafo_id'])
                || isset($f['penyulang_id']);

            if (! $adaDetailFilter) {
                $q = DB::table('dashboard_summary_up3_jam as ds')
                    ->join('unit_pelayanan as up3', 'up3.id', '=', 'ds.up3_id');

                if (isset($f['provinsi_id'])) $q->where('up3.provinsi_id', $f['provinsi_id']);
                if (isset($f['up3_id']))      $q->where('ds.up3_id', $f['up3_id']);

                $trendPerJam = $applyDate($q, $f)
                    ->select(
                        'ds.tanggal',
                        'ds.jam',
                        'ds.up3_id',
                        'up3.nama as up3_nama',
                        'ds.total_beban',
                        DB::raw('0 as total_arus')
                    )
                    ->orderBy('ds.tanggal')
                    ->orderBy('ds.jam')
                    ->get();
            } else {
                $ids = $master($f)->keys()->all();

                $q = DB::table('dashboard_summary_jam as ds')
                    ->join('unit_pelayanan as up3', 'up3.id', '=', 'ds.up3_id')
                    ->whereIn('ds.penyulang_id', $ids);

                $trendPerJam = $applyDate($q, $f)
                    ->selectRaw('
                        ds.tanggal,
                        ds.jam,
                        ds.up3_id,
                        up3.nama AS up3_nama,
                        SUM(ds.total_beban) AS total_beban,
                        SUM(ds.total_arus) AS total_arus
                    ')
                    ->groupBy('ds.tanggal', 'ds.jam', 'ds.up3_id', 'up3.nama')
                    ->orderBy('ds.tanggal')
                    ->orderBy('ds.jam')
                    ->get();
            }

            // Total of all UP3 per tanggal + jam (days x 24 rows)
            $statistikPerJam = $trendPerJam
                ->groupBy(fn ($i) => $i->tanggal . '|' . $i->jam)
                ->map(fn ($items) => (object) [
                    'tanggal'     => $items->first()->tanggal,
                    'jam'         => $items->first()->jam,
                    'total_beban' => $items->sum('total_beban'),
                ])
                ->values();

            $siang = $statistikPerJam->filter(fn ($i) => $isSiang($i->jam))->pluck('total_beban');
            $malam = $statistikPerJam->filter(fn ($i) => $isMalam($i->jam))->pluck('total_beban');

            $trendHarian = $statistikPerJam
                ->groupBy('tanggal')
                ->map(function ($items, $tanggal) use ($isSiang, $isMalam) {
                    $puncakSiang = $items->filter(fn ($i) => $isSiang($i->jam))->max('total_beban');
                    $puncakMalam = $items->filter(fn ($i) => $isMalam($i->jam))->max('total_beban');

                    return [
                        'tanggal' => $tanggal,
                        'siang'   => $puncakSiang !== null ? (float) $puncakSiang : null,
                        'malam'   => $puncakMalam !== null ? (float) $puncakMalam : null,
                    ];
                })
                ->values();

            $rekapUp3 = $trendPerJam
                ->groupBy('up3_id')
                ->map(function ($items) use ($isSiang, $isMalam) {
                    $first = $items->first();
                    $s = $items->filter(fn ($i) => $isSiang($i->jam));
                    $m = $items->filter(fn ($i) => $isMalam($i->jam));

                    $avgSiang = (float) ($s->avg('total_beban') ?? 0);
                    $avgMalam = (float) ($m->avg('total_beban') ?? 0);

                    return (object) [
                        'up3_id'     => $first->up3_id,
                        'nama'       => $first->up3_nama,
                        'arus_siang' => (float) ($s->max('total_arus') ?? 0),
                        'mw_siang'   => (float) ($s->max('total_beban') ?? 0),
                        'arus_malam' => (float) ($m->max('total_arus') ?? 0),
                        'mw_malam'   => (float) ($m->max('total_beban') ?? 0),
                        'avg_siang'  => $avgSiang,
                        'avg_malam'  => $avgMalam,
                        'rata_rata'  => ($avgSiang + $avgMalam) / 2,
                    ];
                })
                ->sortByDesc('mw_siang')
                ->values();

            $tabelUp3Rows = $rekapUp3->map(fn ($i) => (object) [
                'up3_id'    => $i->up3_id,
                'nama'      => $i->nama,
                'mw_siang'  => $i->mw_siang,
                'mw_malam'  => $i->mw_malam,
                'avg_siang' => $i->avg_siang,
                'avg_malam' => $i->avg_malam,
            ]);

            return [
                'statistik' => [
                    'siang' => [
                        'puncak'   => $siang->max() ?? 0,
                        'terendah' => $siang->min() ?? 0,
                        'rataRata' => $siang->avg() ?? 0,
                    ],
                    'malam' => [
                        'puncak'   => $malam->max() ?? 0,
                        'terendah' => $malam->min() ?? 0,
                        'rataRata' => $malam->avg() ?? 0,
                    ],
                ],
                'trendSiang'    => $pivotTrend($trendPerJam->filter(fn ($i) => $isSiang($i->jam))),
                'trendMalam'    => $pivotTrend($trendPerJam->filter(fn ($i) => $isMalam($i->jam))),
                'trendHarian'   => $trendHarian,
                'rekapUp3'      => $rekapUp3,
                'tabelUp3Siang' => $tabelUp3Rows->sortByDesc('mw_siang')->values(),
                'tabelUp3Malam' => $tabelUp3Rows->sortByDesc('mw_malam')->values(),
            ];
        });

        return response()->json($data);
    });

    Route::get('/trafo', function (Request $request) use (
        $readFilters, $cached, $master, $summary
    ) {
        $f = $readFilters($request);

        $data = $cached('trafo', $f, function () use ($f, $master, $summary) {
            $masterRows = $master($f);
            $trafoInfo = $masterRows->unique('trafo_id')->keyBy('trafo_id');

            // Sum penyulang per hour, then max / avg per trafo
            $perTrafoJam = $summary($f, $masterRows->keys()->all())
                ->selectRaw('ds.trafo_id, ds.tanggal, ds.jam, SUM(ds.total_beban) AS beban')
                ->groupBy('ds.trafo_id', 'ds.tanggal', 'ds.jam');

            $semua = DB::query()
                ->fromSub($perTrafoJam, 'x')
                ->selectRaw('x.trafo_id, MAX(x.beban) AS beban_tertinggi, AVG(x.beban) AS rata_rata')
                ->groupBy('x.trafo_id')
                ->get()
                ->filter(fn ($row) => isset($trafoInfo[$row->trafo_id]))
                ->map(function ($row) use ($trafoInfo) {
                    $t = $trafoInfo[$row->trafo_id];
                    $kapasitasMva = (float) $t->kapasitas;
                    $kapasitasMw = $kapasitasMva * 0.9;
                    $tertinggi = (float) $row->beban_tertinggi;

                    return (object) [
                        'trafo_id'       => $t->trafo_id,
                        'nama'           => $t->trafo_nama,
                        'kapasitas'      => $kapasitasMva,
                        'bebanTertinggi' => round($tertinggi, 2),
                        'rataRata'       => round((float) $row->rata_rata, 2),
                        'kapasitasMw'    => round($kapasitasMw, 2),
                        'persentase'     => $kapasitasMw > 0
                            ? round(($tertinggi / $kapasitasMw) * 100, 2)
                            : 0,
                    ];
                })
                ->sortByDesc('bebanTertinggi') // use 'persentase' to rank by % instead
                ->values();

            return [
                'rekapTrafo' => $semua->take(10)->values(),
                'persentaseKapasitasTrafo' => [
                    ['kategori' => '>80%',   'jumlah' => $semua->filter(fn ($i) => $i->persentase > 80)->count()],
                    ['kategori' => '70–80%', 'jumlah' => $semua->filter(fn ($i) => $i->persentase >= 70 && $i->persentase <= 80)->count()],
                    ['kategori' => '50–70%', 'jumlah' => $semua->filter(fn ($i) => $i->persentase >= 50 && $i->persentase < 70)->count()],
                    ['kategori' => '<50%',   'jumlah' => $semua->filter(fn ($i) => $i->persentase < 50)->count()],
                ],
            ];
        });

        return response()->json($data);
    });

     /*
    |----------------------------------------------------------------------
    | 3. PENYULANG: top 10
    |----------------------------------------------------------------------
    */

    Route::get('/penyulang', function (Request $request) use (
        $readFilters, $cached, $master, $summary, $sqlSiang, $sqlMalam
    ) {
        $f = $readFilters($request);

        $data = $cached('penyulang', $f, function () use (
            $f, $master, $summary, $sqlSiang, $sqlMalam
        ) {
            $masterRows = $master($f);

            $siang = $sqlSiang('ds.jam');
            $malam = $sqlMalam('ds.jam');

            $rows = $summary($f, $masterRows->keys()->all())
                ->selectRaw("
                    ds.penyulang_id,
                    MAX(ds.total_beban) AS total_beban,
                    MAX(CASE WHEN {$siang} THEN ds.total_beban END) AS beban_siang,
                    MAX(CASE WHEN {$malam} THEN ds.total_beban END) AS beban_malam,
                    AVG(ds.total_beban) AS rata_rata
                ")
                ->groupBy('ds.penyulang_id')
                ->orderByDesc('total_beban')
                ->limit(10)
                ->get()
                ->map(function ($row) use ($masterRows) {
                    $m = $masterRows[$row->penyulang_id];

                    return (object) [
                        'penyulang_id'     => $m->penyulang_id,
                        'nama'             => $m->penyulang_nama,
                        'trafo_id'         => $m->trafo_id,
                        'trafo_nama'       => $m->trafo_nama,
                        'gardu_induk_id'   => $m->gardu_induk_id,
                        'gardu_induk_nama' => $m->gardu_induk_nama,
                        'ulp_id'           => $m->ulp_id,
                        'ulp_nama'         => $m->ulp_nama,
                        'up3_id'           => $m->up3_id,
                        'up3_nama'         => $m->up3_nama,
                        'bebanSiang'       => (float) ($row->beban_siang ?? 0),
                        'bebanMalam'       => (float) ($row->beban_malam ?? 0),
                        'total_beban'      => (float) ($row->total_beban ?? 0),
                        'rataRata'         => (float) ($row->rata_rata ?? 0),
                    ];
                })
                ->values();

            return ['rekapPenyulang' => $rows];
        });

        return response()->json($data);
    });

      /*
    |----------------------------------------------------------------------
    | 4. ULP: top 10
    |----------------------------------------------------------------------
    */

    Route::get('/ulp', function (Request $request) use (
        $readFilters, $cached, $master, $summary, $sqlSiang, $sqlMalam
    ) {
        $f = $readFilters($request);

        $data = $cached('ulp', $f, function () use (
            $f, $master, $summary, $sqlSiang, $sqlMalam
        ) {
            $masterRows = $master($f);
            $ulpInfo = $masterRows->unique('ulp_id')->keyBy('ulp_id');

            // Sum penyulang per hour per ULP
            // (a ulp_id column on dashboard_summary_jam would remove this join)
            $perUlpJam = $summary($f, $masterRows->keys()->all())
                ->join('penyulang as p', 'p.id', '=', 'ds.penyulang_id')
                ->selectRaw('
                    p.ulp_id,
                    ds.tanggal,
                    ds.jam,
                    SUM(ds.total_beban) AS beban,
                    SUM(ds.total_arus) AS arus
                ')
                ->groupBy('p.ulp_id', 'ds.tanggal', 'ds.jam');

            $siang = $sqlSiang('x.jam');
            $malam = $sqlMalam('x.jam');

            $rows = DB::query()
                ->fromSub($perUlpJam, 'x')
                ->selectRaw("
                    x.ulp_id,
                    MAX(CASE WHEN {$siang} THEN x.beban END) AS beban_siang,
                    MAX(CASE WHEN {$siang} THEN x.arus END)  AS arus_siang,
                    MAX(CASE WHEN {$malam} THEN x.beban END) AS beban_malam,
                    MAX(CASE WHEN {$malam} THEN x.arus END)  AS arus_malam,
                    AVG(CASE WHEN {$siang} THEN x.beban END) AS rata_siang,
                    AVG(CASE WHEN {$malam} THEN x.beban END) AS rata_malam
                ")
                ->groupBy('x.ulp_id')
                ->orderByDesc('beban_siang')
                ->limit(10)
                ->get()
                ->filter(fn ($row) => isset($ulpInfo[$row->ulp_id]))
                ->map(function ($row) use ($ulpInfo) {
                    $rataSiang = (float) ($row->rata_siang ?? 0);
                    $rataMalam = (float) ($row->rata_malam ?? 0);

                    return (object) [
                        'ulp_id'        => $row->ulp_id,
                        'nama'          => $ulpInfo[$row->ulp_id]->ulp_nama,
                        'arusSiang'     => (float) ($row->arus_siang ?? 0),
                        'bebanSiang'    => (float) ($row->beban_siang ?? 0),
                        'arusMalam'     => (float) ($row->arus_malam ?? 0),
                        'bebanMalam'    => (float) ($row->beban_malam ?? 0),
                        'rataRataSiang' => $rataSiang,
                        'rataRataMalam' => $rataMalam,
                        'rataRata'      => ($rataSiang + $rataMalam) / 2,
                    ];
                })
                ->values();

            return ['rekapUlp' => $rows];
        });

        return response()->json($data);
    });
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
