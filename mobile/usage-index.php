<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.usage-analytics.php';
require_once __DIR__ . '/../includes/errors.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/auth.php';
try {
    mobile_user($database);
    $data = mobile_write($database, 8192);
    mobile_rate_limit($database, 'usage-events', 120, 60);
    if (array_keys($data) !== ['events'] || !is_array($data['events'])) {
        throw new DomainException('Invalid usage batch.');
    }
    $accepted = auth_preview_role($database) !== null ? 0 : (new UsageAnalytics($database))->record($data['events'], 'android');
    mobile_respond($database, ['data' => ['accepted' => $accepted]]);
} catch (RequestFailure $e) {
    mobile_respond($database, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
} catch (DomainException) {
    mobile_respond($database, ['error' => ['code' => 'validation', 'message' => 'Invalid usage metadata.']], 422);
} catch (Throwable) {
    mobile_respond($database, ['error' => ['code' => 'unavailable', 'message' => 'Usage reporting is temporarily unavailable.']], 503);
}
