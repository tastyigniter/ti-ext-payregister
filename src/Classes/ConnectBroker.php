<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Classes;

use Igniter\Flame\Exception\ApplicationException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to the TastyIgniter OAuth broker, which holds each provider's client secret.
 * Only the resulting tokens are stored on this site.
 */
class ConnectBroker
{
    public const string ENDPOINT = 'https://tastyigniter.com/connect/';

    public function authorizeUrl(string $provider, array $params): string
    {
        return static::ENDPOINT.'authorize/'.$provider.'?'.http_build_query($params);
    }

    /**
     * Redeems the one-time code the broker sent back with the merchant for the provider's
     * credentials. The broker answers with error_message, not an HTTP error, when it fails.
     */
    public function exchangeCode(string $provider, string $code, array $params = []): array
    {
        $payload = Http::asJson()->post(static::ENDPOINT.'token/'.$provider, array_merge($params, ['code' => $code]))->json();

        if (!is_array($payload) || $payload === [] || array_key_exists('error_message', $payload)) {
            $message = is_array($payload) ? (string)array_get($payload, 'error_message') : '';

            throw new ApplicationException($message !== '' ? $message : lang('igniter.payregister::default.alert_connect_failed'));
        }

        return $payload;
    }

    /**
     * Returns the refreshed token payload, or null when the broker could not refresh it.
     */
    public function refreshToken(string $provider, string $refreshToken, array $params = []): ?array
    {
        try {
            $response = Http::asJson()->post(static::ENDPOINT.'token/'.$provider, array_merge($params, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]));

            return $response->successful() && $response->json('access_token') ? (array)$response->json() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Returns false when the provider could not be told, so the merchant can remove access themselves.
     */
    public function revokeToken(string $provider, string $token): bool
    {
        try {
            return Http::asJson()->post(static::ENDPOINT.'revoke/'.$provider, ['token' => $token])->json('success') === true;
        } catch (Throwable) {
            return false;
        }
    }
}
