<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Payments;

use Exception;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\ConnectBroker;
use Igniter\PayRegister\Classes\PayPalClient;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Payments\Mollie;
use Igniter\PayRegister\Payments\PaypalExpress;
use Igniter\PayRegister\Payments\Square;
use Igniter\PayRegister\Payments\Stripe;
use Igniter\User\Models\Customer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mollie\Api\EndpointCollection\PaymentEndpointCollection as PaymentEndpoint;
use Mollie\Api\EndpointCollection\ProfileEndpointCollection as ProfileEndpoint;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment as MolliePayment;
use Mollie\Api\Resources\Profile;
use Mollie\Api\Resources\ProfileCollection;
use Square\Locations\LocationsClient;
use Square\SquareClient;
use Square\Types\ListLocationsResponse;
use Square\Types\Location;

function connectedGatewayPayment(string $class, array $settings, array $connection = ['access_token' => 'connected_token']): Payment
{
    $payment = Payment::factory()->create(['class_name' => $class]);
    foreach ($settings as $key => $value) {
        $payment->{$key} = $value;
    }

    $payment->connection_data = $connection;

    return $payment;
}

//
// Stripe
//

it('uses the connected stripe account keys in live mode', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, [
        'transaction_mode' => 'live',
        'live_secret_key' => 'sk_live_manual',
        'live_publishable_key' => 'pk_live_manual',
    ], [
        'access_token' => 'sk_live_connected',
        'stripe_publishable_key' => 'pk_live_connected',
        'stripe_user_id' => 'acct_123',
    ]);
    $stripe = new Stripe($payment);

    expect($stripe->connectProvider())->toBe('stripe')
        ->and($stripe->isLiveMode())->toBeTrue()
        ->and($stripe->getSecretKey())->toBe('sk_live_connected')
        ->and($stripe->getPublishableKey())->toBe('pk_live_connected')
        ->and($stripe->connectedAccountId())->toBe('acct_123');
});

it('falls back to the manual stripe publishable key when the connection has none', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, [
        'transaction_mode' => 'live',
        'live_publishable_key' => 'pk_live_manual',
    ]);

    expect((new Stripe($payment))->getPublishableKey())->toBe('pk_live_manual');
});

it('uses the connected stripe account even when the stored mode is test', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, [
        'transaction_mode' => 'test',
        'test_secret_key' => 'sk_test_manual',
        'test_webhook_secret' => 'whsec_test',
        'live_webhook_secret' => 'whsec_live',
    ]);
    $stripe = new Stripe($payment);

    expect($stripe->isTestMode())->toBeFalse()
        ->and($stripe->isLiveMode())->toBeTrue()
        ->and($stripe->getSecretKey())->toBe('connected_token')
        ->and($stripe->getWebhookSecret())->toBe('whsec_live');
});

it('verifies forwarded stripe webhooks with the connection secret', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, [
        'transaction_mode' => 'test',
        'live_webhook_secret' => 'whsec_manual',
    ], [
        'access_token' => 'connected_token',
        'webhook_secret' => 'whsec_broker',
    ]);

    expect((new Stripe($payment))->getWebhookSecret())->toBe('whsec_broker');
});

it('keeps the manual stripe webhook secret when the connection has none', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, ['live_webhook_secret' => 'whsec_manual']);

    expect((new Stripe($payment))->getWebhookSecret())->toBe('whsec_manual');
});

it('sends the stripe webhook url with the code exchange and keeps the webhook secret', function(): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => Stripe::class])->getKey());
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('exchangeCode')
        ->with('stripe', 'ac_123', ['webhook_url' => url('ti_payregister/stripe_webhook/handle')])
        ->once()
        ->andReturn(['access_token' => 'connected_token', 'webhook_secret' => 'whsec_broker']);
    app()->instance(ConnectBroker::class, $broker);

    (new Stripe($payment))->exchangeConnectCode('ac_123');

    expect(Payment::find($payment->getKey())->connection_data)
        ->toBe(['access_token' => 'connected_token', 'webhook_secret' => 'whsec_broker']);
});

