<?php

declare(strict_types=1);

defined('_JEXEC') || define('_JEXEC', 1);

use Joomla\CMS\Plugin\CMSPlugin;
use VediSMM\Joomla\Extension\VediSMM as VediSMMExtension;

spl_autoload_register(static function (string $class): void {
    $prefix = 'VediSMM\\Joomla\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

if (class_exists(CMSPlugin::class)) {
    final class PlgSystemVediSMM extends CMSPlugin
    {
        protected $autoloadLanguage = true;

        public function onExtensionBeforeSave(string $context, mixed $table, bool $isNew): bool
        {
            if ($context !== 'com_plugins.plugin'
                || !is_object($table)
                || (string) ($table->folder ?? '') !== 'system'
                || (string) ($table->element ?? '') !== 'vedismm') {
                return true;
            }

            $rawParams = $table->params ?? [];
            if (is_object($rawParams) && method_exists($rawParams, 'toArray')) {
                $params = $rawParams->toArray();
            } elseif (is_string($rawParams)) {
                $decoded = json_decode($rawParams, true);
                $params = is_array($decoded) ? $decoded : [];
            } else {
                $params = is_array($rawParams) ? $rawParams : [];
            }

            $table->params = json_encode(
                VediSMMExtension::sanitizeParams($params),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            return true;
        }

        /** @return array{shorten_links: bool, add_source: bool} */
        public function getTrackingOptions(): array
        {
            $params = isset($this->params) && is_object($this->params) && method_exists($this->params, 'toArray')
                ? $this->params->toArray()
                : [];

            return (new VediSMMExtension(is_array($params) ? $params : []))->trackingOptions();
        }
    }
}
