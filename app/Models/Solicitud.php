<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'workspace_id',
    'titulo',
    'descripcion',
    'cliente_nombre',
    'cliente_email',
    'slug',
    'estado',
    'fecha_limite',
])]
class Solicitud extends Model
{
    protected $table = 'solicitudes';

    protected function casts(): array
    {
        return [
            'fecha_limite' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function requisitos(): HasMany
    {
        return $this->hasMany(Requisito::class)->orderBy('orden');
    }
}