it('hides the stripe mode, keys and webhook secrets once connected with a webhook secret', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, ['transaction_mode' => 'live', 'live_secret_key' => 'sk_live_manual'], [
        'access_token' => 'connected_token',
        'webhook_secret' => 'whsec_broker',
    ]);
    $fields = (new Stripe($payment))->getConfigFields();

    foreach (['transaction_mode', 'live_publishable_key', 'live_secret_key', 'test_publishable_key', 'test_secret_key', 'live_webhook_secret', 'test_webhook_secret'] as $name) {
        expect($fields[$name]['cssClass'])->toBe('d-none connect-manual-field');
    }

    expect($fields['transaction_type'])->not->toHaveKey('cssClass');
});

it('keeps both stripe webhook secrets visible when the connection has no webhook secret', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, ['transaction_mode' => 'live']);
    $fields = (new Stripe($payment))->getConfigFields();

    expect($fields['live_secret_key']['cssClass'])->toBe('d-none connect-manual-field')
        ->and($fields['live_webhook_secret'])->not->toHaveKeys(['trigger', 'cssClass'])
        ->and($fields['test_webhook_secret'])->not->toHaveKeys(['trigger', 'cssClass']);
});

//
// Square
//

it('uses the connected square merchant in live mode', function(): void {
    $payment = connectedGatewayPayment(Square::class, [
        'transaction_mode' => 'live',
        'live_app_id' => 'manual_app',
        'live_access_token' => 'manual_token',
    ], [
        'access_token' => 'connected_token',
        'merchant_id' => 'MERCHANT_1',
        'application_id' => 'broker_app',
    ]);
    $square = new Square($payment);

    expect($square->connectProvider())->toBe('square')
        ->and($square->isLiveMode())->toBeTrue()
        ->and($square->connectScopes())->toContain('PAYMENTS_WRITE', 'CUSTOMERS_WRITE')
        ->and($square->connectAuthorizeUrl('https://example.com/token'))->toContain('scope=MERCHANT_PROFILE_READ+PAYMENTS_READ+PAYMENTS_WRITE')
        ->and($square->getAppId())->toBe('broker_app')
        ->and($square->getAccessToken())->toBe('connected_token')
        ->and($square->connectedAccountId())->toBe('MERCHANT_1');

    $rules = collect($square->getConfigRules())->keyBy(0);
    expect($rules['live_access_token'][2])->toBe('nullable|string')
        ->and($rules['live_app_id'][2])->toBe('nullable|string');
});

it('keeps the manual square app id when the connection has no application id', function(): void {
    $payment = connectedGatewayPayment(Square::class, [
        'transaction_mode' => 'live',
        'live_app_id' => 'manual_app',
    ]);

    expect((new Square($payment))->getAppId())->toBe('manual_app');
});

it('uses the connected square merchant even when the stored mode is test', function(): void {
    $payment = connectedGatewayPayment(Square::class, [
        'transaction_mode' => 'test',
        'test_access_token' => 'manual_test_token',
        'test_location_id' => 'test_location',
        'live_location_id' => 'live_location',
    ]);
    $square = new Square($payment);

    expect($square->isTestMode())->toBeFalse()
        ->and($square->getAccessToken())->toBe('connected_token')
        ->and($square->getLocationId())->toBe('live_location');
});

it('shows the square live location as a required dropdown once connected', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'test']);
    $square = new Square($payment);

    $fields = $square->getConfigFields();
    $rules = collect($square->getConfigRules());

    expect($fields['live_location_id']['type'])->toBe('select')
        ->and($fields['live_location_id']['label'])->toBe('lang:igniter.payregister::default.square.label_live_location_id')
        ->and($fields['live_location_id'])->not->toHaveKeys(['trigger', 'cssClass'])
        ->and($fields['test_location_id']['cssClass'])->toBe('d-none connect-manual-field')
        ->and($rules->where(0, 'live_location_id')->pluck(2)->all())->toBe(['required|string']);
});

