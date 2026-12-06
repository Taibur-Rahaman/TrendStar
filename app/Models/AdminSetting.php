<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminSetting extends Model
{
    protected $guarded = ['id'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::where('key', $key)->first();

        if (! $row) {
            return $default;
        }

        return json_decode($row->value, true);
    }

    public static function put(string $key, mixed $value, ?int $adminId = null): static
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_by_admin_id' => $adminId]
        );
    }

    public function updatedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by_admin_id');
    }
}
