<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Bonus;

interface Partner
{
    /** Null means authoritatively absent. Transport errors must throw. */
    public function lookup(Order $order): ?string;

    /** Same key and payload must return the original decision, including refusals. */
    public function reserve(Order $order): string;
}
