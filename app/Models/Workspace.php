<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Workspace extends Model
{
    protected $fillable = [
        'user_id',
        'nombre',
        'slug',
        'logo_path',
        'color_marca',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    public function suscripcionActiva(): HasOne
    {
        return $this->hasOne(Suscripcion::class)
            ->whereIn('estado', ['activa', 'prueba'])
            ->where(fn($q) => $q->whereNull('termina_en')->orWhere('termina_en', '>', now()))
            ->latestOfMany();
    }

    public function planActual(): Plan
    {
        return $this->suscripcionActiva?->plan
            ?? Plan::where('slug', 'dropb')->firstOrFail();
    }

    public function miembros(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user', 'workspace_id', 'user_id')
            ->withPivot(['rol', 'invitado_por'])
            ->withTimestamps();
    }

    public function invitaciones(): HasMany
    {
        return $this->hasMany(Invitacion::class);
    }
}
