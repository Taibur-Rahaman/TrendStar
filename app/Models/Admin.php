<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Platform staff. Authenticated through the separate "admin" guard. */
#[Fillable(['name', 'email', 'password', 'is_super'])]
#[Hidden(['password', 'remember_token'])]
class Admin extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_super' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class);
    }

    /**
     * Super admins alone may manage admin accounts (create/disable).
     * Enforced by the `manage-admins` gate (AppServiceProvider); the
     * admin-account UI itself is Brief 8a's job.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super;
    }
}
