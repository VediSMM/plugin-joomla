<?php

declare(strict_types=1);

use VediSMM\Joomla\Service\VediSMMGateway;

require dirname(__DIR__) . '/plugins/system/vedismm/src/Service/VediSMMGateway.php';

function vedi_submission_result(array $fixture): array
{
    $transport = static fn (array $request): array => $fixture;
    $gateway = new VediSMMGateway('token-for-tests', $transport);

    return $gateway->publish(17, 2, 'test-key');
}

foreach ([
    [422, 'inactive_account', 'https://vedismm.ru/app/accounts'],
    [401, 'invalid_token', 'API token'],
    [403, 'insufficient_scope', 'permissions'],
    [429, 'rate_limit_exceeded', 'request limit'],
    [503, 'provider_unavailable', 'temporarily unavailable'],
    [422, 'unrecognized_code', 'HTTP 422'],
] as [$status, $code, $expected]) {
    try {
        vedi_submission_result([
            'status' => $status,
            'body' => ['status' => $status, 'code' => $code, 'detail' => 'private detail token-for-tests'],
        ]);
        fwrite(STDERR, "The integration accepted rejected HTTP $status.\n");
        exit(1);
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), $expected) || str_contains($error->getMessage(), 'private detail')) {
            fwrite(STDERR, "The integration did not report a safe next action for HTTP $status.\n");
            exit(1);
        }
    }
}

$accepted = vedi_submission_result([
    'status' => 202,
    'headers' => ['Request-Id' => 'ok'],
    'body' => ['data' => ['id' => 5, 'status' => 'queued']],
]);
if (($accepted['body']['data']['id'] ?? null) !== 5) {
    exit(1);
}
echo "VediSMM API problem compatibility passed.\n";

$transport = static function (array $request): array {
    if ($request['method'] !== 'GET' || $request['path'] !== '/analytics/audience-report?days=7&page=2&account_id=42'
        || $request['headers']['Authorization'] !== 'Bearer token-for-tests' || isset($request['headers']['Idempotency-Key'])) {
        throw new RuntimeException('Unexpected audience request.');
    }
    return ['status' => 200, 'body' => ['data' => ['total' => 0]]];
};
$gateway = new VediSMMGateway('token-for-tests', $transport);
if ($gateway->getAudienceReport(7, 42, 2)['body']['data']['total'] !== 0) {
    throw new RuntimeException('Missing zero audience.');
}
try {
    $gateway->getAudienceReport(8);
    throw new RuntimeException('Invalid period accepted.');
} catch (InvalidArgumentException) {
}
