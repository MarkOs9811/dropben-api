<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'solicitud_id',
    'titulo',
    'instrucciones',
    'tipo',
    'obligatorio',
    'configuracion',
    'orden',
])]
class Requisito extends Model
{
    protected function casts(): array
    {
        return [
            'obligatorio' => 'boolean',
            'configuracion' => 'array',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(Entrega::class);
    }
}
