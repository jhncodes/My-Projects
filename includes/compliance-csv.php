<?php

declare (strict_types=1);
function compliance_csv_heading($out): void
{
    fwrite($out, "﻿");
    fputcsv($out, ['Student ID', 'Student Name', 'Section', 'Absences', 'Tardies', 'Tardy Equivalent', 'Missed Events', 'Missed Recollections', 'Total Deficiencies'], ',', '"', '');
}
function compliance_csv_row($out, array $row): void
{
    fputcsv($out, [$row['school_id'], $row['student_name'], $row['section_name'] ?? 'Unassigned', $row['absences'], $row['tardies'], $row['tardy_equivalent'], $row['missed_events'], $row['missed_recollections'], $row['total_deficiencies']], ',', '"', '');
}