it('keeps the square live location as a text field when not connected', function(): void {
    $payment = Payment::factory()->create(['class_name' => Square::class]);

    expect((new Square($payment))->getConfigFields()['live_location_id']['type'])->toBe('text');
});

it('lists the active locations of the connected square merchant', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'live']);
    $locations = Mockery::mock(LocationsClient::class);
    $locations->shouldReceive('list')->andReturn(new ListLocationsResponse([
        'locations' => [
            new Location(['id' => 'L1', 'name' => 'Main Street', 'status' => 'ACTIVE']),
            new Location(['id' => 'L2', 'name' => 'Closed Branch', 'status' => 'INACTIVE']),
        ],
    ]));
    $client = Mockery::mock(SquareClient::class);
    $client->locations = $locations;
    $square = Mockery::mock(Square::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $square->__construct($payment);
    $square->shouldReceive('createConnectedClient')->andReturn($client);

    expect($square->getLiveLocationIdOptions())->toBe(['L1' => 'Main Street']);
});

it('lists no square locations when the merchant has none', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'live']);
    $locations = Mockery::mock(LocationsClient::class);
    $locations->shouldReceive('list')->andReturn(new ListLocationsResponse([]));
    $client = Mockery::mock(SquareClient::class);
    $client->locations = $locations;
    $square = Mockery::mock(Square::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $square->__construct($payment);
    $square->shouldReceive('createConnectedClient')->andReturn($client);

    expect($square->getLiveLocationIdOptions())->toBe([]);
});

it('lists no square locations when the api call fails', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'live']);
    $square = Mockery::mock(Square::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $square->__construct($payment);
    $square->shouldReceive('createConnectedClient')->andThrow(new Exception('Unauthorized'));

    expect($square->getLiveLocationIdOptions())->toBe([]);
});

//
// Mollie
//

it('lists the website profiles of the connected mollie organization', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'test'], [
        'access_token' => 'access_connected',
        'organization_id' => 'org_1',
    ]);
    $client = Mockery::mock(MollieApiClient::class)->makePartial();
    $profile = Mockery::mock(Profile::class);
    $profile->id = 'pfl_1';
    $profile->name = 'Main website';
    $profiles = Mockery::mock(ProfileEndpoint::class);
    $profiles->shouldReceive('page')->andReturn(new ProfileCollection($client, [$profile]));
    $client->shouldReceive('setAccessToken')->with('access_connected')->once()->andReturnSelf();
    $client->shouldNotReceive('setApiKey');
    $client->profiles = $profiles;
    app()->instance(MollieApiClient::class, $client);
    $mollie = new Mollie($payment);

    expect($mollie->connectProvider())->toBe('mollie')
        ->and($mollie->isLiveMode())->toBeTrue()
        ->and($mollie->getApiKey())->toBeNull()
        ->and($mollie->connectScopes())->toContain('payments.write', 'profiles.read')
        ->and($mollie->connectedAccountId())->toBe('org_1')
        ->and($mollie->getLiveProfileIdOptions())->toBe(['pfl_1' => 'Main website']);
});

it('lists no mollie profiles when the api call fails', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'live']);
    $client = Mockery::mock(MollieApiClient::class)->makePartial();
    $client->shouldReceive('setAccessToken')->andThrow(new Exception('Unauthorized'));
    app()->instance(MollieApiClient::class, $client);

    expect((new Mollie($payment))->getLiveProfileIdOptions())->toBe([]);
});

