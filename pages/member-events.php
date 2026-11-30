<?php

declare (strict_types=1);
require __DIR__ . '/../includes/part-event-workspace-assets.php';
?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Campus activities</p><h1>Events</h1><p>Campus activities and recorded event attendance.</p></div><?php
if (display_can($viewAccess, 'manage_events')) {
    ?><button type="button" class="button button-primary" data-event-create>Create event</button><?php 
}
?></header>
<div class="section-navigation-layout">
<?php 
$sectionNavigationLabel = 'Events page sections';
$sectionNavigation = [['id' => 'portal-event-filters', 'label' => 'Find events'], ['id' => 'portal-event-directory', 'label' => 'Events']];
require __DIR__ . '/../includes/part-section-navigation.php';
?>
<div class="section-navigation-content">
<section class="section-scroll-target" id="portal-event-filters" data-section-target><div class="section-heading"><div><h2>Find events</h2><p class="muted">Search accessible campus activities and filter them by status.</p></div></div><div class="card inline-form data-filter-form" data-collection-controls data-target="#event-collection"><label class="field filter-search"><span>Search events</span><input type="search" data-collection-search placeholder="Title, venue, or date"></label><label class="field"><span>Status</span><select data-collection-filter="status"><option value="">All statuses</option><option value="scheduled">Scheduled</option><option value="open">Open</option><option value="closed">Closed</option><option value="cancelled">Cancelled</option></select></label></div></section>
<section class="section events-section section-scroll-target" id="portal-event-directory" data-section-target>
    <div class="section-heading"><div><h2>Events</h2><p class="muted">Browse activities and open an event to review attendance.</p></div></div>
    <div class="campus-event-grid" id="event-collection">
    <?php 
foreach ($events as $event) {
    $eventBanner = trim((string) ($event['banner_image_path'] ?? '')) ?: '/assets/images/default-event-banner.svg';
    $eventStartDate = new DateTimeImmutable($event['event_date']);
    $eventHasPersonalRequirement = isset($event['is_required']);
    $eventRequired = $eventHasPersonalRequirement ? (bool) $event['is_required'] : (bool) $event['attendance_required'];
    $eventAttendance = $event['attendance_status'] ?? null;
    ?>
        <article class="card campus-event-card" data-search-item data-search="<?php 
    echo e($event['event_date'] . ' ' . ($event['end_date'] ?? ''));
    ?>" data-universal-record="event:<?php 
    echo (int) $event['id'];
    ?>" data-status="<?php 
    echo e($event['status']);
    ?>">
            <a class="campus-event-media" href="<?php 
    echo e(url((display_uses_admin_area($viewAccess) ? '/admin/event.php?id=' : '/event.php?id=') . (int) $event['id']));
    ?>" aria-label="<?php 
    echo e('View full event: ' . $event['title']);
    ?>">
                <img src="<?php 
    echo e(url($eventBanner));
    ?>" alt="" width="1200" height="480" loading="lazy" decoding="async" data-event-banner>
                <div class="campus-event-labels"><span class="badge event-status-<?php 
    echo e($event['status']);
    ?>"><?php 
    echo e(ucfirst($event['status']));
    ?></span><span class="badge"><?php 
    echo $eventRequired ? 'Required' : 'Optional';
    ?></span></div>
                <div class="campus-event-date-stamp" aria-hidden="true"><span><?php 
    echo e($eventStartDate->format('M'));
    ?></span><strong><?php 
    echo e($eventStartDate->format('j'));
    ?></strong></div>
            </a>
            <div class="campus-event-body">
                <h3><a href="<?php 
    echo e(url((display_uses_admin_area($viewAccess) ? '/admin/event.php?id=' : '/event.php?id=') . (int) $event['id']));
    ?>"><?php 
    echo e($event['title']);
    ?></a></h3>
                <?php 
    if (trim((string) ($event['description'] ?? '')) !== '') {
        ?>
                    <div class="event-card-desc campus-event-description" data-expandable-description>
                        <p class="event-description-text" id="portal-event-description-<?php 
        echo (int) $event['id'];
        ?>"><?php 
        echo nl2br(e($event['description']));
        ?></p>
                        <button type="button" class="event-see-more-btn" data-see-more-btn aria-expanded="false" aria-controls="portal-event-description-<?php 
        echo (int) $event['id'];
        ?>" hidden>See more</button>
                    </div>
                <?php 
    }
    ?>
                <?php 
    require __DIR__ . '/../includes/part-event-details.php';
    ?>
                <div class="event-card-actions"><a class="button button-secondary" href="<?php 
    echo e(url((display_uses_admin_area($viewAccess) ? '/admin/event.php?id=' : '/event.php?id=') . (int) $event['id']));
    ?>">View full event</a><?php 
    if ($eventManagement[(int) $event['id']] ?? false) {
        ?><button type="button" class="button button-secondary" data-event-edit="<?php 
        echo (int) $event['id'];
        ?>">Edit</button><button type="button" class="button button-danger" data-event-delete="<?php 
        echo (int) $event['id'];
        ?>">Delete</button><?php 
    }
    ?></div>
            </div>
            <footer class="campus-event-footer">
                <div><span class="campus-event-footer-label"><?php 
    echo $eventHasPersonalRequirement ? 'Your attendance' : 'Attendance';
    ?></span>
                    <?php 
    if ($eventAttendance !== null) {
        ?><span class="badge badge-<?php 
        echo e(strtolower((string) $eventAttendance));
        ?>"><?php 
        echo e($eventAttendance);
        ?></span>
                    <?php 
    } elseif ($eventHasPersonalRequirement) {
        ?><span class="campus-event-pending"><?php 
        echo $event['status'] === 'cancelled' ? 'Event cancelled' : 'No attendance recorded';
        ?></span>
                    <?php 
    } else {
        ?><span class="campus-event-pending"><?php 
        echo $eventRequired ? 'Required for assigned participants' : 'Optional participation';
        ?></span><?php 
    }
    ?>
                </div>
                <?php 
    if (!empty($event['check_out_required'])) {
        ?><span class="campus-event-checkout">Check-out required</span><?php 
    }
    ?>
            </footer>
        </article>
    <?php 
}
?>
        <div class="card campus-event-empty" data-collection-empty role="status"<?php 
echo $events ? ' hidden' : '';
?>><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m5 4h5"/></svg><h3>No events to show</h3><p>Published activities available to you will appear here. Try a different search or status if you are filtering.</p></div>
    </div>
</section>
</div></div></div>

<?php 
require __DIR__ . '/../includes/part-event-editor.php';
