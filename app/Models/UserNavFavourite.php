<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One favourited sidebar item for one user. The star toggle on each nav
 * row adds or removes a row; the favourites pill row under the top bar
 * renders the saved set (see User::favouriteNavKeys()).
 */
class UserNavFavourite extends Model
{
    /** Stable nav keys used by the app shell sidebar. */
    public const KEYS = [
        'dashboard',
        'discover',
        'campaigns',
        'messages',
        'wallet',
        'profile',
        'verification',
        'support',
        'disputes',
        'invite',
    ];

    /** Shown when the user has never saved favourites. Usage is not tracked. */
    public const DEFAULTS_CREATOR = ['dashboard', 'messages', 'wallet'];

    public const DEFAULTS_BRAND = ['dashboard', 'campaigns', 'messages'];

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
