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

function joomla_submission_check(string $name, bool $condition, mixed $detail = null): void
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

function joomla_submission_finish(): never
{
    global $passed, $failed;
    echo "\n----------------------------------------\n";
    echo "Passed: {$passed}, Failed: {$failed}\n";
    exit($failed > 0 ? 1 : 0);
}

$classes = [
    'VediSMM\\Joomla\\Extension\\VediSMM',
    'VediSMM\\Joomla\\Service\\VediSMMGateway',
    'VediSMM\\Joomla\\Service\\SubmissionService',
];
foreach ($classes as $class) {
    joomla_submission_check("{$class} exists", class_exists($class));
}
if (array_filter($classes, static fn (string $class): bool => !class_exists($class)) !== []) {
    joomla_submission_finish();
}

$gatewayClass = 'VediSMM\\Joomla\\Service\\VediSMMGateway';
$serviceClass = 'VediSMM\\Joomla\\Service\\SubmissionService';
$calls = [];
$transport = static function (array $request) use (&$calls): array {
    $calls[] = $request;
    if ($request['path'] === '/posts') {
        return ['status' => 201, 'headers' => ['Request-Id' => 'fixture-draft', 'ETag' => '"v1"'], 'body' => ['data' => ['id' => 301, 'status' => 'draft', 'version' => 1]]];
    }
    if ($request['path'] === '/posts/301/schedule') {
        return ['status' => 200, 'headers' => ['Request-Id' => 'fixture-schedule', 'ETag' => '"v2"'], 'body' => ['data' => ['id' => 301, 'status' => 'scheduled', 'version' => 2]]];
    }
    if ($request['path'] === '/posts/301/publish') {
        return ['status' => 202, 'headers' => ['Request-Id' => 'fixture-publish'], 'body' => ['data' => ['id' => 401, 'status' => 'queued']]];
    }
    throw new RuntimeException('unexpected path');
};

$service = new $serviceClass(new $gatewayClass('secret-token', $transport), 'install-abc');
$article = ['id' => 42, 'title' => 'Title', 'introtext' => '<p>Intro</p>', 'fulltext' => '<p>Full</p>', 'url' => 'https://example.test/a'];
$targets = ['account_ids' => ['101'], 'group_ids' => ['201'], 'media_ids' => []];
$context = [
    'can_edit' => true,
    'form_token_valid' => true,
    'revision' => 7,
    'tracking' => ['shorten_links' => '1', 'add_source' => '1'],
];

$draft = $service->submit($article, $targets, $context + ['action' => 'draft']);
joomla_submission_check('draft sends normalized body with stable key',
    $draft['post_id'] === 301
    && $draft['status'] === 'draft'
    && $calls[0]['headers']['Authorization'] === 'Bearer secret-token'
    && $calls[0]['headers']['Idempotency-Key'] === 'cms:install-abc:article:42:7:draft'
    && $calls[0]['body'] === [
        'title' => 'Title',
        'content' => 'Intro Full',
        'link' => 'https://example.test/a',
        'account_ids' => [101],
        'group_ids' => [201],
        'media_ids' => [],
        'options' => [
            'tracking' => [
                'shorten_links' => true,
                'add_source' => true,
            ],
        ],
    ],
    $calls[0] ?? null);
joomla_submission_check('gateway keeps tracking nested and source URLs unchanged',
    !array_key_exists('shorten_links', $calls[0]['body'])
    && !array_key_exists('add_source', $calls[0]['body'])
    && $calls[0]['body']['link'] === 'https://example.test/a'
    && $calls[0]['body']['content'] === 'Intro Full',
    $calls[0]['body'] ?? null);

$extensionClass = 'VediSMM\\Joomla\\Extension\\VediSMM';
$calls = [];
$extension = new $extensionClass(['shorten_links' => '1', 'add_source' => '1']);
$extension->submitArticle($service, $article, $targets, [
    'can_edit' => true,
    'form_token_valid' => true,
    'revision' => 7,
    'action' => 'draft',
]);
joomla_submission_check('saved Joomla plugin params bridge into the real submission context',
    ($calls[0]['body']['options']['tracking'] ?? null) === [
        'shorten_links' => true,
        'add_source' => true,
    ]);

$calls = [];
$staleExtension = new $extensionClass(['shorten_links' => '0', 'add_source' => '1']);
$staleExtension->submitArticle($service, $article, $targets, [
    'can_edit' => true,
    'form_token_valid' => true,
    'revision' => 7,
    'action' => 'draft',
    'tracking' => ['shorten_links' => true, 'add_source' => true],
]);
joomla_submission_check('saved Joomla params override stale caller state and clamp source attribution',
    $staleExtension->trackingOptions() === ['shorten_links' => false, 'add_source' => false]
    && ($calls[0]['body']['options']['tracking'] ?? null) === [
        'shorten_links' => false,
        'add_source' => false,
    ]);