it('requires a mollie website profile once connected', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'test']);
    $mollie = new Mollie($payment);

    $field = $mollie->getConfigFields()['live_profile_id'];
    $rules = collect($mollie->getConfigRules())->keyBy(0);

    expect($field['type'])->toBe('select')
        ->and($field)->not->toHaveKey('trigger')
        ->and($rules['live_profile_id'][2])->toBe('required|string')
        ->and($rules['live_api_key'][2])->toBe('nullable|string')
        ->and($rules['test_api_key'][2])->toBe('nullable|string')
        ->and($rules['transaction_mode'][2])->toBe('string');
});

it('does not show the mollie website profile when not connected', function(): void {
    $payment = Payment::factory()->create(['class_name' => Mollie::class]);
    $mollie = new Mollie($payment);

    expect($mollie->getConfigFields())->not->toHaveKey('live_profile_id')
        ->and(collect($mollie->getConfigRules())->keyBy(0))->not->toHaveKey('live_profile_id');
});

it('creates mollie payments for the selected website profile when connected', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, [
        'transaction_mode' => 'live',
        'live_profile_id' => 'pfl_1',
    ]);
    $order = Order::factory()
        ->for($payment, 'payment_method')
        ->create(['order_total' => 100]);
    $molliePayment = Mockery::mock(MolliePayment::class);
    $molliePayment->id = 'tr_test123';
    $molliePayment->shouldReceive('isOpen')->andReturn(true);
    $molliePayment->shouldReceive('getCheckoutUrl')->andReturn('http://checkout.url');
    $paymentEndpoint = Mockery::mock(PaymentEndpoint::class);
    $paymentEndpoint->shouldReceive('create')
        ->withArgs(fn(array $fields): bool => $fields['profileId'] === 'pfl_1')
        ->once()
        ->andReturn($molliePayment);
    $client = Mockery::mock(MollieApiClient::class)->makePartial();
    $client->shouldReceive('setAccessToken')->andReturnSelf();
    $client->payments = $paymentEndpoint;
    app()->instance(MollieApiClient::class, $client);

    $response = (new Mollie($payment))->processPaymentForm([], $payment, $order);

    expect($response->getTargetUrl())->toBe('http://checkout.url');
});

it('throws when no mollie website profile is selected while connected', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'live']);
    $order = Order::factory()
        ->for(Customer::factory()->create(), 'customer')
        ->for($payment, 'payment_method')
        ->create(['order_total' => 100]);

    expect(fn() => (new Mollie($payment))->processPaymentForm([], $payment, $order))
        ->toThrow(ApplicationException::class, lang('igniter.payregister::default.alert_missing_profile_id'));
});

//
// PayPal
//

