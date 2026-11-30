<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/compliance-csv.php';
require_once __DIR__ . '/../classes/class.compliance.php';
function compliance_export_download(&$database, ?int $sectionId = null, ?int $programId = null, ?string $query = null): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="compliance_report_' . date('Y-m-d_His') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'wb');
    compliance_csv_heading($out);
    $chunkSize = 500;
    for ($offset = 0;; $offset += $chunkSize) {
        $rows = (new Compliance($database))->all($sectionId, $programId, $query, $chunkSize, $offset);
        if (!$rows) {
            break;
        }
        foreach ($rows as $row) {
            compliance_csv_row($out, $row);
        }
        if (count($rows) < $chunkSize) {
            break;
        }
        if (function_exists('ob_flush')) {
            @ob_flush();
        }
        flush();
    }
    fclose($out);
    exit;
}
