<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Bonus;

use PDO;

final readonly class Reservations
{
    public function __construct(private PDO $db, private Partner $partner)
    {
        $db->exec("CREATE TABLE IF NOT EXISTS inbox (
            order_id TEXT PRIMARY KEY, wallet TEXT NOT NULL, points INTEGER NOT NULL,
            outcome TEXT NOT NULL CHECK (outcome IN ('pending', 'reserved', 'declined'))
        )");
    }

    public function handle(Order $order): string
    {
        // Commit the intent before any external I/O. There is deliberately
        // no local transaction spanning a network request.
        $insert = $this->db->prepare("INSERT INTO inbox VALUES (?, ?, ?, 'pending')
            ON CONFLICT(order_id) DO NOTHING");
        $insert->execute([$order->id, $order->wallet, $order->points]);
        $query = $this->db->prepare('SELECT * FROM inbox WHERE order_id = ?');
        $query->execute([$order->id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        if ($row === false) {
            throw new \LogicException('Missing inbox record.');
        }
        $order->checkPayload($row);
        if ($row['outcome'] !== 'pending') {
            return (string) $row['outcome'];
        }

        // If a reply was lost, a timeout is not evidence that the partner
        // rejected the order. Reconcile before sending the same key again.
        $result = $insert->rowCount() === 1 ? null : $this->partner->lookup($order);
        $result ??= $this->partner->reserve($order);
        $finish = $this->db->prepare("UPDATE inbox SET outcome = ?
            WHERE order_id = ? AND outcome = 'pending'");
        $finish->execute([$result, $order->id]);

        return $result;
    }

    /** Recover one bounded batch after restart, even if the caller never retries. */
    public function recover(): int
    {
        $batch = $this->db->prepare("SELECT * FROM inbox WHERE outcome = 'pending' ORDER BY rowid LIMIT 100");
        $batch->execute();
        $rows = $batch->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->handle(new Order((string) $row['order_id'], (string) $row['wallet'], (int) $row['points']));
        }

        return count($rows);
    }
}
