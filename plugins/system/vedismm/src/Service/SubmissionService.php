<?php

declare(strict_types=1);

namespace VediSMM\Joomla\Service;

use RuntimeException;
use VediSMM\Joomla\Domain\Idempotency;

final class SubmissionService
{
    public function __construct(private readonly VediSMMGateway $gateway, private readonly string $installationId)
    {
    }

    /** @param array<string,mixed> $article @param array<string,array<int,mixed>> $targets @param array<string,mixed> $context @return array<string,mixed> */
    public function submit(array $article, array $targets, array $context): array
    {
        if (($context['can_edit'] ?? false) !== true) {
            throw new RuntimeException('vedismm_acl_denied');
        }
        if (($context['form_token_valid'] ?? false) !== true) {
            throw new RuntimeException('vedismm_invalid_form_token');
        }

        $entityId = (int) ($article['id'] ?? 0);
        $revision = (int) ($context['revision'] ?? 1);
        $action = (string) ($context['action'] ?? 'draft');
        $tracking = is_array($context['tracking'] ?? null) ? $context['tracking'] : [];
        // Only a draft may acquire a destination without an explicit selection.
        $account = getenv('VEDISMM_VK_ACCOUNT_ID');
        $accountKey = '';
        if ($account !== false && $account !== '') {
            $ids = $targets['account_ids'] ?? [];
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', $account) || (string) (int) $account !== $account || (int) $account > 4294967295
                || !empty($targets['group_ids'])
                || ($ids !== [(int) $account] && $ids !== [$account]
                    && ($ids !== [] || ($context['action'] ?? 'draft') !== 'draft'))) {
                throw new RuntimeException('community_token_restricted', 403);
            }
            $targets['account_ids'] = [(int) $account];
            $accountKey = ':vk-' . $account;
        }
        $draft = ContentMapper::fromArticle($article, $targets, $tracking);
        $draftKey = Idempotency::forAction($this->installationId, 'article', $entityId, $revision, 'draft') . $accountKey
            . ($draft->vkMessageButton ? ':vk-message' : '');
        $draftResponse = $this->gateway->createDraft($draft, $draftKey);
        $draftData = is_array($draftResponse['body']['data'] ?? null) ? $draftResponse['body']['data'] : [];
        $postId = filter_var($draftData['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($postId === false || ($draftData['status'] ?? null) !== 'draft') {
            throw new RuntimeException('vedismm_invalid_draft');
        }
        $version = (int) ($draftData['version'] ?? 1);

        if ($action === 'draft') {
            return $this->result($entityId, $revision, $action, $draftResponse, $postId, null, $draftKey);
        }
        if ($action === 'schedule') {
            $response = $this->gateway->schedule($postId, (string) ($draftResponse['headers']['ETag'] ?? ''), (string) ($context['scheduled_at'] ?? ''));
            return $this->result($entityId, $revision, $action, $response, $postId, null, $draftKey);
        }
        if ($action === 'publish') {
            $key = Idempotency::forAction($this->installationId, 'article', $entityId, $revision, 'publish') . $accountKey;
            $response = $this->gateway->publish($postId, $version, $key);
            $data = is_array($response['body']['data'] ?? null) ? $response['body']['data'] : [];
            return $this->result($entityId, $revision, $action, $response, $postId, (int) ($data['id'] ?? 0), $key);
        }

        throw new RuntimeException('vedismm_unknown_action');
    }

    /** @param array{headers:array<string,string>,body:array<string,mixed>} $response @return array<string,mixed> */
    private function result(int $entityId, int $revision, string $action, array $response, int $postId, ?int $jobId, string $key): array
    {
        $data = is_array($response['body']['data'] ?? null) ? $response['body']['data'] : [];
        $requestId = $response['headers']['Request-Id'] ?? null;
        return [
            'post_id' => $postId,
            'status' => (string) ($data['status'] ?? 'unknown'),
            'job_id' => $jobId,
            'idempotency_key' => $key,
            'audit' => [
                'entity_type' => 'article',
                'entity_id' => $entityId,
                'revision' => $revision,
                'action' => $action,
                'request_id' => $requestId,
            ],
        ];
    }
}
