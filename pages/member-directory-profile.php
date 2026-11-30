<?php

declare (strict_types=1);
if (!$viewedProfile) {
    ?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Campus directory</p><h1>Profile unavailable</h1><p>This person does not exist or is no longer visible in the campus directory.</p></div><a class="button button-secondary" href="<?php 
    echo e(url('/index/?page=people'));
    ?>">Back to people</a></header>
<div class="section-navigation-layout"><?php 
    $sectionNavigationLabel = 'Profile page sections';
    $sectionNavigation = [['id' => 'directory-profile-unavailable', 'label' => 'Profile unavailable']];
    require __DIR__ . '/../includes/part-section-navigation.php';
    ?><div class="section-navigation-content"><section class="card empty-state section-scroll-target" id="directory-profile-unavailable" data-section-target><h2>We couldn’t open this profile</h2><p>Try finding the person again from the People directory.</p></section></div></div></div>
<?php 
} else {
    $directory = $viewedProfile;
    $person = $directory['profile'];
    $personName = trim($person['first_name'] . ' ' . ($person['middle_name'] ? $person['middle_name'] . ' ' : '') . $person['last_name']);
    if (!empty($directory['is_private'])) {
        ?>
<div class="section-navigation-page directory-profile-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Campus profile</p><h1><?php 
        echo e($personName);
        ?></h1><p>This campus member has hidden their profile details from other students.</p></div><a class="button button-secondary" href="<?php 
        echo e(url('/index/?page=people'));
        ?>">People directory</a></header>
<div class="section-navigation-layout">
<?php 
        $sectionNavigationLabel = 'Private profile';
        $sectionNavigation = [['id' => 'directory-profile-private', 'label' => 'Private profile']];
        require __DIR__ . '/../includes/part-section-navigation.php';
        ?>
<div class="section-navigation-content"><section class="card empty-state section-scroll-target" id="directory-profile-private" data-section-target>
    <div class="empty-state-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15" r="1"/><path d="M12 16v2"/></svg></div>
    <h2><?php 
        echo e($personName);
        ?> has set their profile to private</h2>
    <p>Their account still appears where it is needed for classes, attendance, messaging, and other campus functions.</p>
</section></div></div></div>
<?php 
        return;
    }
    $sectionNavigation = [['id' => 'directory-profile-overview', 'label' => 'Profile overview']];
    if (!empty($directory['can_view_schedule'])) {
        $sectionNavigation[] = ['id' => 'directory-profile-schedule', 'label' => 'Class schedule'];
    }
    $sectionNavigation[] = ['id' => 'directory-profile-classes', 'label' => $directory['relationship_heading']];
    if ($directory['can_view_grades']) {
        $sectionNavigation[] = ['id' => 'directory-profile-grades', 'label' => 'Grades'];
    }
    if ($directory['can_view_attendance']) {
        $sectionNavigation[] = ['id' => 'directory-profile-attendance', 'label' => 'Attendance logs'];
    }
    ?>
<div class="section-navigation-page directory-profile-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Campus profile</p><h1><?php 
    echo e($personName);
    ?></h1><p>Identity, roles, and academic connections relevant to you.</p></div><div class="page-header-actions"><?php 
    if (display_uses_admin_area($viewAccess)) {
        ?><a class="button button-secondary" href="<?php 
        echo e(url('/admin/'));
        ?>">&larr; Return to Admin</a><a class="button button-primary" href="<?php 
        echo e(url('/admin/?page=users&q=' . urlencode($person['school_id'])));
        ?>">Manage in Admin</a><?php 
    } else {
        ?><a class="button button-secondary" href="<?php 
        echo e(url('/index/?page=people'));
        ?>">People directory</a><?php 
    }
    if ($directory['is_self']) {
        ?><a class="button button-primary" href="<?php 
        echo e(url('/index/?page=profile'));
        ?>">Edit my profile</a><?php 
    }
    ?></div></header>
<div class="section-navigation-layout">
<?php 
    $sectionNavigationLabel = $personName . ' profile sections';
    require __DIR__ . '/../includes/part-section-navigation.php';
    ?>
<div class="section-navigation-content">
<section class="card directory-profile-hero section-scroll-target" id="directory-profile-overview" data-section-target>
    <img class="directory-profile-avatar" src="<?php 
    echo e(url($person['profile_image_path'] ?: '/assets/images/default-avatar.svg'));
    ?>" alt="<?php 
    echo e($personName);
    ?> profile picture">
    <div class="directory-profile-identity"><p class="eyebrow"><?php 
    echo e($person['school_id']);
    ?></p><h2><?php 
    echo e($personName);
    ?></h2><div class="directory-role-list"><?php 
    foreach ($person['role_names'] as $role) {
        ?><span class="badge"><?php 
        echo e($role);
        ?></span><?php 
    }
    if ($person['status'] !== 'active') {
        ?><span class="badge badge-inactive"><?php 
        echo e($person['status']);
        ?></span><?php 
    }
    ?></div><p><?php 
    echo e($person['program_code'] && $person['section_name'] ? $person['program_code'] . ' · ' . $person['section_name'] : ($person['department_name'] ?: 'Campus member'));
    ?></p></div>
    <dl class="directory-profile-facts">
        <div><dt>Department</dt><dd><?php 
    echo e($person['department_code'] ? $person['department_code'] . ' — ' . $person['department_name'] : '—');
    ?></dd></div>
        <div><dt>Program</dt><dd><?php 
    echo e($person['program_code'] ? $person['program_code'] . ' — ' . $person['program_name'] : '—');
    ?></dd></div>
        <div><dt>Year & section</dt><dd><?php 
    echo e($person['section_name'] ?: '—');
    ?></dd></div>
        <?php 
    if ($directory['can_view_contact']) {
        ?><div><dt>School email</dt><dd><a href="mailto:<?php 
        echo e($person['email']);
        ?>"><?php 
        echo e($person['email']);
        ?></a></dd></div><?php 
    }
    ?>
    </dl>
</section>

<?php 
    if (!empty($directory['can_view_schedule'])) {
        $profileScheduleId = 'directory-profile-schedule';
        require __DIR__ . '/../includes/part-profile-schedule.php';
    }
    ?>
<section class="section section-scroll-target" id="directory-profile-classes" data-section-target>
    <div class="section-heading"><div><h2><?php 
    echo e($directory['relationship_heading']);
    ?></h2><p class="muted"><?php 
    echo e($directory['relationship_copy']);
    ?></p></div><span class="muted"><?php 
    echo e(count($directory['classes']));
    ?> <?php 
    echo count($directory['classes']) === 1 ? 'subject' : 'subjects';
    ?></span></div>
    <?php 
    if (!$directory['classes']) {
        ?><article class="card empty-state"><p>No shared or visible class connections were found.</p></article><?php 
    } else {
        ?><div class="directory-class-grid">
    <?php 
        foreach ($directory['classes'] as $class) {
            ?>
        <article class="card directory-class-card">
            <header><div><span class="badge"><?php 
            echo e($class['relationship']);
            ?></span><h3><a href="<?php 
            echo e(url('/index/?page=attendance&offering_id=' . $class['class_offering_id']));
            ?>"><?php 
            echo e($class['course_code']);
            ?></a></h3><p><?php 
            echo e($class['course_title']);
            ?></p></div><span class="directory-class-section"><?php 
            echo e($class['section_name']);
            ?></span></header>
            <dl><div><dt>Term</dt><dd><?php 
            echo e($class['school_year_name'] . ' · ' . $class['semester_name']);
            ?></dd></div><div><dt>Room</dt><dd><?php 
            echo e($class['room_code'] ?: 'TBA');
            ?></dd></div></dl>
            <?php 
            if ($class['schedules']) {
                ?><div class="directory-class-schedules"><?php 
                foreach ($class['schedules'] as $schedule) {
                    ?><span><?php 
                    echo e($schedule['day'] . ' · ' . format_time($schedule['start_time']) . '–' . format_time($schedule['end_time']));
                    ?></span><?php 
                }
                ?></div><?php 
            }
            ?>
            <?php 
            if ($class['teachers']) {
                ?><div class="directory-class-people"><span>Teacher<?php 
                echo count($class['teachers']) === 1 ? '' : 's';
                ?></span><?php 
                foreach ($class['teachers'] as $teacher) {
                    ?><a href="<?php 
                    echo e(url('/index/?page=profile&user_id=' . $teacher['id']));
                    ?>"><?php 
                    echo e($teacher['name']);
                    ?></a><?php 
                }
                ?></div><?php 
            }
            ?>
            <footer><a href="<?php 
            echo e(url('/index/?page=grades&offering_id=' . $class['class_offering_id'] . ($directory['is_self'] ? '&view=personal' : '')));
            ?>">Grades</a><a href="<?php 
            echo e(url('/index/?page=attendance&offering_id=' . $class['class_offering_id'] . ($directory['is_self'] ? '&view=personal' : '')));
            ?>">Attendance</a></footer>
        </article>
    <?php 
        }
        ?>
    </div><?php 
    }
    ?>
</section>

<?php 
    if ($directory['can_view_grades']) {
        ?>
<section class="section section-scroll-target" id="directory-profile-grades" data-section-target><div class="section-heading"><div><h2>Grades</h2><p class="muted"><?php 
        echo $directory['is_self'] ? 'Your recorded grades.' : 'Only grades within your authorized class scope are shown.';
        ?></p></div></div><div class="table-wrap"><table><thead><tr><th>Subject</th><th>Section</th><th data-grade-term="prelim" <?php 
        echo $viewGradingSettings['has_prelim'] ? '' : 'hidden';
        ?>>Prelims</th><th data-grade-term="midterm" <?php 
        echo $viewGradingSettings['has_midterm'] ? '' : 'hidden';
        ?>>Midterms</th><th data-grade-term="final" <?php 
        echo $viewGradingSettings['has_final'] ? '' : 'hidden';
        ?>>Endterms</th><th>Overall</th><th>Status</th></tr></thead><tbody><?php 
        foreach ($directory['grades'] as $grade) {
            ?><tr><td><a class="entity-link" href="<?php 
            echo e(url('/index/?page=grades&offering_id=' . $grade['class_offering_id']));
            ?>"><strong><?php 
            echo e($grade['course_code']);
            ?></strong><span><?php 
            echo e($grade['course_title']);
            ?></span></a></td><td><?php 
            echo e($grade['section_name']);
            ?></td><td data-grade-term="prelim" <?php 
            echo $viewGradingSettings['has_prelim'] ? '' : 'hidden';
            ?>><?php 
            echo e($grade['prelim'] ?? '—');
            ?></td><td data-grade-term="midterm" <?php 
            echo $viewGradingSettings['has_midterm'] ? '' : 'hidden';
            ?>><?php 
            echo e($grade['midterm'] ?? '—');
            ?></td><td data-grade-term="final" <?php 
            echo $viewGradingSettings['has_final'] ? '' : 'hidden';
            ?>><?php 
            echo e($grade['final'] ?? '—');
            ?></td><td><strong><?php 
            echo e($grade['overall'] ?? '—');
            ?></strong></td><td><span class="badge badge-<?php 
            echo e($grade['status']);
            ?>"><?php 
            echo e($grade['status'] === 'conflict' ? 'Needs review' : $grade['status']);
            ?></span></td></tr><?php 
        }
        if (!$directory['grades']) {
            ?><tr><td colspan="7" class="empty-state">No grades are recorded in the visible class scope.</td></tr><?php 
        }
        ?></tbody></table></div></section>
<?php 
    }
    ?>

<?php 
    if ($directory['can_view_attendance']) {
        ?>
<section class="section section-scroll-target" id="directory-profile-attendance" data-section-target><div class="section-heading"><div><h2>Attendance logs</h2><p class="muted"><?php 
        echo $directory['is_self'] ? 'Your latest attendance records.' : 'The latest 100 records from classes assigned to you or your authorized scope.';
        ?></p></div></div><div class="directory-attendance-summary"><?php 
        foreach (['Present', 'Late', 'Absent', 'Excused'] as $status) {
            ?><span class="is-<?php 
            echo e(strtolower($status));
            ?>"><small><?php 
            echo e($status);
            ?></small><strong><?php 
            echo e($directory['attendance_summary'][$status] ?? 0);
            ?></strong></span><?php 
        }
        ?></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Subject</th><th>Section</th><th>Status</th><th>Time in</th><th>Source</th></tr></thead><tbody><?php 
        foreach ($directory['attendance'] as $record) {
            ?><tr><td><?php 
            echo e($record['attendance_date']);
            ?></td><td><a class="entity-link" href="<?php 
            echo e(url('/index/?page=attendance&offering_id=' . $record['class_offering_id']));
            ?>"><strong><?php 
            echo e($record['course_code']);
            ?></strong><span><?php 
            echo e($record['course_title']);
            ?></span></a></td><td><?php 
            echo e($record['section_name']);
            ?></td><td><span class="attendance-status is-<?php 
            echo e(strtolower($record['status']));
            ?>"><?php 
            echo e($record['status']);
            ?></span></td><td><?php 
            echo e(format_time($record['time_in']));
            ?></td><td><?php 
            echo e(str_replace('_', ' ', $record['source']));
            ?></td></tr><?php 
        }
        if (!$directory['attendance']) {
            ?><tr><td colspan="6" class="empty-state">No attendance records exist in the visible class scope.</td></tr><?php 
        }
        ?></tbody></table></div></section>
<?php 
    }
    ?>
</div></div></div>
<?php 
}
