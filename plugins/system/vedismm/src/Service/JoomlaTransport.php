<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Service;

use Joomla\CMS\Http\HttpFactory;

final class JoomlaTransport
{
    public function __construct(private readonly string $baseUrl)
    {
    }

    /** @param array<string,mixed> $request @return array<string,mixed> */
    public function __invoke(array $request): array
    {
        $path = '/' . ltrim((string) ($request['path'] ?? ''), '/');
        $body = is_array($request['body'] ?? null) ? $request['body'] : [];
        $headers = is_array($request['headers'] ?? null) ? $request['headers'] : [];
        $http = HttpFactory::getHttp(['follow_location' => false, 'timeout' => 15]);
        $url = rtrim($this->baseUrl, '/') . $path;
        $response = ($request['method'] ?? 'POST') === 'GET'
            ? $http->get($url, $headers)
            : $http->post($url, json_encode($body, JSON_THROW_ON_ERROR), $headers);
        $status = (int) ($response->code ?? 0);

        $decoded = json_decode((string) ($response->body ?? ''), true);

        return [
            'status' => $status,
            'headers' => self::headers($response->headers ?? []),
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }

    /** @return array<string,string> */
    private static function headers(mixed $headers): array
    {
        if (is_object($headers) && method_exists($headers, 'toArray')) {
            $headers = $headers->toArray();
        }
        if (!is_array($headers)) {
            return [];
        }

        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[(string) $name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return $normalized;
    }
}
