<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Service;

use Closure;
use RuntimeException;
use Throwable;
use VediSMM\Joomla\Domain\DraftInput;

final class VediSMMGateway
{
    private Closure $transport;

    /** @param callable(array<string,mixed>): array<string,mixed> $transport */
    public function __construct(private readonly string $token, callable $transport)
    {
        $this->transport = Closure::fromCallable($transport);
    }

    /** @return array{headers:array<string,string>,body:array<string,mixed>} */
    public function createDraft(DraftInput $input, string $key): array
    {
        return $this->request('/posts', ['Idempotency-Key' => $key], $input->toArray());
    }

    /** @return array{headers:array<string,string>,body:array<string,mixed>} */
    public function schedule(int $postId, string $etag, string $scheduledAt): array
    {
        return $this->request("/posts/{$postId}/schedule", ['If-Match' => $etag], ['scheduled_at' => $scheduledAt]);
    }

    /** @return array{headers:array<string,string>,body:array<string,mixed>} */
    public function publish(int $postId, int $version, string $key): array
    {
        return $this->request("/posts/{$postId}/publish", ['Idempotency-Key' => $key], ['version' => $version]);
    }

    /** @param array<string,string> $headers @param array<string,mixed> $body @return array{headers:array<string,string>,body:array<string,mixed>} */
    private function request(string $path, array $headers, array $body, string $method = 'POST'): array
    {
        try {
            $response = ($this->transport)([
                'method' => $method,
                'path' => $path,
                'headers' => ['Authorization' => 'Bearer ' . $this->token, 'Content-Type' => 'application/json', 'X-VediSMM-Client' => 'plugin-joomla'] + $headers,
                'body' => $body,
            ]);
        } catch (Throwable) {
            // Transport exceptions may include credentials and raw response bodies.
            throw new RuntimeException('vedismm_api_error');
        }

        self::requireSuccess($response);

        return [
            'headers' => is_array($response['headers'] ?? null) ? $response['headers'] : [],
            'body' => is_array($response['body'] ?? null) ? $response['body'] : [],
        ];
    }

    /** @param array<string,mixed> $response */
    private static function requireSuccess(array $response): void
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];
        $status = (int) ($response['status'] ?? $body['status'] ?? 200);
        if ($status >= 200 && $status < 300) {
            return;
        }

        $message = match (true) {
            ($body['code'] ?? null) === 'inactive_account' =>
                'VediSMM requires attention for a connected social account. Check or reconnect it at https://vedismm.ru/app/accounts.',
            $status === 401 => 'VediSMM rejected the API token. Update it in the integration settings.',
            $status === 429 => 'VediSMM request limit reached. Pause requests and check https://vedismm.ru/app/api.',
            $status === 403 => 'VediSMM denied the operation. Check the API token permissions.',
            ($body['code'] ?? null) === 'provider_unavailable' =>
                'VediSMM could not reach the social network. It is temporarily unavailable.',
            default => "VediSMM rejected the request (HTTP {$status}).",
        };

        throw new RuntimeException($message, $status);
    }

    /** @return array<string,mixed> */
    public function getAudienceReport(int $days = 30, ?int $accountId = null, int $page = 1): array
    {
        if (!in_array($days, [7, 30, 90], true) || $page < 1 || $page > 1000000
            || ($accountId !== null && ($accountId < 1 || $accountId > 9999999999))) {
            throw new \InvalidArgumentException('invalid_audience_filter');
        }
        $path = '/analytics/audience-report?' . http_build_query(['days' => $days, 'page' => $page, 'account_id' => $accountId], '', '&');

        return $this->request($path, [], [], 'GET');
    }
}
