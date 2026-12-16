<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Envio extends Model
{
    protected $fillable = [
        'solicitud_id',
        'token',
        'cliente_nombre',
        'cliente_email',
        'estado',
        'confirmado_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Envio $envio) {
            if (empty($envio->token)) {
                $envio->token = Str::random(24);
            }
        });
    }

    public function solicitud()
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function entregas()
    {
        return $this->hasMany(Entrega::class);
    }
}
