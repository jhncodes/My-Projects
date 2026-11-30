<?php
declare(strict_types=1);
if ($event['my_attendance']) {
    $mine = $event['my_attendance'];
    ?>
    <section class="card event-own-attendance" data-event-own-attendance aria-label="Your event attendance">
        <div><h2>Your attendance</h2><span class="badge" data-own-status><?php echo e($mine['status'] ?: 'Not recorded'); ?></span></div>
        <p class="muted"><?php echo $mine['is_required'] ? 'Your attendance is required.' : 'Your participation is optional.'; ?></p>
        <p class="alert alert-warning" data-own-deficiency<?php echo $mine['deficiency'] ? '' : ' hidden'; ?>>This missed required event counts as one event deficiency. Contact the organizer if the attendance needs correction.</p>
        <dl><dt>Check-in</dt><dd data-own-check-in><?php echo e($mine['check_in_at'] ?: 'Not recorded'); ?></dd><dt>Checkout</dt><dd data-own-check-out><?php echo e($mine['check_out_at'] ?: 'Not recorded'); ?></dd></dl>
    </section>
    <?php
}
if (!$event['can_view_attendance']) { return; }
?>
<section class="card event-attendees" aria-labelledby="event-attendees-title" data-event-attendees>
    <div class="section-heading"><div><p class="eyebrow">Event attendance</p><h2 id="event-attendees-title">Who attended</h2><p class="muted">One record per participant, including teachers and other invited roles. A check-in shows attendance; a missing required checkout can still leave attendance incomplete.</p></div><button type="button" class="button button-secondary" data-attendees-refresh>Refresh attendance</button></div>
    <div class="event-attendance-summary" data-attendees-summary aria-live="polite"></div>
    <form class="event-attendee-filters" data-attendees-filters>
        <label class="field"><span>Find a participant</span><input type="search" name="q" maxlength="120" placeholder="Name or school ID"></label>
        <label class="field"><span>Attendance</span><select name="status" data-no-search><option value="attended">Checked in / attended</option><option value="all">All participants</option><option value="Attended">Attended</option><option value="Late">Late</option><option value="Absent">Absent</option><option value="Incomplete">Incomplete</option><option value="Excused">Excused</option><option value="unrecorded">Not recorded</option></select></label>
        <label class="field"><span>Sort</span><select name="sort" data-no-search><option value="name">Participant name</option><option value="newest">Latest check-in</option><option value="oldest">Earliest check-in</option></select></label>
        <div class="table-actions"><button type="submit" class="button button-primary">Apply</button><button type="reset" class="button button-secondary">Reset</button></div>
    </form>
    <p data-attendees-feedback role="status">Loading attendance...</p>
    <div class="table-responsive"><table class="event-attendees-table" data-no-datatable><thead><tr><th>Participant</th><th>Role / section</th><th>Attendance</th><th>Requirement</th><th>Check-in</th><th>Checkout</th></tr></thead><tbody data-attendees-rows></tbody></table></div>
    <div class="event-activity-pagination"><span data-attendees-count></span><div class="table-actions"><button type="button" class="button button-secondary" data-attendees-previous disabled>Previous</button><span data-attendees-page></span><button type="button" class="button button-secondary" data-attendees-next disabled>Next</button></div></div>
</section>
