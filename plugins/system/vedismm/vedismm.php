<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use VediSMM\Joomla\Extension\VediSMM as VediSMMExtension;
use VediSMM\Joomla\Service\JoomlaTransport;
use VediSMM\Joomla\Service\SubmissionService;
use VediSMM\Joomla\Service\VediSMMGateway;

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

            $stored = (string) $this->params->get('token', '');
            $previousUrl = (string) $this->params->get('api_base_url', 'https://vedismm.ru/api/v1');
            $url = rtrim((string) ($params['api_base_url'] ?? $previousUrl), '/');
            $replace = trim((string) ($params['token'] ?? ''));
            $remove = (string) ($params['remove_token'] ?? '0') === '1';
            if ($url !== rtrim($previousUrl, '/') && !$remove && $replace === '' && $stored !== '') {
                throw new \RuntimeException(Text::_('PLG_SYSTEM_VEDISMM_URL_CHANGED'));
            }
            if ($replace !== '' && !preg_match('/^[!-~]{1,1024}$/D', $replace)) {
                throw new \RuntimeException(Text::_('PLG_SYSTEM_VEDISMM_INVALID_TOKEN'));
            }
            $params['token'] = VediSMMExtension::sanitizeToken($replace, $stored, $remove) ?? '';
            unset($params['remove_token']);

            $table->params = json_encode(
                VediSMMExtension::sanitizeParams($params),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            return true;
        }

        public function onContentPrepareForm(mixed $form, mixed $data): bool
        {
            $hasToken = trim((string) $this->params->get('token', '')) !== '';
            if ($form->getName() === 'com_plugins.plugin') {
                $values = (array) $data;
                if (($values['folder'] ?? '') === 'system' && ($values['element'] ?? '') === 'vedismm' && !$hasToken) {
                    $form->setFieldAttribute('token', 'lock', 'false', 'params');
                    $form->removeField('remove_token', 'params');
                }
                return true;
            }
            if ($form->getName() !== 'com_content.article') {
                return true;
            }
            $form->loadFile(__DIR__ . '/forms/article.xml');
            if (!$hasToken) {
                $form->removeField('submit_action', 'vedismm');
                $notice = 'PLG_SYSTEM_VEDISMM_MISSING';
                $app = $this->getApplication() ?? Factory::getApplication();
                if ($app->isClient('administrator') && $app->getIdentity()->authorise('core.manage', 'com_plugins')) {
                    $pluginId = (int) PluginHelper::getPlugin('system', 'vedismm')->id;
                    $notice = Text::sprintf('PLG_SYSTEM_VEDISMM_SETUP', $pluginId);
                }
                $form->setFieldAttribute('overview', 'description', $notice, 'vedismm');
            }
            return true;
        }

        /** @param array<string,mixed> $data */
        public function onContentAfterSave(string $context, mixed $article, bool $isNew, array $data = []): void
        {
            $action = is_array($data['vedismm'] ?? null)
                ? (string) ($data['vedismm']['submit_action'] ?? '')
                : '';
            if ($context !== 'com_content.article' || $action !== 'draft' || !is_object($article)) {
                return;
            }

            $application = $this->getApplication() ?? Factory::getApplication();
            $articleId = (int) ($article->id ?? 0);
            $identity = method_exists($application, 'getIdentity') ? $application->getIdentity() : null;
            $canEdit = is_object($identity)
                && method_exists($identity, 'authorise')
                && $identity->authorise('core.edit', 'com_content.article.' . $articleId);
            $tokenValid = Session::checkToken('post');

            try {
                $params = isset($this->params) && is_object($this->params) && method_exists($this->params, 'toArray')
                    ? $this->params->toArray()
                    : [];
                $extension = new VediSMMExtension(is_array($params) ? $params : []);
                if (!$extension->tokenIsConfigured()) {
                    $application->enqueueMessage(Text::_('PLG_SYSTEM_VEDISMM_MISSING'), 'warning');
                    return;
                }
                $result = $extension->submitArticle(
                    $this->submissionService($application),
                    $this->articleValues($article),
                    ['account_ids' => [], 'group_ids' => [], 'media_ids' => []],
                    [
                        'can_edit' => $canEdit,
                        'form_token_valid' => $tokenValid,
                        'revision' => max(1, (int) ($article->version ?? 1)),
                        'action' => 'draft',
                    ],
                );
                $application->enqueueMessage(Text::sprintf('PLG_SYSTEM_VEDISMM_CREATED', $result['post_id']), 'success');
            } catch (\Throwable $exception) {
                $code = match ($exception->getMessage()) {
                    'vedismm_acl_denied' => 'ACL',
                    'vedismm_invalid_form_token' => 'SESSION',
                    default => match ($exception->getCode()) {
                        401, 403, 409, 422, 429 => (string) $exception->getCode(),
                        default => 'FAILED',
                    },
                };
                $application->enqueueMessage(Text::_('PLG_SYSTEM_VEDISMM_' . $code), 'error');
            }
        }

        /** @return array{shorten_links: bool, add_source: bool, vk_message_button?: bool} */
        public function getTrackingOptions(): array
        {
            $params = isset($this->params) && is_object($this->params) && method_exists($this->params, 'toArray')
                ? $this->params->toArray()
                : [];

            return (new VediSMMExtension(is_array($params) ? $params : []))->trackingOptions();
        }

        private function submissionService(object $application): SubmissionService
        {
            $defaultBaseUrl = 'https://vedismm.ru/api/v1';
            $baseUrl = isset($this->params) && is_object($this->params) && method_exists($this->params, 'get')
                ? (string) $this->params->get('api_base_url', $defaultBaseUrl)
                : $defaultBaseUrl;
            if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
                || parse_url($baseUrl, PHP_URL_USER) !== null || parse_url($baseUrl, PHP_URL_QUERY) !== null
                || parse_url($baseUrl, PHP_URL_FRAGMENT) !== null) {
                throw new \RuntimeException('vedismm_invalid_endpoint');
            }
            $baseUrl = getenv('VEDISMM_API_BASE_URL') ?: $baseUrl;
            $token = isset($this->params) && is_object($this->params) && method_exists($this->params, 'get')
                ? (string) $this->params->get('token', '')
                : '';
            $installationId = method_exists($application, 'get')
                ? (string) $application->get('secret', 'joomla')
                : 'joomla';

            return new SubmissionService(
                new VediSMMGateway($token, new JoomlaTransport($baseUrl)),
                substr(hash('sha256', 'vedismm:' . $installationId), 0, 24),
            );
        }

        /** @return array<string,mixed> */
        private function articleValues(object $article): array
        {
            $articleId = (int) ($article->id ?? 0);
            $route = RouteHelper::getArticleRoute(
                $articleId,
                (int) ($article->catid ?? 0),
                (string) ($article->language ?? '*'),
            );

            return [
                'id' => $articleId,
                'title' => (string) ($article->title ?? ''),
                'introtext' => (string) ($article->introtext ?? ''),
                'fulltext' => (string) ($article->fulltext ?? ''),
                'url' => Uri::root() . ltrim($route, '/'),
            ];
        }
    }
}
