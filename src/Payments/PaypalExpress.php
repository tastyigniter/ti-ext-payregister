<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Payments;

use Exception;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\BasePaymentGateway;
use Igniter\PayRegister\Classes\PayPalClient;
use Igniter\PayRegister\Concerns\WithConnectedAccount;
use Igniter\PayRegister\Concerns\WithPaymentRefund;
use Igniter\PayRegister\Models\Payment;
use Illuminate\Support\Facades\Redirect;
use Override;

class PaypalExpress extends BasePaymentGateway
{
    use WithConnectedAccount;
    use WithPaymentRefund;

    public static ?string $paymentFormView = 'igniter.payregister::_partials.paypalexpress.payment_form';

    #[Override]
    public function defineFieldsConfig(): string
    {
        return 'igniter.payregister::/models/paypalexpress';
    }

    #[Override]
    public function registerEntryPoints(): array
    {
        return [
            'paypal_return_url' => 'processReturnUrl',
            'paypal_cancel_url' => 'processCancelUrl',
        ];
    }

    public function isSandboxMode(): bool
    {
        return !$this->isConnected() && $this->model->api_mode == 'sandbox';
    }

    public function isLiveMode(): bool
    {
        return !$this->isSandboxMode();
    }

    public function connectProvider(): string
    {
        return 'paypalfirstparty';
    }

    protected function connectionDataKeys(): array
    {
        return ['client_id', 'client_secret', 'merchant_id'];
    }

    protected function connectionCredentialKey(): string
    {
        return 'client_secret';
    }

    /** Seller credentials are not tokens the broker can revoke. */
    protected function connectionRevokeToken(): ?string
    {
        return null;
    }

    protected function modeField(): string
    {
        return 'api_mode';
    }

    protected function manualFields(): array
    {
        return ['api_user', 'api_pass', 'api_sandbox_user', 'api_sandbox_pass'];
    }

    public function getApiUsername()
    {
        return $this->isSandboxMode() ? $this->model->api_sandbox_user : $this->model->api_user;
    }

    public function getApiPassword()
    {
        return $this->isSandboxMode() ? $this->model->api_sandbox_pass : $this->model->api_pass;
    }

    public function getTransactionMode(): string
    {
        return $this->model->api_action === 'authorization' ? 'AUTHORIZE' : 'CAPTURE';
    }

    /**
     * @param array $data
     * @param Payment $host
     * @param Order $order
     *
     * @return mixed
     */
    #[Override]
    public function processPaymentForm($data, $host, $order)
    {
        $this->validateApplicableFee($order, $host);

        $fields = $this->getPaymentFormFields($order, $data);

        try {
            $response = $this->createClient()->createOrder($fields);

            $redirectUrl = collect($response->json('links', []))->where('rel', 'payer-action')->value('href');
            if ($response->ok() && $redirectUrl) {
                return Redirect::to((string)$redirectUrl);
            }

            $order->logPaymentAttempt('Payment error -> '.$response->json('message'), 0, $fields, $response->json());
        } catch (Exception $ex) {
            logger()->error($ex);
            $order->logPaymentAttempt('Payment error -> '.$ex->getMessage(), 0, $fields, $ex->getTrace());
        }

        throw new ApplicationException('Sorry, there was an error processing your payment. Please try again later.');
    }

    public function processReturnUrl($params)
    {
        $hash = $params[0] ?? null;
        $redirectPage = $this->getRedirectPageInput('redirect');
        $cancelPage = $this->getRedirectPageInput('cancel');

        $order = $this->createOrderModel()->whereHash($hash)->first();

        try {
            throw_unless($order, new ApplicationException('No order found'));

            throw_if(
                !($paymentMethod = $order->payment_method) || !$paymentMethod->getGatewayObject() instanceof PaypalExpress,
                new ApplicationException('No valid payment method found'),
            );

            throw_unless(
                strlen((string)($token = request()->input('token', ''))),
                new ApplicationException('Missing valid token in response'),
            );

            $response = $this->createClient()->getOrder($token);
            throw_if(
                array_get($response, 'status') !== 'APPROVED',
                new ApplicationException('Payment is not approved'),
            );

            if (array_get($response, 'purchase_units.0.reference_id') !== $order->hash) {
                throw new ApplicationException('Order reference does not match');
            }

            if (array_get($response, 'purchase_units.0.amount.value') !== number_format($order->order_total, 2, '.', '')) {
                throw new ApplicationException('Payment amount does not match order total');
            }

            if (array_get($response, 'intent') === 'CAPTURE') {
                $response = $this->createClient()->captureOrder($token);

                if ($response->json('purchase_units.0.payments.captures.0.status') === 'COMPLETED') {
                    $order->logPaymentAttempt('Payment successful', 1, request()->input(), $response->json(), true);
                    $order->updateOrderStatus($paymentMethod->order_status, ['notify' => false]);
                    $order->markAsPaymentProcessed();
                }
            } elseif (array_get($response, 'intent') === 'AUTHORIZE') {
                $response = $this->createClient()->authorizeOrder($token);

                if ($response->json('purchase_units.0.payments.authorizations.0.status') === 'CREATED') {
                    $order->logPaymentAttempt('Payment authorized', 1, request()->input(), $response->json());
                    $order->updateOrderStatus($paymentMethod->order_status, ['notify' => false]);
                    $order->markAsPaymentProcessed();
                }
            }

            return Redirect::to(page_url($redirectPage, [
                'id' => $order->getKey(),
                'hash' => $order->hash,
            ]));
        } catch (Exception $ex) {
            $order?->logPaymentAttempt('Payment error -> '.$ex->getMessage(), 0, [], $ex->getTrace());
            flash()->warning($ex->getMessage())->important();
        }

        return Redirect::to(page_url($cancelPage));
    }

