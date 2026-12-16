<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoporteTicket extends Model
{
    protected $table = 'soporte_tickets';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'tipo',
        'asunto',
        'mensaje',
        'ruta',
        'estado',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
