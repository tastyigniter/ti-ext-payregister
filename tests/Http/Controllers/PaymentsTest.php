<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Http\Controllers;

use Igniter\Admin\Classes\ListColumn;
use Igniter\PayRegister\Classes\PaymentGateways;
use Igniter\PayRegister\Http\Controllers\Payments;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Payments\Cod;
use Igniter\PayRegister\Payments\Stripe;
use Igniter\PayRegister\Tests\Payments\Fixtures\TestPayment;
use Illuminate\Support\Facades\Http;
use Mockery;
use stdClass;

it('loads payments page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.payregister.payments'))
        ->assertOk();
});

it('loads create payment page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit payment page', function(): void {
    $payment = Payment::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk();
});

it('hides the stripe mode and keys behind a connect manually link on a new install', function(): void {
    $payment = Payment::factory()->create(['class_name' => Stripe::class]);

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk()
        ->assertSee('data-connect-manually', false)
        ->assertSee('name="connect_manually"', false)
        ->assertSee('Connect manually')
        ->assertSee('d-none connect-manual-field', false);
});

it('shows the stripe mode and keys without the link when keys were entered manually', function(): void {
    $payment = Payment::factory()->create([
        'class_name' => Stripe::class,
        'data' => ['transaction_mode' => 'test', 'test_secret_key' => 'sk_test_manual'],
    ]);

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk()
        ->assertDontSee('data-connect-manually', false)
        ->assertDontSee('connect-manual-field', false);
});

it('hides the stripe mode and keys without the link once connected', function(): void {
    $payment = Payment::factory()->create(['class_name' => Stripe::class]);
    $payment = Payment::find($payment->getKey());
    $payment->connection_data = ['access_token' => 'tok', 'stripe_user_id' => 'acct_1'];
    $payment->save();

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk()
        ->assertSee('Disconnect')
        ->assertDontSee('data-connect-manually', false)
        ->assertSee('d-none connect-manual-field', false);
});

it('sets icon class to fa-star if record is default', function(): void {
    $payment = Payment::factory()->create([
        'is_default' => 1,
    ]);
    $column = new ListColumn('default', 'Default');
    $column->type = 'button';
    $column->columnName = 'default';

    (new Payments)->listOverrideColumnValue($payment, $column);

    expect($column->iconCssClass)->toBe('fa fa-star');
});

it('sets icon class to fa-star-o if record is not default', function(): void {
    $payment = Payment::factory()->create([
        'is_default' => 0,
    ]);
    $column = new ListColumn('default', 'Default');
    $column->type = 'button';
    $column->columnName = 'default';

    (new Payments)->listOverrideColumnValue($payment, $column);

    expect($column->iconCssClass)->toBe('fa fa-star-o');
});

it('applies gateway class if model does not exist', function(): void {
    $model = Mockery::mock();
    $model->exists = false;
    $model->shouldReceive('applyGatewayClass');

    $extendedModel = (new Payments)->formExtendModel($model);

    expect($extendedModel)->toBe($model);
});

it('does not apply gateway class if model exists', function(): void {
    $model = Mockery::mock(Payment::class);
    $model->exists = true;
    $model->shouldNotReceive('applyGatewayClass');

    $extendedModel = (new Payments)->formExtendModel($model);

    expect($extendedModel)->toBe($model);
});

it('extends form fields before create context', function(): void {
    $model = Mockery::mock(Payment::class);
    $model->shouldReceive('getConfigFields')->andReturn(['field1' => ['label' => 'Field1']]);
    $model->exists = true;

    $form = new stdClass;
    $form->model = $model;
    $form->context = 'create';
    $form->tabs = ['fields' => ['field2' => ['label' => 'Field2']]];

    (new Payments)->formExtendFieldsBefore($form);

    expect($form->tabs['fields'])->toBe(['field2' => ['label' => 'Field2'], 'field1' => ['label' => 'Field1']]);
});

it('extends form fields before non-create context', function(): void {
    $model = Mockery::mock(Payment::class);
    $model->shouldReceive('getConfigFields')->andReturn(['field1' => ['label' => 'Field1']]);
    $model->exists = true;

    $form = new stdClass;
    $form->model = $model;
    $form->context = 'edit';
    $form->tabs = ['fields' => ['field2' => ['label' => 'Field2']]];

    (new Payments)->formExtendFieldsBefore($form);

    expect($form->tabs['fields'])->toBe(['field2' => ['label' => 'Field2'], 'field1' => ['label' => 'Field1']])
        ->and($form->fields['code']['disabled'])->toBeTrue();
});

it('sets a default payment', function(): void {
    $payment = Payment::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.payregister.payments'), [
            'default' => $payment->code,
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSetDefault',
        ]);

    expect(Payment::getDefault()->code)->toBe($payment->code);
});

