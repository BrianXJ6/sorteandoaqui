<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class ReservationLimitReached extends BusinessRuleViolation
{
    /**
     * Create the exception, telling how much the buyer already holds and how much is still allowed.
     *
     * @param int $reserved
     * @param int $underReview
     * @param int $limit
     *
     * @return void
     */
    public function __construct(int $reserved, int $underReview, int $limit)
    {
        $remaining = max(0, $limit - $reserved - $underReview);

        parent::__construct(trans_choice('tickets.reservation_limit_reached', $remaining, [
            'reserved' => $reserved,
            'underReview' => $underReview,
            'limit' => $limit,
            'remaining' => $remaining,
        ]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'reservation';
    }
}
