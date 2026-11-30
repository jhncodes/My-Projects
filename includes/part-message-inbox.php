<?php
declare(strict_types=1);
$messagePageUrl = url(($isAdminArea ? '/admin/' : '/index/') . '?page=messages');
?>
<div class="message-center" data-message-center data-endpoint="<?= e(url('/api/messages.php')) ?>" data-token="<?= e($csrfToken) ?>" data-page-url="<?= e($messagePageUrl) ?>">
    <button type="button" class="notification-bell message-shortcut header-messages" data-message-open aria-label="Messages" title="Messages" aria-haspopup="dialog" aria-controls="header-message-dialog">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/></svg><span class="notification-count" data-message-count hidden></span>
    </button>
    <dialog id="header-message-dialog" class="notification-dialog message-dialog" data-message-dialog aria-labelledby="header-message-heading">
        <header><h2 id="header-message-heading">Messages</h2><button type="button" class="notification-bell" data-message-close aria-label="Close messages"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
        <div class="notification-toolbar"><button type="button" class="button button-secondary" data-message-back hidden>Back to inbox</button><span data-message-summary>Inbox</span><button type="button" class="button button-secondary" data-message-refresh>Refresh</button></div>
        <p class="notification-status" data-message-status role="status" aria-live="polite"></p>
        <div class="notification-list" data-message-list aria-label="Inbox messages"></div>
        <section class="message-preview" data-message-preview aria-label="Message preview" hidden></section>
        <footer><a class="button button-secondary" href="<?= e($messagePageUrl) ?>" data-message-full>Open Messages page</a><button type="button" class="button button-secondary" data-message-more hidden>Load older</button></footer>
    </dialog>
</div>
<?php unset($messagePageUrl); ?>