it('creates payment', function(): void {
    $paymentGateways = Mockery::mock(PaymentGateways::class);
    $paymentGateways->shouldReceive('findGateway')->andReturn([
        'class' => TestPayment::class,
    ]);
    app()->instance(PaymentGateways::class, $paymentGateways);

    actingAsSuperUser()
        ->post(route('igniter.payregister.payments', ['slug' => 'create']), [
            'Payment' => [
                'name' => 'Created Payment',
                'code' => 'test_code',
                'payment' => 'created_payment',
                'description' => 'Created Payment Description',
                'class_name' => TestPayment::class,
                'is_default' => 1,
                'priority' => 1,
                'status' => 1,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Payment::where('name', 'Created Payment')->exists())->toBeTrue();
});

it('validates the payment form when no gateway is chosen', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.payregister.payments', ['slug' => 'create']), [
            'Payment' => [
                'name' => '',
                'code' => '',
                'payment' => '',
                'is_default' => 0,
                'priority' => 1,
                'status' => 1,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertJsonStructure(['X_IGNITER_ERROR_FIELDS' => ['payment', 'name', 'code']]);
});

it('updates payment', function(): void {
    $payment = Payment::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]), [
            'Payment' => [
                'name' => 'Updated Payment',
                'code' => 'updated_payment',
                'description' => 'Updated Payment Description',
                'class_name' => TestPayment::class,
                'priority' => 1,
                'is_default' => 1,
                'status' => 1,
                'test_field' => 'test_value',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Payment::where('name', 'Updated Payment')->exists())->toBeTrue();
});

it('deletes payment', function(): void {
    $payment = Payment::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(Payment::where('code', $payment->code)->exists())->toBeFalse();
});

function connectablePayment(array $connection = []): Payment
{
    $payment = Payment::factory()->create([
        'class_name' => Stripe::class,
        'data' => ['transaction_mode' => 'live'],
    ]);

    if ($connection !== []) {
        $payment = Payment::find($payment->getKey());
        $payment->connection_data = $connection;
        $payment->save();
    }

    return $payment;
}

it('redirects to the oauth broker to connect a payment gateway account', function(): void {
    $payment = connectablePayment();

    $response = actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'connect/'.$payment->code]));

    $state = session('igniter.payregister.connect.'.$payment->code);
    $redirect = admin_url('payments/token/'.$payment->code.'?state=').$state;

    expect($state)->toHaveLength(40);
    $response->assertRedirect('https://tastyigniter.com/connect/authorize/stripe?'.http_build_query([
        'redirect' => $redirect,
        'scope' => 'read_write',
    ]));
});

it('does not connect a payment gateway that does not support it', function(): void {
    $payment = Payment::factory()->create(['class_name' => Cod::class]);

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'connect/'.$payment->code]))
        ->assertSee(lang('igniter.payregister::default.alert_connect_not_supported'));
});

it('does not connect an unknown payment gateway', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'connect']))
        ->assertSee(lang('igniter.payregister::default.alert_connect_not_supported'));
});

it('stores the connected account after the broker redirects back', function(): void {
    $payment = connectablePayment();
    Http::fake([
        'https://tastyigniter.com/connect/token/stripe' => Http::response([
            'access_token' => 'sk_live_connected',
            'stripe_user_id' => 'acct_1',
        ]),
    ]);

    actingAsSuperUser()
        ->withSession(['igniter.payregister.connect.'.$payment->code => 'valid_state'])
        ->get(route('igniter.payregister.payments', ['slug' => 'token/'.$payment->code]).'?state=valid_state&code=ac_123')
        ->assertRedirect(admin_url('payments/edit/'.$payment->code))
        ->assertSessionMissing('igniter.payregister.connect.'.$payment->code);

    expect(Payment::find($payment->getKey())->connection_data)->toBe([
        'access_token' => 'sk_live_connected',
        'stripe_user_id' => 'acct_1',
    ])->and(flash()->messages()->first()->message)->toBe(lang('igniter.payregister::default.alert_connect_success'));
});

it('does not store a connection when the broker callback is invalid', function(array $query, ?string $state, string $message): void {
    $payment = connectablePayment();
    Http::fake([
        'https://tastyigniter.com/connect/token/stripe' => Http::response(['error_message' => 'Code expired'], 400),
    ]);

    actingAsSuperUser()
        ->withSession($state ? ['igniter.payregister.connect.'.$payment->code => $state] : [])
        ->get(route('igniter.payregister.payments', ['slug' => 'token/'.$payment->code]).'?'.http_build_query($query))
        ->assertRedirect(admin_url('payments/edit/'.$payment->code));

    expect(Payment::find($payment->getKey())->connection_data)->toBeNull()
        ->and(flash()->messages()->first()->message)->toBe($message);
})->with([
    'provider error' => [['error_message' => 'Access denied by merchant', 'state' => 's'], 's', 'Access denied by merchant'],
    'no state in session' => [['state' => 's', 'code' => 'ac_123'], null, 'Access denied, invalid state'],
    'state mismatch' => [['state' => 'other', 'code' => 'ac_123'], 's', 'Access denied, invalid state'],
    'missing code' => [['state' => 's'], 's', 'Missing authorization code'],
    'exchange fails' => [['state' => 's', 'code' => 'ac_123'], 's', 'Code expired'],
]);

it('disconnects a connected payment gateway account', function(bool $revoked, string $message): void {
    $payment = connectablePayment(['access_token' => 'sk_live_connected', 'refresh_token' => 'rt']);
    Http::fake([
        'https://tastyigniter.com/connect/revoke/stripe' => Http::response($revoked ? ['success' => true] : ['error_message' => 'Unable to disconnect the Stripe account.']),
    ]);

    actingAsSuperUser()
        ->post(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDisconnect',
        ]);

    expect(Payment::find($payment->getKey())->connection_data)->toBe([])
        ->and(flash()->messages()->first()->message)->toBe(lang($message));
})->with([
    'revoked' => [true, 'igniter.payregister::default.alert_disconnect_success'],
    'not revoked' => [false, 'igniter.payregister::default.alert_disconnect_not_revoked'],
]);

it('loads the edit page of a connected payment gateway', function(): void {
    $payment = connectablePayment(['access_token' => 'sk_live_connected', 'stripe_user_id' => 'acct_1']);

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk()
        ->assertSee('acct_1')
        ->assertSee('onDisconnect');
});

it('shows the connect button on the edit page of a payment gateway that is not connected', function(): void {
    $payment = connectablePayment();

    actingAsSuperUser()
        ->get(route('igniter.payregister.payments', ['slug' => 'edit/'.$payment->code]))
        ->assertOk()
        ->assertSee(admin_url('payments/connect/'.$payment->code));
});
