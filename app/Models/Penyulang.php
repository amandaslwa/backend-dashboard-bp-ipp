<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penyulang extends Model
{
    protected $table = 'penyulang';

    protected $fillable = [
        'trafo_id',
        'nama',
        'setting_rele',
    ];

    public function trafo(): BelongsTo
    {
        return $this->belongsTo(Trafo::class, 'trafo_id');
    }

    public function pengukuran(): HasMany
    {
        return $this->hasMany(Pengukuran::class, 'penyulang_id');
    }
}
