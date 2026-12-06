<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Report — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's reporter_id/deal_id/message_id into
 * Lane B's reporter_user_id/reportable (deal|message) and back.
 */
class Report extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reportable_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Report $report) {
            if (empty($report->reporter_user_id) && ! empty($report->reporter_id)) {
                $report->reporter_user_id = $report->reporter_id;
            }
            if (empty($report->reporter_id) && ! empty($report->reporter_user_id)) {
                $report->reporter_id = $report->reporter_user_id;
            }
            if (empty($report->reportable_type) && ! empty($report->deal_id)) {
                $report->reportable_type = 'deal';
                $report->reportable_id = $report->deal_id;
            } elseif (empty($report->reportable_type) && ! empty($report->message_id)) {
                $report->reportable_type = 'message';
                $report->reportable_id = $report->message_id;
            }
            if (empty($report->deal_id) && $report->reportable_type === 'deal' && ! empty($report->reportable_id)) {
                $report->deal_id = $report->reportable_id;
            }
            if (empty($report->message_id) && $report->reportable_type === 'message' && ! empty($report->reportable_id)) {
                $report->message_id = $report->reportable_id;
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reporterUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function handledByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'handled_by_admin_id');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
