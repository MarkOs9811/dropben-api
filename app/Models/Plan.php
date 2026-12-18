<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $table = 'planes';

    protected $fillable = [
        'slug',
        'nombre',
        'precio_mensual_centavos',
        'precio_anual_centavos',
        'moneda',
        'max_solicitudes_activas',
        'max_miembros',
        'max_mb_archivo',
        'max_almacenamiento_mb',
        'features',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'activo' => 'boolean',
        ];
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class, 'plan_id');
    }
}