it('sends paypal requests with the connected seller credentials in live mode', function(): void {
    $payment = connectedGatewayPayment(PaypalExpress::class, [
        'api_mode' => 'live',
        'api_user' => 'manual-id',
        'api_pass' => 'manual-secret',
    ], [
        'client_id' => 'seller-id',
        'client_secret' => 'seller-secret',
        'merchant_id' => 'PAYER123',
    ]);
    $paypalClient = Mockery::mock(PayPalClient::class)->makePartial();
    $paypalClient->shouldReceive('setClientId')->with('seller-id')->once()->passthru();
    $paypalClient->shouldReceive('setClientSecret')->with('seller-secret')->once()->passthru();
    app()->instance(PayPalClient::class, $paypalClient);
    $paypal = Mockery::mock(PaypalExpress::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $paypal->__construct($payment);

    expect($paypal->createClient())->toBe($paypalClient)
        ->and($paypal->connectProvider())->toBe('paypalfirstparty')
        ->and($paypal->isLiveMode())->toBeTrue()
        ->and($paypal->isConnected())->toBeTrue()
        ->and($paypal->connectedAccountId())->toBe('PAYER123');

    $rules = collect($paypal->getConfigRules())->keyBy(0);
    expect($rules['api_user'][2])->toBe('nullable|string')
        ->and($rules['api_pass'][2])->toBe('nullable|string');
});

it('uses the paypal seller credentials even when the stored mode is sandbox', function(): void {
    $payment = connectedGatewayPayment(PaypalExpress::class, [
        'api_mode' => 'sandbox',
        'api_sandbox_user' => 'sandbox-id',
        'api_sandbox_pass' => 'sandbox-secret',
    ], [
        'client_id' => 'seller-id',
        'client_secret' => 'seller-secret',
    ]);
    $paypalClient = Mockery::mock(PayPalClient::class)->makePartial();
    $paypalClient->shouldReceive('setClientId')->with('seller-id')->once()->passthru();
    $paypalClient->shouldReceive('setClientSecret')->with('seller-secret')->once()->passthru();
    $paypalClient->shouldReceive('setSandbox')->with(false)->once()->passthru();
    app()->instance(PayPalClient::class, $paypalClient);
    $paypal = Mockery::mock(PaypalExpress::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $paypal->__construct($payment);

    expect($paypal->isSandboxMode())->toBeFalse()
        ->and($paypal->createClient())->toBe($paypalClient);

    $fields = $paypal->getConfigFields();
    foreach (['api_mode', 'api_user', 'api_pass', 'api_sandbox_user', 'api_sandbox_pass'] as $name) {
        expect($fields[$name]['cssClass'])->toBe('d-none connect-manual-field');
    }
});

it('is not connected to paypal without seller credentials', function(): void {
    $payment = connectedGatewayPayment(PaypalExpress::class, ['api_mode' => 'live'], ['merchant_id' => 'PAYER123']);

    expect((new PaypalExpress($payment))->isConnected())->toBeFalse();
});

it('forgets the paypal seller credentials on disconnect without calling the broker', function(): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => PaypalExpress::class])->getKey());
    $payment->connection_data = ['client_id' => 'seller-id', 'client_secret' => 'seller-secret'];
    $payment->save();
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldNotReceive('revokeToken');
    app()->instance(ConnectBroker::class, $broker);

    expect((new PaypalExpress($payment))->disconnect())->toBeTrue()
        ->and(Payment::find($payment->getKey())->connection_data)->toBe([]);
});

it('uses a separate cached paypal token for each client id', function(): void {
    Http::fake([
        'https://api-m.paypal.com/v1/oauth2/token' => Http::sequence()
            ->push(['access_token' => 'manual-token', 'expires_in' => 3600])
            ->push(['access_token' => 'seller-token', 'expires_in' => 3600]),
        'https://api-m.paypal.com/v2/checkout/orders/*' => Http::response(['id' => 'ORDER1']),
    ]);

    (new PayPalClient)->setClientId('manual-id')->setClientSecret('manual-secret')->getOrder('ORDER1');
    (new PayPalClient)->setClientId('seller-id')->setClientSecret('seller-secret')->getOrder('ORDER1');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'orders/')
        && $request->header('Authorization') === ['Bearer manual-token']);
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'orders/')
        && $request->header('Authorization') === ['Bearer seller-token']);
});

it('creates the square client for the connected live merchant', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'test']);
    $square = Mockery::mock(Square::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $square->__construct($payment);

    expect($square->createConnectedClient())->toBeInstanceOf(SquareClient::class);
});

it('revokes the square access token on disconnect', function(): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => Square::class])->getKey());
    $payment->connection_data = ['access_token' => 'access', 'refresh_token' => 'refresh'];
    $payment->save();
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('revokeToken')->with('square', 'access')->once()->andReturnTrue();
    app()->instance(ConnectBroker::class, $broker);

    expect((new Square($payment))->disconnect())->toBeTrue();
});

it('authenticates mollie payments with the connected access token in live mode', function(): void {
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'live']);
    $client = Mockery::mock(MollieApiClient::class)->makePartial();
    $client->shouldReceive('setAccessToken')->with('connected_token')->once()->andReturnSelf();
    $client->shouldNotReceive('setApiKey');
    app()->instance(MollieApiClient::class, $client);
    $mollie = Mockery::mock(Mollie::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $mollie->__construct($payment);

    expect($mollie->createClient())->toBe($client);
});
