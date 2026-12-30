<?php

declare(strict_types=1);

use Portfolio\Commerce\Application\CheckBundleStock;
use Portfolio\Commerce\Application\MapIncomingOrder;
use Portfolio\Commerce\Application\ProcessOrderEvent;
use Portfolio\Commerce\Application\ReceiveMarketplaceOrder;
use Portfolio\Commerce\Domain\OrderEvent;
use Portfolio\Commerce\Infrastructure\SQLite\ConnectionFactory;
use Portfolio\Commerce\Infrastructure\SQLite\PdoEventReceiptRepository;
use Portfolio\Commerce\Infrastructure\SQLite\PdoOrderRepository;
use Portfolio\Commerce\Infrastructure\SQLite\PdoTransactionManager;
use Portfolio\CrmWorkflow\Application\IndexRepair;
use Portfolio\DocumentFlow\Application\PlanIncomingPackage;
use Portfolio\DocumentFlow\Domain\Authority;
use Portfolio\DocumentFlow\Domain\DocumentPackage;
use Portfolio\Leadership\DeliveryReview;

require dirname(__DIR__) . '/autoload.php';
require dirname(__DIR__) . '/leadership/ai-assisted-development/code/DeliveryReview.php';

function show(string $step, mixed $observed, string $expected): void
{
    if ($observed !== $expected) {
        throw new RuntimeException("$step expected $expected, got " . json_encode($observed, JSON_THROW_ON_ERROR));
    }
    printf("  %-29s %s\n", $step, $expected);
}

echo "1. Marketplace order #42\n";
$db = ConnectionFactory::memory();
$orders = new PdoOrderRepository($db);
$events = new ProcessOrderEvent($orders, new PdoEventReceiptRepository($db), new PdoTransactionManager($db));
$intake = new ReceiveMarketplaceOrder(new MapIncomingOrder(), $events);
$time = new DateTimeImmutable('2026-01-16T08:00:00Z');
$store = new DateTimeZone('Europe/Kaliningrad');
$order = [
    'external_order_id' => '42',
    'delivery_window' => ['from' => '2026-01-16T12:00:00Z', 'to' => '2026-01-16T14:00:00Z'],
    'lines' => [['sku' => 'tea', 'quantity' => 1, 'unit_price_minor' => 12500]],
];
show('First delivery', $intake->handle('new', $time, $order, $store)->result, 'applied');
$details = $orders->details('42');
show('Local start', $details['delivery_from'] ?? null, '2026-01-16T14:00:00+02:00');
show('Local end', $details['delivery_to'] ?? null, '2026-01-16T16:00:00+02:00');

$events->handle(new OrderEvent('confirm', '42', 'order_confirmed', new DateTimeImmutable('2026-01-16T08:01:00Z')));
show('Original event redelivered', $intake->handle('new', $time, $order, $store)->reason, 'duplicate_delivery');
$early = new OrderEvent('early', '42', 'delivery_completed', new DateTimeImmutable('2026-01-16T08:02:00Z'));
show('Delivery before dispatch', $events->handle($early)->result, 'manual_review');
show('Actual order after both', $orders->find('42')?->state()->value, 'confirmed');

$changed = $order;
$changed['lines'][0]['quantity'] = 2;
try {
    $intake->handle('new', $time, $changed, $store);
    throw new RuntimeException('An event ID was allowed to replace a different order payload.');
} catch (DomainException $error) {
    show('Changed quantity, same ID', $error->getMessage(), 'Event ID was reused with another payload.');
}

// Fail the last write, after the order and its delivery details have been inserted.
$db->exec("CREATE TRIGGER reject_receipt BEFORE INSERT ON marketplace_event_receipts
    BEGIN SELECT RAISE(ABORT, 'receipt unavailable'); END");
$next = ['external_order_id' => '43'] + $order;
try {
    $intake->handle('next', $time, $next, $store);
    throw new RuntimeException('Expected receipt storage to fail.');
} catch (PDOException $error) {
    if (!str_contains($error->getMessage(), 'receipt unavailable')) {
        throw $error;
    }
}
if ($orders->find('43') !== null || $orders->details('43') !== null) {
    throw new RuntimeException('An incomplete order survived the rollback.');
}
$db->exec('DROP TRIGGER reject_receipt');
show('Retry after rollback', $intake->handle('next', $time, $next, $store)->result, 'applied');

echo "2. Document inbox\n";
$package = new DocumentPackage('bundle', 'shop', [
    ['entity_id' => 'notice', 'type' => 'delivery_receipt', 'direction' => 'incoming', 'status' => 'received'],
    ['entity_id' => 'act', 'type' => 'acceptance_act', 'direction' => 'incoming', 'status' => 'received'],
]);
$claims = new Authority('demo', 'shop', 'demo', 'expired',
    certificateVerified: true,
    delegationBoundToSignerAndOrganization: true,
    documentActionWithinGrantedScope: true,
);
$plan = (new PlanIncomingPackage())->handle($package, $claims);
show('Service message ignored', implode(',', $plan->ignoredServiceEntities), 'notice');
show('Expired delegation', implode(',', $plan->manualReview), 'act:authority_not_confirmed');
show('Eligible documents', (string) count($plan->documents), '0');

echo "3. CRM index repair\n";
show('Missing index entry', IndexRepair::decide('deal-a', null, true, true, 1, 1)->value, 'rebuild');
show('Open activity', IndexRepair::decide('deal-a', null, true, false, 1, 1)->value, 'review');
show('After rebuild', IndexRepair::decide('deal-a', 'deal-a', true, true, 2, 2)->value, 'keep');

echo "4. AI-assisted change\n";
$reply = ['run_id' => 'run-2', 'thread_id' => 'task-8', 'message_id' => 'reply-2'];
$review = ['run_id' => 'run-2', 'message_id' => 'reply-2', 'accepted' => true];
show('Agent finished, chat empty', DeliveryReview::assess('run-2', 'task-8', null, null)->value, 'awaiting_reply');
show('Reply seen elsewhere', DeliveryReview::assess('run-2', 'task-8', ['thread_id' => 'task-9'] + $reply, null)->value, 'wrong_destination');
show('Original thread', DeliveryReview::assess('run-2', 'task-8', $reply, null)->value, 'awaiting_review');
show('Human accepted this reply', DeliveryReview::assess('run-2', 'task-8', $reply, $review)->value, 'accepted');

echo "5. Stock snapshot before reservation\n";
$parts = [
    ['quantity' => 2, 'parts' => ['cup' => 2]],
    ['quantity' => 1, 'parts' => ['cup' => 1]],
];
$shortages = (new CheckBundleStock())->shortages($parts, ['cup' => 4]);
show('Missing cups', (string) ($shortages['cup'] ?? 0), '1');
