<?php

declare (strict_types=1);
$selected = $selectedSeatPlanSubject ?? null;
$canEditLayout = display_can($viewAccess, 'manage_seat_plans');
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Classroom tools</p><h1>Seat Plans</h1><p><?php 
echo $canEditLayout ? 'Configure classroom layouts for assigned subjects.' : 'Assign enrolled students to prepared classroom seat plans. Layouts are managed by an administrator.';
?></p></div><?php 
if ($selected) {
    ?><a class="button button-secondary" href="<?php 
    echo e(url('/index/?page=seat-plans'));
    ?>">&larr; All subjects</a><?php 
}
?></header>
<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Seat plans page sections';
$sectionNavigation = [['id' => $selected ? 'portal-seat-plan-workspace' : 'portal-seat-plan-subjects', 'label' => $selected ? 'Seat-plan workspace' : 'Assigned subjects']];
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<?php 
if (!$selected) {
    ?>
<section class="section-scroll-target" id="portal-seat-plan-subjects" data-section-target data-seat-plan-subject-browser>
    <div class="section-heading seat-plan-subject-heading"><div><h2>Assigned subjects</h2><p class="muted">Choose a subject to review its prepared room plan and assign students.</p></div><div class="schedule-view-switcher" role="group" aria-label="Subject layout"><button type="button" class="schedule-view-button is-active" data-seat-plan-subject-view="cards" aria-pressed="true">Cards</button><button type="button" class="schedule-view-button" data-seat-plan-subject-view="list" aria-pressed="false">List</button></div></div>
    <label class="field seat-plan-subject-search"><span>Search subjects</span><input type="search" placeholder="Course, section, or room" data-seat-plan-subject-search autocomplete="off"></label>
    <div class="seat-plan-subject-grid" data-seat-plan-subject-results>
    <?php 
    foreach ($seatPlanSubjects ?? [] as $subject) {
        $search = strtolower(implode(' ', [$subject['course_code'], $subject['course_title'], $subject['program_code'], $subject['section_name'], $subject['room_code'] ?? '', $subject['room_name'] ?? '']));
        ?>
        <article class="card seat-plan-subject-card" data-seat-plan-subject data-search="<?php 
        echo e($search);
        ?>">
            <div class="seat-plan-subject-card-head"><div><span class="eyebrow"><?php 
        echo e($subject['program_code'] . ' · ' . $subject['section_name']);
        ?></span><h3><?php 
        echo e($subject['course_code']);
        ?> — <?php 
        echo e($subject['course_title']);
        ?></h3></div><?php 
        if (!$subject['room_id']) {
            ?><span class="badge badge-late">Room required</span><?php 
        } elseif (!$subject['seat_plan_id']) {
            ?><span class="badge badge-late">Seat plan required</span><?php 
        } else {
            ?><span class="badge badge-active">Ready</span><?php 
        }
        ?></div>
            <dl class="seat-plan-subject-facts"><div><dt>Room</dt><dd><?php 
        echo e($subject['room_code'] ? $subject['room_code'] . ' — ' . $subject['room_name'] : 'No room assigned');
        ?></dd></div><div><dt>Layout</dt><dd><?php 
        echo $subject['seat_plan_id'] ? e($subject['seat_plan_name'] . ' · ' . $subject['seat_count'] . ' cells') : 'Not configured';
        ?></dd></div></dl>
            <?php 
        if ($subject['schedules']) {
            ?>
                <dl class="seat-plan-subject-schedule" aria-label="Meeting schedule">
                    <?php 
            foreach ($subject['schedules'] as $meetingSchedule) {
                $scheduleParts = explode(' ', (string) $meetingSchedule, 2);
                $timeRange = preg_replace('/\b0(?=[1-9]:)/', '', $scheduleParts[1] ?? '');
                $timeRange = preg_replace('/\s*[-\x{2013}\x{2014}]\s*/u', ' – ', $timeRange);
                ?>
                        <div><dt><?php 
                echo e($scheduleParts[0]);
                ?></dt><dd><?php 
                echo e($timeRange);
                ?></dd></div>
                    <?php 
            }
            ?>
                </dl>
            <?php 
        }
        ?>
            <?php 
        if ($subject['room_id']) {
            ?><a class="button button-primary button-block" href="<?php 
            echo e(url('/index/?page=seat-plans&offering_id=' . $subject['id'] . '&room_id=' . $subject['room_id']));
            ?>">Open seat plan</a><?php 
        } else {
            ?><p class="inline-notice is-warning">Ask an administrator to assign a room and prepare its seat plan.</p><?php 
        }
        ?>
        </article>
    <?php 
    }
    ?>
    <?php 
    if (empty($seatPlanSubjects)) {
        ?><div class="card empty-state"><h3>No assigned subjects</h3><p>Your subjects will appear here after an administrator assigns them to you.</p></div><?php 
    }
    ?>
    </div>
    <p class="muted seat-plan-subject-empty" data-seat-plan-subject-empty hidden>No subjects match that search.</p>
</section>
<?php 
} else {
    ?>
<section class="section-scroll-target" id="portal-seat-plan-workspace" data-section-target>
    <div class="seat-plan-selected-subject card"><div><span class="eyebrow"><?php 
    echo e($selected['program_code'] . ' · ' . $selected['section_name']);
    ?></span><h2><?php 
    echo e($selected['course_code'] . ' — ' . $selected['course_title']);
    ?></h2><p><?php 
    echo e($selected['room_code'] . ' — ' . $selected['room_name']);
    ?></p></div><?php 
    if (!$selected['seat_plan_id']) {
        ?><span class="badge badge-late">No seat plan yet</span><?php 
    } else {
        ?><span class="badge badge-active"><?php 
        echo e($selected['seat_plan_name']);
        ?></span><?php 
    }
    ?></div>
    <?php 
    if ($canEditLayout) {
        $seatPlanContext = 'teacher';
        require __DIR__ . '/../includes/part-seat-plan-editor.php';
    } else {
        ?>
    <p class="inline-notice">Choose <strong>Assign seats</strong>, then select a seat and an enrolled student. This changes only this class's assignments.</p>
    <?php 
        $liveSeatPlanContext = 'subject-assignment';
        $liveSeatPlanMode = 'subject';
        $liveSeatPlanOfferingId = (int) $selected['id'];
        require __DIR__ . '/../includes/part-live-seat-plan.php';
    }
    ?>
</section>
<?php 
}
?>
</div>
</div>
</div>






