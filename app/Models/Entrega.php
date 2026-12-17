<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class Entrega extends Model
{

    protected $fillable = [
        'requisito_id',
        'envio_id',
        'valor_texto',
        'archivo_key',
        'archivo_nombre',
        'archivo_peso',
        'estado_revision',
        'comentario_correccion',
    ];
    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class);
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(Envio::class);
    }
}
