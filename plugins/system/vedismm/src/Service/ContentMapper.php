<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Service;

use VediSMM\Joomla\Domain\DraftInput;

final class ContentMapper
{
    /** @param array<string,mixed> $article @param array<string,array<int,mixed>> $targets */
    public static function fromArticle(array $article, array $targets): DraftInput
    {
        return new DraftInput(
            (string) ($article['title'] ?? ''),
            trim((string) ($article['introtext'] ?? '') . ' ' . (string) ($article['fulltext'] ?? '')),
            is_string($article['url'] ?? null) ? $article['url'] : null,
            $targets['account_ids'] ?? [],
            $targets['group_ids'] ?? [],
            $targets['media_ids'] ?? []
        );
    }
}
