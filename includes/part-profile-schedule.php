<?php

declare (strict_types=1);
$profileSchedule = $directory['schedule'];
$scheduleRows = $profileSchedule['rows'];
$scheduleViewId = $profileScheduleId;
$scheduleHeadingMode = 'section';
$scheduleTitle = 'Class schedule';
$scheduleDescription = $directory['is_teacher'] && $directory['is_student'] ? 'Enrolled classes and teaching assignments for ' . $personName . '.' : ($directory['is_teacher'] ? 'Teaching assignments for ' : 'Enrolled classes for ') . $personName . '.';
$scheduleEmptyTitle = isset($profileSchedule['error']) ? 'Choose an academic term' : 'No classes scheduled';
$scheduleEmptyDescription = $profileSchedule['error'] ?? 'No meeting schedules are recorded for this person in the selected academic term.';
?>
<section class="section section-scroll-target" id="<?php 
echo e($profileScheduleId);
?>" data-section-target>
    <?php 
if ($profileSchedule['terms']) {
    ?>
        <form class="card inline-form data-filter-form" method="get" action="<?php 
    echo e(url((display_uses_admin_area($viewAccess) ? '/admin/' : '/index/') . '#' . $profileScheduleId));
    ?>">
            <input type="hidden" name="page" value="profile">
            <input type="hidden" name="user_id" value="<?php 
    echo (int) $person['id'];
    ?>">
            <label class="field"><span>Academic term</span><select name="schedule_semester_id" aria-label="Academic term for this person's schedule">
                <?php 
    foreach ($profileSchedule['terms'] as $term) {
        ?><option value="<?php 
        echo (int) $term['id'];
        ?>"<?php 
        echo (int) $term['id'] === $profileSchedule['semester_id'] ? ' selected' : '';
        ?>><?php 
        echo e($term['school_year_name'] . ' · ' . $term['name']);
        ?></option><?php 
    }
    ?>
            </select></label>
            <button type="submit" class="button button-secondary">View schedule</button>
        </form>
    <?php 
}
?>
    <?php 
require __DIR__ . '/part-portal-schedule-views.php';
?>
</section>
<?php 
unset($scheduleEmptyTitle, $scheduleEmptyDescription);
