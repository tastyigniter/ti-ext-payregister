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

it('always runs a connected gateway in live mode', function(): void {
    expect($this->gateway->usesConnectedAccount())->toBeFalse();

    $this->payment->transaction_mode = 'test';
    connectPayment(['access_token' => 'tok']);

    expect($this->gateway->isLiveMode())->toBeTrue()
        ->and($this->gateway->usesConnectedAccount())->toBeTrue();
});

it('builds the authorize url with the redirect and scopes', function(): void {
    expect($this->gateway->connectAuthorizeUrl('https://example.com/token'))
        ->toBe('https://tastyigniter.com/connect/authorize/stripe?redirect=https%3A%2F%2Fexample.com%2Ftoken&scope=read_write');
});

it('builds the authorize url without scopes when the gateway requests none', function(): void {
    $payment = Payment::factory()->create(['class_name' => PaypalExpress::class]);

    expect((new PaypalExpress($payment))->connectAuthorizeUrl('https://example.com/token'))
        ->toBe('https://tastyigniter.com/connect/authorize/paypalfirstparty?redirect=https%3A%2F%2Fexample.com%2Ftoken');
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
    'paypal' => [PaypalExpress::class, ['client_id' => 'seller-id', 'client_secret' => 'seller-secret', 'merchant_id' => 'PAYER1']],
]);

it('sends no extra parameters with the code exchange by default', function(): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => Mollie::class])->getKey());
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('exchangeCode')->with('mollie', 'code_1', [])->once()->andReturn(['access_token' => 'access_1']);
    app()->instance(ConnectBroker::class, $broker);

    (new Mollie($payment))->exchangeConnectCode('code_1');

    expect(Payment::find($payment->getKey())->connection_data)->toBe(['access_token' => 'access_1']);
});

it('stores the tokens and provider fields from the code exchange', function(): void {
    Carbon::setTestNow('2026-12-20 10:00:00');
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('exchangeCode')->with('stripe', 'ac_123', [
        'webhook_url' => 'http://localhost/ti_payregister/stripe_webhook/handle',
    ])->andReturn([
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

it('revokes the stripe access token and forgets the connection on disconnect', function(): void {
    connectPayment(['access_token' => 'tok', 'refresh_token' => 'rt']);
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('revokeToken')->with('stripe', 'tok')->once()->andReturnFalse();
    app()->instance(ConnectBroker::class, $broker);

    expect($this->gateway->disconnect())->toBeFalse()
        ->and(Payment::find($this->payment->getKey())->connection_data)->toBe([]);
});

it('revokes the refresh token, or the access token without one, by default', function(array $connection, string $token): void {
    $payment = Payment::find(Payment::factory()->create(['class_name' => Mollie::class])->getKey());
    $payment->connection_data = $connection;
    $payment->save();
    $broker = Mockery::mock(ConnectBroker::class);
    $broker->shouldReceive('revokeToken')->with('mollie', $token)->once()->andReturnTrue();
    app()->instance(ConnectBroker::class, $broker);

    expect((new Mollie($payment))->disconnect())->toBeTrue();
})->with([
    'refresh token' => [['access_token' => 'access', 'refresh_token' => 'refresh'], 'refresh'],
    'access token only' => [['access_token' => 'access'], 'access'],
]);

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

it('shows the mode and key fields when keys were entered manually', function(): void {
    $this->payment->live_secret_key = 'sk_live_manual';

    $fields = $this->gateway->getConfigFields();
    $rules = collect($this->gateway->getConfigRules())->keyBy(0);

    expect($this->gateway->hasManualKeys())->toBeTrue()
        ->and($this->gateway->showsManualFields())->toBeTrue()
        ->and($fields['transaction_mode'])->not->toHaveKey('cssClass')
        ->and($fields['live_secret_key'])->not->toHaveKey('cssClass')
        ->and($rules['live_secret_key'][2])->toBe('nullable|required_if:transaction_mode,live|string');
});

it('hides the mode and key fields on a new install', function(): void {
    $fields = $this->gateway->getConfigFields();
    $rules = collect($this->gateway->getConfigRules())->keyBy(0);

    expect($this->gateway->hasManualKeys())->toBeFalse()
        ->and($this->gateway->showsManualFields())->toBeFalse()
        ->and($fields['transaction_mode']['cssClass'])->toBe('d-none connect-manual-field')
        ->and($fields['test_secret_key']['cssClass'])->toBe('d-none connect-manual-field')
        ->and($fields['transaction_type'])->not->toHaveKey('cssClass')
        ->and($rules['transaction_mode'][2])->toBe('string')
        ->and($rules['live_secret_key'][2])->toBe('nullable|string')
        ->and($rules['test_secret_key'][2])->toBe('nullable|string');
});

it('requires the keys once the merchant chooses to connect manually', function(): void {
    request()->merge(['connect_manually' => '1']);

    $fields = $this->gateway->getConfigFields();
    $rules = collect($this->gateway->getConfigRules())->keyBy(0);

    expect($this->gateway->showsManualFields())->toBeTrue()
        ->and($fields['test_secret_key'])->not->toHaveKey('cssClass')
        ->and($rules['test_secret_key'][2])->toBe('nullable|required_if:transaction_mode,test|string');
});

it('hides the mode and key fields and stops requiring them once connected', function(): void {
    $this->payment->live_secret_key = 'sk_live_manual';
    request()->merge(['connect_manually' => '1']);
    connectPayment(['access_token' => 'tok']);

    $fields = $this->gateway->getConfigFields();
    $rules = collect($this->gateway->getConfigRules())->keyBy(0);

    expect($this->gateway->showsManualFields())->toBeFalse()
        ->and($fields['live_secret_key']['cssClass'])->toBe('d-none connect-manual-field')
        ->and($rules['live_secret_key'][2])->toBe('nullable|string')
        ->and($rules['live_publishable_key'][2])->toBe('nullable|string')
        ->and($rules['test_secret_key'][2])->toBe('nullable|string');
});

it('keeps the connection data when the payment settings are saved', function(): void {
    connectPayment(['access_token' => 'tok']);

    $payment = Payment::find($this->payment->getKey());
    $payment->name = 'Renamed';
    $payment->save();

    expect(Payment::find($this->payment->getKey())->connection_data)->toBe(['access_token' => 'tok']);
});
