<?php

declare(strict_types=1);

namespace Portfolio\Leadership\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Portfolio\Leadership\DeliveryReview;

require_once dirname(__DIR__) . '/code/DeliveryReview.php';

final class DeliveryReviewTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>|null, array<string, mixed>|null, DeliveryReview}> */
    public static function observations(): iterable
    {
        $reply = ['run_id' => 'run-2', 'thread_id' => 'task-8', 'message_id' => 'reply-2'];
        $approval = ['run_id' => 'run-2', 'message_id' => 'reply-2', 'accepted' => true];

        yield 'agent is done but nothing is visible' => [null, $approval, DeliveryReview::AwaitingReply];
        yield 'unrelated reply' => [['run_id' => 'run-1'] + $reply, $approval, DeliveryReview::AwaitingReply];
        yield 'no message identity' => [['message_id' => ' '] + $reply, null, DeliveryReview::AwaitingReply];
        yield 'wrong conversation' => [['thread_id' => 'task-7'] + $reply, $approval, DeliveryReview::WrongDestination];
        yield 'delivery only' => [$reply, null, DeliveryReview::AwaitingReview];
        yield 'previous run' => [$reply, ['run_id' => 'run-1'] + $approval, DeliveryReview::AwaitingReview];
        yield 'superseded reply' => [$reply, ['message_id' => 'reply-1'] + $approval, DeliveryReview::AwaitingReview];
        yield 'ambiguous decision' => [$reply, ['accepted' => 'false'] + $approval, DeliveryReview::AwaitingReview];
        yield 'correction' => [$reply, ['accepted' => false] + $approval, DeliveryReview::ChangesRequested];
        yield 'accepted in the original conversation' => [$reply, $approval, DeliveryReview::Accepted];
    }

    /**
     * @param array<string, mixed>|null $reply
     * @param array<string, mixed>|null $review
     */
    #[DataProvider('observations')]
    public function testCompletionNeedsDeliveryAndReview(?array $reply, ?array $review, DeliveryReview $expected): void
    {
        self::assertSame($expected, DeliveryReview::assess('run-2', 'task-8', $reply, $review));
    }
}
