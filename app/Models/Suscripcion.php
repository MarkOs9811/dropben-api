<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suscripcion extends Model
{
    protected $table = 'suscripciones';

    protected $fillable = [
        'workspace_id',
        'plan_id',
        'estado',
        'ciclo',
        'proveedor',
        'referencia_externa',
        'inicia_en',
        'prueba_termina_en',
        'termina_en',
        'cancelada_en',
    ];

    protected function casts(): array
    {
        return [
            'inicia_en' => 'datetime',
            'prueba_termina_en' => 'datetime',
            'termina_en' => 'datetime',
            'cancelada_en' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}
