<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Solicitud extends Model
{
    protected $table = 'solicitudes';
    protected $fillable = [
        'workspace_id',
        'tipo',
        'titulo',
        'descripcion',
        'cliente_nombre',
        'cliente_email',
        'slug',
        'estado',
        'fecha_limite',
    ];
    protected function casts(): array
    {
        return [
            'fecha_limite' => 'datetime',
        ];
    }
    public function envios()
    {
        return $this->hasMany(Envio::class);
    }
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function requisitos(): HasMany
    {
        return $this->hasMany(Requisito::class)->orderBy('orden');
    }
    public function colaboradores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'solicitud_user', 'solicitud_id', 'user_id')
            ->withPivot(['rol', 'invitado_por'])
            ->withTimestamps();
    }

    public function invitaciones(): HasMany
    {
        return $this->hasMany(Invitacion::class);
    }
}
