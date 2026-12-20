<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Concerns;

use Igniter\PayRegister\Classes\ConnectBroker;

/**
 * Lets a merchant connect their provider account through the TastyIgniter OAuth broker.
 * The connection is used in live mode only; test mode keeps using the manual keys.
 */
trait WithConnectedAccount
{
    /** The provider name the broker knows, e.g. stripe. */
    abstract public function connectProvider(): string;

    /** Whether the gateway is in live mode, where the connection replaces the manual keys. */
    abstract public function isLiveMode(): bool;

    public function supportsConnect(): bool
    {
        return true;
    }

    /** Scopes requested when connecting. */
    public function connectScopes(): array
    {
        return [];
    }

    /** Provider fields kept from the token response besides the tokens, e.g. merchant_id. */
    abstract protected function connectionDataKeys(): array;

    /** Live-mode fields the connection replaces, so they are no longer required once connected. */
    abstract protected function connectedFields(): array;

    /** Field config to add or change once connected. */
    protected function connectedFieldOverrides(): array
    {
        return [];
    }

    /** Validation rules to add once connected. */
    protected function connectedRules(): array
    {
        return [];
    }

    public function isConnected(): bool
    {
        return (bool)$this->connectionData('access_token');
    }

    /** The provider's id for the connected account, shown on the settings form. */
    public function connectedAccountId(): ?string
    {
        return $this->connectionData('merchant_id');
    }

    public function usesConnectedAccount(): bool
    {
        return $this->isLiveMode() && $this->isConnected();
    }

    public function connectionData(?string $key = null, mixed $default = null): mixed
    {
        return array_get((array)$this->model->connection_data, $key, $default);
    }

    public function connectAuthorizeUrl(string $redirectUrl): string
    {
        $params = ['redirect' => $redirectUrl];
        if ($scopes = $this->connectScopes()) {
            $params['scope'] = implode(',', $scopes);
        }

        return resolve(ConnectBroker::class)->authorizeUrl($this->connectProvider(), $params);
    }

    public function exchangeConnectCode(string $code): void
    {
        $this->storeConnectionData(
            resolve(ConnectBroker::class)->exchangeCode($this->connectProvider(), $code),
        );
    }

    public function storeConnectionData(array $payload): void
    {
        // expires_in is relative to this response, so it wins over an expires_at kept from an earlier token
        if (isset($payload['expires_in'])) {
            $payload['expires_at'] = now()->addSeconds((int)$payload['expires_in'])->toIso8601String();
        }

        $this->model->connection_data = array_filter(array_only($payload, array_merge(
            ['token_type', 'access_token', 'refresh_token', 'expires_at'],
            $this->connectionDataKeys(),
        )), fn($value): bool => $value !== null);

        $this->model->save();
    }

    /**
     * Revokes the tokens through the broker, then forgets them here.
     * Returns false when the provider could not be told.
     */
    public function disconnect(): bool
    {
        $revoked = true;
        if ($token = $this->connectionData('refresh_token') ?: $this->connectionData('access_token')) {
            $revoked = resolve(ConnectBroker::class)->revokeToken($this->connectProvider(), (string)$token);
        }

        $this->model->connection_data = [];
        $this->model->save();

        return $revoked;
    }

    protected function connectedAccessToken(): string
    {
        $this->ensureFreshToken();

        return (string)$this->connectionData('access_token');
    }

    /** Refresh the access token through the broker when it expires within five minutes. */
    protected function ensureFreshToken(): void
    {
        $expiresAt = $this->connectionData('expires_at');
        $refreshToken = $this->connectionData('refresh_token');
        if (!$refreshToken || !$expiresAt || now()->addMinutes(5)->lt($expiresAt)) {
            return;
        }

        $payload = resolve(ConnectBroker::class)->refreshToken(
            $this->connectProvider(),
            (string)$refreshToken,
            array_only($this->connectionData(), $this->connectionDataKeys()),
        );

        // Keep the current token when the refresh fails; the next API call reports the problem.
        if ($payload) {
            $this->storeConnectionData(array_merge($this->connectionData(), $payload));
        }
    }

    public function getConfigFields()
    {
        $fields = parent::getConfigFields();

        return $this->isConnected() ? array_merge($fields, $this->connectedFieldOverrides()) : $fields;
    }

    public function getConfigRules()
    {
        $rules = parent::getConfigRules();
        if (!$this->isConnected()) {
            return $rules;
        }

        $connectedFields = $this->connectedFields();
        foreach ($rules as $index => $rule) {
            if (in_array($rule[0] ?? null, $connectedFields, true)) {
                $rules[$index][2] = implode('|', array_filter(
                    explode('|', (string)$rule[2]),
                    fn(string $part): bool => !str_starts_with($part, 'required'),
                ));
            }
        }

        return array_merge($rules, $this->connectedRules());
    }
}
