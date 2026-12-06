<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * NicheAdjacency — TrendStar Lane B schema model (table `niche_adjacency`).
 */
class NicheAdjacency extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'weight_bps' => 'integer',
        ];
    }
}
