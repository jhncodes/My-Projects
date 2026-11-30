<?php

declare (strict_types=1);
?>
<div class="notification-center" data-notification-center data-endpoint="<?php 
echo e(url('/api/notifications.php'));
?>" data-time-zone="<?php 
echo e($viewApp['timezone']);
?>" data-token="<?php 
echo e($csrfToken);
?>">
    <button class="notification-bell" type="button" aria-label="Notifications" aria-haspopup="dialog" data-notification-open>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span class="notification-count" data-notification-count hidden></span>
    </button>
    <dialog class="notification-dialog" data-notification-dialog aria-labelledby="notification-heading">
        <header><h2 id="notification-heading">Notifications</h2><button type="button" class="notification-bell" data-notification-close aria-label="Close notifications"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
        <div class="notification-toolbar"><button type="button" class="button button-secondary" data-notification-filter aria-pressed="false">Unread only</button><button type="button" class="notification-icon-action" data-notification-read aria-label="Mark shown as read" title="Mark shown as read"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 12 5 5L20 5M13 17l3 3 6-7"/></svg></button></div>
        <details class="notification-push-settings"><summary>Push notification settings</summary><div class="notification-toolbar"><span data-notification-push-status>Get alerts when the site is closed.</span><button type="button" class="button button-secondary" data-notification-push>Enable push</button></div></details>
        <p class="notification-status" data-notification-status role="status"></p>
        <div class="notification-list" data-notification-list aria-label="Notification list"></div>
        <footer><button type="button" class="button button-secondary" data-notification-retry>Refresh</button><button type="button" class="button button-secondary" data-notification-more hidden>Load older</button></footer>
    </dialog>
</div>






