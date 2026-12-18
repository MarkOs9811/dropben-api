<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'current_workspace_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Workspaces creados/propiedad del usuario (via workspaces.user_id) */
    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function currentWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    /** Todos los workspaces donde participa, propio o invitado (via workspace_user) */
    public function workspacesMiembro(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user', 'user_id', 'workspace_id')
            ->withPivot(['rol', 'invitado_por'])
            ->withTimestamps();
    }

    /** Solicitudes puntuales donde fue invitado (via solicitud_user) */
    public function solicitudesCompartidas(): BelongsToMany
    {
        return $this->belongsToMany(Solicitud::class, 'solicitud_user', 'user_id', 'solicitud_id')
            ->withPivot(['rol', 'invitado_por'])
            ->withTimestamps();
    }
}
