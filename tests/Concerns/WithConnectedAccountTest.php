<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Concerns;

use Igniter\PayRegister\Classes\ConnectBroker;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Payments\Mollie;
use Igniter\PayRegister\Payments\PaypalExpress;
use Igniter\PayRegister\Payments\Square;
use Igniter\PayRegister\Payments\Stripe;
use Illuminate\Support\Carbon;
use Mockery;

beforeEach(function(): void {
    $payment = Payment::factory()->create([
        'class_name' => Stripe::class,
        'data' => ['transaction_mode' => 'live'],
    ]);
    // Reload so the gateway class and settings are applied, as when the admin opens the payment
    $this->payment = Payment::find($payment->getKey());
    $this->gateway = new Stripe($this->payment);
});

function connectPayment(array $data): Payment
{
    $payment = test()->payment;
    $payment->connection_data = $data;
    $payment->save();

    return $payment;
}

it('is not connected without an access token', function(): void {
    expect($this->gateway->supportsConnect())->toBeTrue()
        ->and($this->gateway->isConnected())->toBeFalse()
        ->and($this->gateway->usesConnectedAccount())->toBeFalse()
        ->and($this->gateway->connectionData('access_token', 'none'))->toBe('none');
});

it('uses the connected account in live mode only', function(): void {
    connectPayment(['access_token' => 'tok']);

    expect($this->gateway->usesConnectedAccount())->toBeTrue();

    $this->payment->transaction_mode = 'test';

    expect($this->gateway->isConnected())->toBeTrue()
        ->and($this->gateway->usesConnectedAccount())->toBeFalse();
});

it('builds the authorize url with the redirect and scopes', function(): void {
    expect($this->gateway->connectAuthorizeUrl('https://example.com/token'))
        ->toBe('https://tastyigniter.com/connect/authorize/stripe?redirect=https%3A%2F%2Fexample.com%2Ftoken&scope=read_write');
});

it('builds the authorize url without scopes when the gateway requests none', function(): void {
    $payment = Payment::factory()->create(['class_name' => PaypalExpress::class]);

    expect((new PaypalExpress($payment))->connectAuthorizeUrl('https://example.com/token'))
        ->toBe('https://tastyigniter.com/connect/authorize/paypal?redirect=https%3A%2F%2Fexample.com%2Ftoken');
});

it('keeps the provider fields of each gateway from the token response', function(string $class, array $providerFields): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => $class])->getKey());

    (new $class($payment))->storeConnectionData(array_merge(
        ['access_token' => 'tok', 'unexpected' => 'ignored'],
        $providerFields,
    ));

    expect(Payment::find($payment->getKey())->connection_data)
        ->toEqual(array_merge(['access_token' => 'tok'], $providerFields));
})->with([
    'stripe' => [Stripe::class, ['stripe_user_id' => 'acct_1', 'stripe_publishable_key' => 'pk', 'livemode' => true, 'scope' => 'read_write']],
    'square' => [Square::class, ['merchant_id' => 'M1', 'application_id' => 'sq0idp-1']],
    'mollie' => [Mollie::class, ['organization_id' => 'org_1']],
    'paypal' => [PaypalExpress::class, ['merchant_id' => 'PAYER1']],
]);

it('stores the tokens and provider fields from the code exchange', function(): void {
    Carbon::setTestNow('2026-12-20 10:00:00');
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('exchangeCode')->with('stripe', 'ac_123')->andReturn([
        'token_type' => 'bearer',
        'access_token' => 'sk_connected',
        'refresh_token' => 'rt_connected',
        'expires_in' => 3600,
        'stripe_user_id' => 'acct_1',
        'stripe_publishable_key' => 'pk_connected',
        'livemode' => true,
        'scope' => null,
        'unexpected' => 'ignored',
    ]);
    app()->instance(ConnectBroker::class, $broker);

    $this->gateway->exchangeConnectCode('ac_123');

    expect(Payment::find($this->payment->getKey())->connection_data)->toEqual([
        'token_type' => 'bearer',
        'access_token' => 'sk_connected',
        'refresh_token' => 'rt_connected',
        'expires_at' => '2026-12-20T11:00:00+00:00',
        'stripe_user_id' => 'acct_1',
        'stripe_publishable_key' => 'pk_connected',
        'livemode' => true,
    ])->and($this->gateway->usesConnectedAccount())->toBeTrue();
});

