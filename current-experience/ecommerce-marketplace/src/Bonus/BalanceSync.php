<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Bonus;

use PDO;

/** One display-only balance. Only the partner can authorise a reservation. */
final readonly class BalanceSync
{
    public function __construct(private PDO $db)
    {
        $db->exec('CREATE TABLE IF NOT EXISTS sync (
            id INTEGER PRIMARY KEY CHECK(id = 1), generation INTEGER NOT NULL,
            expires INTEGER NOT NULL, balance INTEGER, synced_at INTEGER
        )');
        $db->exec('INSERT OR IGNORE INTO sync (id, generation, expires) VALUES (1, 0, 0)');
    }

    /** A run gets 60 logical seconds. Expiry allows another worker to take over. */
    public function claim(int $now): ?int
    {
        $claim = $this->db->prepare('UPDATE sync SET generation = generation + 1, expires = ?
            WHERE id = 1 AND expires <= ? RETURNING generation');
        $claim->execute([$now + 60, $now]);
        $generation = $claim->fetchColumn();
        $claim->closeCursor();

        return $generation === false ? null : (int) $generation;
    }

    /** A delayed old worker must never overwrite a newer snapshot. */
    public function publish(int $generation, int $balance, int $now): bool
    {
        $save = $this->db->prepare('UPDATE sync SET balance = ?, synced_at = ?, expires = 0
            WHERE id = 1 AND generation = ? AND expires > ?');
        $save->execute([$balance, $now, $generation, $now]);

        return $save->rowCount() === 1;
    }
}
