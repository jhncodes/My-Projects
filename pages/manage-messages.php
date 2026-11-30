<?php

declare (strict_types=1);
$mailComposeId = 'messages-compose';
require __DIR__ . '/../includes/part-mailbox.php';
?>
<details class="mail-delivery-log"><summary>Message delivery log</summary>
<section class="section section-scroll-target" id="messages-sent" data-section-target><div class="section-heading"><h2>Sent messages</h2></div><div class="table-wrap"><table><thead><tr><th>Subject</th><th>Sender</th><th>Recipients</th><th>Type</th><th>Sent</th></tr></thead><tbody><?php 
foreach ($messages as $message) {
    ?><tr><td><strong><?php 
    echo e($message['subject']);
    ?></strong><br><span class="muted"><?php 
    echo e(mb_strimwidth($message['body'], 0, 90, '…'));
    ?></span></td><td><?php 
    echo e($message['sender_name']);
    ?></td><td><?php 
    echo e($message['recipient_count']);
    ?></td><td><?php 
    echo $message['is_announcement'] ? 'Announcement' : 'Message';
    ?></td><td><?php 
    echo e(format_datetime($message['created_at']));
    ?></td></tr><?php 
}
?></tbody></table></div></section>
</details>






