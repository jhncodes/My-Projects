<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.sms-settings.php';
require_once __DIR__ . '/class.philippine-phone.php';
require_once __DIR__ . '/class.phil-sms.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.attendance-alert.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.shared-grade.php';
require_once __DIR__ . '/class.audit.php';
final class AttendanceSms
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function runWorker(): array
    {
        $result = $this->dispatch();
        $result['delivery_updates'] = $this->poll();
        $result['completed_at'] = date(DATE_ATOM);
        $directory = BASE_PATH . '/storage/private';
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        if (file_put_contents($directory . '/sms-worker-status.json', json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('Could not save SMS worker health.');
        }
        return $result;
    }
    public function assertSender(int $actor, ?int $preview = null): void
    {
        $pdo = database_open($this->database);
        $q_sql = 'SELECT 1 FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=rp.role_id) JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND u.status="active" AND p.code="send_attendance_sms" LIMIT 1';
        $q = database_query($pdo, $q_sql, [$actor]);
        if (!mysqli_fetch_column($q, 0)) {
            throw new DomainException('You do not have permission to send attendance SMS.');
        }
        if ($preview !== null) {
            $q_sql = 'SELECT 1 FROM roles r JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE r.id=? AND p.code="send_attendance_sms" AND EXISTS(SELECT 1 FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id JOIN roles ar ON ar.id=u.role_id OR ar.id=ur.role_id WHERE u.id=? AND ar.name="Administrator")';
            $q = database_query($pdo, $q_sql, [$preview, $actor]);
            if (!mysqli_fetch_column($q, 0)) {
                throw new DomainException('SMS permission for this preview role is no longer available.');
            }
        }
    }
    public function render(array $row, ?array $settings = null): array
    {
        $settings ??= (new SmsSettings($this->database))->raw();
        $context = $row['converted'] > 0 ? $row['total_equivalents'] . ' absence equivalents, including converted tardiness' : $row['absences'] . ' absences';
        $field = $row['kind'] === 'dropped' ? 'dropped_template' : 'threshold_template';
        $body = strtr((new SmsSettings($this->database))->validateTemplate($settings[$field], $field), ['{student_name}' => $row['student_name'], '{student_id}' => $row['school_id'], '{subject_code}' => $row['course_code'], '{section}' => $row['section_name'], '{term}' => $row['semester_name'] . ' / ' . $row['school_year_name'], '{attendance_context}' => $context]);
        $phone = (new PhilippinePhone($this->database))->normalize($row['phone_number']);
        $key = hash('sha256', implode(':', [$row['student_id'], $row['course_id'], $row['section_id'], $row['semester_id'], $row['kind'], $row['kind'] === 'dropped' ? $row['drop_episode'] : 0]));
        $fingerprint = hash('sha256', json_encode([$key, $phone, $body, $row['absences'], $row['tardies'], $row['converted'], $row['calculation'], $row['enrollment_status'], $settings['revision']], JSON_THROW_ON_ERROR));
        return ['dedupe_key' => $key, 'fingerprint' => $fingerprint, 'recipient' => $phone, 'message' => $body, 'segments' => (new PhilSms($this->database))->segments($body)];
    }
    private function assertTeacherNotice(int $actor, ?int $preview, array $row): void
    {
        $records = new AuthRecords($this->database);
        $user = $records->activeUser($actor);
        $teacher = $preview === null
            ? $user && in_array('Teacher', auth_attach_roles($this->database, $user)['role_names'], true)
            : ($records->role($preview)['name'] ?? null) === 'Teacher';
        if (!$teacher || !in_array($row['attendance_status'], ['threshold', 'dropped'], true)) {
            throw new DomainException('This notice is outside your assigned-class attendance alerts.');
        }
    }
    private function teacherFingerprint(string $base, string $message): string
    {
        // Keep worker compatibility with legacy hex fingerprints; T identifies the teacher workflow.
        return 'T' . substr(hash('sha256', $base . "\n" . $message), 0, 63);
    }
    public function preview(int $actor, array $requests, bool $teacherPage = false): array
    {
        $preview = auth_preview_role($this->database)['id'] ?? null;
        $this->assertSender($actor, $preview);
        if (!(new SmsSettings($this->database))->ready()) {
            throw new DomainException('SMS sending is disabled or configuration is incomplete.');
        }
        if (!$requests || count($requests) > 100) {
            throw new DomainException('Select between 1 and 100 student-subject notices.');
        }
        if ($teacherPage && count($requests) !== 1) {
            throw new DomainException('Select one student to review an SMS.');
        }
        $items = [];
        $seen = [];
        foreach ($requests as $request) {
            $student = (int) ($request['student_id'] ?? 0);
            $offering = (int) ($request['offering_id'] ?? 0);
            $key = $student . ':' . $offering;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            // Do not return recipient information for a forged / out-of-scope selection.
            $row = (new AttendanceAlert($this->database))->one($actor, $student, $offering, forceTeacher: $teacherPage);
            if ($teacherPage) {
                $this->assertTeacherNotice($actor, $preview, $row);
            }
            if (!$row['can_review']) {
                $items[] = ['student_id' => $student, 'offering_id' => $offering, 'student_name' => $row['student_name'], 'blocked' => true, 'reason' => $row['mixed_enrollment'] ? 'Enrollment states need review.' : (!$row['phone_number'] ? 'No mobile number saved.' : 'This notice is ineligible, pending, already sent, or its delivery is unknown.')];
                continue;
            }
            $items[] = array_merge(array_intersect_key($row, array_flip(['student_id', 'offering_id', 'student_name', 'school_id', 'course_code', 'section_name', 'semester_name', 'school_year_name', 'kind', 'calculation'])), $this->render($row), ['blocked' => false]);
        }
        $token = bin2hex(random_bytes(24));
        $reviews = $_SESSION['sms_reviews'] ?? [];
        foreach ($reviews as $id => $review) {
            if ($review['expires'] < time()) {
                unset($reviews[$id]);
            }
        }
        if (count($reviews) >= 5) {
            array_shift($reviews);
        }
        $reviews[$token] = ['actor' => $actor, 'preview' => $preview, 'expires' => time() + 1200, 'items' => $items, 'teacher_page' => $teacherPage];
        $_SESSION['sms_reviews'] = $reviews;
        return ['review_token' => $token, 'items' => $items];
    }
    private function activeReview(int $actor, string $token): array
    {
        $review = $_SESSION['sms_reviews'][$token] ?? null;
        if (!$review || $review['actor'] !== $actor || $review['expires'] < time() || $review['preview'] !== (auth_preview_role($this->database)['id'] ?? null)) {
            throw new DomainException('This review expired. Review the messages again.');
        }
        $this->assertSender($actor, $review['preview']);
        return $review;
    }
    public function editTeacherReview(int $actor, string $token, string $message): array
    {
        $review = $this->activeReview($actor, $token);
        if (empty($review['teacher_page']) || count($review['items']) !== 1 || $review['items'][0]['blocked']) {
            throw new DomainException('Review one eligible student before editing a notice.');
        }
        $message = trim(str_replace(["\r\n", "\r"], "\n", $message));
        if (str_ends_with($message, SMS_SETTINGS_FOOTER)) {
            $message = rtrim(substr($message, 0, -strlen(SMS_SETTINGS_FOOTER)));
        }
        if ($message === '' || !mb_check_encoding($message, 'UTF-8') || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $message)) {
            throw new DomainException('Enter a message using plain text.');
        }
        $message .= "\n\n" . SMS_SETTINGS_FOOTER;
        if (mb_strlen($message) > 1500) {
            throw new DomainException('Keep the SMS, including its footer, within 1,500 characters.');
        }
        $segments = (new PhilSms($this->database))->segments($message);
        $_SESSION['sms_reviews'][$token]['items'][0]['message'] = $message;
        return ['message' => $message, 'segments' => $segments];
    }
    public function enqueue(int $actor, string $token, bool $teacherPage = false): array
    {
        $review = $this->activeReview($actor, $token);
        if ($teacherPage !== !empty($review['teacher_page'])) {
            throw new DomainException('Review the message again on the SMS page where you started.');
        }
        if (!(new SmsSettings($this->database))->ready()) {
            throw new DomainException('SMS sending is disabled or configuration is incomplete.');
        }
        $pdo = database_open($this->database);
        transaction_begin($pdo);
        $ids = [];
        try {
            foreach ($review['items'] as $item) {
                if ($item['blocked']) {
                    continue;
                }
                (new SharedGrade($this->database))->lock((int) $item['offering_id']);
                $row = (new AttendanceAlert($this->database))->one($actor, (int) $item['student_id'], (int) $item['offering_id'], forceTeacher: $teacherPage);
                if ($teacherPage) {
                    $this->assertTeacherNotice($actor, $review['preview'], $row);
                }
                $fresh = $this->render($row);
                if (!hash_equals($item['fingerprint'], $fresh['fingerprint'])) {
                    throw new DomainException('Attendance, enrollment, phone number, or SMS settings changed. Review the messages again.');
                }
                $q_sql = 'SELECT id,status FROM sms_messages WHERE dedupe_key=? FOR UPDATE';
                $q = database_query($pdo, $q_sql, [$fresh['dedupe_key']]);
                $existing = mysqli_fetch_assoc($q) ?? false;
                if ($existing && in_array($existing['status'], ['queued', 'sending', 'accepted', 'delivered', 'unknown', 'undelivered'], true)) {
                    $ids[] = (int) $existing['id'];
                    continue;
                }
                if (!$row['can_review']) {
                    throw new DomainException('A selected notice is no longer eligible. Review the messages again.');
                }
                if ($teacherPage) {
                    $fresh['message'] = $item['message'];
                    $fresh['fingerprint'] = $this->teacherFingerprint($fresh['fingerprint'], $fresh['message']);
                }
                if ($existing) {
                    $id = (int) $existing['id'];
                    database_query($pdo, 'UPDATE sms_messages SET actor_id=?,preview_role_id=?,recipient=?,message=?,fingerprint=?,status="queued",error_code=NULL,updated_at=NOW() WHERE id=?', [$actor, $review['preview'], $fresh['recipient'], $fresh['message'], $fresh['fingerprint'], $id]);
                } else {
                    database_query($pdo, 'INSERT INTO sms_messages(dedupe_key,student_id,course_id,section_id,semester_id,drop_episode,kind,actor_id,preview_role_id,recipient,message,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [$fresh['dedupe_key'], $row['student_id'], $row['course_id'], $row['section_id'], $row['semester_id'], $row['kind'] === 'dropped' ? $row['drop_episode'] : 0, $row['kind'], $actor, $review['preview'], $fresh['recipient'], $fresh['message'], $fresh['fingerprint']]);
                    $id = (int) mysqli_insert_id($pdo);
                }
                $this->history($id, 'queued');
                $ids[] = $id;
            }
            if (!$ids) {
                throw new DomainException('No eligible messages remain. Review the selected students again.');
            }
            transaction_commit($pdo);
        } catch (Throwable $e) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $e;
        }
        (new Audit($this->database))->log($actor, 'queue_attendance_sms', 'sms_batch', null, 'Processed a reviewed batch of ' . count($ids) . ' tracked attendance notices.');
        return ['message_ids' => $ids];
    }
    public function history(int $id, string $status, ?string $error = null): void
    {
        database_query(database_open($this->database), 'INSERT INTO sms_delivery_history(message_id,status,error_code) VALUES(?,?,?)', [$id, $status, $error]);
    }
    public function transition(int $id, string $status, ?string $error = null, ?string $uid = null): void
    {
        database_query(database_open($this->database), 'UPDATE sms_messages SET status=?,error_code=?,provider_uid=COALESCE(?,provider_uid),updated_at=NOW() WHERE id=?', [$status, $error, $uid, $id]);
        $this->history($id, $status, $error);
    }
    public function progress(int $actor, array $ids, bool $teacherPage = false): array
    {
        $this->assertSender($actor, auth_preview_role($this->database)['id'] ?? null);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids || count($ids) > 100) {
            throw new DomainException('Select between 1 and 100 SMS records.');
        }
        $q_sql = 'SELECT id,student_id,course_id,section_id,semester_id,kind,status,error_code,updated_at FROM sms_messages WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $q = database_query(database_open($this->database), $q_sql, $ids);
        $items = [];
        foreach (mysqli_fetch_all($q, MYSQLI_ASSOC) as $row) {
            $s_sql = 'SELECT MIN(id) FROM class_offerings WHERE course_id=? AND section_id=? AND semester_id=?';
            $s = database_query(database_open($this->database), $s_sql, [$row['course_id'], $row['section_id'], $row['semester_id']]);
            $row['offering_id'] = (int) mysqli_fetch_column($s, 0);
            (new AttendanceAlert($this->database))->one($actor, (int) $row['student_id'], $row['offering_id'], forceTeacher: $teacherPage);
            $items[] = $row;
        }
        return $items;
    }
    /** Callable transport is used by isolated tests; production uses the fixed PhilSMS adapter. */
    public function dispatch(int $limit = 25, ?callable $transport = null): array
    {
        if (!(new SmsSettings($this->database))->installed()) {
            return ['processed' => 0, 'ready' => false];
        }
        $pdo = database_open($this->database);
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT GET_LOCK('campus_sms_dispatch',0)"), 0)) {
            return ['processed' => 0, 'busy' => true];
        }
        $processed = 0;
        try {
            // A crashed / interrupted send must never be retried automatically.
            foreach (array_column(mysqli_fetch_all(mysqli_query($pdo, 'SELECT id FROM sms_messages WHERE status="sending" AND updated_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE)'), MYSQLI_NUM), 0) as $id) {
                $this->transition((int) $id, 'unknown', 'worker_interrupted');
            }
            if (!(new SmsSettings($this->database))->ready()) {
                return ['processed' => 0, 'ready' => false];
            }
            $jobs = mysqli_fetch_all(mysqli_query($pdo, 'SELECT * FROM sms_messages WHERE status="queued" ORDER BY id LIMIT ' . max(1, min(100, $limit))), MYSQLI_ASSOC);
            foreach ($jobs as $job) {
                if (!(new SmsSettings($this->database))->ready()) {
                    break;
                }
                $id = (int) $job['id'];
                try {
                    $this->assertSender((int) $job['actor_id'], $job['preview_role_id'] !== null ? (int) $job['preview_role_id'] : null);
                    $s_sql = 'SELECT MIN(id) FROM class_offerings WHERE course_id=? AND section_id=? AND semester_id=?';
                    $s = database_query($pdo, $s_sql, [$job['course_id'], $job['section_id'], $job['semester_id']]);
                    $teacherPage = str_starts_with($job['fingerprint'], 'T');
                    $preview = $job['preview_role_id'] !== null ? (int) $job['preview_role_id'] : null;
                    $row = (new AttendanceAlert($this->database))->one((int) $job['actor_id'], (int) $job['student_id'], (int) mysqli_fetch_column($s, 0), $preview, $teacherPage);
                    if (!$row['kind'] || $row['mixed_enrollment']) {
                        throw new DomainException('eligibility_changed');
                    }
                    $fresh = $this->render($row);
                    if ($teacherPage) {
                        $this->assertTeacherNotice((int) $job['actor_id'], $preview, $row);
                        $fresh['message'] = $job['message'];
                        $fresh['fingerprint'] = $this->teacherFingerprint($fresh['fingerprint'], $fresh['message']);
                    }
                    if (!hash_equals($job['fingerprint'], $fresh['fingerprint'])) {
                        throw new DomainException('review_changed');
                    }
                } catch (DomainException) {
                    $this->transition($id, 'stale', 'review_required');
                    continue;
                }
                $claim_sql = 'UPDATE sms_messages SET status="sending",attempts=attempts+1,updated_at=NOW() WHERE id=? AND status="queued"';
                $claim = database_query($pdo, $claim_sql, [$id]);
                if (!mysqli_affected_rows($pdo)) {
                    continue;
                }
                $this->history($id, 'sending');
                try {
                    $result = $transport ? $transport($fresh['recipient'], $fresh['message']) : (new PhilSms($this->database))->send($fresh['recipient'], $fresh['message']);
                } catch (DomainException) {
                    $result = ['ok' => false, 'ambiguous' => false, 'error' => 'configuration_changed'];
                } catch (Throwable) {
                    $result = ['ok' => false, 'ambiguous' => true, 'error' => 'transport_interrupted'];
                }
                $processed++;
                if ($result['ok'] ?? false) {
                    $uid = (new PhilSms($this->database))->uid(is_array($result['data'] ?? null) ? $result['data'] : []);
                    $this->transition($id, $uid ? 'accepted' : 'unknown', $uid ? null : 'missing_provider_id', $uid);
                } else {
                    $this->transition($id, !empty($result['ambiguous']) ? 'unknown' : 'failed', $result['error'] ?? 'provider_rejected');
                }
                if (($result['http'] ?? 0) === 429) {
                    break;
                }
            }
            return ['processed' => $processed, 'ready' => true];
        } finally {
            mysqli_query($pdo, "SELECT RELEASE_LOCK('campus_sms_dispatch')");
        }
    }
    public function poll(?callable $transport = null): int
    {
        if (!(new SmsSettings($this->database))->installed() || !(new SmsSettings($this->database))->ready()) {
            return 0;
        }
        $pdo = database_open($this->database);
        $count = 0;
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT GET_LOCK('campus_sms_poll',0)"), 0)) {
            return 0;
        }
        try {
            $rows = mysqli_fetch_all(mysqli_query($pdo, 'SELECT id,provider_uid FROM sms_messages WHERE status="accepted" AND (last_polled_at IS NULL OR last_polled_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE)) ORDER BY COALESCE(last_polled_at,created_at) LIMIT 25'), MYSQLI_ASSOC);
            foreach ($rows as $row) {
                database_query($pdo, 'UPDATE sms_messages SET last_polled_at=NOW() WHERE id=?', [$row['id']]);
                $result = $transport ? $transport($row['provider_uid']) : (new PhilSms($this->database))->request('sms/' . rawurlencode($row['provider_uid']));
                if (!($result['ok'] ?? false)) {
                    continue;
                }
                $status = strtolower((string) ($result['data']['status'] ?? ''));
                if (in_array($status, ['delivered', 'delivrd'], true)) {
                    $this->transition((int) $row['id'], 'delivered');
                    $count++;
                } elseif (in_array($status, ['failed', 'undelivered', 'rejected', 'expired'], true)) {
                    $this->transition((int) $row['id'], 'undelivered', 'delivery_failed');
                    $count++;
                }
            }
        } finally {
            mysqli_query($pdo, "SELECT RELEASE_LOCK('campus_sms_poll')");
        }
        return $count;
    }
}
