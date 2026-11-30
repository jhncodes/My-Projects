<?php

declare (strict_types=1);
if (isset($rosterActivity)) { require __DIR__ . '/recollection-roster.php'; return; }
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Section activities</p><h1>Recollections & retreats</h1><p>Schedule section-specific programs and track required attendance.</p></div></header>
<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Recollections and retreats page sections';
$sectionNavigation = [['id' => 'recollections-setup', 'label' => 'Activity setup & scanning'], ['id' => 'recollections-attendance-management', 'label' => 'Attendance management'], ['id' => 'recollections-directory', 'label' => 'Scheduled activities']];
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<section class="section-scroll-target" id="recollections-setup" data-section-target>
<div class="section-heading"><div><h2>Activity setup & scanning</h2><p class="muted">Schedule a formation activity or record attendance using an RFID UID.</p></div></div>
<div class="grid grid-2">
    <article class="card"><h2>Schedule activity</h2><form method="post" class="stack"><?php 
echo $csrfField;
?><input type="hidden" name="action" value="create_recollection"><input type="hidden" name="targets_submitted" value="1">
        <div class="form-grid"><label class="field"><span>Type</span><select name="type"><option>Recollection</option><option>Retreat</option></select></label><label class="field"><span>Section</span><select name="section_id"><?php 
foreach ($sections as $section) {
    ?><option value="<?php 
    echo e($section['id']);
    ?>"><?php 
    echo e($section['name']);
    ?></option><?php 
}
?></select></label></div>
        <label class="field"><span>Title</span><input name="title" required></label><?php 
require __DIR__ . '/../includes/part-recollection-schedule-fields.php';
?><label class="field"><span>Facilitator</span><input name="facilitator"></label>
        <fieldset class="activity-involvement" data-recollection-people-picker><legend>Other people</legend><p class="field-help">Add several individuals, whole roles, or both. Section students and their assigned teachers are included automatically.</p>
            <label class="field"><span>Roles</span><select name="other_role_ids[]" multiple data-searchable><?php 
foreach ($roles as $role) {
    ?><option value="<?php 
    echo e($role['id']);
    ?>"><?php 
    echo e($role['name']);
    ?></option><?php 
}
?></select><small class="field-help">Selecting Dean, for example, includes every active user who currently has the Dean role.</small></label>
            <?php 
$lookupName = 'other_person_candidate';
$lookupLabel = 'People';
$lookupPlaceholder = 'Search by school ID or name';
$lookupContext = 'recollection_invitees';
$lookupRequired = false;
require __DIR__ . '/../includes/part-remote-user-lookup.php';
unset($lookupName, $lookupLabel, $lookupPlaceholder, $lookupContext, $lookupRequired);
?>
            <div class="selected-people" data-selected-people aria-live="polite"><p class="field-help" data-selected-people-empty>No individual people added yet.</p></div>
        </fieldset>
        <label><input type="checkbox" name="attendance_required" checked> Attendance required</label><button class="button button-primary">Schedule activity</button>
    </form></article>
    <article class="card"><h2>RFID attendance entry</h2><form method="post" class="stack"><?php 
echo $csrfField;
?><input type="hidden" name="action" value="recollection_scan"><div class="form-grid"><label class="field"><span>Activity</span><select name="recollection_id" data-linked-detail="scan-activity-section"><?php 
foreach ($recollections as $item) {
    ?><option value="<?php 
    echo e($item['id']);
    ?>" data-detail="<?php 
    echo e($item['section_name']);
    ?>"><?php 
    echo e($item['title']);
    ?></option><?php 
}
?></select></label><label class="field"><span>Section</span><input id="scan-activity-section" value="<?php 
echo e($recollections[0]['section_name'] ?? '');
?>" readonly></label></div><label class="field"><span>RFID UID</span><input id="recollection-uid" name="uid" required pattern="[A-Fa-f0-9]{8,20}"></label><button class="button button-primary">Record attendance</button></form></article>
</div>
</section>
<section class="section section-scroll-target" id="recollections-attendance-management" data-section-target>
<div class="section-heading"><div><h2>Attendance management</h2><p class="muted">Correct participant records and control activity attendance windows.</p></div></div>
<div class="grid grid-2">
    <article class="card"><h2>Manual attendance correction</h2><form method="post" class="stack"><?php 
