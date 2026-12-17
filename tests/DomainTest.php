<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'VediSMM\\Joomla\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/../plugins/system/vedismm/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

$passed = 0;
$failed = 0;

function joomla_domain_check(string $name, bool $condition, mixed $detail = null): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ✓ {$name}\n";
        return;
    }
    $failed++;
    echo "  ✗ FAIL: {$name}\n";
    if ($detail !== null) {
        echo '    - ' . json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}

function joomla_domain_finish(): never
{
    global $passed, $failed;
    echo "\n----------------------------------------\n";
    echo "Passed: {$passed}, Failed: {$failed}\n";
    exit($failed > 0 ? 1 : 0);
}

$draftClass = 'VediSMM\\Joomla\\Domain\\DraftInput';
$normalizerClass = 'VediSMM\\Joomla\\Domain\\Normalizer';
$idempotencyClass = 'VediSMM\\Joomla\\Domain\\Idempotency';
$mapperClass = 'VediSMM\\Joomla\\Service\\ContentMapper';
foreach ([$draftClass, $normalizerClass, $idempotencyClass, $mapperClass] as $class) {
    joomla_domain_check("{$class} exists", class_exists($class));
}
if (!class_exists($draftClass) || !class_exists($normalizerClass) || !class_exists($idempotencyClass) || !class_exists($mapperClass)) {
    joomla_domain_finish();
}

$input = new $draftClass(str_repeat('Ж', 220), '<p>Hello&nbsp;<b>Joomla</b></p>', ' HTTPS://Example.Test/a ', ['101', 101, 0], ['201'], [301, 301]);
joomla_domain_check('DraftInput normalizes title, content, URL and IDs',
    mb_strlen($input->title) === 190
    && $input->content === 'Hello Joomla'
    && $input->link === 'https://Example.Test/a'
    && $input->accountIds === [101]
    && $input->groupIds === [201]
    && $input->mediaIds === [301]);
joomla_domain_check('DraftInput legacy construction defaults tracking off',
    $input->toArray()['options']['tracking'] === [
        'shorten_links' => false,
        'add_source' => false,
    ],
    $input->toArray());

$trackedInput = new $draftClass('Tracked', 'Body', 'https://example.test/tracked', [], [], [], true, true);
joomla_domain_check('DraftInput emits explicit booleans only below options.tracking',
    $trackedInput->toArray()['options'] === [
        'tracking' => [
            'shorten_links' => true,
            'add_source' => true,
        ],
    ]
    && !array_key_exists('shorten_links', $trackedInput->toArray())
    && !array_key_exists('add_source', $trackedInput->toArray()),
    $trackedInput->toArray());
joomla_domain_check('Idempotency format is exact',
    $idempotencyClass::forAction('install-abc', 'article', 42, 7, 'draft') === 'cms:install-abc:article:42:7:draft');

$mapped = $mapperClass::fromArticle([
    'id' => 42,
    'title' => '  Joomla &amp; VediSMM  ',
    'introtext' => '<p>Intro&nbsp;text</p>',
    'fulltext' => '<p>Full text</p>',
    'url' => 'https://example.test/article',
], ['account_ids' => ['101', '101'], 'group_ids' => ['201'], 'media_ids' => []]);
joomla_domain_check('Joomla article mapper is pure and deterministic',
    $mapped instanceof $draftClass
    && $mapped->title === 'Joomla & VediSMM'
    && $mapped->content === 'Intro text Full text'
    && $mapped->link === 'https://example.test/article'
    && $mapped->accountIds === [101]
    && $mapped->groupIds === [201]);

$mappedTracking = $mapperClass::fromArticle([], [], [
    'shorten_links' => '1',
    'add_source' => 1,
]);
joomla_domain_check('Joomla mapper accepts only native explicit enabled values',
    $mappedTracking->toArray()['options']['tracking'] === [
        'shorten_links' => true,
        'add_source' => true,
    ]);

$mappedTruthy = $mapperClass::fromArticle([], [], [
    'shorten_links' => 'true',
    'add_source' => 'on',
]);
joomla_domain_check('Joomla mapper rejects generic truthy strings',
    $mappedTruthy->toArray()['options']['tracking'] === [
        'shorten_links' => false,
        'add_source' => false,
    ],
    $mappedTruthy->toArray());

$mappedDependent = $mapperClass::fromArticle([], [], [
    'shorten_links' => '0',
    'add_source' => '1',
]);
joomla_domain_check('Joomla mapper forces source off without shortening',
    $mappedDependent->toArray()['options']['tracking']['add_source'] === false);

$buttonDraft = $mapperClass::fromArticle([], [], ['vk_message_button' => '1'])->toArray();
$plainDraft = $mapperClass::fromArticle([], [], ['vk_message_button' => '0'])->toArray();
joomla_domain_check('VK community button is opt-in, top-level and independent of link tracking',
    ($buttonDraft['vk_message_button'] ?? false) === true && !isset($plainDraft['vk_message_button'])
    && !isset($buttonDraft['options']['tracking']['vk_message_button'])
    && $buttonDraft['options'] === $plainDraft['options']);

joomla_domain_finish();
