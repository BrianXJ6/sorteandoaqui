<?php

namespace App\Concerns;

trait ReloadsLocked
{
    /**
     * Load the current state of the record and lock its row until the end of the transaction, so a rule
     * that depends on that state cannot be bypassed by a concurrent request, such as changing the price
     * of a raffle at the same time it is published or paying a reservation at the same time it expires.
     *
     * @return static
     */
    public function reloadLocked(): static
    {
        return static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
    }
}
