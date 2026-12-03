<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Payments;

use Exception;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\BasePaymentGateway;
use Igniter\PayRegister\Classes\NanoAmount;
use Igniter\PayRegister\Classes\NanoRpcClient;
use Igniter\PayRegister\Models\Payment;
use Override;

/**
 * Accepts payments in Nano (XNO).
 *
 * The checkout form shows the merchant's account and an amount in raw that is
 * unique to the order (the order ID is written into the lowest raw digits).
 * When the order is placed, the configured node is asked for a confirmed block
 * sent to the account with that tag and at least that amount.
 */
class Nano extends BasePaymentGateway
{
    public static ?string $paymentFormView = 'igniter.payregister::_partials.nano.payment_form';

    #[Override]
    public function defineFieldsConfig(): string
    {
        return 'igniter.payregister::/models/nano';
    }

    public function getReceiveAddress(): string
    {
        return (string)$this->model->receive_address;
    }

    /**
     * Returns the amount in raw the customer must send for the order.
     */
    public function getPaymentAmount(Order $order): string
    {
        return NanoAmount::fromFiat($order->order_total, (string)$this->model->xno_price, (int)$order->order_id);
    }

    public function getFormattedPaymentAmount(Order $order): string
    {
        return NanoAmount::fromRaw($this->getPaymentAmount($order));
    }

    public function getPaymentUri(Order $order): string
    {
        return sprintf('nano:%s?amount=%s', $this->getReceiveAddress(), $this->getPaymentAmount($order));
    }

    /**
     * @param array $data
     * @param Payment $host
     * @param Order $order
     *
     * @throws ApplicationException
     */
    #[Override]
    public function processPaymentForm($data, $host, $order): void
    {
        $this->validateApplicableFee($order, $host);

        $fields = [
            'account' => $this->getReceiveAddress(),
            'amount' => $this->getPaymentAmount($order),
        ];

        try {
            $block = $this->findPaymentBlock($fields['account'], $fields['amount']);
        } catch (Exception $ex) {
            $order->logPaymentAttempt('Payment error -> '.$ex->getMessage(), 0, $fields);

            throw new ApplicationException(lang('igniter.payregister::default.nano.alert_node_error'));
        }

        if (!$block) {
            $order->logPaymentAttempt('Payment not received', 0, $fields);

            throw new ApplicationException(lang('igniter.payregister::default.nano.alert_payment_not_received'));
        }

        $order->logPaymentAttempt('Payment successful', 1, $fields, $block);
        $order->updateOrderStatus($host->order_status, ['notify' => false]);
        $order->markAsPaymentProcessed();
    }

    /**
     * Looks for a block sent to the account that carries the payment tag of the
     * expected amount and is worth at least that amount. Blocks not yet received
     * by the account are checked first, then its recent receive history.
     */
    public function findPaymentBlock(string $account, string $amount): ?array
    {
        $client = $this->createClient();

        foreach ($client->receivable($account, $amount) as $block) {
            if ($this->blockMatchesAmount($block, $amount)) {
                return $block;
            }
        }

        foreach ($client->accountHistory($account) as $block) {
            if ($this->blockMatchesAmount($block, $amount)) {
                return $block;
            }
        }

        return null;
    }

    protected function blockMatchesAmount(array $block, string $amount): bool
    {
        $blockAmount = $block['amount'] ?? null;

        if (!NanoAmount::isRaw($blockAmount)) {
            return false;
        }

        // Nodes that report confirmation status in the account history.
        if (array_key_exists('confirmed', $block) && !filter_var($block['confirmed'], FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return NanoAmount::tag($blockAmount) === NanoAmount::tag($amount)
            && NanoAmount::compare($blockAmount, $amount) >= 0;
    }

    protected function createClient(): NanoRpcClient
    {
        return resolve(NanoRpcClient::class)->setUrl($this->model->rpc_url);
    }
}
