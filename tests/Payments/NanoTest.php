<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Payments;

use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\NanoAmount;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Payments\Nano;
use Igniter\System\Helpers\ValidationHelper;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

beforeEach(function(): void {
    Mail::fake();
    $this->account = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';
    $this->sender = 'nano_1111111111111111111111111111111111111111111111111111hifc8npp';
    $this->payment = Payment::factory()->create([
        'class_name' => Nano::class,
    ]);
    $this->payment->receive_address = $this->account;
    $this->payment->rpc_url = 'http://node.test:7076';
    $this->payment->xno_price = '2';
    $this->nano = new Nano($this->payment);
    $this->order = Order::factory()
        ->for($this->payment, 'payment_method')
        ->create(['order_total' => 10]);
    $this->expectedAmount = NanoAmount::fromFiat(10, '2', $this->order->order_id);
});

function fakeNanoNode(array $receivable = [], array $history = []): void
{
    Http::fake(fn(Request $request) => match ($request['action']) {
        'receivable' => Http::response(['blocks' => $receivable ?: '']),
        'account_history' => Http::response(['account' => test()->account, 'history' => $history ?: '']),
    });
}

it('returns correct payment form view for nano', function(): void {
    expect(Nano::$paymentFormView)->toBe('igniter.payregister::_partials.nano.payment_form');
});

it('returns correct fields config for nano', function(): void {
    expect($this->nano->defineFieldsConfig())->toBe('igniter.payregister::/models/nano');
});

it('returns the amount to pay in raw tagged with the order id', function(): void {
    $amount = $this->nano->getPaymentAmount($this->order);

    expect($amount)->toBe('5000000'.str_pad((string)$this->order->order_id, 24, '0', STR_PAD_LEFT))
        ->and(NanoAmount::tag($amount))->toBe($this->order->order_id)
        ->and($this->nano->getFormattedPaymentAmount($this->order))->toBe(NanoAmount::fromRaw($amount));
});

it('returns the nano payment uri', function(): void {
    expect($this->nano->getPaymentUri($this->order))
        ->toBe('nano:'.$this->account.'?amount='.$this->expectedAmount);
});

it('renders the nano payment form', function(): void {
    $this->payment->applyGatewayClass();
    $html = view(Nano::$paymentFormView, ['paymentMethod' => $this->payment, 'order' => $this->order])->render();

    expect($html)->toContain($this->account)
        ->toContain('nano:'.$this->account.'?amount='.$this->expectedAmount)
        ->toContain(NanoAmount::fromRaw($this->expectedAmount));
});

it('marks the order paid when a matching receivable block exists', function(): void {
    fakeNanoNode(receivable: [
        'HASH1' => ['amount' => $this->expectedAmount, 'source' => $this->sender],
    ]);
    $this->payment->order_status = 2;

    $this->nano->processPaymentForm([], $this->payment, $this->order);

    expect($this->order->fresh()->isPaymentProcessed())->toBeTrue()
        ->and($this->order->fresh()->status_id)->toBe(2);
    $this->assertDatabaseHas('payment_logs', [
        'order_id' => $this->order->order_id,
        'message' => 'Payment successful',
        'is_success' => 1,
        'is_refundable' => 0,
    ]);
    Http::assertSentCount(1);
});

it('marks the order paid when a matching block is in the account history', function(): void {
    fakeNanoNode(history: [
        ['type' => 'receive', 'account' => $this->sender, 'amount' => $this->expectedAmount, 'hash' => 'HASH2', 'confirmed' => 'true'],
    ]);

    $this->nano->processPaymentForm([], $this->payment, $this->order);

    expect($this->order->fresh()->isPaymentProcessed())->toBeTrue();
    Http::assertSentCount(2);
});

