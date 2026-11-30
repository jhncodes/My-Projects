</div>
</main>
</div>
<?php
if ($viewAsRoles) {
?>
    <dialog id="view-as-dialog" class="app-dialog view-as-dialog" data-modal aria-labelledby="view-as-title">
        <div class="app-dialog-shell">
            <header class="app-dialog-header">
                <div>
                    <p class="eyebrow">Role preview</p>
                    <h2 id="view-as-title">View the portal as</h2>
                    <p class="muted">Preview navigation and screens for a role while staying signed in as administrator.</p>
                </div><button type="button" class="dialog-close" data-dialog-close aria-label="Close role selection"><svg viewBox="0 0 20 20">
                        <path d="m5 5 10 10M15 5 5 15" />
                    </svg></button>
            </header>
            <div class="app-dialog-body">
                <div class="view-as-role-list">
                    <?php
                    foreach ($viewAsRoles as $role) {
                    ?>
                        <?php
                        $roleIsActive = $previewRole ? (int) $previewRole['id'] === (int) $role['id'] : (int) $role['id'] === 1;
                        ?>
                        <form action="<?php
                                        echo e(url('/auth/view-as.php'));
                                        ?>" method="post" data-no-page-loader>
                            <?php
                            echo $csrfField;
                            ?><input type="hidden" name="role_id" value="<?php
                                                                            echo e($role['id']);
                                                                            ?>">
                            <button type="submit" class="view-as-role <?php
                                                                        echo $roleIsActive ? 'is-active' : '';
                                                                        ?>">
                                <span class="view-as-role-icon"><?php
                                                                echo e(mb_strtoupper(mb_substr($role['name'], 0, 1)));
                                                                ?></span>
                                <span><strong><?php
                                                echo e((int) $role['id'] === 1 ? 'Admin' : $role['name']);
                                                ?></strong><small><?php
                                                                    echo e($role['description'] ?: 'Preview this role’s portal');
                                                                    ?></small></span>
                                <?php
                                if ($roleIsActive) {
                                ?><svg class="view-as-check" viewBox="0 0 20 20" aria-hidden="true">
                                        <path d="m5 10 3 3 7-7" />
                                    </svg><?php
                                        }
                                            ?>
                            </button>
                        </form>
                    <?php
                    }
                    ?>
                </div>
            </div>
        </div>
    </dialog>
<?php
}
?>
<div class="toast-region" data-toast-region aria-live="polite" aria-atomic="false"></div>
<script src="<?php
                echo e(url('/assets/components/select/select.js'));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/components/tables/tables.js'));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/components/date/date-picker.js'));
                ?>" defer></script>
<?php
if (in_array($active, ['dashboard', 'attendance'], true)) {
?><script src="<?php
                echo e(url('/assets/components/calendar/calendar.js'));
                ?>" defer></script><?php
                                }
                                    ?>
<script src="<?php
                echo e(url('/assets/js/password-toggle.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/password-toggle.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/bulk-delete.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/bulk-delete.js')));
                ?>" defer></script>
<script id="campus-grading-settings" type="application/json">
    <?php
    echo json_encode($viewGradingSettings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>
</script>
<script src="<?php
                echo e(url('/assets/js/grading-policy.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/grading-policy.js')));
                ?>" defer></script>
<?php
if (in_array($active, ['dashboard', 'attendance'], true)) {
?>
    <?php
    require __DIR__ . '/part-holiday-dialog.php';
    ?>
    <script src="<?php
                    echo e(url('/assets/js/holidays.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/holidays.js')));
                    ?>" defer></script>
<?php
}
?>
<script src="<?php
                echo e(url('/assets/js/app.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/app.js')));
                ?>" defer></script>
<?php
if ($active === 'messages' && display_can($viewAccess, 'send_messages')) {
?><script src="<?php
                echo e(url('/assets/components/editor/editor.js'));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($active === 'messages' && display_can($viewAccess, 'send_messages')) {
?><script src="<?php
                echo e(url('/assets/js/message-compose.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/message-compose.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($active === 'messages') {
?><script src="<?php
                echo e(url('/assets/js/messages.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/messages.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<script src="<?php
                echo e(url('/assets/js/event-targets.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/event-targets.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/top-navigation.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/top-navigation.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/global-search.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/global-search.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/attendance.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/attendance.js')));
                ?>" defer></script>
<?php
if ($isAdminArea && $active === 'attendance') {
?><script src="<?php
                echo e(url('/assets/js/admin-roster-explorer.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/admin-roster-explorer.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<script src="<?php
                echo e(url('/assets/js/attendance-policy.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/attendance-policy.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/live-seat-plan.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/live-seat-plan.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/timetable.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/timetable.js')));
                ?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/seat-plans.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/seat-plans.js')));
                ?>" defer></script>
<?php
if ($active === 'class-roster') {
?><script src="<?php
                echo e(url('/assets/js/class-roster.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/class-roster.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if (!$isAdminArea && $active === 'people') {
?><script src="<?php
                echo e(url('/assets/js/people.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/people.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'rooms') {
?><script src="<?php
                echo e(url('/assets/js/rooms.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/rooms.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'academics') {
?><script src="<?php
                echo e(url('/assets/js/offering-components.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/offering-components.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'academics') {
?><script src="<?php
                echo e(url('/assets/js/academic-management.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/academic-management.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'recollections') {
?><script src="<?=e(url('/assets/js/recollection-roster.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/recollection-roster.js')))?>" defer></script><?php

?><script src="<?php
                echo e(url('/assets/js/recollection-management.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/recollection-management.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'compliance') {
?><script src="<?php
                echo e(url('/assets/js/compliance.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/compliance.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($isAdminArea && $active === 'audit-trail') {
?><script src="<?php
                echo e(url('/assets/js/audit-trail.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/audit-trail.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<?php
if ($active === 'analytics') {
?><script src="<?php
                echo e(url('/assets/components/charts/campustrack-charts.js'));
                ?>" defer></script>
    <script src="<?php
                    echo e(url('/assets/js/analytics.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/analytics.js')));
                    ?>" defer></script><?php
                                    }
                                        ?>
<script src="<?php
                echo e(url('/assets/js/admin-control.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/admin-control.js')));
                ?>" defer></script>
<script src="<?php
echo e(url('/assets/js/header-messages.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/header-messages.js')));
?>" defer></script>
<script src="<?php
                echo e(url('/assets/js/notifications.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/notifications.js')));
                ?>" defer></script>
<?php
if ($active === 'settings') {
?><script src="<?php
                echo e(url('/assets/js/settings.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/settings.js')));
                ?>" defer></script><?php
                                }
                                    ?>
<script src="<?php
                echo e(url('/assets/js/attendance-sms.js?v=' . (string) filemtime(PUBLIC_PATH . '/assets/js/attendance-sms.js')));
                ?>" defer></script>
</body>

</html>