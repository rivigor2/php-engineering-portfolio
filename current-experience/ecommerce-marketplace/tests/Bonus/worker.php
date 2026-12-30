<?php

declare(strict_types=1);

use Portfolio\Commerce\Bonus\Ledger;
use Portfolio\Commerce\Bonus\Order;
use Portfolio\Commerce\Bonus\Reservations;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

if ($argc !== 5) {
    exit(2);
}
$service = new Reservations(new PDO('sqlite:' . $argv[1]), new Ledger(new PDO('sqlite:' . $argv[2])));
echo "ready\n";
if (trim((string) fgets(STDIN)) !== 'go') {
    exit(3);
}
echo $service->handle(new Order($argv[3], 'card', (int) $argv[4])), PHP_EOL;