it('accepts an overpayment that carries the order tag', function(): void {
    $overpaid = NanoAmount::fromFiat(20, '2', $this->order->order_id);
    fakeNanoNode(history: [
        ['type' => 'receive', 'account' => $this->sender, 'amount' => $overpaid, 'hash' => 'HASH3'],
    ]);

    expect($this->nano->findPaymentBlock($this->account, $this->expectedAmount))->toBe(
        ['type' => 'receive', 'account' => $this->sender, 'amount' => $overpaid, 'hash' => 'HASH3'],
    );
});

it('ignores blocks that do not match the payment', function(array $block): void {
    fakeNanoNode(history: [$block]);

    expect($this->nano->findPaymentBlock($this->account, $this->expectedAmount))->toBeNull();
})->with([
    'another order tag' => fn() => ['type' => 'receive', 'amount' => NanoAmount::fromFiat(10, '2', $this->order->order_id + 1)],
    'underpaid' => fn() => ['type' => 'receive', 'amount' => NanoAmount::fromFiat(9, '2', $this->order->order_id)],
    'untagged round amount' => fn() => ['type' => 'receive', 'amount' => NanoAmount::fromFiat(10, '2')],
    'unconfirmed' => fn() => ['type' => 'receive', 'amount' => $this->expectedAmount, 'confirmed' => 'false'],
    'invalid amount' => fn() => ['type' => 'receive', 'amount' => '5.0'],
    'missing amount' => fn() => ['type' => 'receive'],
]);

it('ignores receivable blocks that do not carry the order tag', function(): void {
    fakeNanoNode(receivable: [
        'HASH1' => ['amount' => NanoAmount::fromFiat(50, '2', 1), 'source' => $this->sender],
    ]);

    expect($this->nano->findPaymentBlock($this->account, $this->expectedAmount))->toBeNull();
});

it('throws and logs when the payment has not been received', function(): void {
    fakeNanoNode();

    expect(fn() => $this->nano->processPaymentForm([], $this->payment, $this->order))
        ->toThrow(ApplicationException::class, lang('igniter.payregister::default.nano.alert_payment_not_received'));

    expect($this->order->fresh()->isPaymentProcessed())->toBeFalse();
    $this->assertDatabaseHas('payment_logs', [
        'order_id' => $this->order->order_id,
        'message' => 'Payment not received',
        'is_success' => 0,
    ]);
});

it('throws and logs when the node cannot be reached', function(): void {
    Http::fake(['http://node.test:7076' => Http::response(['error' => 'Bad account number'])]);

    expect(fn() => $this->nano->processPaymentForm([], $this->payment, $this->order))
        ->toThrow(ApplicationException::class, lang('igniter.payregister::default.nano.alert_node_error'));

    $this->assertDatabaseHas('payment_logs', [
        'order_id' => $this->order->order_id,
        'message' => 'Payment error -> Nano node error: Bad account number',
        'is_success' => 0,
    ]);
});

it('throws if applicable fee validation fails', function(): void {
    $this->payment->order_total = 200;

    expect(fn() => $this->nano->processPaymentForm([], $this->payment, $this->order))
        ->toThrow(ApplicationException::class, 'You need to spend £200.00 or more to pay with');
});

it('validates the nano settings form', function(array $data, bool $passes): void {
    $rules = ValidationHelper::prepareRules($this->nano->getConfigRules());

    expect(Validator::make($data, $rules['rules'])->passes())->toBe($passes);
})->with([
    'valid' => [['receive_address' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', 'rpc_url' => 'http://127.0.0.1:7076', 'xno_price' => '0.85'], true],
    'bad checksum' => [['receive_address' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr4', 'rpc_url' => 'http://127.0.0.1:7076', 'xno_price' => '0.85'], false],
    'missing rpc url' => [['receive_address' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', 'xno_price' => '0.85'], false],
    'zero price' => [['receive_address' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', 'rpc_url' => 'http://127.0.0.1:7076', 'xno_price' => '0'], false],
    'negative price' => [['receive_address' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', 'rpc_url' => 'http://127.0.0.1:7076', 'xno_price' => '-1'], false],
]);
