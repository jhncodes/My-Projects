<?php

declare (strict_types=1);
/** @param resource $stream */
function analytics_csv_row($stream, array $values): void
{
    $cells = array_map(static function ($value): string {
        $text = (string) ($value ?? '');
        // Apply this to metadata as well as records: filter labels may contain user-entered text.
        return preg_match('/^[\s]*[=+@-]/u', $text) ? "'" . $text : $text;
    }, $values);
    fputcsv($stream, $cells, ',', '"', '', "\r\n");
}
function analytics_csv_date(?string $value, bool $withTime = false): string
{
    if (!$value) {
        return 'Not yet available';
    }
    try {
        return (new DateTimeImmutable($value))->format($withTime ? 'M j, Y, g:i A' : 'M j, Y');
    } catch (Exception) {
        return 'Not available';
    }
}
/** @param resource $stream */
function analytics_csv_heading($stream, string $section, array $metadata, array $records): void
{
    $sectionTitle = $metadata['section_title'] ?? 'Explore patterns';
    analytics_csv_row($stream, ['CampusTrack Analytics', $sectionTitle]);
    analytics_csv_row($stream, ['Report', $records['title'] ?? $sectionTitle . ' records']);
    analytics_csv_row($stream, ['Export generated', analytics_csv_date($metadata['calculated_at'], true)]);
    analytics_csv_row($stream, ['Campus timezone', $metadata['timezone']]);
    analytics_csv_row($stream, ['Access scope', $metadata['scope']]);
    analytics_csv_row($stream, ['Matching records', $records['total']]);
    analytics_csv_row($stream, []);
    analytics_csv_row($stream, ['Applied filters']);
    foreach ($metadata['filter_labels'] as $label => $value) {
        analytics_csv_row($stream, [$label, in_array($label, ['From', 'Through'], true) ? analytics_csv_date($value) : $value]);
    }
    analytics_csv_row($stream, []);
    analytics_csv_row($stream, ['Calculation notes']);
    if(isset($records['columns']['data_origin']))analytics_csv_row($stream,['Data origin','Rows labelled Simulated demo are generated demonstration scores, not actual assessed grades.']);
    analytics_csv_row($stream, ['Calculation version', $metadata['version']]);
    foreach ($metadata['definitions'] as $definition) {
        analytics_csv_row($stream, ['How calculated', $records['formula'] ?? $definition['formula']]);
        analytics_csv_row($stream, ['Unit of analysis', $definition['grain']]);
        analytics_csv_row($stream, ['Excluded from calculations', implode('; ', $definition['exclusions'])]);
    }
    if (isset($records['description'])) {
        analytics_csv_row($stream, ['Report context', $records['description']]);
    }
    if (isset($records['coverage'])) {
        analytics_csv_row($stream, ['Coverage', $records['coverage']]);
    }
    analytics_csv_row($stream, ['Historical coverage', 'Eligibility and policy history begins ' . analytics_csv_date($metadata['baseline_at'], true) . '. Earlier records may have unknown eligibility or policies; legacy class labels use current metadata.']);
    analytics_csv_row($stream, ['Analytics facts updated', analytics_csv_date($metadata['built_at'], true)]);
    analytics_csv_row($stream, ['Refresh status', $metadata['stale'] ? 'Refresh pending' : 'Up to date']);
    analytics_csv_row($stream, ['Missing values', 'Blank cells mean unavailable or not recorded. Missing values are not zero.']);
    if (!$records['total']) {
        analytics_csv_row($stream, ['Results', 'No matching records for the applied filters.']);
    }
    analytics_csv_row($stream, []);
    analytics_csv_row($stream, array_values($records['columns']));
}
function analytics_csv_record(array $columns, array $record): array
{
    $values = [];
    foreach (array_keys($columns) as $field) {
        $value = $record[$field] ?? '';
        if (in_array($field, ['start_time', 'end_time', 'start', 'end', 'hour'], true) && preg_match('/^\d{2}:\d{2}(?::\d{2})?$/', (string) $value)) {
            $value = (new DateTimeImmutable($value))->format('g:i A');
        } elseif (in_array($field, ['created_at', 'finalized_at'], true) && $value !== '') {
            $value = analytics_csv_date((string) $value, true);
        } elseif (in_array($field, ['outcome', 'reason_code'], true)) {
            $value = ucfirst(str_replace('_', ' ', (string) $value));
        }
        $values[] = $value;
    }
    return $values;
}
