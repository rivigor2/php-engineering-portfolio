<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Bonus;

use PDO;
use Throwable;

/** Simulated partner with a database independent from the webhook inbox. */
final readonly class Ledger implements Partner
{
    public function __construct(private PDO $db)
    {
        $db->exec('CREATE TABLE IF NOT EXISTS wallets (
            id TEXT PRIMARY KEY, balance INTEGER NOT NULL CHECK (balance >= 0)
        )');
        $db->exec("CREATE TABLE IF NOT EXISTS decisions (
            order_id TEXT PRIMARY KEY, wallet TEXT NOT NULL, points INTEGER NOT NULL,
            outcome TEXT NOT NULL CHECK (outcome IN ('reserved', 'declined'))
        )");
    }

    public function lookup(Order $order): ?string
    {
        $query = $this->db->prepare('SELECT * FROM decisions WHERE order_id = ?');
        $query->execute([$order->id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $order->checkPayload($row);

        return (string) $row['outcome'];
    }

    public function reserve(Order $order): string
    {
        $this->db->beginTransaction();
        try {
            // Acquire the idempotency key before touching the wallet. A second
            // writer must observe the first decision or fail and retry later.
            $claim = $this->db->prepare("INSERT INTO decisions VALUES (?, ?, ?, 'declined')
                ON CONFLICT(order_id) DO NOTHING");
            $claim->execute([$order->id, $order->wallet, $order->points]);
            if ($claim->rowCount() === 1) {
                $debit = $this->db->prepare('UPDATE wallets SET balance = balance - ?
                    WHERE id = ? AND balance >= ?');
                $debit->execute([$order->points, $order->wallet, $order->points]);
                if ($debit->rowCount() === 1) {
                    $this->db->prepare("UPDATE decisions SET outcome = 'reserved' WHERE order_id = ?")
                        ->execute([$order->id]);
                }
            }
            $result = $this->lookup($order) ?? throw new \LogicException('Missing decision.');
            $this->db->commit();

            return $result;
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $failure;
        }
    }
}
