<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [];
foreach (['vedismm.xml', 'plugins/system/vedismm', 'tests'] as $path) {
    $absolute = $root . '/' . $path;
    if (is_file($absolute) && str_ends_with($absolute, '.php')) {
        $files[] = $absolute;
        continue;
    }
    if (!is_dir($absolute)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
sort($files, SORT_STRING);
foreach ($files as $file) {
    exec(PHP_BINARY . ' -l ' . escapeshellarg($file), $output, $exit);
    if ($exit !== 0) {
        echo "Lint failed: {$file}\n";
        exit(1);
    }
}

$form = (string) file_get_contents($root . '/plugins/system/vedismm/forms/config.xml');
$manifest = (string) file_get_contents($root . '/vedismm.xml');
$draftInput = (string) file_get_contents($root . '/plugins/system/vedismm/src/Domain/DraftInput.php');
$mapper = (string) file_get_contents($root . '/plugins/system/vedismm/src/Service/ContentMapper.php');
$englishLanguage = (string) file_get_contents($root . '/language/en-GB/plg_system_vedismm.ini');
$russianLanguage = (string) file_get_contents($root . '/language/ru-RU/plg_system_vedismm.ini');
$englishGuide = (string) file_get_contents($root . '/docs/en/guide.md');
$russianGuide = (string) file_get_contents($root . '/docs/ru/guide.md');
$extension = (string) file_get_contents($root . '/plugins/system/vedismm/src/Extension/VediSMM.php');
$pluginEntry = (string) file_get_contents($root . '/plugins/system/vedismm/vedismm.php');
$articleForm = is_file($root . '/plugins/system/vedismm/forms/article.xml')
    ? (string) file_get_contents($root . '/plugins/system/vedismm/forms/article.xml')
    : '';
$transport = is_file($root . '/plugins/system/vedismm/src/Service/JoomlaTransport.php')
    ? (string) file_get_contents($root . '/plugins/system/vedismm/src/Service/JoomlaTransport.php')
    : '';

$contractChecks = [
    'native shortening radio' => str_contains($form, 'name="shorten_links"') && str_contains($form, 'default="0"'),
    'native source radio' => str_contains($form, 'name="add_source"') && str_contains($form, 'showon="shorten_links:1"'),
    'installed plugin manifest exposes tracking settings' => str_contains($manifest, 'name="shorten_links"') && str_contains($manifest, 'name="add_source"'),
    'installed plugin manifest registers translations' => str_contains($manifest, '<languages folder="language">'),
    'nested tracking shape' => str_contains($draftInput, "'tracking'"),
    'strict Joomla value normalization' => str_contains($mapper, "=== '1'"),
    'English tracking translations' => str_contains($englishLanguage, 'PLG_SYSTEM_VEDISMM_SHORTEN_LINKS') && str_contains($englishLanguage, 'PLG_SYSTEM_VEDISMM_ADD_SOURCE'),
    'Russian tracking translations' => str_contains($russianLanguage, 'PLG_SYSTEM_VEDISMM_SHORTEN_LINKS') && str_contains($russianLanguage, 'PLG_SYSTEM_VEDISMM_ADD_SOURCE'),
    'English native UTM help' => str_contains($englishLanguage, 'utm_source') && str_contains($englishLanguage, 'utm_term'),
    'Russian native UTM help' => str_contains($russianLanguage, 'utm_source') && str_contains($russianLanguage, 'utm_term'),
    'manifest installs files directly into plugin root' => str_contains($manifest, '<files folder="plugins/system/vedismm">') && str_contains($manifest, 'plugin="vedismm">vedismm.php'),
    'locked token never prefilled' => str_contains($manifest, 'lock="true"'),
    'English exact UTM docs' => str_contains($englishGuide, 'utm_source') && str_contains($englishGuide, 'utm_term'),
    'Russian exact UTM docs' => str_contains($russianGuide, 'utm_source') && str_contains($russianGuide, 'utm_term'),
    'no plugin URL rewriting' => !str_contains($mapper, 'go.vedismm.ru'),
    'no generated-link state' => !str_contains($form . $draftInput . $mapper, 'generated_link'),
    'saved params bridge to submission' => str_contains($extension, 'trackingOptions')
        && str_contains($extension, 'submitArticle')
        && str_contains($extension, "\$context['tracking']"),
    'native save-time dependency clamp' => str_contains($pluginEntry, 'extends CMSPlugin')
        && str_contains($pluginEntry, 'onExtensionBeforeSave')
        && str_contains($pluginEntry, 'sanitizeParams'),
    'explicit native article submission control' => str_contains($pluginEntry, 'onContentPrepareForm')
        && str_contains($articleForm, 'name="submit_action"')
        && str_contains($articleForm, 'value="draft"'),
    'native article save invokes configured submission bridge' => str_contains($pluginEntry, 'onContentAfterSave')
        && str_contains($pluginEntry, 'submitArticle(')
        && str_contains($pluginEntry, "Session::checkToken('post')")
        && str_contains($pluginEntry, "authorise('core.edit'")
        && str_contains($pluginEntry, "get('token'")
        && str_contains($pluginEntry, "get('api_base_url'"),
    'production Joomla HTTP transport' => str_contains($transport, 'HttpFactory::getHttp(')
        && str_contains($transport, '->post('),
];

foreach ($contractChecks as $name => $passed) {
    if (!$passed) {
        echo "Static contract check failed: {$name}\n";
        exit(1);
    }
}
echo 'Static analysis checked ' . count($files) . " PHP files.\n";
