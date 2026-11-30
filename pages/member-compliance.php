<?php

declare (strict_types=1);
$isTeacherCompliance = (bool) ($isTeacherCompliance ?? false);
$isStudentCompliance = (bool) ($isStudentCompliance ?? false);
$subjectComplianceRows = $subjectComplianceRows ?? [];
$studentCompliance = $isStudentCompliance ? $complianceRows[0] ?? [] : [];
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Attendance requirements</p><h1>Compliance</h1><p><?php 
echo $isTeacherCompliance ? 'Review compliance only for students enrolled in your assigned subjects.' : 'Each deficiency is traced to class, event, or formation attendance.';
?></p></div></header>
<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Compliance page sections';
$sectionNavigation = [['id' => 'portal-compliance-summary', 'label' => 'Compliance summary']];
if ($isStudentCompliance) {
    $sectionNavigation[] = ['id' => 'portal-subject-compliance', 'label' => 'Per-subject compliance'];
}
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<section class="section-scroll-target" id="portal-compliance-summary" data-section-target>
    <div class="section-heading">
        <div>
            <h2>General compliance summary</h2>
            <p class="muted"><?php 
echo $isTeacherCompliance ? 'Each subject is listed separately so attendance deficiencies stay tied to the correct class.' : 'Attendance deficiencies calculated using the current campus rules.';
?></p>
        </div>
        <?php 
if (!$isStudentCompliance && $compliancePagination) {
    ?>
            <span class="muted">Showing <?php 
    echo e($compliancePagination['from']);
    ?>–<?php 
    echo e($compliancePagination['to']);
    ?> of <?php 
    echo e($compliancePagination['total']);
    ?> students</span>
        <?php 
}
?>
    </div>

    <?php 
if (!$isStudentCompliance) {
    ?>
    <!-- Search & Filters Form -->
    <form method="get" action="<?php 
    echo e(url('/index/'));
    ?>" class="inline-form card data-filter-form" style="margin-bottom: 16px;">
        <input type="hidden" name="page" value="compliance">
        <label class="field filter-search" style="flex:1;">
            <span>Search students</span>
            <input type="search" name="q" value="<?php 
    echo e($filters['q'] ?? $viewInput['q'] ?? '');
    ?>" placeholder="Name or school ID…">
        </label>
        <?php 
    if (!empty($programs)) {
        ?>
        <label class="field">
            <span>Program</span>
            <select name="program_id" data-searchable>
                <option value="">All programs</option>
                <?php 
        foreach ($programs as $prog) {
            ?>
                    <option value="<?php 
            echo e($prog['id']);
            ?>" <?php 
            echo (string) ($filters['program_id'] ?? $viewInput['program_id'] ?? '') === (string) $prog['id'] ? 'selected' : '';
            ?>><?php 
            echo e($prog['name']);
            ?></option>
                <?php 
        }
        ?>
            </select>
        </label>
        <?php 
    }
    ?>
        <?php 
    if (!empty($sections)) {
        ?>
        <label class="field">
            <span>Section</span>
            <select name="section_id" data-searchable>
                <option value="">All sections</option>
                <?php 
        foreach ($sections as $sec) {
            ?>
                    <option value="<?php 
            echo e($sec['id']);
            ?>" <?php 
            echo (string) ($filters['section_id'] ?? $viewInput['section_id'] ?? '') === (string) $sec['id'] ? 'selected' : '';
            ?>><?php 
            echo e($sec['name']);
            ?></option>
                <?php 
        }
        ?>
            </select>
        </label>
        <?php 
    }
    ?>
        <div class="filter-actions">
            <button class="button button-primary">Apply filters</button>
            <a class="button button-secondary" href="<?php 
    echo e(url('/index/?page=compliance'));
    ?>">Clear</a>
        </div>
    </form>
    <?php 
}
?>

    <?php 
