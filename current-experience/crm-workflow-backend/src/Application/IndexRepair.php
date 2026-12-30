<?php

declare(strict_types=1);

namespace Portfolio\CrmWorkflow\Application;

/** Decide from one consistent snapshot. Never infer a missing source link from the index. */
enum IndexRepair: string
{
    case Keep = 'keep';
    case Rebuild = 'rebuild';
    case Review = 'review';

    public static function decide(
        ?string $sourceLink,
        ?string $indexedLink,
        bool $taskClosed,
        bool $activityClosed,
        int $observedVersion,
        int $currentVersion,
    ): self {
        if ($sourceLink === null || trim($sourceLink) === '') {
            return self::Review;
        }
        if ($observedVersion < 1 || $observedVersion !== $currentVersion) {
            return self::Review;
        }
        if ($indexedLink !== null) {
            return $indexedLink === $sourceLink ? self::Keep : self::Review;
        }

        // Rebuilding an open activity could change live counters for the account manager.
        return $taskClosed && $activityClosed ? self::Rebuild : self::Review;
    }
}
