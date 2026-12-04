<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trafo extends Model
{
    protected $table = 'trafo';

    protected $fillable = [
        'gardu_induk_id',
        'nama',
        'mva',
        'kapasitas',
        'tegangan',
    ];
    
    public function garduInduk(): BelongsTo
    {
        return $this->belongsTo(GarduInduk::class, 'gardu_induk_id');
    }

    public function penyulang(): HasMany
    {
        return $this->hasMany(Penyulang::class, 'trafo_id');
    }

}
