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
    private function request(string $path, array $headers, array $body): array
    {
        try {
            $response = ($this->transport)([
                'method' => 'POST',
                'path' => $path,
                'headers' => ['Authorization' => 'Bearer ' . $this->token, 'Content-Type' => 'application/json'] + $headers,
                'body' => $body,
            ]);
        } catch (Throwable $exception) {
            $redacted = (string) preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', str_replace($this->token, '[redacted]', $exception->getMessage()));
            throw new RuntimeException('vedismm_api_error: ' . $redacted, 0, $exception);
        }

        return [
            'headers' => is_array($response['headers'] ?? null) ? $response['headers'] : [],
            'body' => is_array($response['body'] ?? null) ? $response['body'] : [],
        ];
    }
}
