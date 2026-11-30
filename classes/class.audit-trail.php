<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.audit-labels.php';
const AUDIT_TRAIL_SORTS = ['time' => 'created_at', 'actor' => 'actor_name', 'action' => 'action', 'entity' => 'entity_type', 'record' => 'entity_id', 'source' => 'source'];
final class AuditTrail
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    private ?AuditLabels $labels = null;
    private function labels(): AuditLabels { return $this->labels ??= new AuditLabels(); }
    public function filters(array $input): array
    {
        $text = static fn(string $name, int $limit = 100): string => mb_substr(trim(is_scalar($input[$name] ?? null) ? (string) $input[$name] : ''), 0, $limit);
        $filters = ['view' => $text('view',16) ?: 'activity', 'category' => $text('category',24), 'delivery' => $text('delivery',24), 'outcome' => $text('outcome',24), 'q' => $text('q'), 'entity' => $text('entity'), 'action' => $text('action'), 'actor' => $text('actor', 80), 'record' => $text('record', 80), 'source' => $text('source', 16), 'operation' => $text('operation', 8), 'from' => $text('from', 10), 'to' => $text('to', 10), 'sort' => $text('sort', 16) ?: 'time', 'direction' => $text('direction', 4) ?: 'desc', 'limit' => (int) ($input['limit'] ?? 25)];
        if (!in_array($filters['view'], ['activity','scans','all'], true)) $filters['view'] = 'activity';
        if (!in_array($filters['category'], array_merge([''], array_keys($this->labels()->groups()), ['system']), true)) $filters['category']='';
        if (!in_array($filters['delivery'], ['', 'offline_queue','delayed','live','queue_unknown','legacy'], true)) $filters['delivery']='';
        if (!in_array($filters['outcome'], ['', 'recorded','not_recorded','needs_review'], true)) $filters['outcome']='';
        if (!isset(AUDIT_TRAIL_SORTS[$filters['sort']])) {
            $filters['sort'] = 'time';
        }
        if (!in_array($filters['direction'], ['asc', 'desc'], true)) {
            $filters['direction'] = 'desc';
        }
        if (!in_array($filters['limit'], [25, 50, 100], true)) {
            $filters['limit'] = 25;
        }
        if (!in_array($filters['source'], ['', 'activity', 'database'], true)) {
            $filters['source'] = '';
        }
        if (!in_array($filters['operation'], ['', 'INSERT', 'UPDATE', 'DELETE'], true)) {
            $filters['operation'] = '';
        }
        foreach (['from', 'to'] as $field) {
            if ($filters[$field] === '') {
                continue;
            }
            $date = date_create_immutable_from_format('!Y-m-d', $filters[$field]);
            if (!$date || $date->format('Y-m-d') !== $filters[$field]) {
                throw new DomainException('Choose valid date filters.');
            }
        }
        if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
            throw new DomainException('The start date must be on or before the end date.');
        }
        return $filters;
    }
    public function listing(array $input): array
    {
        $pdo = database_open($this->database);
        $filters = $this->filters($input);
        $params = [];
        $where = ['1=1'];
        if ($filters['view'] === 'activity') {
            $where[] = 'a.entity_type NOT IN ("analytics_history","analytics_changes","analytics_daily","analytics_cache","analytics_state","notification_devices","notification_outbox","notifications","event_participants","scan_receipts","usage_analytics_daily","sms_subject_state")';
            $where[] = '(a.entity_type<>"devices" OR a.action<>"db_update" OR a.changed_fields REGEXP \'"(device_code|name|room_id|api_key_hash|status)"\')';
            $where[] = 'NOT (a.entity_type IN ("attendance_records","attendance_sessions","event_attendance","event_activity_logs") AND a.request_id IS NOT NULL AND EXISTS(SELECT 1 FROM audit_logs paired WHERE paired.request_id=a.request_id AND paired.entity_type="device_scan_logs"))';
        } elseif ($filters['view'] === 'scans') {
            $where[] = 'a.entity_type="device_scan_logs"';
        }
        if ($filters['category'] !== '') {
            $tables = $this->labels()->groups()[$filters['category']] ?? [];
            if ($filters['category'] === 'system') {
                $tables = array_merge(...array_values($this->labels()->groups()));
            }
            $marks=[];
            foreach ($tables as $i=>$table) { $key='category_'.$i; $marks[]=':'.$key; $params[$key]=$table; }
            $where[] = 'a.entity_type '.($filters['category']==='system'?'NOT ':'').'IN ('.implode(',',$marks).')';
        }
        if ($filters['delivery'] !== '' || $filters['outcome'] !== '') {
            $conditions=['sl.id=CAST(a.entity_id AS UNSIGNED)'];
            if ($filters['delivery'] !== '') { $conditions[]='sl.delivery_mode=:delivery'; $params['delivery']=$filters['delivery']; }
            if ($filters['outcome'] !== '') {
                $outcomes=['recorded'=>['attendance_recorded','event_attendance_recorded','registration_captured'], 'not_recorded'=>['not_recorded','rejected'], 'needs_review'=>['needs_review']][$filters['outcome']];
                $quoted=implode(',',array_map(static fn($v)=>'"'.$v.'"',$outcomes));
                $conditions[]='sl.outcome IN ('.$quoted.')';
            }
            $where[]='a.entity_type="device_scan_logs" AND EXISTS(SELECT 1 FROM device_scan_logs sl WHERE '.implode(' AND ',$conditions).')';
        }
        foreach (['entity' => 'entity_type', 'action' => 'action', 'source' => 'source', 'operation' => 'operation', 'record' => 'entity_id'] as $key => $column) {
            if ($filters[$key] !== '') {
                $where[] = "a.{$column}=:{$key}";
                $params[$key] = $filters[$key];
            }
        }
        if ($filters['actor'] !== '') {
            $where[] = 'a.actor_id=:actor';
            $params['actor'] = $filters['actor'] === 'system' ? null : (int) $filters['actor'];
            if ($filters['actor'] === 'system') {
                array_pop($where);
                $where[] = 'a.actor_id IS NULL';
                unset($params['actor']);
            }
        }
        if ($filters['from']) {
            $where[] = 'a.created_at>=:starts';
            $params['starts'] = $filters['from'] . ' 00:00:00';
        }
        if ($filters['to']) {
            $where[] = 'a.created_at<:ends';
            $params['ends'] = (new DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d');
        }
        $join = '';
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $parts = [];
            $words = preg_split('/[^\pL\pN]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $tokens = array_values(array_filter(array_slice($words, 0, 8), static fn($word) => mb_strlen($word) >= 3));
            if ($tokens) {
                $parts[] = 'SELECT id FROM audit_logs WHERE MATCH(search_text) AGAINST(:terms IN BOOLEAN MODE)';
                $params['terms'] = implode(' ', array_map(static fn($word) => '+' . $word . '*', $tokens));
            }
            foreach (['entity_id', 'actor_school_id', 'request_id'] as $column) {
                $parts[] = "SELECT id FROM audit_logs WHERE {$column}=:q_{$column}";
                $params['q_' . $column] = $q;
            }
            if (ctype_digit($q) && strlen($q) < 19) {
                $parts[] = 'SELECT id FROM audit_logs WHERE id=:q_id';
                $params['q_id'] = $q;
            }
            // Short labels use indexed prefixes rather than a leading-wildcard scan.
            if (!$tokens) {
                foreach (['actor_name', 'action', 'entity_type'] as $column) {
                    $parts[] = "SELECT id FROM audit_logs WHERE {$column} LIKE :q_{$column} ESCAPE '!'";
                    $params['q_' . $column] = strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                }
            }
            $parts[] = 'SELECT ax.id FROM audit_logs ax JOIN device_scan_logs sl ON ax.entity_type="device_scan_logs" AND ax.entity_id=CAST(sl.id AS CHAR) COLLATE utf8mb4_unicode_ci
                LEFT JOIN users su ON su.id=sl.student_id LEFT JOIN class_offerings so ON so.id=sl.class_offering_id LEFT JOIN courses sc ON sc.id=so.course_id
                WHERE CONCAT_WS(" ",sl.student_name,sl.student_school_id,sl.class_label,sl.room_label,sl.event_title,su.first_name,su.last_name,su.school_id,sc.course_code) LIKE :q_scan ESCAPE \'!\'';
            $params['q_scan']='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $join = ' JOIN (' . implode(' UNION ', $parts) . ') matches ON matches.id=a.id';
        }
        $sort = AUDIT_TRAIL_SORTS[$filters['sort']];
        $direction = strtoupper($filters['direction']);
        $reverse = false;
        $fingerprint = substr(hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR)), 0, 16);
        $cursor = null;
        if (is_string($input['cursor'] ?? null) && strlen($input['cursor']) < 700) {
            $decoded = json_decode(base64_decode(strtr($input['cursor'], '-_', '+/'), true) ?: '', true);
            if (is_array($decoded) && ($decoded['f'] ?? '') === $fingerprint && isset($decoded['id']) && array_key_exists('value', $decoded) && ($decoded['value'] === null || is_scalar($decoded['value'])) && ctype_digit((string) $decoded['id'])) {
                $cursor = $decoded;
            }
        }
        if ($cursor) {
            $reverse = ($cursor['way'] ?? '') === 'prev';
            $operator = ($direction === 'ASC') !== $reverse ? '>' : '<';
            if ($cursor['value'] === null) {
                $where[] = $operator === '>' ? "(a.{$sort} IS NOT NULL OR (a.{$sort} IS NULL AND a.id > :cursor_id))" : "(a.{$sort} IS NULL AND a.id < :cursor_id)";
            } else {
                $where[] = "(a.{$sort} {$operator} :cursor_value OR (a.{$sort}=:cursor_equal AND a.id {$operator} :cursor_id)" . ($operator === '<' ? " OR a.{$sort} IS NULL" : '') . ')';
                $params += ['cursor_value' => $cursor['value'], 'cursor_equal' => $cursor['value']];
            }
            $params['cursor_id'] = $cursor['id'];
        }
        $order = $reverse ? $direction === 'ASC' ? 'DESC' : 'ASC' : $direction;
        $limit = $filters['limit'] + 1;
        $query = 'SELECT a.id,a.user_id,a.actor_id,a.action,a.entity_type,a.entity_id,a.source,a.operation,a.created_at,a.actor_name,a.actor_school_id,a.actor_role,a.details,a.request_id,a.before_values,a.after_values,a.changed_fields,a.' . $sort . ' cursor_value FROM audit_logs a' . $join . ' WHERE ' . implode(' AND ', $where) . " ORDER BY a.{$sort} {$order},a.id {$order} LIMIT {$limit}";
        $statement_sql = $query;
        $statement = database_query($pdo, $statement_sql, $params);
        $rows = mysqli_fetch_all($statement, MYSQLI_ASSOC);
        $more = count($rows) > $filters['limit'];
        $rows = array_slice($rows, 0, $filters['limit']);
        if ($reverse) {
            $rows = array_reverse($rows);
        }
        $cursorFor = static fn(array $row, string $way): string => rtrim(strtr(base64_encode(json_encode(['f' => $fingerprint, 'id' => (string) $row['id'], 'value' => $row['cursor_value'], 'way' => $way], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $this->labels = new AuditLabels($pdo);
        $this->labels->prepare($rows);
        $first = $rows[0] ?? null;
        $last = $rows ? end($rows) : null;
        return ['ok' => true, 'filters' => $filters, 'items' => array_map(function(array $row): array { $entry=$this->present($row); unset($entry['before_values'],$entry['after_values'],$entry['changed_fields'],$entry['request_id']); return $entry; }, $rows), 'previous' => $first && ($reverse ? $more : $cursor !== null) ? $cursorFor($first, 'prev') : null, 'next' => $last && ($reverse ? $cursor !== null : $more) ? $cursorFor($last, 'next') : null];
    }
    private function present(array $row): array
    {
        $row['actor_name'] = $row['actor_name'] ?: ($row['actor_id'] ? 'Historical user #' . $row['actor_id'] : 'System / historical actor');
        $row = $this->labels->present($row);
        $row['date_label']=(new DateTimeImmutable($row['created_at']))->format('M j, Y');
        $row['clock_label']=(new DateTimeImmutable($row['created_at']))->format('g:i:s A');
        $row['time'] = format_datetime($row['created_at']);
        $row['iso'] = (new DateTimeImmutable($row['created_at']))->format(DATE_ATOM);
        if (str_contains($row['entity_type'], 'message') || str_contains($row['action'], 'rfid')) {
            $row['details'] = 'Private content or credentials are not displayed in the audit trail.';
        }
        unset($row['cursor_value']);
        return $row;
    }
    public function detail(int $id): array
    {
        $statement_sql = 'SELECT * FROM audit_logs WHERE id=?';
        $statement = database_query(database_open($this->database), $statement_sql, [$id]);
        $row = mysqli_fetch_assoc($statement) ?? false;
        if (!$row) {
            throw new DomainException('This audit entry could not be found.');
        }
        $this->labels = new AuditLabels(database_open($this->database));
        $this->labels->prepare([$row]);
        $row = $this->present($row);
        foreach (['before_values', 'after_values'] as $field) {
            $row[$field] = json_decode($row[$field] ?? 'null', true);
        }
        $row['changes'] = [];
        $changedFields = array_filter(json_decode($row['changed_fields'] ?? 'null', true) ?? []);
        foreach (array_unique(array_merge(array_keys($row['before_values'] ?? []), array_keys($row['after_values'] ?? []))) as $field) {
            $before = $row['before_values'][$field] ?? null;
            $after = $row['after_values'][$field] ?? null;
            if ($row['operation'] === 'UPDATE' && $before === $after && !in_array($field, $changedFields, true)) {
                continue;
            }
            $row['changes'][] = ['field' => $field, 'label' => $this->labels()->words($field), 'before' => $before, 'after' => $after, 'before_label'=>$this->labels->value($field,$before), 'after_label'=>$this->labels->value($field,$after)];
        }
        $row['related']=[];
        if (!empty($row['request_id'])) {
            $related=mysqli_fetch_all(database_query(database_open($this->database),'SELECT id,action,entity_type,operation FROM audit_logs WHERE request_id=? AND id<>? ORDER BY id LIMIT 25',[$row['request_id'],$id]),MYSQLI_ASSOC);
            foreach($related as $item) $row['related'][]=['id'=>$item['id'],'label'=>$this->labels()->noun($item['entity_type']).' '.(['INSERT'=>'created','UPDATE'=>'updated','DELETE'=>'deleted'][$item['operation']]??$this->labels()->words($item['action']))];
        }
        unset($row['search_text']);
        return ['ok' => true, 'entry' => $row];
    }
    public function workspace(array $input = []): array
    {
        $pdo = database_open($this->database);
        $ready = (bool) mysqli_fetch_column(mysqli_query($pdo, 'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="audit_tracking_tables"'), 0);
        if (!$ready) {
            return ['auditReady' => false];
        }
        $tracked = (int) mysqli_fetch_column(mysqli_query($pdo, 'SELECT COUNT(*) FROM audit_tracking_tables'), 0);
        $recent = mysqli_fetch_assoc(mysqli_query($pdo, 'SELECT COUNT(*) total,SUM(operation="INSERT") inserts,SUM(operation="UPDATE") updates,SUM(operation="DELETE") deletes FROM audit_logs WHERE created_at>=CURRENT_TIMESTAMP-INTERVAL 1 DAY')) ?? false;
        $actors = mysqli_fetch_all(mysqli_query($pdo, 'SELECT a.actor_id id,COALESCE(NULLIF(a.actor_name,""),CONCAT("Historical user #",a.actor_id)) name FROM audit_logs a JOIN (SELECT MAX(id) id FROM audit_logs WHERE actor_id IS NOT NULL GROUP BY actor_id) latest ON latest.id=a.id ORDER BY name LIMIT 500'), MYSQLI_ASSOC);
        $selectedActor = (int) ($input['actor'] ?? 0);
        if ($selectedActor > 0 && !in_array($selectedActor, array_column($actors, 'id'))) {
            $statement_sql = 'SELECT actor_id id,COALESCE(NULLIF(actor_name,""),CONCAT("Historical user #",actor_id)) name FROM audit_logs WHERE actor_id=? ORDER BY id DESC LIMIT 1';
            $statement = database_query($pdo, $statement_sql, [$selectedActor]);
            $actors[] = mysqli_fetch_assoc($statement) ?? false ?: ['id' => $selectedActor, 'name' => 'User #' . $selectedActor];
        }
        $scanSummary=mysqli_fetch_assoc(mysqli_query($pdo,'SELECT COUNT(*) total,SUM(outcome IN ("attendance_recorded","event_attendance_recorded")) recorded,SUM(delivery_mode="offline_queue") offline,SUM(outcome="needs_review") review FROM device_scan_logs WHERE created_at>=CURRENT_TIMESTAMP-INTERVAL 1 DAY'));
        return ['auditScanSummary'=>$scanSummary,'auditReady' => true, 'auditTracked' => $tracked, 'auditRecent' => $recent, 'auditEntities' => array_column(mysqli_fetch_all(mysqli_query($pdo, 'SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type LIMIT 200'), MYSQLI_NUM), 0), 'auditActions' => array_column(mysqli_fetch_all(mysqli_query($pdo, 'SELECT DISTINCT action FROM audit_logs ORDER BY action LIMIT 250'), MYSQLI_NUM), 0), 'auditActors' => $actors];
    }
}
