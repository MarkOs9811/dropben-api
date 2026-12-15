<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'requisito_id',
    'valor_texto',
    'archivo_key',
    'archivo_nombre',
    'archivo_peso',
    'estado_revision',
    'comentario_correccion',
])]
class Entrega extends Model
{
    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class);
    }
}
