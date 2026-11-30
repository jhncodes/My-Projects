<?php

declare (strict_types=1);
require_once __DIR__ . '/../classes/class.sms-settings.php';
require_once __DIR__ . '/../classes/class.phil-sms.php';
require_once __DIR__ . '/../classes/class.sms-test.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/auth.php';
const SMS_SETTINGS_CONTROLLER_WEB_ACTIONS = ['settings', 'save_settings', 'test_connection', 'balance', 'review_test_message', 'send_test_message', 'test_history'];
function sms_settings_web(&$database, string $action, string $method, array $input, int $actor): array
{
    return match (true) {
        $method === 'GET' && $action === 'settings' => ['settings' => (new SmsSettings($database))->publicSettings()],
        $method === 'POST' && $action === 'save_settings' => ['settings' => (new SmsSettings($database))->save($input, $actor), 'message' => 'SMS settings saved.'],
        $method === 'POST' && in_array($action, ['test_connection', 'balance'], true) => ['result' => (new PhilSms($database))->balance()],
        $method === 'POST' && $action === 'review_test_message' => (new SmsTest($database))->review($actor, $input),
        $method === 'POST' && $action === 'send_test_message' => ['result' => (new SmsTest($database))->send($actor, (string) ($input['review_token'] ?? ''))],
        $method === 'GET' && $action === 'test_history' => ['items' => (new SmsTest($database))->history($actor)],
        default => throw new DomainException('This SMS action is not available.'),
    };
}
function sms_settings_workspace(&$database, array $input, bool $write): array
{
    if (!permission_can_manage_sms_settings($database)) {
        throw new RequestFailure(403, 'forbidden', 'Only administrators can manage SMS settings.');
    }
    if (!$write) {
        return ['settings' => (new SmsSettings($database))->publicSettings()];
    }
    return match ($input['action'] ?? '') {
        'save' => ['settings' => (new SmsSettings($database))->save($input, (int) auth_user($database)['id'])],
        'balance', 'test' => ['result' => (new PhilSms($database))->balance()],
        default => throw new DomainException('Choose a valid SMS settings action.'),
    };
}