joomla_submission_check('Joomla save normalization stores explicit dependent integers',
    $extensionClass::sanitizeParams(['shorten_links' => '0', 'add_source' => '1', 'token' => 'keep']) === [
        'shorten_links' => 0,
        'add_source' => 0,
        'token' => 'keep',
    ]
    && $extensionClass::sanitizeParams(['shorten_links' => '1', 'add_source' => 1]) === [
        'shorten_links' => 1,
        'add_source' => 1,
    ]);

$pluginEntry = (string) file_get_contents(dirname(__DIR__) . '/plugins/system/vedismm/vedismm.php');
joomla_submission_check('native Joomla plugin save event clamps persisted params',
    str_contains($pluginEntry, 'extends CMSPlugin')
    && str_contains($pluginEntry, 'onExtensionBeforeSave')
    && str_contains($pluginEntry, 'sanitizeParams')
    && str_contains($pluginEntry, "'com_plugins.plugin'"));

if (!class_exists('Joomla\\CMS\\Plugin\\CMSPlugin')) {
    eval('namespace Joomla\\CMS\\Plugin; class CMSPlugin { protected $params; public function __construct(array $params = []) { $this->params = new class($params) { public function __construct(private array $values) {} public function toArray(): array { return $this->values; } }; } }');
}
require_once dirname(__DIR__) . '/plugins/system/vedismm/vedismm.php';
$nativePluginClass = 'PlgSystemVediSMM';
$nativePlugin = new $nativePluginClass(['shorten_links' => '0', 'add_source' => '1']);
$extensionRow = (object) [
    'folder' => 'system',
    'element' => 'vedismm',
    'params' => json_encode(['shorten_links' => '0', 'add_source' => '1', 'token' => 'keep'], JSON_THROW_ON_ERROR),
];
$nativePlugin->onExtensionBeforeSave('com_plugins.plugin', $extensionRow, false);
joomla_submission_check('native Joomla save event clears stale source state before persistence',
    json_decode((string) $extensionRow->params, true, 512, JSON_THROW_ON_ERROR) === [
        'shorten_links' => 0,
        'add_source' => 0,
        'token' => 'keep',
    ]
    && $nativePlugin->getTrackingOptions() === [
        'shorten_links' => false,
        'add_source' => false,
    ]);

$calls = [];
$scheduled = $service->submit($article, $targets, $context + ['action' => 'schedule', 'scheduled_at' => '2026-08-01T12:30:00+03:00']);
joomla_submission_check('schedule uses Joomla token-guarded draft ETag',
    $scheduled['status'] === 'scheduled'
    && $calls[1]['headers']['If-Match'] === '"v1"'
    && $calls[1]['body'] === ['scheduled_at' => '2026-08-01T12:30:00+03:00']);

$calls = [];
$published = $service->submit($article, $targets, $context + ['action' => 'publish']);
joomla_submission_check('publish queues versioned job with safe audit metadata',
    $published['job_id'] === 401
    && $published['audit'] === ['entity_type' => 'article', 'entity_id' => 42, 'revision' => 7, 'action' => 'publish', 'request_id' => 'fixture-publish']
    && $calls[1]['headers']['Idempotency-Key'] === 'cms:install-abc:article:42:7:publish'
    && $calls[1]['body'] === ['version' => 1]);

foreach ([['can_edit' => false, 'form_token_valid' => true, 'code' => 'vedismm_acl_denied'], ['can_edit' => true, 'form_token_valid' => false, 'code' => 'vedismm_invalid_form_token']] as $case) {
    try {
        $service->submit($article, $targets, ['revision' => 7, 'action' => 'draft'] + $case);
        joomla_submission_check($case['code'], false);
    } catch (RuntimeException $exception) {
        joomla_submission_check($case['code'], $exception->getMessage() === $case['code']);
    }
}

$redactingGateway = new $gatewayClass('secret-token', static fn (): array => throw new RuntimeException('Bearer secret-token leaked'));
try {
    (new $serviceClass($redactingGateway, 'install-abc'))->submit($article, $targets, $context + ['action' => 'draft']);
    joomla_submission_check('gateway redacts credentials', false);
} catch (RuntimeException $exception) {
    joomla_submission_check('gateway redacts credentials',
        str_contains($exception->getMessage(), 'vedismm_api_error')
        && !str_contains($exception->getMessage(), 'secret-token'));
}

joomla_submission_finish();
