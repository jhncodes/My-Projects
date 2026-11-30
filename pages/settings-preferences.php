<?php

declare (strict_types=1);
$settings = $settings ?? $defaultPreferences;
?>
<section class="settings-page" data-section-navigation>
    <div class="page-heading"><div><p class="eyebrow">Your experience</p><h1>Settings</h1><p>Choose how CampusTrack looks, opens, and keeps you informed.</p></div></div>
    <?php 
$sectionNavigationLabel = 'Settings sections';
$sectionNavigation = [['id' => 'settings-general', 'label' => 'General'], ['id' => 'settings-notifications', 'label' => 'Notifications'], ['id' => 'settings-appearance', 'label' => 'Appearance'], ['id' => 'settings-privacy', 'label' => 'Privacy & account']];
if (!display_can($viewAccess, 'manage_own_settings')) {
    $sectionNavigation = [];
}
if (display_can_manage_sms_settings($viewAccess)) {
    $sectionNavigation[] = ['id' => 'settings-sms', 'label' => 'SMS'];
}
?>
    <div class="settings-layout section-navigation-layout">
        <?php 
require __DIR__ . '/../includes/part-section-navigation.php';
?>
        <div class="settings-content section-navigation-content">
<?php 
if (display_can($viewAccess, 'manage_own_settings')) {
    ?><form method="post" data-settings-form>
<?php 
    echo $csrfField;
    ?><input type="hidden" name="action" value="update_settings">
            <article class="card settings-section section-scroll-target" id="settings-general" data-section-target><p class="eyebrow">General</p><h2>Starting point</h2><p class="muted">Open the area you use most after signing in.</p>
                <label class="field"><span>Default start page</span><select name="start_page">
                    <?php 
    foreach (['home' => 'Home / Dashboard', 'attendance' => 'Attendance', 'schedule' => 'Schedule', 'messages' => 'Messages', 'more' => 'More / Workspace'] as $value => $label) {
        ?><option value="<?php 
        echo e($value);
        ?>" <?php 
        echo $settings['start_page'] === $value ? 'selected' : '';
        ?>><?php 
        echo e($label);
        ?></option><?php 
    }
    ?>
                </select></label>
                <label class="settings-toggle"><span><strong>Compact layout</strong><small>Fit more information on larger screens.</small></span><input type="hidden" name="compact_mode" value="0"><input type="checkbox" name="compact_mode" value="1" <?php 
    echo $settings['compact_mode'] ? 'checked' : '';
    ?>><i aria-hidden="true"></i></label>
            </article>
            <article class="card settings-section section-scroll-target" id="settings-notifications" data-section-target><p class="eyebrow">Notifications</p><h2>What reaches you</h2><p class="muted">System and security messages always remain available.</p>
                <?php 
    foreach ([['push_enabled', 'Push notifications', 'Receive alerts when CampusTrack is closed.'], ['notify_attendance', 'Attendance alerts', 'Late occurrences, absences, and corrections.'], ['notify_events', 'Events', 'Upcoming events and schedule changes.'], ['notify_recollections', 'Recollections', 'Recollection assignments and reminders.'], ['notify_messages', 'Messages', 'New campus and direct messages.']] as [$key, $label, $help]) {
        ?>
                <label class="settings-toggle"><span><strong><?php 
        echo e($label);
        ?></strong><small><?php 
        echo e($help);
        ?></small></span><input type="hidden" name="<?php 
        echo e($key);
        ?>" value="0"><input type="checkbox" name="<?php 
        echo e($key);
        ?>" value="1" <?php 
        echo $settings[$key] ? 'checked' : '';
        ?>><i aria-hidden="true"></i></label>
                <?php 
    }
    ?>
            </article>
            <article class="card settings-section section-scroll-target" id="settings-appearance" data-section-target><p class="eyebrow">Appearance & customization</p><h2>Make it yours</h2>
                <fieldset class="setting-choice"><legend>Display mode</legend><div class="segmented-control"><?php 
    foreach (['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $value => $label) {
        ?><label><input type="radio" name="theme_mode" value="<?php 
        echo e($value);
        ?>" <?php 
        echo $settings['theme_mode'] === $value ? 'checked' : '';
        ?>><span><?php 
        echo e($label);
        ?></span></label><?php 
    }
    ?></div></fieldset>
                <fieldset class="setting-choice"><legend>Accent color</legend><div class="theme-swatches"><?php 
    foreach (['blue' => 'Blue', 'green' => 'Green', 'purple' => 'Purple', 'orange' => 'Orange'] as $value => $label) {
        ?><label class="theme-swatch theme-swatch-<?php 
        echo e($value);
        ?>"><input type="radio" name="accent_theme" value="<?php 
        echo e($value);
        ?>" <?php 
        echo $settings['accent_theme'] === $value ? 'checked' : '';
        ?>><span><i></i><?php 
        echo e($label);
        ?></span></label><?php 
    }
    ?></div></fieldset>
                <label class="settings-toggle"><span><strong>Reduce motion</strong><small>Minimize transitions and animated effects.</small></span><input type="hidden" name="reduced_motion" value="0"><input type="checkbox" name="reduced_motion" value="1" <?php 
    echo $settings['reduced_motion'] ? 'checked' : '';
    ?>><i aria-hidden="true"></i></label>
            </article>
            <article class="card settings-section section-scroll-target" id="settings-privacy" data-section-target><p class="eyebrow">Privacy & account</p><h2>Profile visibility</h2>
                <label class="settings-toggle"><span><strong>Usage analytics</strong><small>Help improve navigation and notification delivery. School records and message content are excluded. Applies immediately to this browser.</small></span><input type="checkbox" data-usage-analytics-toggle checked><i aria-hidden="true"></i></label>
                <label class="settings-toggle"><span><strong>Public profile</strong><small>When off, profile details are hidden from other students. Teachers and other authorized campus roles retain access.</small></span><input type="hidden" name="profile_public" value="0"><input type="checkbox" name="profile_public" value="1" <?php 
    echo ($user['profile_visibility'] ?? 'public') === 'public' ? 'checked' : '';
    ?>><i aria-hidden="true"></i></label>
                <a class="button button-secondary" href="<?php 
    echo e(url(str_starts_with($viewRequestUri ?? '', '/admin') ? '/admin/?page=profile' : '/index/?page=profile'));
    ?>">Manage account and password</a>
            </article>
            <div class="settings-save"><span data-settings-state>Your changes apply across web and mobile.</span><button class="button button-primary">Save settings</button></div>
        </form><?php 
}
require __DIR__ . '/settings-sms.php';
?>
        </div>
    </div>
</section>