echo $csrfField;
?><input type="hidden" name="action" value="manual_recollection_attendance">
        <div class="form-grid"><label class="field"><span>Activity</span><select name="recollection_id" data-linked-detail="correction-activity-section" required><option value="">Select an activity</option><?php 
foreach ($recollections as $item) {
    ?><option value="<?php 
    echo e($item['id']);
    ?>" data-detail="<?php 
    echo e($item['section_name']);
    ?>"><?php 
    echo e($item['title']);
    ?></option><?php 
}
?></select></label><label class="field"><span>Section</span><input id="correction-activity-section" readonly></label></div>
        <?php 
$lookupName = 'user_id';
$lookupLabel = 'Participant';
$lookupContext = 'recollection_participants';
$lookupParentName = 'recollection_id';
require __DIR__ . '/../includes/part-remote-user-lookup.php';
unset($lookupName, $lookupLabel, $lookupContext, $lookupParentName);
?>
        <label class="field"><span>Status</span><select name="status"><option>Attended</option><option>Late</option><option>Absent</option><option>Excused</option></select></label><label class="field"><span>Reason</span><input name="reason" required></label><button class="button button-secondary">Save correction</button>
    </form></article>
    <article class="card"><h2>Attendance window</h2><form method="post" class="stack"><?php 