it('keeps the expiry time the broker returns', function(): void {
    $this->gateway->storeConnectionData([
        'access_token' => 'tok',
        'expires_at' => '2027-01-01T00:00:00+00:00',
    ]);

    expect($this->gateway->connectionData('expires_at'))->toBe('2027-01-01T00:00:00+00:00');
});

it('revokes the refresh token and forgets the connection on disconnect', function(): void {
    connectPayment(['access_token' => 'tok', 'refresh_token' => 'rt']);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('revokeToken')->with('stripe', 'rt')->once()->andReturnFalse();
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->disconnect())->toBeFalse()
        ->and(Payment::find($this->payment->getKey())->connection_data)->toBe([]);
});

it('revokes the access token when there is no refresh token', function(): void {
    connectPayment(['access_token' => 'tok']);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('revokeToken')->with('stripe', 'tok')->once()->andReturnTrue();
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->disconnect())->toBeTrue();
});

it('disconnects without calling the broker when there is no token', function(): void {
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldNotReceive('revokeToken');
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->disconnect())->toBeTrue();
});

it('does not refresh a token that is not about to expire', function(array $data): void {
    connectPayment($data);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldNotReceive('refreshToken');
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->getSecretKey())->toBe('tok');
})->with([
    'no refresh token' => [['access_token' => 'tok', 'expires_at' => now()->subHour()->toIso8601String()]],
    'no expiry' => [['access_token' => 'tok', 'refresh_token' => 'rt']],
    'expires later' => [['access_token' => 'tok', 'refresh_token' => 'rt', 'expires_at' => now()->addHour()->toIso8601String()]],
]);

it('refreshes a token that expires within five minutes', function(): void {
    Carbon::setTestNow('2026-12-20 10:00:00');
    connectPayment([
        'access_token' => 'old',
        'refresh_token' => 'rt',
        'expires_at' => '2026-12-20T10:04:00+00:00',
        'stripe_user_id' => 'acct_1',
    ]);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('refreshToken')
        ->with('stripe', 'rt', ['stripe_user_id' => 'acct_1'])
        ->once()
        ->andReturn(['access_token' => 'new', 'expires_in' => 3600]);
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->getSecretKey())->toBe('new')
        ->and(Payment::find($this->payment->getKey())->connection_data)->toEqual([
            'access_token' => 'new',
            'refresh_token' => 'rt',
            'expires_at' => '2026-12-20T11:00:00+00:00',
            'stripe_user_id' => 'acct_1',
        ]);
});

it('keeps the current token when the refresh fails', function(): void {
    connectPayment([
        'access_token' => 'old',
        'refresh_token' => 'rt',
        'expires_at' => now()->subMinute()->toIso8601String(),
    ]);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('refreshToken')->once()->andReturnNull();
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->getSecretKey())->toBe('old');
});

it('stops requiring the connected fields once connected', function(): void {
    $rules = collect($this->gateway->getConfigRules())->keyBy(0);
    expect($rules['live_secret_key'][2])->toBe('nullable|required_if:transaction_mode,live|string');

    connectPayment(['access_token' => 'tok']);

    $rules = collect($this->gateway->getConfigRules())->keyBy(0);
    expect($rules['live_secret_key'][2])->toBe('nullable|string')
        ->and($rules['live_publishable_key'][2])->toBe('nullable|string')
        ->and($rules['test_secret_key'][2])->toBe('nullable|required_if:transaction_mode,test|string');
});

it('keeps the connection data when the payment settings are saved', function(): void {
    connectPayment(['access_token' => 'tok']);

    $payment = Payment::find($this->payment->getKey());
    $payment->name = 'Renamed';
    $payment->save();

    expect(Payment::find($this->payment->getKey())->connection_data)->toBe(['access_token' => 'tok']);
});