    public function processCancelUrl($params)
    {
        $hash = $params[0] ?? null;
        $redirectPage = $this->getRedirectPageInput('redirect');

        throw_unless(
            $order = $this->createOrderModel()->whereHash($hash)->first(),
            new ApplicationException('No order found'),
        );

        throw_if(
            !($paymentMethod = $order->payment_method) || !$paymentMethod->getGatewayObject() instanceof PaypalExpress,
            new ApplicationException('No valid payment method found'),
        );

        $order->logPaymentAttempt('Payment canceled by customer', 0, [], request()->input());

        return Redirect::to(page_url($redirectPage));
    }

    #[Override]
    public function processRefundForm($data, $order, $paymentLog): void
    {
        throw_if(
            !is_null($paymentLog->refunded_at) || !is_array($paymentLog->response),
            new ApplicationException('Nothing to refund'),
        );

        throw_if(
            array_get($paymentLog->response, 'purchase_units.0.payments.captures.0.status') !== 'COMPLETED',
            new ApplicationException('No charge to refund'),
        );

        throw_unless(
            $paymentId = array_get($paymentLog->response, 'purchase_units.0.payments.captures.0.id'),
            new ApplicationException('Missing payment ID'),
        );

        $fields = $this->getPaymentRefundFields($order, $data);

        try {
            $response = $this->createClient()->refundPayment($paymentId, $fields);

            $message = sprintf('Payment %s refund processed -> (%s: %s)',
                $paymentId, array_get($data, 'refund_type'), $response->json('id'),
            );

            $order->logPaymentAttempt($message, 1, $fields, $response->json());
            $paymentLog->markAsRefundProcessed($this->getRefundAmount($order, $data));
        } catch (Exception $ex) {
            $order->logPaymentAttempt('Refund failed -> '.$ex->getMessage(), 0, $fields, []);

            throw new ApplicationException('Refund failed', $ex->getCode(), $ex);
        }
    }

    protected function createClient(): PayPalClient
    {
        $client = resolve(PayPalClient::class);
        if ($this->usesConnectedAccount()) {
            $client->setClientId($this->connectionData('client_id'));
            $client->setClientSecret($this->connectionData('client_secret'));
        } else {
            $client->setClientId($this->getApiUsername());
            $client->setClientSecret($this->getApiPassword());
        }

        $client->setSandbox($this->isSandboxMode());

        $this->fireSystemEvent('payregister.paypalexpress.extendGateway', [$client]);

        return $client;
    }

    protected function getPaymentFormFields($order, $data = []): array
    {
        $currencyCode = currency()->getUserCurrency();

        $cancelUrl = $this->makeEntryPointUrl('paypal_cancel_url').'/'.$order->hash;
        $returnUrl = $this->makeEntryPointUrl('paypal_return_url').'/'.$order->hash;
        $returnUrl .= '?redirect='.array_get($data, 'successPage').'&cancel='.array_get($data, 'cancelPage');

        $fields = [
            'intent' => $this->getTransactionMode(),
            'application_context' => [
                'brand_name' => setting('site_name'),
            ],
            'purchase_units' => [],
        ];

        $fields['payment_source']['paypal'] = [
            'email_address' => $order->email,
            'experience_context' => [
                'landing_page' => 'LOGIN',
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl.'?redirect='.array_get($data, 'cancelPage'),
            ],
        ];

        $fields['purchase_units'][] = [
            'reference_id' => $order->hash,
            'custom_id' => $order->getKey(),
            'amount' => [
                'currency_code' => $currencyCode,
                'value' => number_format($order->order_total, 2, '.', ''),
            ],
        ];

        $this->fireSystemEvent('payregister.paypalexpress.extendFields', [&$fields, $order, $data]);

        $fields['purchase_units'][0]['amount'] = $this->withItemTotal(
            $fields['purchase_units'][0]['amount'],
            $currencyCode,
            $order->totals()->where('code', 'subtotal')->value('value'),
        );

        return $fields;
    }

    /**
     * Listeners may add an amount breakdown. When they do, item_total has to be the order subtotal.
     *
     * @param array<string, mixed> $amount
     */
    protected function withItemTotal(array $amount, string $currencyCode, mixed $subtotal): array
    {
        if (!isset($amount['breakdown']) || !is_array($amount['breakdown'])) {
            return $amount;
        }

        $amount['breakdown']['item_total'] = [
            'currency_code' => $currencyCode,
            'value' => number_format((float)$subtotal, 2, '.', ''),
        ];

        return $amount;
    }

    protected function getPaymentRefundFields($order, $data): array
    {
        $refundAmount = $this->getRefundAmount($order, $data);

        throw_if($refundAmount > $order->order_total, new ApplicationException(
            'Refund amount should be be less than or equal to the order total',
        ));

        $fields = [
            'note_to_payer' => array_get($data, 'refund_reason'),
            'invoice_id' => $order->getKey(),
            'amount' => [
                'currency_code' => currency()->getUserCurrency(),
                'value' => number_format($refundAmount, 2, '.', ''),
            ],
        ];

        $eventResult = $this->fireSystemEvent('payregister.paypalexpress.extendRefundFields', [$fields, $order, $data], false);
        if (is_array($eventResult) && array_filter($eventResult)) {
            return array_merge($fields, ...$eventResult);
        }

        return $fields;
    }
}
