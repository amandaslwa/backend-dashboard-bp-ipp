<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengukuran extends Model
{
    protected $table = 'pengukuran';
    protected $fillable = [
        'penyulang_id',
        'tanggal',
        'jam',
        'arus',
        'tegangan',
        'beban_mw',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'arus' => 'decimal:2',
        'tegangan' => 'decimal:2',
        'beban_mw' => 'decimal:2',
    ];

    public function penyulang(): BelongsTo
    {
        return $this->belongsTo(Penyulang::class, 'penyulang_id');
    }
}
