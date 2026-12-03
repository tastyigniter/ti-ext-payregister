<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Classes;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\NanoRpcClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function(): void {
    $this->account = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';
    $this->sender = 'nano_1111111111111111111111111111111111111111111111111111hifc8npp';
    $this->client = (new NanoRpcClient)->setUrl('http://node.test:7076');
});

it('returns receivable blocks for an account', function(): void {
    Http::fake([
        'http://node.test:7076' => Http::response([
            'blocks' => [
                'HASH1' => ['amount' => '6000000000000000000000000000000', 'source' => $this->sender],
            ],
        ]),
    ]);

    expect($this->client->receivable($this->account, '5000000000000000000000000000000'))->toBe([
        ['hash' => 'HASH1', 'amount' => '6000000000000000000000000000000', 'source' => $this->sender],
    ]);

    Http::assertSent(fn(Request $request): bool => $request->data() === [
        'action' => 'receivable',
        'account' => $this->account,
        'count' => '100',
        'threshold' => '5000000000000000000000000000000',
        'source' => 'true',
    ]);
});

it('returns no receivable blocks when the node returns an empty string', function(): void {
    Http::fake(['http://node.test:7076' => Http::response(['blocks' => ''])]);

    expect($this->client->receivable($this->account, '1'))->toBe([]);
});

it('returns receive blocks from the account history', function(): void {
    Http::fake([
        'http://node.test:7076' => Http::response([
            'account' => $this->account,
            'history' => [
                ['type' => 'send', 'account' => $this->sender, 'amount' => '1', 'hash' => 'HASH1'],
                ['type' => 'receive', 'account' => $this->sender, 'amount' => '2', 'hash' => 'HASH2'],
                'invalid',
            ],
        ]),
    ]);

    expect($this->client->accountHistory($this->account, 10))->toBe([
        ['type' => 'receive', 'account' => $this->sender, 'amount' => '2', 'hash' => 'HASH2'],
    ]);

    Http::assertSent(fn(Request $request): bool => $request->data() === [
        'action' => 'account_history',
        'account' => $this->account,
        'count' => '10',
    ]);
});

it('throws when the node returns an error', function(): void {
    Http::fake(['http://node.test:7076' => Http::response(['error' => 'Account not found'])]);

    expect(fn() => $this->client->accountHistory($this->account))
        ->toThrow(ApplicationException::class, 'Nano node error: Account not found');
});

it('throws when the node returns an invalid response', function(): void {
    Http::fake(['http://node.test:7076' => Http::response('not json')]);

    expect(fn() => $this->client->accountHistory($this->account))
        ->toThrow(ApplicationException::class, 'Invalid response from Nano node');
});

it('throws when the node request fails', function(): void {
    Http::fake(['http://node.test:7076' => Http::response([], 500)]);

    expect(fn() => $this->client->receivable($this->account, '1'))->toThrow(RequestException::class);
});

it('throws when the node url is not configured', function(): void {
    expect(fn() => (new NanoRpcClient)->receivable($this->account, '1'))
        ->toThrow(ApplicationException::class, 'Nano node RPC URL is not configured');
});
