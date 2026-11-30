<?php

declare (strict_types=1);
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header">
    <div><p class="eyebrow">Administration</p><h1>Operations overview</h1><p>Campus calendar and real-time operational summary.</p></div>
</header>

<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Dashboard page sections';
$sectionNavigation = [['id' => 'dashboard-campus-calendar', 'label' => 'Campus calendar & snapshot'], ['id' => 'dashboard-events-feed', 'label' => 'Events & Announcements']];
$sectionNavigation = array_values(array_filter($sectionNavigation, static fn(array $section): bool => $section['id'] === 'dashboard-campus-calendar' ? display_can_view_campus_calendar($viewAccess) : display_can_any($viewAccess, ['view_events', 'manage_events'])));
if ($attendanceAlertsAllowed) {
    $sectionNavigation[] = ['id' => 'attendance-alerts', 'label' => 'Attendance alerts'];
}
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<?php 
require __DIR__ . '/../includes/part-dashboard-calendar.php';
?>

<?php 
require __DIR__ . '/../includes/part-events-social-feed.php';
?>

<?php 
$smsCompact = true;
require __DIR__ . '/../includes/part-attendance-alerts.php';
?>

</div>
</div>
</div>






