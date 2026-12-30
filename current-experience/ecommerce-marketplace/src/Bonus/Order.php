<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Bonus;

use DomainException;
use InvalidArgumentException;

/** One merchant, one points currency, one reservation per order. */
final readonly class Order
{
    public function __construct(
        public string $id,
        public string $wallet,
        public int $points,
    ) {
        if (trim($id) === '' || trim($wallet) === '' || $points < 1) {
            throw new InvalidArgumentException('Expected order ID, wallet and positive points.');
        }
    }

    /** @param array<string,mixed> $row */
    public function checkPayload(array $row): void
    {
        if ($row['wallet'] !== $this->wallet || (int) $row['points'] !== $this->points) {
            throw new DomainException('Reservation key reused with a different payload.');
        }
    }
}
