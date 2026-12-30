<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Tests\Bonus;

use DomainException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Portfolio\Commerce\Bonus\BalanceSync;
use Portfolio\Commerce\Bonus\Ledger;
use Portfolio\Commerce\Bonus\Order;
use Portfolio\Commerce\Bonus\Reservations;

final class ReservationTest extends TestCase
{
    private string $inbox;
    private string $bank;

    protected function setUp(): void
    {
        $this->inbox = (string) tempnam(sys_get_temp_dir(), 'inb');
        $this->bank = (string) tempnam(sys_get_temp_dir(), 'pts');
        $db = new PDO('sqlite:' . $this->bank);
        new Ledger($db);
        $db->exec("INSERT INTO wallets VALUES ('card', 100)");
    }

    protected function tearDown(): void
    {
        // PDO handles in tests have been released before removing these files.
        foreach ([$this->inbox, $this->bank] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function connect(): Reservations
    {
        return new Reservations(
            new PDO('sqlite:' . $this->inbox),
            new Ledger(new PDO('sqlite:' . $this->bank)),
        );
    }

    private static function scalar(PDO $db, string $sql): mixed
    {
        $query = $db->prepare($sql);
        $query->execute();

        return $query->fetchColumn();
    }

    private function assertLedger(int $balance, int $holds): void
    {
        $db = new PDO('sqlite:' . $this->bank);
        self::assertSame($balance, (int) self::scalar($db, 'SELECT balance FROM wallets'));
        self::assertSame($holds, (int) self::scalar($db, "SELECT COUNT(*) FROM decisions WHERE outcome = 'reserved'"));
    }

    public function testRestartAfterRemoteCommitBeforeSavingLocalReceipt(): void
    {
        $db = new PDO('sqlite:' . $this->inbox);
        $service = new Reservations($db, new Ledger(new PDO('sqlite:' . $this->bank)));
        $db->exec("CREATE TRIGGER stop_worker BEFORE UPDATE ON inbox
            BEGIN SELECT RAISE(ABORT, 'crash after partner commit'); END");
        $order = new Order('42', 'card', 30);
        try {
            $service->handle($order);
            self::fail('The local acknowledgement was expected to fail.');
        } catch (PDOException $error) {
            self::assertStringContainsString('crash after partner commit', $error->getMessage());
        }
        self::assertSame('pending', self::scalar($db, 'SELECT outcome FROM inbox'));
        $this->assertLedger(70, 1);
        $db->exec('DROP TRIGGER stop_worker');
        unset($service, $db, $error);

        $restarted = $this->connect();
        self::assertSame(1, $restarted->recover());
        self::assertSame(0, $restarted->recover());
        self::assertSame('reserved', $restarted->handle($order));
        $this->assertLedger(70, 1);
    }

    public function testChangedPayloadIsRejectedByBothDatabases(): void
    {
        $service = $this->connect();
        $ledger = new Ledger(new PDO('sqlite:' . $this->bank));
        $service->handle(new Order('42', 'card', 30));
        foreach ([new Order('42', 'card', 31), new Order('42', 'other', 30)] as $conflict) {
            foreach ([$service->handle(...), $ledger->reserve(...)] as $call) {
                try {
                    $call($conflict);
                    self::fail('Conflicting request unexpectedly accepted.');
                } catch (DomainException $error) {
                    self::assertStringContainsString('different payload', $error->getMessage());
                }
            }
        }
        $this->assertLedger(70, 1);
    }

    public function testPartnerRollbackLeavesIntentRecoverable(): void
    {
        $db = new PDO('sqlite:' . $this->bank);
        $db->exec("CREATE TRIGGER stop_debit BEFORE UPDATE ON wallets
            BEGIN SELECT RAISE(ABORT, 'debit failed'); END");
        try {
            $this->connect()->handle(new Order('42', 'card', 30));
            self::fail('Expected partner failure.');
        } catch (PDOException $error) {
            self::assertStringContainsString('debit failed', $error->getMessage());
        }
        self::assertSame(0, (int) self::scalar($db, 'SELECT COUNT(*) FROM decisions'));
        $this->assertLedger(100, 0);
        $db->exec('DROP TRIGGER stop_debit');
        self::assertSame(1, $this->connect()->recover());
        $this->assertLedger(70, 1);
    }

    public function testExpiredWorkerCannotPublishOverFreshBalance(): void
    {
        $slow = new BalanceSync(new PDO('sqlite:' . $this->inbox));
        $next = new BalanceSync(new PDO('sqlite:' . $this->inbox));
        $old = $slow->claim(10);
        self::assertNotNull($old);
        self::assertNull($next->claim(40));
        $this->connect()->handle(new Order('42', 'card', 30));
        $new = $next->claim(70);
        self::assertNotNull($new);
        self::assertTrue($next->publish($new, 70, 71));
        self::assertFalse($slow->publish($old, 100, 72));
        $db = new PDO('sqlite:' . $this->inbox);
        self::assertSame(70, (int) self::scalar($db, 'SELECT balance FROM sync'));
    }

    public function testTwoWorkersDeliverOneOrderAndThenCompeteForTheRemainder(): void
    {
        self::assertSame(['reserved', 'reserved'], $this->race('A', 'A', 30));
        $this->assertLedger(70, 1);
        self::assertSame(['declined', 'reserved'], $this->race('B', 'C', 60));
        $this->assertLedger(10, 2);
    }

    /** @return list<string> */
    private function race(string $first, string $second, int $amount): array
    {
        $workers = [];
        $outcomes = [];
        try {
            foreach ([$first, $second] as $id) {
                $process = proc_open(
                    [PHP_BINARY, __DIR__ . '/worker.php', $this->inbox, $this->bank, $id, (string) $amount],
                    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                    $pipes,
                );
                if (!is_resource($process)) {
                    self::fail('Unable to launch PHP worker.');
                }
                $workers[] = [$process, $pipes];
            }
            // Both processes must be alive before either can start work.
            foreach ($workers as [, $pipes]) {
                self::assertSame("ready\n", str_replace("\r", '', (string) fgets($pipes[1])));
            }
            foreach ($workers as [, $pipes]) {
                fwrite($pipes[0], "go\n");
                fclose($pipes[0]);
            }
            foreach ($workers as [, $pipes]) {
                $outcomes[] = trim((string) stream_get_contents($pipes[1]));
                self::assertSame('', (string) stream_get_contents($pipes[2]));
            }
        } finally {
            foreach ($workers as [$process, $pipes]) {
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($process);
            }
        }
        sort($outcomes);

        return $outcomes;
    }
}
