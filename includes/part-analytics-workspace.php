<?php

declare (strict_types=1);
$analyticsWorkspace = array_key_first($analyticsWorkspaces);
$analyticsAdmin = str_starts_with($viewRequestUri ?? '', '/admin');
?>
<section class="analytics-workspace" data-analytics data-workspace="<?php 
echo e($analyticsWorkspace);
?>" data-default-question="<?php 
echo isset($analyticsSections['attendance']) ? 'weekday' : 'grades';
?>" data-endpoint="<?php 
echo e(url('/api/analytics.php'));
?>" data-goals-endpoint="<?php 
echo e(url('/api/learning-goals.php'));
?>" data-token="<?php 
echo e($csrfToken);
?>">
    <header class="analytics-heading">
        <div><p class="eyebrow" data-analytics-eyebrow><?php 
echo $analyticsWorkspace === 'student' ? 'PERSONAL GROWTH' : ($analyticsWorkspace === 'teacher' ? 'TEACHING INSIGHTS' : 'CAMPUS INSIGHTS');
?></p><h1 data-analytics-title><?php 
echo e($analyticsWorkspaces[$analyticsWorkspace]);
?></h1><p class="muted" data-analytics-subtitle>See what is changing, and where to focus next.</p></div>
        <div class="analytics-heading-actions"><button type="button" class="button button-secondary" data-analytics-print>Print view</button><a data-analytics-export data-no-page-loader class="button button-primary"><span data-analytics-export-label>Export records</span><span class="analytics-action-short" aria-hidden="true">Export</span></a></div>
    </header>
    <?php 
if (count($analyticsWorkspaces) > 1) {
    ?><div class="analytics-workspaces" role="group" aria-label="Choose your analytics workspace"><?php 
    foreach ($analyticsWorkspaces as $key => $label) {
        ?><button type="button" data-analytics-workspace="<?php 
        echo e($key);
        ?>" aria-pressed="<?php 
        echo $key === $analyticsWorkspace ? 'true' : 'false';
        ?>"><?php 
        echo e($label);
        ?></button><?php 
    }
    ?></div><?php 
}
?>
    <nav class="analytics-tabs" aria-label="Analytics sections" data-analytics-navigation></nav>
    <form id="analytics-filters" class="analytics-toolbar" data-analytics-filters aria-label="Reporting period">
        <label class="field analytics-term"><span>Semester</span><select name="semester_id" data-searchable data-empty-label="All semesters"><option value="0">All semesters</option></select></label>
        <div class="analytics-periods" role="group" aria-label="Reporting period"><button type="button" data-analytics-period="daily" aria-pressed="false">Daily</button><button type="button" data-analytics-period="weekly" aria-pressed="false">Weekly</button><button type="button" data-analytics-period="monthly" aria-pressed="false">Monthly</button><button type="button" data-analytics-period="semester" aria-pressed="true">This semester</button><button type="button" data-analytics-period="30" aria-pressed="false">Last 30 days</button><button type="button" data-analytics-period="custom" aria-pressed="false">Custom</button></div>
        <button type="button" class="button button-secondary analytics-refine" data-analytics-refine>Refine view <span data-analytics-filter-count hidden>0</span></button>
        <div class="analytics-custom-dates" data-analytics-custom-dates hidden><label class="field"><span>Start date</span><input type="date" name="from" required></label><label class="field"><span>End date</span><input type="date" name="to" required max="<?php 
echo e(date('Y-m-d'));
?>"></label><button class="button button-primary" type="submit">Apply dates</button></div>
    </form>
    <section class="analytics-class-filters" data-analytics-class-filters hidden aria-labelledby="analytics-class-title"><div><h2 id="analytics-class-title">Choose a class</h2><p class="muted">Choose a class directly, or narrow the choices by section and subject. The graph and student table use the same class and reporting dates.</p></div><div class="analytics-class-controls" data-analytics-class-controls></div></section>
    <form class="analytics-event-filters" data-event-filters hidden aria-label="Event filters">
        <label class="field"><span>Event</span><select data-event-select><option value="0">All permitted events</option></select></label>
        <label class="field"><span>Status</span><select data-event-status><option value="all">All active statuses</option><option value="scheduled">Scheduled</option><option value="open">Open / provisional</option><option value="closed">Closed</option></select></label>
        <label class="field"><span>Find an event</span><input type="search" data-event-search placeholder="Search event titles" maxlength="100"></label>
        <label class="field"><span>Sort events</span><select data-event-sort><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="title">Event name A–Z</option><option value="completion">Lowest completion first</option><option value="missing">Most missing records first</option></select></label>
        <div class="analytics-event-filter-actions"><button type="submit" class="button button-primary">Apply filters</button><button type="reset" class="button button-secondary">Reset</button></div>
    </form>
    <div class="analytics-applied" data-analytics-applied aria-label="Applied filters"></div>
    <section class="analytics-explorer" data-analytics-explorer hidden aria-label="Explore attendance and grades">
        <div><p class="eyebrow">START WITH A QUESTION</p><h2>What would you like to understand?</h2></div>
        <div class="analytics-question-list" role="group" aria-label="Choose a question"><button type="button" data-question="weekday">Attendance by weekday</button><button type="button" data-question="components">Lecture vs. laboratory</button><button type="button" data-question="classes">Changes across classes</button><button type="button" data-question="grades">Midterms vs. Endterms</button></div>
        <div class="analytics-comparison-controls" data-component-controls hidden>
            <label class="field"><span>Compare meetings</span><select data-comparison="matching" data-searchable><option value="date">On the same date</option><option value="week">In the same week</option></select></label>
            <label class="field"><span>Weekday</span><select data-comparison="weekday" data-searchable><option value="all">All weekdays</option><?php 
foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
    ?><option><?php 
    echo e($day);
    ?></option><?php 
}
?></select></label>
            <label class="field"><span>Find students who</span><select data-comparison="outcome" data-searchable><option value="lecture_only">Attended lecture, missed lab</option><option value="lab_only">Attended lab, missed lecture</option><option value="both_attended">Attended both components</option><option value="both_absent">Missed both components</option></select></label>
        </div><p class="analytics-answer" data-analytics-answer role="status"></p>
    </section>
    <div class="analytics-meta"><span data-analytics-scope></span><span data-analytics-freshness></span><button type="button" class="analytics-text-button" data-analytics-refresh>Refresh</button><button type="button" class="analytics-text-button" data-analytics-notes>How calculated</button></div>
    <p class="analytics-live muted" data-analytics-status role="status" aria-live="polite"></p>
    <section data-analytics-results aria-busy="true"><div class="analytics-cards" data-analytics-cards></div><div class="analytics-panels" data-analytics-panels></div><section class="analytics-panel analytics-event-records section-scroll-target" id="event-participant-records" data-event-records hidden aria-labelledby="event-participant-heading"><header class="analytics-panel-head"><h2 id="event-participant-heading" tabindex="-1">Participant records</h2><p data-event-record-context></p></header><div class="analytics-event-record-controls"><label class="field"><span>Search participants</span><input type="search" data-analytics-record-search maxlength="100" placeholder="Name, school ID or attendance"></label><button type="button" class="button button-secondary" data-event-record-refresh>Refresh records</button><a class="button button-secondary" data-analytics-record-export data-no-page-loader>Export participant records</a></div><p data-analytics-record-status role="status" aria-live="polite"></p><div data-analytics-records></div><footer class="analytics-event-record-pages"><button type="button" class="button button-secondary" data-analytics-previous>Previous</button><span data-analytics-page></span><button type="button" class="button button-secondary" data-analytics-next>Next</button></footer></section><section class="analytics-supporting" data-analytics-supporting hidden></section><aside class="analytics-brief" data-analytics-insights hidden></aside></section>
    <section class="analytics-report-directory" data-analytics-reports hidden></section>
    <section class="analytics-goals" data-analytics-goals hidden></section>
    <div class="analytics-history" hidden><p data-analytics-history></p><p>Finalized records support these insights. Missing data stays missing. Personal goals are private. Historical trends and current-policy attendance follow-ups have different measurement periods.</p><p data-analytics-print-filters></p></div>
</section>
<dialog class="analytics-drawer analytics-refine-dialog" data-analytics-refine-dialog aria-labelledby="analytics-refine-title"><header><div><p class="eyebrow">REFINE YOUR VIEW</p><h2 id="analytics-refine-title">Focus on what matters</h2><p class="muted">Leave a selection at All to include every permitted option.</p></div><button type="button" class="icon-action-button" data-refine-close aria-label="Close filters">&times;</button></header><div class="analytics-refine-fields">
<?php 
foreach (['department_id' => ['Department', 'All departments'], 'program_id' => ['Program', 'All programs'], 'section_id' => ['Section', 'All sections'], 'teacher_id' => ['Teacher', 'All teachers'], 'course_id' => ['Subject', 'All subjects'], 'offering_id' => ['Assigned class', 'All assigned classes']] as $key => [$label, $empty]) {
    ?>
<label class="field"><span><?php 
    echo e($label);
    ?></span><select name="<?php 
    echo e($key);
    ?>" form="analytics-filters" data-searchable data-empty-label="<?php 
    echo e($empty);
    ?>"><option value="0"><?php 
    echo e($empty);
    ?></option></select></label>
<?php 
}
?></div><footer><button type="button" class="button button-secondary" data-refine-clear>Clear</button><button type="submit" form="analytics-filters" class="button button-primary">Apply filters</button></footer></dialog>
<dialog class="analytics-student-dialog" data-analytics-student-dialog aria-labelledby="analytics-student-title" aria-describedby="analytics-student-context">
<header><div><p class="eyebrow">STUDENT CLASS RECORD</p><h2 id="analytics-student-title">Student attendance and grades</h2><p id="analytics-student-context" class="muted"></p></div><button type="button" class="icon-action-button" data-student-close aria-label="Close student details">&times;</button></header>
<div class="analytics-student-body">
<form class="analytics-student-filters" data-student-filters>
<label class="field">Attendance scope<select data-student-scope data-no-search="true"><option value="selected">Selected class</option><option value="all">All classes within my access</option></select></label>
<label class="field">From<input type="date" data-student-from required></label>
<label class="field">Through<input type="date" data-student-to required></label>
<button class="button button-secondary" type="submit">Apply view</button>
<button class="button button-primary" type="button" data-student-print disabled>Print / save PDF</button>
</form>
<p data-student-status role="status" aria-live="polite"></p><div data-student-content></div></div>
<footer><button type="button" class="button button-secondary" data-student-previous>Previous records</button><span data-student-page></span><button type="button" class="button button-secondary" data-student-next>Next records</button><button type="button" class="button button-primary" data-student-close>Close</button></footer>
</dialog>

