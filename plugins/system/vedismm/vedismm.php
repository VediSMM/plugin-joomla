<?php

declare(strict_types=1);

defined('_JEXEC') || define('_JEXEC', 1);

use Joomla\CMS\Plugin\CMSPlugin;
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

            $table->params = json_encode(
                VediSMMExtension::sanitizeParams($params),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            return true;
        }

        public function onContentPrepareForm(mixed $form, mixed $data): bool
        {
            if (!is_object($form)
                || !method_exists($form, 'getName')
                || $form->getName() !== 'com_content.article'
                || !method_exists($form, 'loadFile')) {
                return true;
            }

            $form->loadFile(__DIR__ . '/forms/article.xml');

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

            $application = $this->getApplication();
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
                $extension->submitArticle(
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
                if (method_exists($application, 'enqueueMessage')) {
                    $application->enqueueMessage('VediSMM draft created.', 'success');
                }
            } catch (\Throwable $exception) {
                if (method_exists($application, 'enqueueMessage')) {
                    $application->enqueueMessage($exception->getMessage(), 'error');
                }
            }
        }

        /** @return array{shorten_links: bool, add_source: bool} */
        public function getTrackingOptions(): array
        {
            $params = isset($this->params) && is_object($this->params) && method_exists($this->params, 'toArray')
                ? $this->params->toArray()
                : [];

            return (new VediSMMExtension(is_array($params) ? $params : []))->trackingOptions();
        }

        private function submissionService(object $application): SubmissionService
        {
            $defaultBaseUrl = getenv('VEDISMM_API_BASE_URL') ?: 'https://vedismm.ru/api/v1';
            $baseUrl = isset($this->params) && is_object($this->params) && method_exists($this->params, 'get')
                ? (string) $this->params->get('api_base_url', $defaultBaseUrl)
                : $defaultBaseUrl;
            $token = isset($this->params) && is_object($this->params) && method_exists($this->params, 'get')
                ? (string) $this->params->get('token', '')
                : '';
            $installationId = method_exists($application, 'get')
                ? (string) $application->get('secret', 'joomla')
                : 'joomla';

            return new SubmissionService(
                new VediSMMGateway($token, new JoomlaTransport($baseUrl)),
                $installationId,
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