echo $csrfField;
?><input type="hidden" name="action" value="set_recollection_status"><div class="form-grid"><label class="field"><span>Activity</span><select name="recollection_id" data-linked-detail="activity-current-status"><?php 
foreach ($recollections as $item) {
    ?><option value="<?php 
    echo e($item['id']);
    ?>" data-detail="<?php 
    echo e(ucfirst($item['status']));
    ?>"><?php 
    echo e($item['title']);
    ?></option><?php 
}
?></select></label><label class="field"><span>Current status</span><input id="activity-current-status" value="<?php 
echo e(isset($recollections[0]) ? ucfirst($recollections[0]['status']) : '');
?>" readonly></label></div><label class="field"><span>New status</span><select name="status"><option value="scheduled">Scheduled</option><option value="open">Open attendance</option><option value="closed">Close and finalize attendance</option><option value="cancelled">Cancelled</option></select></label><button class="button button-primary" data-confirm="Update this activity status? Closing will mark missing required participants absent.">Update status</button></form></article>
</div>
</section>
<section class="section section-scroll-target" id="recollections-directory" data-section-target><div class="section-heading"><h2>Scheduled activities</h2></div><div class="table-wrap"><table data-bulk-type="recollection"><thead><tr><th>Activity</th><th>Section</th><th>Other people</th><th>Schedule</th><th>Venue</th><th>Attendance</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php 
foreach ($recollections as $item) {
    ?>
<tr>
    <td><strong><a class="recollection-roster-link" href="<?=e(url('/admin/?page=recollections&activity_id='.(int)$item['id']))?>"><?php
    echo e($item['title']);
    ?></a></strong><br><?php
    echo e($item['type']);
    ?></td>
    <td><?php 
    echo e($item['section_name']);
    ?></td>
    <td><?php 
    if ($item['target_role_names'] || (int) $item['target_user_count']) {
        ?><span class="muted"><?php 
        echo e($item['target_role_names'] ?: 'Individuals');
        echo $item['target_role_names'] && (int) $item['target_user_count'] ? ' · ' : '';
        echo (int) $item['target_user_count'] ? e($item['target_user_count'] . ' ' . ((int) $item['target_user_count'] === 1 ? 'person' : 'people')) : '';
        ?></span><?php 
    } else {
        ?><span class="muted">Section involvement only</span><?php 
    }
    ?></td>
    <td data-order="<?php 
    echo e($item['date'] . ' ' . $item['start_time']);
    ?>"><?php 
    require __DIR__ . '/../includes/part-recollection-schedule.php';
    ?></td>
    <td><?php 
    echo e($item['venue']);
    ?></td>
    <td><?php 
    echo e($item['attended_count'] . ' / ' . $item['participant_count']);
    ?></td>
    <td><span class="badge badge-<?php 
    echo e($item['status']);
    ?>"><?php 
    echo e($item['status']);
    ?></span></td>
    <td><button type="button" class="icon-action-button" data-manage-recollection data-recollection-id="<?php 
    echo e($item['id']);
    ?>" aria-label="<?php 
    echo in_array($item['status'], ['draft', 'scheduled'], true) ? 'Edit' : 'View';
    ?> <?php 
    echo e($item['title']);
    ?>" title="<?php 
    echo in_array($item['status'], ['draft', 'scheduled'], true) ? 'Edit activity details' : 'View activity details and actions';
    ?>"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M11.5 4.5H5.8A1.8 1.8 0 0 0 4 6.3v7.9A1.8 1.8 0 0 0 5.8 16h7.9a1.8 1.8 0 0 0 1.8-1.8V8.5"/><path d="m10 11 1.1-3.1 4.6-4.6a1.4 1.4 0 0 1 2 2l-4.6 4.6L10 11Z"/></svg></button></td>
</tr>
<?php 
}
?>
</tbody></table></div></section>
</div>
</div>
</div>
<dialog id="manage-recollection-dialog" class="app-dialog app-dialog-large" data-modal data-recollection-management data-endpoint="<?php 
echo e(url('/admin/recollection.php'));
?>" aria-labelledby="manage-recollection-title"><div class="app-dialog-shell"><header class="app-dialog-header"><div><p class="eyebrow">Formation activity</p><h2 id="manage-recollection-title">Edit recollection or retreat</h2><p class="muted">Update schedule details and everyone explicitly involved.</p></div><button type="button" class="dialog-close" data-dialog-close aria-label="Close activity editor"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg></button></header><div class="app-dialog-body"><div class="dialog-loading" data-recollection-loading hidden>Loading activity details…</div><div class="alert alert-danger" data-recollection-error hidden></div><form method="post" class="stack" data-recollection-manage-form><?php 
echo $csrfField;
?><input type="hidden" name="action" value="update_recollection"><input type="hidden" name="recollection_id"><input type="hidden" name="targets_submitted" value="1"><div class="form-grid"><label class="field"><span>Title *</span><input name="title" maxlength="180" required></label><label class="field"><span>Type *</span><select name="type" data-no-search><option>Recollection</option><option>Retreat</option></select></label><label class="field"><span>Section *</span><select name="section_id" required><?php 
foreach ($sections as $section) {
    ?><option value="<?php 
    echo e($section['id']);
    ?>"><?php 
    echo e($section['name']);
    ?></option><?php 
}
?></select></label><label class="field"><span>Facilitator</span><input name="facilitator" maxlength="180"></label></div><?php 
require __DIR__ . '/../includes/part-recollection-schedule-fields.php';
?><fieldset class="activity-involvement" data-recollection-people-picker><legend>Other people</legend><label class="field"><span>Roles</span><select name="other_role_ids[]" multiple data-searchable><?php 
foreach ($roles as $role) {
    ?><option value="<?php 
    echo e($role['id']);
    ?>"><?php 
    echo e($role['name']);
    ?></option><?php 
}
?></select></label><?php 
$lookupName = 'other_person_candidate_edit';
$lookupLabel = 'People';
$lookupPlaceholder = 'Search by school ID or name';
$lookupContext = 'recollection_invitees';
$lookupRequired = false;
require __DIR__ . '/../includes/part-remote-user-lookup.php';
unset($lookupName, $lookupLabel, $lookupPlaceholder, $lookupContext, $lookupRequired);
?><div class="selected-people" data-selected-people><p class="field-help" data-selected-people-empty>No individual people added yet.</p></div></fieldset><label><input type="checkbox" name="attendance_required"> Attendance required</label><div class="ajax-form-footer"><span class="ajax-form-status" data-recollection-manage-feedback></span><div class="form-actions"><button type="button" class="button button-secondary" data-dialog-close>Cancel</button><button type="submit" class="button button-primary">Save changes</button></div></div></form></div></div></dialog>






