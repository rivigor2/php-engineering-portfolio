<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Tests\Application;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Portfolio\Commerce\Application\MapIncomingOrder;
use Portfolio\Commerce\Application\ProcessOrderEvent;
use Portfolio\Commerce\Application\ReceiveMarketplaceOrder;
use Portfolio\Commerce\Domain\OrderEvent;
use Portfolio\Commerce\Domain\OrderState;
use Portfolio\Commerce\Domain\OrderTransition;
use Portfolio\Commerce\Infrastructure\SQLite\ConnectionFactory;
use Portfolio\Commerce\Infrastructure\SQLite\PdoEventReceiptRepository;
use Portfolio\Commerce\Infrastructure\SQLite\PdoOrderRepository;
use Portfolio\Commerce\Infrastructure\SQLite\PdoTransactionManager;

final class OrderIntakeTest extends TestCase
{
    private PDO $db;
    private PdoOrderRepository $orders;
    private PdoEventReceiptRepository $receipts;
    private ProcessOrderEvent $events;

    protected function setUp(): void
    {
        $this->db = ConnectionFactory::memory();
        $this->orders = new PdoOrderRepository($this->db);
        $this->receipts = new PdoEventReceiptRepository($this->db);
        $this->events = new ProcessOrderEvent(
            $this->orders,
            $this->receipts,
            new PdoTransactionManager($this->db),
        );
    }

    public function testRetryAfterConfirmationPreservesOrderAndStoreTime(): void
    {
        $this->receive();
        $this->events->handle(new OrderEvent('confirm', '42', 'order_confirmed', $this->time('01')));
        $replay = $this->receive();

        self::assertSame('duplicate_delivery', $replay->reason);
        self::assertSame(OrderState::Confirmed, $this->orders->find('42')?->state());
        $details = $this->orders->details('42');
        self::assertNotNull($details);
        self::assertSame('2026-01-16T14:00:00+02:00', $details['delivery_from']);
        self::assertSame('2026-01-16T16:00:00+02:00', $details['delivery_to']);
        $receipts = $this->db->query('SELECT COUNT(*) FROM marketplace_event_receipts');
        self::assertNotFalse($receipts);
        self::assertSame(2, (int) $receipts->fetchColumn());
    }

    public function testSameIdWithChangedQuantityCannotReplaceAcceptedOrder(): void
    {
        $this->receive();
        $original = $this->orders->details('42');
        try {
            $this->receive(quantity: 3);
            self::fail('An event ID cannot represent two orders.');
        } catch (DomainException $error) {
            self::assertSame('Event ID was reused with another payload.', $error->getMessage());
        }

        self::assertSame($original, $this->orders->details('42'));
        self::assertSame('duplicate_delivery', $this->receive()->reason);
    }

    public function testReceiptWriteFailureRollsBackBothOrderTablesAndAllowsRedelivery(): void
    {
        // Fail the last write, after the state and delivery details were written.
        $this->db->exec("CREATE TRIGGER reject_receipt BEFORE INSERT ON marketplace_event_receipts
            BEGIN SELECT RAISE(ABORT, 'receipt unavailable'); END");
        try {
            $this->receive();
            self::fail('Expected the storage failure to reach the caller.');
        } catch (PDOException $error) {
            self::assertStringContainsString('receipt unavailable', $error->getMessage());
        }
        self::assertNull($this->orders->find('42'));
        self::assertNull($this->orders->details('42'));
        self::assertNull($this->receipts->find('create'));

        $this->db->exec('DROP TRIGGER reject_receipt');
        self::assertSame('applied', $this->receive()->result);
        self::assertSame('duplicate_delivery', $this->receive()->reason);
    }

    public function testEarlierEventWithinTheSameSecondIsHeldForReviewEvenAfterReload(): void
    {
        $this->receive();
        $early = new OrderEvent('early', '42', 'order_confirmed', $this->time('00.100000'));
        self::assertSame('out_of_order_event', $this->events->handle($early)->reason);
        self::assertSame(OrderState::Created, $this->orders->find('42')?->state());
        self::assertSame('manual_review', $this->events->handle($early)->result);
    }

    public function testNewIdRepeatingCurrentStateDoesNotAdvanceTheLastChangeTime(): void
    {
        $this->receive();
        $repeat = new OrderEvent('copy', '42', 'order_created', $this->time('03'));
        self::assertSame('state_already_applied', $this->events->handle($repeat)->reason);
        self::assertNotNull($this->receipts->find('copy'));

        $confirm = new OrderEvent('confirm', '42', 'order_confirmed', $this->time('02'));
        self::assertSame('applied', $this->events->handle($confirm)->result);
        self::assertSame(OrderState::Confirmed, $this->orders->find('42')?->state());
    }

    private function receive(int $quantity = 1): OrderTransition
    {
        $intake = new ReceiveMarketplaceOrder(new MapIncomingOrder(), $this->events);
        return $intake->handle('create', $this->time('00.900000'), [
            'external_order_id' => '42',
            'lines' => [['sku' => 'tea', 'quantity' => $quantity, 'unit_price_minor' => 12500]],
            'delivery_window' => ['from' => '2026-01-16T12:00:00Z', 'to' => '2026-01-16T14:00:00Z'],
        ], new DateTimeZone('Europe/Kaliningrad'));
    }

    private function time(string $seconds): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-01-16T08:00:' . $seconds . 'Z');
    }
}
