<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GarduInduk extends Model
{
    protected $table = 'gardu_induk';
    protected $fillable = [
        'ulp_id',
        'nama',
        'kode',
    ];

    public function trafo(): HasMany
    {
        return $this->hasMany(Trafo::class, 'gardu_induk_id');
    }
    public function ulp(): BelongsToMany
    {
        return $this->belongsToMany(
            Ulp::class,
            'gardu_induk_ulp',
            'gardu_induk_id',
            'ulp_id'
        );
    }
}
