<?php

declare (strict_types=1);
$canManageGrades = display_can($viewAccess, 'manage_grades');
$isStudentPrimary = $user['role_name'] === 'Student';
$selectedGradeSubject = $selectedGradeSubject ?? null;
$personalGradeView = $isStudentPrimary && ($viewInput['view'] ?? '') === 'personal';
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Academic performance</p><h1>Grades</h1><p><?php 
echo $canManageGrades ? 'Open an assigned subject and manage its student grades.' : 'Review your recorded grades by subject.';
?></p></div></header>
<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Grades page sections';
$sectionNavigation = [];
if ($canManageGrades && !$personalGradeView) {
    $sectionNavigation[] = ['id' => 'portal-class-grades', 'label' => 'Class grades'];
}
if ($isStudentPrimary) {
    $sectionNavigation[] = ['id' => 'portal-my-grades', 'label' => 'My grades'];
}
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<?php 
if ($canManageGrades && !$personalGradeView) {
    ?><section class="section-scroll-target" id="portal-class-grades" data-section-target><?php 
    $gradeManagerContext = 'portal';
    require __DIR__ . '/../includes/part-grade-management.php';
    ?></section><?php 
}
if ($isStudentPrimary) {
    ?>
<section class="section section-scroll-target" id="portal-my-grades" data-section-target>
    <div class="section-heading">
        <div><h2><?php 
    echo $selectedGradeSubject ? e($selectedGradeSubject['course_code'] . ' - My grades') : 'My grades';
    ?></h2><p><?php 
    echo $selectedGradeSubject ? e($selectedGradeSubject['course_title'] . ' - ' . $selectedGradeSubject['section_name']) : 'Review grades and assigned teachers for your enrolled subjects.';
    ?></p></div>
        <div class="personal-record-actions">
            <?php 
    if ($selectedGradeSubject) {
        ?><a class="button button-secondary" href="<?php 
        echo e(url('/index/?page=grades&view=personal'));
        ?>">All subjects</a><?php 
    }
    ?>
            <?php 
    $recordViewTarget = 'student-grade-records';
    $recordViewLabel = 'Grade display';
    require __DIR__ . '/../includes/part-record-view-switch.php';
    ?>
        </div>
    </div>
    <div id="student-grade-records" class="record-view-container record-view-grades student-grade-records is-card-view" data-record-view-container data-view-storage="rfid-student-grades-view">
        <div class="table-wrap"><table><thead><tr><th>Subject</th><th>Teacher</th><th data-grade-term="prelim" <?php 
    echo $viewGradingSettings['has_prelim'] ? '' : 'hidden';
    ?>>Prelims</th><th data-grade-term="midterm" <?php 
    echo $viewGradingSettings['has_midterm'] ? '' : 'hidden';
    ?>>Midterms</th><th data-grade-term="final" <?php 
    echo $viewGradingSettings['has_final'] ? '' : 'hidden';
    ?>>Endterms</th><th>Overall</th><th>Status</th></tr></thead><tbody>
        <?php 
    foreach ($gradeRows as $grade) {
        $gradeStatus = $grade['status'] ?? 'unentered';
        ?><tr>
            <td class="student-grade-subject-cell" data-card-label="Subject">
                <div class="student-grade-heading"><a class="student-grade-subject-link" href="<?php 
        echo e(url('/index/?page=grades&offering_id=' . (int) $grade['class_offering_id'] . '&view=personal'));
        ?>"><strong><?php 
        echo e($grade['course_code']);
        ?></strong></a><span class="badge student-grade-component"><?php 
        echo e($grade['component_type'] ?? 'LEC');
        ?></span></div>
                <p class="student-grade-title"><?php 
        echo e($grade['title']);
        ?></p>
                <dl class="student-grade-details"><div><dt>Section</dt><dd><?php 
        echo e($grade['section_name']);
        ?></dd></div><div><dt>Academic term</dt><dd><span><?php 
        echo e($grade['semester_name']);
        ?></span><span><?php 
        echo e($grade['school_year_name']);
        ?></span></dd></div></dl>
            </td>
            <td class="student-grade-teacher-cell" data-card-label="Teacher"><span class="student-grade-teacher-name<?php 
        echo empty($grade['teacher_names']) ? ' is-unassigned' : '';
        ?>"><?php 
        echo e($grade['teacher_names'] ?? '' ?: 'No teacher assigned');
        ?></span></td>
            <td data-card-label="Prelims" data-grade-term="prelim" <?php 
        echo $viewGradingSettings['has_prelim'] ? '' : 'hidden';
        ?>><?php 
        echo e($grade['prelim'] ?? '—');
        ?></td>
            <td data-card-label="Midterms" data-grade-term="midterm" <?php 
        echo $viewGradingSettings['has_midterm'] ? '' : 'hidden';
        ?>><?php 
        echo e($grade['midterm'] ?? '—');
        ?></td>
            <td data-card-label="Endterms" data-grade-term="final" <?php 
        echo $viewGradingSettings['has_final'] ? '' : 'hidden';
        ?>><?php 
        echo e($grade['final'] ?? '—');
        ?></td>
            <td class="student-grade-overall-cell" data-card-label="Overall"><strong><?php 
        echo e($grade['overall'] ?? '—');
        ?></strong></td>
            <td data-card-label="Status"><span class="grade-status is-<?php 
        echo e($gradeStatus);
        ?>"><?php 
        echo e((($grade['is_simulated']??false)?'Simulated demo · ':'').($gradeStatus === 'conflict' ? 'Needs review' : ($gradeStatus === 'unentered' ? 'Not entered' : ucfirst($gradeStatus))));
        ?></span></td>
        </tr><?php 
    }
    ?>
        <?php 
    if (!$gradeRows) {
        ?><tr><td colspan="7" class="empty-state">You do not have any enrolled subjects yet.</td></tr><?php 
    }
    ?>
        </tbody></table></div>
    </div>
</section>
<?php 
}
?>
</div></div></div>






