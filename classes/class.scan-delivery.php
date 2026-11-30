<?php
declare(strict_types=1);
/** Device transport metadata. Persist dates in the application's time zone. */
final class ScanDelivery
{
    public function parse(array $input, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $eventId = $input['event_id'] ?? null;
        if ($eventId !== null && (!is_string($eventId) || !preg_match('/\A[a-f0-9]{32}\z/i', $eventId))) {
            throw new DomainException('The scan identifier must contain 32 hexadecimal characters.');
        }
        $captured = null;
        if (($input['scanned_at'] ?? null) !== null) {
            $value = $input['scanned_at'];
            if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\z/', $value)) {
                throw new DomainException('The scan time must include its time zone.');
            }
            $captured = date_create_immutable_from_format('!Y-m-d\TH:i:sP', str_replace('Z', '+00:00', $value));
            $errors = date_get_last_errors();
            if (!$captured || ($errors && ($errors['warning_count'] || $errors['error_count']))) throw new DomainException('The scan time is invalid.');
            $captured = $captured->setTimezone($now->getTimezone());
        } elseif ($eventId === null) {
            $captured = $now;
        }
        $network = $input['capture_network'] ?? 'unknown';
        if (!is_string($network) || !in_array($network, ['offline', 'wifi_connected', 'unknown'], true)) throw new DomainException('The capture connection state is invalid.');
        $delay = $captured ? max(0, $now->getTimestamp() - $captured->getTimestamp()) : null;
        $mode = $network === 'offline' ? 'offline_queue' : ($eventId === null ? 'legacy' : ($network === 'unknown' ? 'queue_unknown' : ($delay > 15 ? 'delayed' : 'live')));
        $review = !$captured ? 'capture_time_unknown' : ($captured->getTimestamp() > $now->getTimestamp() + 120 ? 'capture_time_future' : null);
        return ['event_id' => $eventId === null ? null : strtolower($eventId), 'captured_at' => $captured?->format('Y-m-d H:i:s'),
            'received_at' => $now->format('Y-m-d H:i:s'), 'delivery_mode' => $mode, 'capture_network' => $network, 'delay_seconds' => $delay, 'review_reason' => $review];
    }
}
