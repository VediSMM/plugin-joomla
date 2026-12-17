<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Extension;

use VediSMM\Joomla\Service\SubmissionService;

final class VediSMM
{
    public function __construct(private readonly array $params = [])
    {
    }

    public function tokenIsConfigured(): bool
    {
        return is_string($this->params['token'] ?? null) && trim((string) $this->params['token']) !== '';
    }

    public static function sanitizeToken(string $submitted, ?string $existing, bool $remove = false): ?string
    {
        if ($remove) {
            return null;
        }

        $trimmed = trim($submitted);
        return $trimmed === '' ? $existing : $trimmed;
    }

    /** @return array{shorten_links: bool, add_source: bool, vk_message_button?: bool} */
    public function trackingOptions(): array
    {
        $shortenLinks = self::enabled($this->params['shorten_links'] ?? false);

        return [
            ...(self::enabled($this->params['vk_message_button'] ?? false) ? ['vk_message_button' => true] : []),
            'shorten_links' => $shortenLinks,
            'add_source' => $shortenLinks && self::enabled($this->params['add_source'] ?? false),
        ];
    }

    /**
     * @param array<string, mixed> $article
     * @param array<string, array<int, mixed>> $targets
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function submitArticle(SubmissionService $service, array $article, array $targets, array $context): array
    {
        $context['tracking'] = $this->trackingOptions();

        return $service->submit($article, $targets, $context);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public static function sanitizeParams(array $params): array
    {
        $shortenLinks = self::enabled($params['shorten_links'] ?? false);
        if (array_key_exists('vk_message_button', $params)) {
            $params['vk_message_button'] = (int) self::enabled($params['vk_message_button']);
        }
        $params['shorten_links'] = (int) $shortenLinks;
        $params['add_source'] = (int) ($shortenLinks && self::enabled($params['add_source'] ?? false));

        return $params;
    }

    private static function enabled(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }
}
