<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExaminationPhoto extends Model
{
    protected $fillable = [
        'examination_id',
        'path',
    ];

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class);
    }

    // Alamat foto lewat route terlindungi (bukan URL file langsung)
    protected function url(): Attribute
    {
        return Attribute::get(fn () => route('pemeriksaan.foto', ['foto' => $this]));
    }
}