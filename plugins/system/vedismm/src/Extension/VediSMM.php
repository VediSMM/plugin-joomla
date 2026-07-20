<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Extension;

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
}
