<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Classes;

use Igniter\Flame\Exception\ApplicationException;
use Illuminate\Support\Facades\Http;

/**
 * Minimal client for the Nano node RPC protocol.
 *
 * @see https://docs.nano.org/commands/rpc-protocol/
 */
class NanoRpcClient
{
    protected ?string $url = null;

    public function setUrl(?string $url): NanoRpcClient
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Returns the confirmed blocks sent to the account that it has not received yet,
     * with at least the given raw amount.
     *
     * @return array<int, array{hash: string, amount: mixed, source: mixed}>
     */
    public function receivable(string $account, string $threshold, int $count = 100): array
    {
        $response = $this->request([
            'action' => 'receivable',
            'account' => $account,
            'count' => (string)$count,
            'threshold' => $threshold,
            'source' => 'true',
        ]);

        // Nodes return an empty string instead of an object when there are no blocks.
        $blocks = [];
        foreach (is_array($response['blocks'] ?? null) ? $response['blocks'] : [] as $hash => $block) {
            $blocks[] = [
                'hash' => (string)$hash,
                'amount' => $block['amount'] ?? null,
                'source' => $block['source'] ?? null,
            ];
        }

        return $blocks;
    }

    /**
     * Returns the most recent receive blocks of the account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function accountHistory(string $account, int $count = 100): array
    {
        $response = $this->request([
            'action' => 'account_history',
            'account' => $account,
            'count' => (string)$count,
        ]);

        return array_values(array_filter(
            is_array($response['history'] ?? null) ? $response['history'] : [],
            fn(mixed $block): bool => is_array($block) && ($block['type'] ?? null) === 'receive',
        ));
    }

    protected function request(array $payload): array
    {
        throw_unless($this->url, new ApplicationException('Nano node RPC URL is not configured'));

        $response = Http::asJson()->acceptJson()->timeout(15)->post($this->url, $payload)->throw()->json();

        throw_unless(is_array($response), new ApplicationException('Invalid response from Nano node'));

        if (isset($response['error'])) {
            throw new ApplicationException('Nano node error: '.$response['error']);
        }

        return $response;
    }
}
