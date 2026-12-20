<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Classes;

use Exception;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\PayRegister\Classes\ConnectBroker;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('builds the broker authorize url for a provider', function(): void {
    $url = (new ConnectBroker)->authorizeUrl('stripe', ['redirect' => 'https://example.com/back', 'scope' => 'read_write']);

    expect($url)->toBe('https://tastyigniter.com/connect/authorize/stripe?redirect=https%3A%2F%2Fexample.com%2Fback&scope=read_write');
});

it('exchanges an authorization code for tokens', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/token/stripe' => Http::response(['access_token' => 'sk_live_token', 'stripe_user_id' => 'acct_1']),
    ]);

    $payload = (new ConnectBroker)->exchangeCode('stripe', 'ac_123');

    expect($payload)->toBe(['access_token' => 'sk_live_token', 'stripe_user_id' => 'acct_1']);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://tastyigniter.com/connect/token/stripe'
        && $request->data() === ['code' => 'ac_123']);
});

it('throws the broker error message when the code exchange fails', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/token/square' => Http::response(['error_message' => 'Code expired'], 400),
    ]);

    expect(fn(): array => (new ConnectBroker)->exchangeCode('square', 'bad'))
        ->toThrow(ApplicationException::class, 'Code expired');
});

it('throws a generic error when the code exchange returns no token', function(mixed $body): void {
    Http::fake([
        'https://tastyigniter.com/connect/token/square' => Http::response($body, 500),
    ]);

    expect(fn(): array => (new ConnectBroker)->exchangeCode('square', 'bad'))
        ->toThrow(ApplicationException::class, lang('igniter.payregister::default.alert_connect_failed'));
})->with([
    'empty body' => [''],
    'no token or error' => [['token_type' => 'bearer']],
]);

it('refreshes a token through the broker', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/token/square' => Http::response(['access_token' => 'new_token', 'expires_in' => 3600]),
    ]);

    $payload = (new ConnectBroker)->refreshToken('square', 'refresh_1', ['merchant_id' => 'M1']);

    expect($payload)->toBe(['access_token' => 'new_token', 'expires_in' => 3600]);
    Http::assertSent(fn(Request $request): bool => $request->data() === [
        'merchant_id' => 'M1',
        'grant_type' => 'refresh_token',
        'refresh_token' => 'refresh_1',
    ]);
});

it('returns null when the token refresh fails', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/token/square' => Http::response(['error_message' => 'Revoked'], 400),
    ]);

    expect((new ConnectBroker)->refreshToken('square', 'refresh_1'))->toBeNull();
});

it('returns null when the token refresh request errors', function(): void {
    Http::fake(fn(): never => throw new Exception('Connection refused'));

    expect((new ConnectBroker)->refreshToken('square', 'refresh_1'))->toBeNull();
});

it('revokes a token through the broker', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/revoke/mollie' => Http::response([]),
    ]);

    expect((new ConnectBroker)->revokeToken('mollie', 'token_1'))->toBeTrue();
    Http::assertSent(fn(Request $request): bool => $request->data() === ['token' => 'token_1']);
});

it('returns false when the token revoke fails', function(): void {
    Http::fake([
        'https://tastyigniter.com/connect/revoke/mollie' => Http::response([], 500),
    ]);

    expect((new ConnectBroker)->revokeToken('mollie', 'token_1'))->toBeFalse();
});

it('returns false when the token revoke request errors', function(): void {
    Http::fake(fn(): never => throw new Exception('Connection refused'));

    expect((new ConnectBroker)->revokeToken('mollie', 'token_1'))->toBeFalse();
});
