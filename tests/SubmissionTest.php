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
    'VediSMM\\Joomla\\Service\\JoomlaTransport',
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

// A restricted token must send exactly one connection ID. No silent retargeting.
$scopedDraft = static fn (array $targets) => $service->submit($article, $targets, $context + ['action'=>'draft']);
putenv('VEDISMM_VK_ACCOUNT_ID=42');
try {
    $scopedDraft([]);
    $scopedDraft([]);
    putenv('VEDISMM_VK_ACCOUNT_ID=43');
    $scopedDraft([]);
    if ($calls[0]['body']['account_ids'] !== [42] || $calls[2]['body']['account_ids'] !== [43]
        || $calls[0]['headers']['Idempotency-Key'] !== $calls[1]['headers']['Idempotency-Key']
        || $calls[0]['headers']['Idempotency-Key'] === $calls[2]['headers']['Idempotency-Key']) {
        throw new LogicException('Invalid community draft or replay key');
    }
    foreach ([['account_ids'=>[42]], ['group_ids'=>[7]], []] as $selection) {
        if (!$selection) {
            putenv('VEDISMM_VK_ACCOUNT_ID=42x');
        }
        try {
            $scopedDraft($selection);
            throw new LogicException('Unsafe community selection accepted');
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'community_token_restricted') {
                throw $e;
            }
        }
    }
    if (count($calls) !== 3) {
        throw new LogicException('Invalid selection reached the API');
    }
} finally {
    putenv('VEDISMM_VK_ACCOUNT_ID');
    $calls = [];
}

$draft = $service->submit($article, $targets, $context + ['action' => 'draft']);
joomla_submission_check('draft sends normalized body with stable key',
    $draft['post_id'] === 301
    && $draft['status'] === 'draft'
    && $calls[0]['headers']['Authorization'] === 'Bearer secret-token'
    && $calls[0]['headers']['X-VediSMM-Client'] === 'plugin-joomla'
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
    eval(<<<'PHP'
namespace Joomla\CMS\Plugin;
class CMSPlugin
{
    protected $params;
    public function __construct(array $params = [])
    {
        $this->params = new class($params) {
            public function __construct(private array $values) {}
            public function toArray(): array { return $this->values; }
            public function get(string $key, mixed $default = null): mixed { return $this->values[$key] ?? $default; }
        };
    }
    public function getApplication(): object { return $GLOBALS['joomla_test_application']; }
}
PHP);
}
if (!class_exists('Joomla\\CMS\\Session\\Session')) {
    eval(<<<'PHP'
namespace Joomla\CMS\Session;
final class Session
{
    public static bool $valid = true;
    public static function checkToken(string $method = 'post'): bool { return self::$valid; }
}
PHP);
}
if (!class_exists('Joomla\\CMS\\Http\\HttpFactory')) {
    eval(<<<'PHP'
namespace Joomla\CMS\Http;
final class HttpFactory
{
    public static function getHttp(): object { return $GLOBALS['joomla_test_http']; }
}
PHP);
}
if (!class_exists('Joomla\\CMS\\Uri\\Uri')) {
    eval('namespace Joomla\\CMS\\Uri; final class Uri { public static function root(): string { return "https://example.test/"; } }');
}
if (!class_exists('Joomla\\Component\\Content\\Site\\Helper\\RouteHelper')) {
    eval('namespace Joomla\\Component\\Content\\Site\\Helper; final class RouteHelper { public static function getArticleRoute(int $id, int $catid = 0, string $language = "*"): string { return "index.php?option=com_content&view=article&id=" . $id; } }');
}
define('_JEXEC',1);
eval(<<<'PHP'
namespace Joomla\CMS\Language;
final class Text
{
    public static function _(string $key): string
    {
        $labels = parse_ini_file(dirname(__DIR__) . '/language/ru-RU/plg_system_vedismm.ini', false, INI_SCANNER_RAW);
        return $labels[$key] ?? $key;
    }
    public static function sprintf(string $key, mixed $arg): string { return sprintf(self::_($key), $arg); }
}
PHP);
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

$GLOBALS['joomla_test_application'] = new class {
    public function isClient(string $client): bool { return false; }
};
$preparedForm = new class {
    public ?string $loadedFile = null;
    public bool $removed = false;
    public function removeField(string $name, string $group): void { $this->removed = true; }
    public function setFieldAttribute(...$args): void {}
    public function getName(): string { return 'com_content.article'; }
    public function loadFile(string $path): bool { $this->loadedFile = $path; return is_file($path); }
};
$nativePlugin->onContentPrepareForm($preparedForm, []);
joomla_submission_check('native article form exposes an explicit one-shot submission action',
    $preparedForm->loadedFile !== null
    && str_ends_with($preparedForm->loadedFile, '/forms/article.xml')
    && str_contains((string) file_get_contents($preparedForm->loadedFile), 'name="submit_action"')
    && str_contains((string) file_get_contents($preparedForm->loadedFile), 'value="draft"'));

