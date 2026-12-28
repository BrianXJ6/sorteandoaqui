<?php

namespace App\Exceptions\Payments;

use App\Exceptions\BusinessRuleViolation;

class PaymentGatewayUnavailable extends BusinessRuleViolation
{
    /**
     * Create the exception, for a gateway that is not configured, did not answer or refused the request.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('payments.gateway.unavailable'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'payment';
    }
}
