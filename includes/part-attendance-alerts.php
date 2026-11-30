<?php

declare (strict_types=1);
$smsActor = (int) display_user($viewAccess)['id'];
if (!$attendanceAlertsAllowed) {
    return;
}
$smsCompact = $smsCompact ?? false;
$smsTeacherPage = $smsTeacherPage ?? false;
$smsScopePrefix = str_starts_with($viewRequestUri ?? '', '/admin') ? '/admin/' : '/index/';
?>
<section id="attendance-alerts" class="card section-scroll-target attendance-alerts <?php 
echo $smsCompact ? 'sms-dashboard' : '';
?>" data-section-target data-sms-alerts data-compact="<?php 
echo $smsCompact ? '1' : '0';
?>" data-teacher-sms="<?php
echo $smsTeacherPage ? '1' : '0';
?>" data-endpoint="<?php 
echo e(url('/api/attendance-sms.php'));
?>">
    <?php 
echo $csrfField;
?>
    <div class="section-heading"><div><p class="eyebrow">Student follow-up</p><h2><?php 
echo $smsTeacherPage ? 'Students needing follow-up' : ($smsCompact ? 'Attendance alerts' : 'Attendance summary & alerts');
?></h2><p class="muted"><?php if ($smsTeacherPage) { ?>
    Filter by status or subject. Each notice goes to the student’s registered mobile number.
<?php } else { ?>
    Finalized sessions combine lecture and lab per subject. Absence equivalents include converted tardies. Warning applies at 4?6 equivalents and Dropped applies from 7. These attendance labels do not change enrollment.
<?php } ?></p></div><?php
if ($smsCompact) {
    ?><a class="button button-secondary button-small" href="<?php 
    echo e(url($smsScopePrefix . '?page=attendance#attendance-alerts'));
    ?>">View all attendance alerts</a><?php 
}
?></div>
    <div class="sms-summary" data-sms-summary aria-live="polite"></div>
    <?php 
if (!$smsCompact) {
    ?>
    <form class="sms-filters" data-sms-filters data-no-page-loader>
        <label class="field"><span>Student name or ID</span><input type="search" name="q" maxlength="100" placeholder="Search students or subject code…"></label>
        <label class="field"><span>Subject</span><select name="subject" data-searchable><option value="">All permitted subjects</option></select></label>
        <label class="field"><span>Section</span><select name="section" data-searchable><option value="">All permitted sections</option></select></label>
        <label class="field"><span>Semester</span><select name="semester" data-searchable><option value="">All semesters</option></select></label>
        <label class="field"><span>Alerts</span><select name="alert"><?php if ($smsTeacherPage) { ?>
            <option value="all">Warning and Dropped</option><option value="threshold">Warning</option><option value="dropped">Dropped</option>
        <?php } else { ?>
            <option value="all">All students</option><option value="pending">Needs follow-up</option><option value="threshold">Warning</option><option value="dropped">Dropped status</option><option value="review">Enrollment needs review</option>
        <?php } ?></select></label>
        <label class="field"><span>SMS status</span><select name="sms_status"><option value="">All statuses</option><option value="queued">Queued</option><option value="accepted">Accepted</option><option value="delivered">Delivered</option><option value="failed">Failed</option><option value="unknown">Delivery unknown</option><option value="stale">Needs another review</option><option value="undelivered">Undelivered</option></select></label>
        <div class="sms-filter-actions"><button type="submit" class="button button-secondary">Apply filters</button><button type="reset" class="button button-secondary">Reset</button></div>
    </form>
    <?php 
    if (!$smsTeacherPage && display_can($viewAccess, 'send_attendance_sms')) {
        ?><div class="sms-bulk"><span data-sms-selection-count>0 selected · up to 100</span><span class="sms-disabled-hint" tabindex="0" data-sms-bulk-hint data-tooltip="Select students first."><button type="button" class="button button-primary button-small" data-sms-review-selected disabled>Review selected messages</button></span><button type="button" class="button button-secondary button-small" data-sms-clear disabled>Clear selection</button></div><?php 
    }
    ?>
    <?php 
}
?>
    <div class="sms-refresh-row"><p class="field-help" data-sms-status role="status">Loading attendance summary…</p><button type="button" class="button button-secondary button-small" data-sms-refresh>Refresh totals</button></div>
    <div class="sms-records" data-sms-records></div>
    <div class="sms-pagination"><span data-sms-page-summary></span><div class="table-actions"><button type="button" class="button button-secondary button-small" data-sms-previous disabled>Previous</button><button type="button" class="button button-secondary button-small" data-sms-next disabled>Next</button></div></div>
    <?php 
if (display_can($viewAccess, 'send_attendance_sms')) {
    ?>
    <dialog class="app-dialog app-dialog-large sms-review-dialog" data-sms-review-dialog aria-labelledby="sms-review-heading">
        <div class="app-dialog-shell"><header class="app-dialog-header"><div><p class="eyebrow">Attendance notices</p><h2 id="sms-review-heading">Review SMS messages</h2><p class="muted">Check each recipient and message before sending.</p></div><button type="button" class="dialog-close" data-sms-review-close aria-label="Close SMS review">×</button></header>
        <div class="app-dialog-body"><div data-sms-review-items></div><p data-sms-review-status role="status"></p><div class="sms-review-actions"><button type="button" class="button button-secondary" data-sms-review-close>Close</button><button type="button" class="button button-primary" data-sms-confirm disabled>Confirm and send SMS</button></div></div></div>
    </dialog>
    <?php 
}
?>
</section>
<?php 
unset($smsCompact, $smsTeacherPage);
