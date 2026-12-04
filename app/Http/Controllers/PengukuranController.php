<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Models\Pengukuran;
use Carbon\Carbon;

class PengukuranController extends Controller
{
    public function export(Request $request): StreamedResponse
    {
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
    }
}
