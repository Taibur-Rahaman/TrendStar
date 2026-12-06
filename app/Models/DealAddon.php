<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DealAddon — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's `code` into Lane B's `addon_type`
 * (the catalogue codes are the addon types).
 */
class DealAddon extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DealAddon $addon) {
            if (empty($addon->addon_type) && ! empty($addon->code)) {
                $addon->addon_type = $addon->code;
            }
            if (empty($addon->code) && ! empty($addon->addon_type)) {
                $addon->code = $addon->addon_type;
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }
}
