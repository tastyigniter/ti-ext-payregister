<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Concerns;

use Igniter\PayRegister\Classes\ConnectBroker;

trait WithConnectedAccount
{
    /** The provider name the broker knows, e.g. stripe. */
    abstract public function connectProvider(): string;

    /** Whether the gateway is in live mode; always true while connected. */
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

    /**
     * Fields for entering the provider keys manually. They are hidden, with the mode field,
     * while connected and on new installs until the merchant chooses to connect manually.
     */
    abstract protected function manualFields(): array;

    /** The field that switches between live and test mode. */
    protected function modeField(): string
    {
        return 'transaction_mode';
    }

    /** Field config to add or change once connected. */
    protected function connectedFieldOverrides(): array
    {
        return [];
    }

    /** Extra parameters sent with the code exchange, such as where to forward webhooks. */
    protected function connectExchangeParams(): array
    {
        return [];
    }

    /** Validation rules to add once connected, replacing any rule for the same field. */
    protected function connectedRules(): array
    {
        return [];
    }

    /** The stored credential that means the account is connected. */
    protected function connectionCredentialKey(): string
    {
        return 'access_token';
    }

    /** The token the broker revokes on disconnect; the broker decides how to use it. */
    protected function connectionRevokeToken(): ?string
    {
        return $this->connectionData('refresh_token') ?: $this->connectionData('access_token');
    }

    public function isConnected(): bool
    {
        return (bool)$this->connectionData($this->connectionCredentialKey());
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

    /** Whether keys were entered manually, as on installs set up before connecting was available. */
    public function hasManualKeys(): bool
    {
        foreach ($this->manualFields() as $field) {
            if (filled($this->model->{$field})) {
                return true;
            }
        }

        return false;
    }

    /** Whether the settings form shows the mode and key fields. */
    public function showsManualFields(): bool
    {
        return !$this->isConnected() && ($this->hasManualKeys() || request()->boolean('connect_manually'));
    }

    public function connectionData(?string $key = null, mixed $default = null): mixed
    {
        return array_get((array)$this->model->connection_data, $key, $default);
    }

    public function connectAuthorizeUrl(string $redirectUrl): string
    {
        $params = ['redirect' => $redirectUrl];
        if ($scopes = $this->connectScopes()) {
            $params['scope'] = implode(' ', $scopes);
        }

        return resolve(ConnectBroker::class)->authorizeUrl($this->connectProvider(), $params);
    }

    public function exchangeConnectCode(string $code): void
    {
        $this->storeConnectionData(
            resolve(ConnectBroker::class)->exchangeCode($this->connectProvider(), $code, $this->connectExchangeParams()),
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
        if ($token = $this->connectionRevokeToken()) {
            $revoked = resolve(ConnectBroker::class)->revokeToken($this->connectProvider(), $token);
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
        if (!$this->showsManualFields()) {
            foreach ($this->hiddenManualFields() as $name) {
                if (isset($fields[$name])) {
                    $fields[$name]['cssClass'] = trim(($fields[$name]['cssClass'] ?? '').' d-none connect-manual-field');
                }
            }
        }

        return $this->isConnected() ? array_merge($fields, $this->connectedFieldOverrides()) : $fields;
    }

    public function getConfigRules()
    {
        $rules = parent::getConfigRules();
        if ($this->showsManualFields()) {
            return $rules;
        }

        // Hidden fields can't be filled in, so they are never required
        $hiddenFields = $this->hiddenManualFields();
        foreach ($rules as $index => $rule) {
            if (in_array($rule[0] ?? null, $hiddenFields, true)) {
                $rules[$index][2] = implode('|', array_filter(
                    explode('|', (string)$rule[2]),
                    fn(string $part): bool => !str_starts_with($part, 'required'),
                ));
            }
        }

        if (!$this->isConnected()) {
            return $rules;
        }

        $connectedRules = $this->connectedRules();
        $replacedFields = array_column($connectedRules, 0);

        return array_merge(
            array_values(array_filter($rules, fn(array $rule): bool => !in_array($rule[0] ?? null, $replacedFields, true))),
            $connectedRules,
        );
    }

    protected function hiddenManualFields(): array
    {
        return array_merge([$this->modeField()], $this->manualFields());
    }
}
