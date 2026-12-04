<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitPelayanan extends Model
{
    protected $table = 'unit_pelayanan';

    protected $fillable = ['provinsi_id', 'nama', 'kode'];

    public function provinsi(): BelongsTo
    {
        return $this->belongsTo(Provinsi::class, 'provinsi_id');
    }

    public function ulp(): HasMany
    {
        return $this->hasMany(Ulp::class, 'unit_pelayanan_id');
    }
}