<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Payments;

use Exception;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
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

it('uses the manual stripe test keys while connected', function(): void {
    $payment = connectedGatewayPayment(Stripe::class, [
        'transaction_mode' => 'test',
        'test_secret_key' => 'sk_test_manual',
        'test_publishable_key' => 'pk_test_manual',
    ]);
    $stripe = new Stripe($payment);

    expect($stripe->isLiveMode())->toBeFalse()
        ->and($stripe->getSecretKey())->toBe('sk_test_manual')
        ->and($stripe->getPublishableKey())->toBe('pk_test_manual');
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
    $square = new Square($payment);

    expect($square->getAppId())->toBe('manual_app');

    $rules = collect($square->getConfigRules())->keyBy(0);
    expect($rules['live_access_token'][2])->toBe('nullable|string')
        ->and($rules['live_app_id'][2])->toBe('nullable|required_if:transaction_mode,live|string');
});

it('uses the manual square test token while connected', function(): void {
    $payment = connectedGatewayPayment(Square::class, [
        'transaction_mode' => 'test',
        'test_access_token' => 'manual_test_token',
    ]);

    expect((new Square($payment))->getAccessToken())->toBe('manual_test_token');
});

it('shows the square live location as a dropdown once connected', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'live']);

    $field = (new Square($payment))->getConfigFields()['live_location_id'];

    expect($field['type'])->toBe('select')
        ->and($field['label'])->toBe('lang:igniter.payregister::default.square.label_live_location_id')
        ->and($field['trigger']['condition'])->toBe('value[live]');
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

it('lists the website profiles of the connected mollie organization even in test mode', function(): void {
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
        ->and($mollie->isLiveMode())->toBeFalse()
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
    $payment = connectedGatewayPayment(Mollie::class, ['transaction_mode' => 'live']);
    $mollie = new Mollie($payment);

    $field = $mollie->getConfigFields()['live_profile_id'];
    $rules = collect($mollie->getConfigRules())->keyBy(0);

    expect($field['type'])->toBe('select')
        ->and($rules['live_profile_id'][2])->toBe('nullable|required_if:transaction_mode,live|string')
        ->and($rules['live_api_key'][2])->toBe('nullable|string');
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

it('sends paypal requests with the connected access token in live mode', function(): void {
    $payment = connectedGatewayPayment(PaypalExpress::class, ['api_mode' => 'live'], [
        'access_token' => 'paypal_connected',
        'merchant_id' => 'PAYER123',
    ]);
    $paypalClient = Mockery::mock(PayPalClient::class)->makePartial();
    $paypalClient->shouldReceive('setAccessToken')->with('paypal_connected')->once()->passthru();
    app()->instance(PayPalClient::class, $paypalClient);
    $paypal = Mockery::mock(PaypalExpress::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $paypal->__construct($payment);

    expect($paypal->createClient())->toBe($paypalClient)
        ->and($paypal->connectProvider())->toBe('paypal')
        ->and($paypal->isLiveMode())->toBeTrue()
        ->and($paypal->connectedAccountId())->toBe('PAYER123');

    $rules = collect($paypal->getConfigRules())->keyBy(0);
    expect($rules['api_user'][2])->toBe('nullable|string')
        ->and($rules['api_pass'][2])->toBe('nullable|string');
});

it('uses the paypal sandbox credentials while connected', function(): void {
    $payment = connectedGatewayPayment(PaypalExpress::class, ['api_mode' => 'sandbox']);
    $paypalClient = Mockery::mock(PayPalClient::class)->makePartial();
    $paypalClient->shouldReceive('setAccessToken')->with(null)->once()->passthru();
    app()->instance(PayPalClient::class, $paypalClient);
    $paypal = Mockery::mock(PaypalExpress::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $paypal->__construct($payment);

    expect($paypal->isLiveMode())->toBeFalse()
        ->and($paypal->createClient())->toBe($paypalClient);
});

it('authorizes paypal api calls with a connected access token instead of client credentials', function(): void {
    Http::fake([
        'https://api-m.paypal.com/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1']),
    ]);

    $response = (new PayPalClient)->setAccessToken('paypal_connected')->getOrder('ORDER1');

    expect($response->json('id'))->toBe('ORDER1');
    Http::assertSent(fn(Request $request): bool => $request->header('Authorization') === ['Bearer paypal_connected']);
    Http::assertNotSent(fn(Request $request): bool => str_contains($request->url(), 'oauth2/token'));
});

it('creates the square client for the connected live merchant', function(): void {
    $payment = connectedGatewayPayment(Square::class, ['transaction_mode' => 'test']);
    $square = Mockery::mock(Square::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $square->__construct($payment);

    expect($square->createConnectedClient())->toBeInstanceOf(SquareClient::class);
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
