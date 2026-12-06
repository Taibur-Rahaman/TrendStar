<?php

namespace App\Domain\Crm;

use InvalidArgumentException;

/**
 * Brand CRM issue lifecycle (locked): open → in_progress → waiting →
 * resolved → closed. A closed issue never reopens; a resolved issue may be
 * reopened to in_progress by an admin.
 */
final class CrmIssueStatus
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const WAITING = 'waiting';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    public const ALL = [self::OPEN, self::IN_PROGRESS, self::WAITING, self::RESOLVED, self::CLOSED];

    private const TRANSITIONS = [
        self::OPEN => [self::IN_PROGRESS, self::CLOSED],
        self::IN_PROGRESS => [self::WAITING, self::RESOLVED, self::CLOSED],
        self::WAITING => [self::IN_PROGRESS, self::RESOLVED, self::CLOSED],
        self::RESOLVED => [self::IN_PROGRESS, self::CLOSED],
        self::CLOSED => [],
    ];

    public static function canTransition(string $from, string $to): bool
    {
        if (! in_array($from, self::ALL, true) || ! in_array($to, self::ALL, true)) {
            return false;
        }

        return in_array($to, self::TRANSITIONS[$from], true);
    }

    public static function allowedFrom(string $from): array
    {
        if (! in_array($from, self::ALL, true)) {
            throw new InvalidArgumentException("Unknown CRM status: {$from}");
        }

        return self::TRANSITIONS[$from];
    }

    public static function isTerminal(string $status): bool
    {
        return $status === self::CLOSED;
    }

    public static function label(string $status): string
    {
        return match ($status) {
            self::OPEN => 'Open',
            self::IN_PROGRESS => 'In Progress',
            self::WAITING => 'Waiting',
            self::RESOLVED => 'Resolved',
            self::CLOSED => 'Closed',
            default => $status,
        };
    }
}
