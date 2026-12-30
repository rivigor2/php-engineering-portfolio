<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Application;

use InvalidArgumentException;
use OverflowException;

/** Preflight against one store snapshot. Only a reservation can guarantee availability. */
final class CheckBundleStock
{
    /**
     * @param list<array{quantity: int, parts: array<array-key, int>}> $lines Units per bundle, by SKU.
     * @param array<array-key, int> $available Sellable units, excluding reserved stock.
     * @return array<array-key, int|null> Shortages by SKU. Null means no stock data for that component.
     */
    public function shortages(array $lines, array $available): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('An order must contain a line.');
        }

        $required = [];
        foreach ($lines as $line) {
            $quantity = $line['quantity'];
            if ($quantity < 1 || $line['parts'] === []) {
                throw new InvalidArgumentException('Each line needs a quantity and a composition.');
            }
            foreach ($line['parts'] as $sku => $units) {
                // PHP converts canonical integer strings used as array keys to integers.
                if (trim((string) $sku) === '' || $units < 1) {
                    throw new InvalidArgumentException('Invalid bundle component.');
                }
                // Independent checks could sell the same unit to two different bundles.
                $previous = $required[$sku] ?? 0;
                if ($quantity > intdiv(PHP_INT_MAX - $previous, $units)) {
                    throw new OverflowException('Component quantity exceeds the integer range.');
                }
                $required[$sku] = $previous + $quantity * $units;
            }
        }

        $missing = [];
        foreach ($required as $sku => $needed) {
            $stock = $available[$sku] ?? null;
            if ($stock === null) {
                $missing[$sku] = null;
            } elseif ($stock < 0) {
                throw new InvalidArgumentException('Available stock cannot be negative.');
            } elseif ($stock < $needed) {
                $missing[$sku] = $needed - $stock;
            }
        }

        return $missing;
    }
}
