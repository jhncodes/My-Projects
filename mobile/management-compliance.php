<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/mobile-start.php';
require_once __DIR__ . '/../classes/class.mobile-management.php';
require_once __DIR__ . '/../classes/class.compliance.php';
require_once __DIR__ . '/../includes/mobile-http.php';
require_once __DIR__ . '/../actions/export-compliance.php';
require_once __DIR__ . '/../includes/analytics-csv.php';
$actor = (int) mobile_user($database)['id'];
$write = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $write ? mobile_write($database, 524288) : $_GET;
if (!$write) {
    mobile_method($database, 'GET');
} else {
    mobile_rate_limit($database, 'management-write', 100, 60);
}
$data = (new MobileManagement($database))->compliance($actor, $input, $write);
if (isset($data['_export'])) {
    mobile_management_export($database, $data['_export']);
}
mobile_respond($database, ['data' => $data]);
function mobile_management_export(&$database, array $data): never
{
    if ($data['scope'] === 'campus') {
        compliance_export_download($database, $data['section'], $data['program'], $data['query']);
        exit;
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="campustrack-compliance.csv"');
    session_write_close();
    $out = fopen('php://output', 'w');
    fwrite($out, "﻿");
    analytics_csv_row($out, ['Student', 'School ID', 'Subject', 'Section', 'Absences', 'Tardies', 'Converted absences', 'Total deficiencies']);
    for ($offset = 0; $offset < $data['total']; $offset += 100) {
        foreach ((new Compliance($database))->forTeacher($data['actor'], $data['section'], $data['query'], 100, $offset) as $row) {
            analytics_csv_row($out, array_map(static fn($key) => $row[$key] ?? '', ['student_name', 'school_id', 'course_code', 'section_name', 'absences', 'tardies', 'tardy_equivalent', 'total_deficiencies']));
        }
    }
    fclose($out);
    exit;
}