<dialog class="analytics-drawer" data-analytics-drawer aria-labelledby="analytics-record-title"><header><div><p class="eyebrow">SUPPORTING RECORDS</p><h2 id="analytics-record-title">View the details</h2></div><button type="button" class="icon-action-button" data-analytics-close aria-label="Close supporting records">&times;</button></header><div class="analytics-drawer-controls"><label class="field"><span>Search records</span><input type="search" data-analytics-record-search placeholder="Name, school ID or subject"></label><a class="button button-secondary" data-analytics-record-export data-no-page-loader>Export records</a></div><p data-analytics-record-status role="status" aria-live="polite"></p><div class="analytics-table-scroll" data-analytics-records></div><footer><button type="button" class="button button-secondary" data-analytics-previous>Previous</button><span data-analytics-page></span><button type="button" class="button button-secondary" data-analytics-next>Next</button></footer></dialog>
<dialog class="analytics-goal-dialog" data-goal-dialog aria-labelledby="goal-dialog-title"><form data-goal-form><header><div><p class="eyebrow">A SMALL STEP FORWARD</p><h2 id="goal-dialog-title">Set a personal goal</h2></div><button type="button" class="icon-action-button" data-goal-close aria-label="Close goal">&times;</button></header><input type="hidden" name="id" value="0"><label class="field"><span>What would you like to improve?</span><select name="metric" data-searchable><option value="attendance">Attendance</option><option value="punctuality">On-time attendance</option><option value="grade">Finalized subject grade</option></select></label><label class="field"><span>Semester</span><select name="semester_id" data-searchable required></select></label><label class="field"><span>Subject</span><select name="subject" data-searchable><option value="0">All my subjects</option></select></label><label class="field"><span>Target percentage / score</span><input type="number" name="target" min="0.01" max="100" step="0.01" placeholder="e.g. 90" required><small>Choose a target greater than 0 and up to 100.</small></label><div class="analytics-goal-dates" data-goal-dates><label class="field"><span>Start date</span><input type="date" name="starts_on" required></label><label class="field"><span>End date</span><input type="date" name="ends_on" required></label></div><p class="muted">Only you can see this goal. Progress updates from finalized records.</p><p data-goal-status role="status" aria-live="polite"></p><footer><button type="button" class="button button-secondary" data-goal-close>Cancel</button><button type="submit" class="button button-primary">Save goal</button></footer></form></dialog>







<dialog class="analytics-drawer analytics-notes-dialog" data-analytics-notes-dialog aria-labelledby="analytics-notes-title"><header><div><p class="eyebrow">ABOUT THESE MEASUREMENTS</p><h2 id="analytics-notes-title">Data and calculations</h2></div><button type="button" class="icon-action-button" data-notes-close aria-label="Close calculation notes">&times;</button></header><div data-notes-content></div></dialog>
<dialog class="analytics-print-dialog" data-analytics-print-dialog aria-labelledby="analytics-print-title"><header><div><p class="eyebrow">BUILD YOUR REPORT</p><h2 id="analytics-print-title">Choose what to print</h2><p class="muted">Review the scope and preview before printing or saving as PDF.</p></div><button type="button" class="icon-action-button" data-print-close aria-label="Close print view">&times;</button></header><div class="analytics-print-layout"><form data-print-form><label class="field"><span>Report scope</span><select data-print-scope></select></label><p class="muted" data-print-context></p><fieldset><legend>Include in this report</legend><label><input type="checkbox" name="summary" checked> Summary totals</label><label><input type="checkbox" name="charts" checked> Compact chart summaries</label><label><input type="checkbox" name="tables" checked> Detailed data tables</label><label><input type="checkbox" name="records"> Supporting records (up to 2,000)</label><label><input type="checkbox" name="notes"> Calculation and history notes</label></fieldset><fieldset data-print-panels><legend>Select report panels</legend></fieldset><p class="muted">For individual event attendance, select one event. Larger record sets remain available through CSV export.</p><button type="submit" class="button button-primary" data-print-preview>Generate preview</button><p data-print-status role="status" aria-live="polite"></p></form><section class="analytics-print-preview" aria-label="Print preview"><iframe title="Selected analytics report preview" sandbox="allow-same-origin allow-modals" data-print-frame hidden></iframe><p data-print-placeholder>Choose your data, then generate a preview.</p></section></div><footer><button type="button" class="button button-secondary" data-print-close>Cancel</button><button type="button" class="button button-primary" data-print-confirm disabled>Print selected report</button></footer></dialog>
