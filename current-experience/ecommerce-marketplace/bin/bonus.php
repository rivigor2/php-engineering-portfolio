<?php

declare(strict_types=1);

use Portfolio\Commerce\Bonus\BalanceSync;
use Portfolio\Commerce\Bonus\Ledger;
use Portfolio\Commerce\Bonus\Order;
use Portfolio\Commerce\Bonus\Partner;
use Portfolio\Commerce\Bonus\Reservations;

foreach (['Order', 'Partner', 'Ledger', 'Reservations', 'BalanceSync'] as $name) {
    require __DIR__ . '/../src/Bonus/' . $name . '.php';
}

function scalar(PDO $db, string $sql): mixed
{
    $query = $db->prepare($sql);
    $query->execute();

    return $query->fetchColumn();
}

function checkResult(bool $condition, string $step): void
{
    if (!$condition) {
        throw new LogicException('Unexpected result at ' . $step);
    }
    echo $step, PHP_EOL;
}

$local = new PDO('sqlite::memory:');
$remote = new PDO('sqlite::memory:');
$partner = new Ledger($remote);
$remote->exec("INSERT INTO wallets VALUES ('card', 100)");
$sync = new BalanceSync($local);
$old = $sync->claim(10) ?? throw new LogicException('Missing initial lease.');
checkResult($sync->claim(40) === null, 't=40 sync skipped while busy');

$network = new class ($partner) implements Partner {
    public function __construct(private Ledger $ledger)
    {
    }

    public function lookup(Order $order): ?string
    {
        return $this->ledger->lookup($order);
    }

    public function reserve(Order $order): string
    {
        $this->ledger->reserve($order);
        throw new RuntimeException('Lost reply after commit');
    }
};
$order = new Order('A', 'card', 30);
try {
    (new Reservations($local, $network))->handle($order);
    throw new LogicException('Expected a lost reply.');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Lost reply after commit') {
        throw $error;
    }
}
checkResult(scalar($local, 'SELECT outcome FROM inbox') === 'pending', 'lost reply: pending');
$service = new Reservations($local, $partner);
checkResult($service->recover() === 1, 'recovered from partner receipt');
checkResult($service->handle($order) === 'reserved', 'same delivery: reserved');
try {
    $service->handle(new Order('A', 'card', 31));
    throw new LogicException('Expected a conflict.');
} catch (DomainException $error) {
    checkResult(str_contains($error->getMessage(), 'different payload'), 'changed amount: conflict');
}

$balance = (int) scalar($remote, 'SELECT balance FROM wallets');
$count = (int) scalar($remote, "SELECT COUNT(*) FROM decisions WHERE outcome = 'reserved'");
$new = $sync->claim(70) ?? throw new LogicException('Expected lease takeover.');
checkResult($sync->publish($new, $balance, 71), 't=71 new snapshot published');
checkResult(!$sync->publish($old, 100, 72), 't=72 stale writer rejected');
$display = (int) scalar($local, 'SELECT balance FROM sync');
checkResult($count === 1 && $balance === 70 && $display === $balance, "holds=$count balance=$balance display=$display");
