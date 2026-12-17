<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Service;

use VediSMM\Joomla\Domain\DraftInput;

final class ContentMapper
{
    /** @param array<string,mixed> $article @param array<string,array<int,mixed>> $targets @param array<string,mixed> $tracking */
    public static function fromArticle(array $article, array $targets, array $tracking = []): DraftInput
    {
        return new DraftInput(
            (string) ($article['title'] ?? ''),
            trim((string) ($article['introtext'] ?? '') . ' ' . (string) ($article['fulltext'] ?? '')),
            is_string($article['url'] ?? null) ? $article['url'] : null,
            $targets['account_ids'] ?? [],
            $targets['group_ids'] ?? [],
            $targets['media_ids'] ?? [],
            self::enabled($tracking['shorten_links'] ?? false),
            self::enabled($tracking['add_source'] ?? false),
            self::enabled($tracking['vk_message_button'] ?? false)
        );
    }

    private static function enabled(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }
}