if ($isStudentCompliance) {
    ?>
    <div class="compliance-overview-grid">
        <article class="compliance-overview-card"><span>Class absences</span><strong><?php 
    echo e($studentCompliance['absences'] ?? 0);
    ?></strong></article>
        <article class="compliance-overview-card"><span>Tardies</span><strong><?php 
    echo e($studentCompliance['tardies'] ?? 0);
    ?></strong></article>
        <article class="compliance-overview-card"><span>Tardy equivalent</span><strong><?php 
    echo e($studentCompliance['tardy_equivalent'] ?? 0);
    ?></strong></article>
        <article class="compliance-overview-card"><span>Missed events</span><strong><?php 
    echo e($studentCompliance['missed_events'] ?? 0);
    ?></strong></article>
        <article class="compliance-overview-card"><span>Missed recollections</span><strong><?php 
    echo e($studentCompliance['missed_recollections'] ?? 0);
    ?></strong></article>
        <article class="compliance-overview-card is-total"><span>Total deficiencies</span><strong><?php 
    echo e($studentCompliance['total_deficiencies'] ?? 0);
    ?></strong></article>
    </div>
    <?php 
} else {
    ?>
    <div class="table-wrap"><table data-no-datatable><thead><tr><th>Student</th><?php 
    if ($isTeacherCompliance) {
        ?><th>Subject code</th><?php 
    }
    ?><th>Section</th><th>Class absences</th><th>Tardies</th><th>Tardy equivalent</th><th>Missed events</th><th>Missed recollections</th><th>Total</th></tr></thead><tbody>
    <?php 
    foreach ($complianceRows as $row) {
        ?><tr>
        <td>
            <a class="entity-user-trigger" data-entity-user data-user-id="<?php 
        echo e($row['id']);
        ?>" data-user-name="<?php 
        echo e($row['student_name']);
        ?>" data-user-school-id="<?php 
        echo e($row['school_id']);
        ?>" data-user-role="Student" href="<?php 
        echo e(url('/index/?page=directory_profile&id=' . (int) $row['id']));
        ?>">
                <strong><?php 
        echo e($row['student_name']);
        ?></strong>
            </a>
            <br><span class="muted"><?php 
        echo e($row['school_id']);
        ?></span>
        </td>
        <?php 
        if ($isTeacherCompliance) {
            ?><td><a class="entity-link" href="<?php 
            echo e(url('/index/?page=attendance&offering_id=' . (int) $row['class_offering_id']));
            ?>" title="Open <?php 
            echo e($row['course_title']);
            ?> attendance"><?php 
            echo e($row['course_code']);
            ?></a></td><?php 
        }
        ?>
        <td><?php 
        echo e($row['section_name']);
        ?></td><td><?php 
        echo e($row['absences']);
        ?></td><td><?php 
        echo e($row['tardies']);
        ?></td><td><?php 
        echo e($row['tardy_equivalent']);
        ?></td><td><?php 
        echo e($row['missed_events']);
        ?></td><td><?php 
        echo e($row['missed_recollections']);
        ?></td><td><span class="badge <?php 
        echo $row['total_deficiencies'] ? 'badge-absent' : 'badge-active';
        ?>"><?php 
        echo e($row['total_deficiencies']);
        ?></span></td>
    </tr><?php 
    }
    ?>
    <?php 
    if (!$complianceRows) {
        ?><tr><td colspan="<?php 
        echo $isTeacherCompliance ? '9' : '8';
        ?>" class="empty-state"><?php 
        echo $isTeacherCompliance ? 'No active students are enrolled in your assigned subjects.' : 'No compliance records are available.';
        ?></td></tr><?php 
    }
    ?>
    </tbody></table></div>
    <?php 
    if ($compliancePagination && $compliancePagination['pages'] > 1) {
        ?>
        <nav class="server-pagination" aria-label="Compliance pages">
            <?php 
        for ($pageNumber = 1; $pageNumber <= $compliancePagination['pages']; $pageNumber++) {
            ?>
                <?php 
            $pageQuery = http_build_query(array_filter(['page' => 'compliance', 'q' => $filters['q'] ?? $viewInput['q'] ?? '', 'program_id' => $filters['program_id'] ?? $viewInput['program_id'] ?? '', 'section_id' => $filters['section_id'] ?? $viewInput['section_id'] ?? '', 'compliance_page' => $pageNumber], static fn($v) => $v !== '' && $v !== 0));
            ?>
                <a class="<?php 
            echo $pageNumber === $compliancePagination['page'] ? 'is-active' : '';
            ?>" href="<?php 
            echo e(url('/index/?' . $pageQuery));
            ?>" <?php 
            echo $pageNumber === $compliancePagination['page'] ? 'aria-current="page"' : '';
            ?>><?php 
            echo e($pageNumber);
            ?></a>
            <?php 
        }
        ?>
        </nav>
    <?php 
    }
    ?>
    <?php 
}
?>
    <p class="compliance-rule-note muted">Tardy equivalents use the current attendance rule. Missed required events and recollections are counted only when an absence or incomplete record exists.</p>
</section>

<?php 
if ($isStudentCompliance) {
    ?>
<section class="section section-scroll-target" id="portal-subject-compliance" data-section-target>
    <div class="section-heading">
        <div><h2>Per-subject compliance</h2><p class="muted">Review class absences and tardies separately for each enrolled subject.</p></div>
        <?php 
    $recordViewTarget = 'student-subject-compliance';
    $recordViewLabel = 'Subject compliance display';
    require __DIR__ . '/../includes/part-record-view-switch.php';
    ?>
    </div>
    <div id="student-subject-compliance" class="record-view-container record-view-compliance is-card-view" data-record-view-container data-view-storage="rfid-student-compliance-view">
        <div class="table-wrap"><table><thead><tr><th>Course</th><th>Section</th><th>Absences</th><th>Tardies</th><th>Tardy equivalent</th><th>Deficiencies</th></tr></thead><tbody>
        <?php 
    foreach ($subjectComplianceRows as $subject) {
        ?><tr>
            <td data-card-label="Course"><a class="entity-link" href="<?php 
        echo e(url('/index/?page=attendance&offering_id=' . (int) $subject['class_offering_id'] . '&view=personal'));
        ?>"><strong><?php 
        echo e($subject['course_code']);
        ?></strong><span><?php 
        echo e($subject['course_title']);
        ?></span></a></td>
            <td data-card-label="Section"><?php 
        echo e($subject['section_name']);
        ?></td>
            <td data-card-label="Absences"><?php 
        echo e($subject['absences']);
        ?></td>
            <td data-card-label="Tardies"><?php 
        echo e($subject['tardies']);
        ?></td>
            <td data-card-label="Tardy equivalent"><?php 
        echo e($subject['tardy_equivalent']);
        ?></td>
            <td data-card-label="Deficiencies"><span class="badge <?php 
        echo $subject['class_deficiencies'] ? 'badge-absent' : 'badge-active';
        ?>"><?php 
        echo e($subject['class_deficiencies']);
        ?></span></td>
        </tr><?php 
    }
    ?>
        <?php 
    if (!$subjectComplianceRows) {
        ?><tr><td colspan="6" class="empty-state">You do not have any active enrolled subjects yet.</td></tr><?php 
    }
    ?>
        </tbody></table></div>
    </div>
</section>
<?php 
}
?>
</div></div></div>
<?php 
unset($isTeacherCompliance, $isStudentCompliance, $subjectComplianceRows, $studentCompliance);
