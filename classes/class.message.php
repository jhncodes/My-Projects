<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.message-content.php';
require_once __DIR__ . '/class.message-attachment.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.notification.php';
require_once __DIR__ . '/class.message-recipient.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/class.audit.php';
final class Message
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private function withSentTime(array $message): array
    {
        // created_at is a database TIMESTAMP, read in the connection's campus zone.
        // Preserve it for older clients and expose an unambiguous instant plus
        // server-formatted labels for all mailbox views and reply/forward quotes.
        $sent = new DateTimeImmutable((string) $message['created_at'], new DateTimeZone((require BASE_PATH . '/config/app.php')['timezone']));
        $message['sent_at'] = $sent->format(DATE_ATOM);
        $message['sent_at_display'] = $sent->format('M j, Y · g:i A');
        $message['sent_at_date'] = $sent->format('M j, Y');
        if (isset($message['preview'])) {
            // Old forwarded quotes can contain nested HTML5 entities. This is plain
            // preview text; clients still render it with textContent / native Text.
            $preview = (string) $message['preview'];
            for ($pass = 0; $pass < 2; $pass++) {
                $preview = html_entity_decode($preview, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $message['preview'] = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $preview) ?? $preview);
        }
        return $message;
    }
    public function unreadCount(int $userId): int
    {
        $q_sql = 'SELECT COUNT(*) FROM message_recipients WHERE user_id=? AND read_at IS NULL AND deleted_at IS NULL';
        $q = database_query(database_open($this->database), $q_sql, [$userId]);
        return (int) mysqli_fetch_column($q, 0);
    }
    public function mailbox(int $userId, string $folder, string $query, int $page): array
    {
        if (!in_array($folder, ['inbox', 'starred', 'sent', 'trash'], true)) {
            throw new DomainException('Choose a valid mailbox.');
        }
        $pdo = database_open($this->database);
        $page = max(1, $page);
        $query = mb_substr(trim($query), 0, 180);
        $sent = $folder === 'sent';
        $from = ' FROM messages m JOIN users u ON u.id=m.sender_id ' . ($sent ? '' : 'JOIN message_recipients r ON r.message_id=m.id ');
        $where = $sent ? 'm.sender_id=:user' : 'r.user_id=:user AND r.deleted_at IS ' . ($folder === 'trash' ? 'NOT NULL' : 'NULL');
        if ($folder === 'starred') {
            $where .= ' AND r.starred_at IS NOT NULL';
        }
        $params = ['user' => $userId];
        if ($query !== '') {
            $where .= " AND CONCAT_WS(' ',m.subject,m.body,u.first_name,u.middle_name,u.last_name) LIKE :query ESCAPE '!'";
            $params['query'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        }
        $statement_sql = 'SELECT COUNT(*)' . $from . 'WHERE ' . $where;
        $statement = database_query($pdo, $statement_sql, $params);
        $total = (int) mysqli_fetch_column($statement, 0);
        $page = min($page, max(1, (int) ceil($total / 20)));
        $state = $sent ? 'NULL read_at,NULL starred_at,NULL deleted_at' : 'r.read_at,r.starred_at,r.deleted_at';
        $recipients = $sent ? "(SELECT GROUP_CONCAT(t.label ORDER BY t.id SEPARATOR ', ') FROM message_targets t WHERE t.message_id=m.id AND t.recipient_kind='to')" : 'NULL';
        $statement_sql = "SELECT {$recipients} recipient_summary,m.id,m.sender_id,m.subject,LEFT(m.body,180) preview,m.is_announcement,m.created_at,\r\n            (SELECT COUNT(*) FROM message_attachments WHERE message_id=m.id) attachment_count,\r\n            CONCAT_WS(' ',u.first_name,NULLIF(u.middle_name,''),u.last_name) sender_name,{$state},\r\n            (SELECT COUNT(*) FROM message_recipients WHERE message_id=m.id) recipient_count" . $from . 'WHERE ' . $where . ' ORDER BY m.created_at DESC,m.id DESC LIMIT 20 OFFSET ' . ($page - 1) * 20;
        $statement = database_query($pdo, $statement_sql, $params);
        $counts_sql = 'SELECT COUNT(CASE WHEN deleted_at IS NULL THEN 1 END) inbox,
            COUNT(CASE WHEN deleted_at IS NULL AND read_at IS NULL THEN 1 END) unread,
            COUNT(CASE WHEN deleted_at IS NULL AND starred_at IS NOT NULL THEN 1 END) starred,
            COUNT(CASE WHEN deleted_at IS NOT NULL THEN 1 END) trash FROM message_recipients WHERE user_id=:user';
        $counts = database_query($pdo, $counts_sql, ['user' => $userId]);
        return ['items' => array_map([$this, 'withSentTime'], mysqli_fetch_all($statement, MYSQLI_ASSOC)), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 20)), 'counts' => mysqli_fetch_assoc($counts) ?? false];
    }
    public function message(int $userId, int $messageId): array
    {
        $statement_sql = "SELECT m.*,CONCAT_WS(' ',u.first_name,NULLIF(u.middle_name,''),u.last_name) sender_name,\r\n            r.read_at,r.starred_at,r.deleted_at,r.id recipient_id,r.recipient_kind,\r\n            (SELECT COUNT(*) FROM message_recipients WHERE message_id=m.id) recipient_count\r\n            FROM messages m JOIN users u ON u.id=m.sender_id\r\n            LEFT JOIN message_recipients r ON r.message_id=m.id AND r.user_id=:recipient\r\n            WHERE m.id=:message AND (m.sender_id=:sender OR r.id IS NOT NULL)";
        $statement = database_query(database_open($this->database), $statement_sql, ['recipient' => $userId, 'message' => $messageId, 'sender' => $userId]);
        $message = mysqli_fetch_assoc($statement) ?? false;
        if (!$message) {
            throw new DomainException('This message is unavailable or you do not have access to it.');
        }
        // Only opening the authorized full message records an open; bulk "read" does not.
        if ($message['recipient_id'] && !$message['deleted_at']) {
            static $tracksOpen = null;
            $tracksOpen ??= (bool) mysqli_fetch_column(mysqli_query(database_open($this->database), 'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="message_recipients" AND COLUMN_NAME="first_opened_at"'), 0);
            if ($tracksOpen) {
                database_query(database_open($this->database), 'UPDATE message_recipients SET first_opened_at=NOW() WHERE id=? AND first_opened_at IS NULL', [$message['recipient_id']]);
            }
        }
        $message['can_manage'] = (bool) $message['recipient_id'];
        $message['sender_url'] = url('/index/?page=profile&user_id=' . $message['sender_id']);
        if ($message['body_html'] !== null) {
            $message['body_html'] = (new MessageContent($this->database))->clean($message['body_html']);
            // Repair the response's plain-text alternative from the same sanitized
            // rich content, including historical forwards. Stored messages stay intact.
            $message['body'] = (new MessageContent($this->database))->text($message['body_html']);
        }
        $message['attachments'] = (new MessageAttachment($this->database))->list($messageId);
        $targets_sql = 'SELECT recipient_kind kind,target_type type,target_id id,label FROM message_targets WHERE message_id=? ORDER BY message_targets.id';
        $targets = database_query(database_open($this->database), $targets_sql, [$messageId]);
        $message['targets'] = mysqli_fetch_all($targets, MYSQLI_ASSOC);
        return $this->withSentTime($message);
    }
    /** Changes only this recipient's mailbox; the shared message and other copies remain intact. */
    public function change(int $userId, array $ids, string $action): void
    {
        $expressions = ['read' => 'read_at=COALESCE(read_at,NOW())', 'unread' => 'read_at=NULL', 'star' => 'starred_at=COALESCE(starred_at,NOW())', 'unstar' => 'starred_at=NULL', 'trash' => 'deleted_at=COALESCE(deleted_at,NOW())', 'restore' => 'deleted_at=NULL'];
        if (!isset($expressions[$action]) || !$ids || count($ids) > 100) {
            throw new DomainException('Choose messages and a valid action.');
        }
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
                throw new DomainException('Invalid message selection.');
            }
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $pdo = database_open($this->database);
        transaction_begin($pdo);
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $statement_sql = "SELECT message_id FROM message_recipients WHERE user_id=? AND message_id IN ({$placeholders}) FOR UPDATE";
            $statement = database_query($pdo, $statement_sql, [$userId, ...$ids]);
            if (count(mysqli_fetch_all($statement, MYSQLI_ASSOC)) !== count($ids)) {
                throw new DomainException('A selected message is unavailable or you do not have access to it.');
            }
            database_query($pdo, "UPDATE message_recipients SET {$expressions[$action]} WHERE user_id=? AND message_id IN ({$placeholders})", [$userId, ...$ids]);
            if (in_array($action, ['read', 'trash'], true) && (new Notification($this->database))->enabled()) {
                database_query($pdo, "UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE user_id=? AND target_type='message' AND target_id IN ({$placeholders})", [$userId, ...$ids]);
            }
            transaction_commit($pdo);
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $error;
        }
    }
    public function send(array $data, int $senderId, ?array $files = null): int
    {
        $subject = trim((string) ($data['subject'] ?? ''));
        $html = isset($data['body_html']) ? (new MessageContent($this->database))->clean((string) $data['body_html']) : null;
        $body = $html !== null ? (new MessageContent($this->database))->text($html) : trim((string) ($data['body'] ?? ''));
        if ($subject === '' || $body === '') {
            throw new DomainException('Subject and message body are required.');
        }
        if (mb_strlen($subject) > 180 || strlen($body) > 65535) {
            throw new DomainException('Use a subject up to 180 characters and a message up to 65 KB.');
        }
        $targets = (new MessageRecipient($this->database))->targets($data);
        try {
            $forwardIds = json_decode((string) ($data['forward_attachment_ids'] ?? '[]'), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Invalid forwarded attachments.');
        }
        if (!is_array($forwardIds) || count($forwardIds) > MESSAGE_ATTACHMENT_MAX_COUNT) {
            throw new DomainException('Invalid forwarded attachments.');
        }
        $forwardIds = array_values(array_unique($forwardIds, SORT_REGULAR));
        if ($forwardIds && !auth_can($this->database, 'view_messages')) {
            throw new DomainException('You do not have permission to forward message attachments.');
        }
        $pdo = database_open($this->database);
        $saved = [];
        transaction_begin($pdo);
        try {
            $saved = (new MessageAttachment($this->database))->store($files, $forwardIds, $senderId);
            database_query($pdo, 'INSERT INTO messages(sender_id,subject,body,body_html,is_announcement,created_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)', [$senderId, $subject, $body, $html, isset($data['is_announcement']) ? 1 : 0]);
            $messageId = (int) mysqli_insert_id($pdo);
            (new MessageRecipient($this->database))->deliver($pdo, $messageId, $senderId, $targets);
            $insert_sql = 'INSERT INTO message_attachments(message_id,storage_name,original_name,mime_type,byte_size) VALUES(?,?,?,?,?)';
            foreach ($saved as $file) {
                $insert = database_query($pdo, $insert_sql, [$messageId, $file['storage_name'], $file['name'], $file['mime'], $file['size']]);
            }
            (new Audit($this->database))->log($senderId, 'send_message', 'message', $messageId, 'Recipients: ' . count($targets) . '; attachments: ' . count($saved));
            (new Notification($this->database))->message($messageId);
            transaction_commit($pdo);
            (new Notification($this->database))->dispatchAfterResponse();
            return $messageId;
        } catch (Throwable $error) {
            if (transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            (new MessageAttachment($this->database))->remove($saved);
            throw $error;
        }
    }
}
