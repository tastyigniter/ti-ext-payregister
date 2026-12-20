<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Models\Observers;

use Igniter\PayRegister\Models\Observers\PaymentObserver;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Payments\Stripe;
use Mockery;

it('applies gateway class and merges data attributes on retrieved', function(): void {
    $payment = Mockery::mock(Payment::class)->makePartial();
    $payment->shouldReceive('extendableGet')->with('data')->andReturn(['key' => 'value']);
    $payment->shouldReceive('applyGatewayClass')->once();
    $payment->shouldReceive('getAttributes')->andReturn(['attribute' => 'value']);
    $payment->shouldReceive('setRawAttributes')->with(['key' => 'value', 'attribute' => 'value'])->once();

    $observer = new PaymentObserver;
    $observer->retrieved($payment);
});

it('purges config fields on saving if payment exists', function(): void {
    $payment = Mockery::mock(Payment::class)->makePartial();
    $payment->exists = true;
    $payment->shouldReceive('purgeConfigFields')->andReturn(['purged' => 'data']);
    $payment->shouldReceive('setAttribute')->with('data', ['purged' => 'data'])->once();

    $observer = new PaymentObserver;
    $observer->saving($payment);
});

it('does not purge config fields on saving if payment does not exist', function(): void {
    $payment = Mockery::mock(Payment::class)->makePartial();
    $payment->exists = false;
    $payment->shouldNotReceive('purgeConfigFields');

    $observer = new PaymentObserver;
    $observer->saving($payment);
});

it('merges data attributes back after saving', function(): void {
    $payment = Mockery::mock(Payment::class)->makePartial();
    $payment->shouldReceive('extendableGet')->with('data')->andReturn(['key' => 'value']);
    $payment->shouldReceive('getAttributes')->andReturn(['attribute' => 'value']);
    $payment->shouldReceive('setRawAttributes')->with(['key' => 'value', 'attribute' => 'value'], true)->once();

    $observer = new PaymentObserver;
    $observer->saved($payment);
});

it('keeps the gateway settings on the model after saving', function(): void {
    $payment = Payment::factory()->create([
        'class_name' => Stripe::class,
        'data' => ['transaction_mode' => 'live'],
    ]);
    $payment = Payment::find($payment->getKey());

    $payment->name = 'Renamed';
    $payment->save();

    expect($payment->transaction_mode)->toBe('live');
});
