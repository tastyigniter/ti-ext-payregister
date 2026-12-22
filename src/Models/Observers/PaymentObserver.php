<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Models\Observers;

use Igniter\PayRegister\Models\Payment;

class PaymentObserver
{
    public function retrieved(Payment $payment): void
    {
        $payment->applyGatewayClass();

        if (is_array($payment->data)) {
            $payment->setRawAttributes(array_merge($payment->data, $payment->getAttributes()));
        }
    }

    /**
     * Saving moves the gateway settings into the data column; put them back so the
     * model keeps working with its settings for the rest of the request.
     */
    public function saved(Payment $payment): void
    {
        if (is_array($payment->data)) {
            $payment->setRawAttributes(array_merge($payment->data, $payment->getAttributes()), true);
        }
    }

    public function saving(Payment $payment): void
    {
        if (!$payment->exists) {
            return;
        }

        $payment->data = $payment->purgeConfigFields();
    }
}
