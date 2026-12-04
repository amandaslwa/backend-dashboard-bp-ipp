<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Ulp extends Model
{
    protected $table = 'ulp';

    protected $fillable = [
        'unit_pelayanan_id',
        'nama',
    ];

    public function unitPelayanan(): BelongsTo
    {
        return $this->belongsTo(
            UnitPelayanan::class,
            'unit_pelayanan_id'
        );
    }

    public function garduInduk(): BelongsToMany
    {
        return $this->belongsToMany(
            GarduInduk::class,
            'gardu_induk_ulp',
            'ulp_id',
            'gardu_induk_id'
        );
    }
}