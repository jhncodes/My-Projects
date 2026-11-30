<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.analytics.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../includes/analytics-csv.php';
$user = mobile_user($database);
$actor = (int) $user['id'];
$write = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $write ? mobile_write($database, 524288) : $_GET;
if (!$write) {
    mobile_method($database, 'GET');
}
if ($write) {
    mobile_rate_limit($database, 'workspace-write', 120, 60);
}
$action = (string) ($input['action'] ?? '');
$mode = (string) ($input['mode'] ?? 'list');
$id = (int) ($input['id'] ?? 0);
$page = max(1, (int) ($input['page'] ?? 1));
$q = mb_substr(trim((string) ($input['q'] ?? '')), 0, 180);
$data = mobile_workspace_analytics($database, $input);
mobile_respond($database, ['data' => $data]);
function mobile_workspace_analytics(&$database, array $input): array
{
    mobile_permission($database, 'view_analytics');
    mobile_method($database, 'GET');
    $service = (new Analytics($database))->initialize($input);
    $section = (string) ($input['section'] ?? 'overview');
    $mode = (string) ($input['mode'] ?? 'summary');
    if ($mode === 'export') {
        $panel = (string) ($input['panel'] ?? '');
        $first = $service->records($section, 1, 100, (string) ($input['sort'] ?? 'date'), (string) ($input['direction'] ?? 'desc'), $panel);
        $metadata = $service->exportMetadata($section);
        session_write_close();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="campustrack-analytics.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "﻿");
        analytics_csv_heading($out, $section, $metadata, $first);
        $page = 1;
        do {
            $rows = $page === 1 ? $first : $service->records($section, $page, 100, (string) ($input['sort'] ?? 'date'), (string) ($input['direction'] ?? 'desc'), $panel);
            foreach ($rows['rows'] as $row) {
                analytics_csv_row($out, analytics_csv_record($rows['columns'], $row));
            }
            $page++;
        } while ($rows['has_more']);
        fclose($out);
        exit;
    }
    if ($mode === 'records') {
        return $service->records($section, max(1, (int) ($input['page'] ?? 1)), min(100, max(1, (int) ($input['limit'] ?? 25))), (string) ($input['sort'] ?? 'date'), (string) ($input['direction'] ?? 'desc'), (string) ($input['panel'] ?? ''));
    }
    if ($mode !== 'summary') {
        throw new DomainException('Choose a valid analytics view.');
    }
    return $service->response($section, ($input['refresh'] ?? '') === '1') + ['today' => date('Y-m-d'), 'timezone' => (require BASE_PATH . '/config/app.php')['timezone']];
}