joomla_submission_check('article without a token does not offer an action', $preparedForm->removed);
$savedPlugin = new $nativePluginClass(['token' => 'existing-token']);
foreach (['' => 'existing-token', 'replace' => 'replace', 'remove' => ''] as $input => $expected) {
    $extensionRow->params = json_encode(['token' => $input, 'remove_token' => (int) ($input === 'remove')]);
    $savedPlugin->onExtensionBeforeSave('com_plugins.plugin', $extensionRow, false);
    $stored = json_decode($extensionRow->params, true);
    joomla_submission_check('save preserves, replaces or removes the token: ' . $input, $stored['token'] === $expected && !isset($stored['remove_token']));
}

$nativeRequests = [];
$GLOBALS['joomla_test_http'] = new class($nativeRequests) {
    /** @var array<int,array<string,mixed>> */
    public array $requests = [];
    public function __construct(array &$requests) { $this->requests =& $requests; }
    /** @param array<string,string> $headers */
    public function post(string $url, string $body, array $headers): object
    {
        $this->requests[] = ['url' => $url, 'body' => json_decode($body, true), 'headers' => $headers];
        return (object) [
            'code' => 201,
            'headers' => ['Request-Id' => 'native-draft', 'ETag' => '"native-v1"'],
            'body' => json_encode(['data' => ['id' => 777, 'status' => 'draft', 'version' => 1]], JSON_THROW_ON_ERROR),
        ];
    }
};
$testIdentity = new class {
    public bool $allowed = true;
    public function authorise(string $action, string $asset): bool { return $this->allowed && $action === 'core.edit'; }
};
$GLOBALS['joomla_test_application'] = new class($testIdentity) {
    /** @var array<int,array{message:string,type:string}> */
    public array $messages = [];
    public function __construct(public readonly object $identity) {}
    public function getIdentity(): object { return $this->identity; }
    public function get(string $key, mixed $default = null): mixed { return $key === 'secret' ? 'site-secret' : $default; }
    public function enqueueMessage(mixed $message, string $type = 'message'): void { $this->messages[] = ['message' => (string) $message, 'type' => $type]; }
};
$nativeSubmissionPlugin = new $nativePluginClass([
    'token' => 'native-token',
    'api_base_url' => 'https://api.example.test/v1',
    'shorten_links' => '1',
    'add_source' => '1',
]);
$savedArticle = (object) [
    'id' => 42,
    'catid' => 7,
    'language' => '*',
    'title' => 'Native Joomla article',
    'introtext' => '<p>Native intro</p>',
    'fulltext' => '<p>Native full</p>',
    'version' => 8,
];
$nativeSubmissionPlugin->onContentAfterSave('com_content.article', $savedArticle, false, [
    'vedismm' => ['submit_action' => 'draft'],
]);
joomla_submission_check('explicit native article save reaches configured API with saved tracking',
    count($nativeRequests) === 1
    && ($nativeRequests[0]['url'] ?? null) === 'https://api.example.test/v1/posts'
    && ($nativeRequests[0]['headers']['Authorization'] ?? null) === 'Bearer native-token'
    && ($nativeRequests[0]['body']['title'] ?? null) === 'Native Joomla article'
    && ($nativeRequests[0]['body']['link'] ?? null) === 'https://example.test/index.php?option=com_content&view=article&id=42'
    && ($nativeRequests[0]['body']['options']['tracking'] ?? null) === ['shorten_links' => true, 'add_source' => true]
    && !array_key_exists('shorten_links', $nativeRequests[0]['body'] ?? [])
    && !array_key_exists('add_source', $nativeRequests[0]['body'] ?? []),
    $nativeRequests[0] ?? null);

$nativeSubmissionPlugin->onContentAfterSave('com_content.article', $savedArticle, false, [
    'vedismm' => ['submit_action' => ''],
]);
joomla_submission_check('localized success links to the confirmed draft', str_contains($GLOBALS['joomla_test_application']->messages[0]['message'], '/app/posts/777/edit') && str_contains($GLOBALS['joomla_test_application']->messages[0]['message'], 'ВедиSMM'));
joomla_submission_check('the Joomla site secret is never transmitted', !str_contains(json_encode($nativeRequests), 'site-secret'));
$nativePlugin->onContentAfterSave('com_content.article', $savedArticle, false, ['vedismm' => ['submit_action' => 'draft']]);
joomla_submission_check('missing token never contacts VediSMM', count($nativeRequests) === 1);
joomla_submission_check('ordinary Joomla article saves do not create duplicate drafts', count($nativeRequests) === 1);

\Joomla\CMS\Session\Session::$valid = false;
$nativeSubmissionPlugin->onContentAfterSave('com_content.article', $savedArticle, false, [
    'vedismm' => ['submit_action' => 'draft'],
]);
joomla_submission_check('native Joomla token rejects forged explicit submissions', count($nativeRequests) === 1);
\Joomla\CMS\Session\Session::$valid = true;
$testIdentity->allowed = false;
$nativeSubmissionPlugin->onContentAfterSave('com_content.article', $savedArticle, false, [
    'vedismm' => ['submit_action' => 'draft'],
]);
joomla_submission_check('native Joomla article ACL rejects unauthorized submissions', count($nativeRequests) === 1);
$testIdentity->allowed = true;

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
