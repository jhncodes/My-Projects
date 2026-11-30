<?php

declare (strict_types=1);
$eventStartDate = new DateTimeImmutable($event['event_date']);
$eventEndDate = !empty($event['end_date']) && $event['end_date'] !== $event['event_date'] ? new DateTimeImmutable($event['end_date']) : null;
$eventStartFormat = $eventEndDate && $eventStartDate->format('Y') === $eventEndDate->format('Y') ? 'D, M j' : 'D, M j, Y';
?>
<time datetime="<?php 
echo e($event['event_date']);
?>"><?php 
echo e($eventStartDate->format($eventStartFormat));
?></time><?php 
if ($eventEndDate) {
    ?> &ndash; <time datetime="<?php 
    echo e($event['end_date']);
    ?>"><?php 
    echo e($eventEndDate->format('D, M j, Y'));
    ?></time><?php 
}
