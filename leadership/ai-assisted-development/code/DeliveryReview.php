<?php

declare(strict_types=1);

namespace Portfolio\Leadership;

use InvalidArgumentException;

/**
 * Evaluate one completed run. The caller reads the actual reply from the chat
 * and the decision from a trusted human review channel, never from agent output.
 * Each run and each revision of a reply have distinct IDs in this demo.
 */
enum DeliveryReview: string
{
    case AwaitingReply = 'awaiting_reply';
    case WrongDestination = 'wrong_destination';
    case AwaitingReview = 'awaiting_review';
    case ChangesRequested = 'changes_requested';
    case Accepted = 'accepted';

    /**
     * @param array<string, mixed>|null $reply Observed run_id, thread_id and message_id.
     * @param array<string, mixed>|null $review Human decision for a specific run_id and message_id.
     */
    public static function assess(string $runId, string $threadId, ?array $reply, ?array $review): self
    {
        if (trim($runId) === '' || trim($threadId) === '') {
            throw new InvalidArgumentException('A run and its original thread are required.');
        }

        $messageId = $reply['message_id'] ?? null;
        if (($reply['run_id'] ?? null) !== $runId || !is_string($messageId) || trim($messageId) === '') {
            return self::AwaitingReply;
        }
        if (($reply['thread_id'] ?? null) !== $threadId) {
            return self::WrongDestination;
        }

        // A prior approval must not carry over to a corrected reply.
        if (($review['run_id'] ?? null) !== $runId || ($review['message_id'] ?? null) !== $messageId) {
            return self::AwaitingReview;
        }

        return match ($review['accepted'] ?? null) {
            true => self::Accepted,
            false => self::ChangesRequested,
            default => self::AwaitingReview,
        };
    }
}
