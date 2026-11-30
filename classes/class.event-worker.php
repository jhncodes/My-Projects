<?php
declare(strict_types=1);
require_once __DIR__ . '/class.event.php';

final class EventWorker
{
    private $database;
    public function __construct(&$database = null) { $this->database =& $database; }
    public function run(?DateTimeImmutable $now = null, int $limit = 100, bool $dryRun = false): array
    {
        $pdo = database_open($this->database);
        if (transaction_active($pdo)) { throw new LogicException('The event worker must own its transactions.'); }
        $now ??= new DateTimeImmutable('now',new DateTimeZone((require BASE_PATH . '/config/app.php')['timezone']));
        if (!mysqli_fetch_column(mysqli_query($pdo,"SELECT GET_LOCK('campus_event_finalize',0)"))) {
            return ['locked'=>true,'finalized'=>0,'absences_created'=>0,'incomplete_marked'=>0];
        }
        try {
            $events = new Event($this->database);
            $ids = $events->automaticCandidates($now);
            $result = ['locked'=>false,'dry_run'=>$dryRun,'pending'=>count($ids),'finalized'=>0,'absences_created'=>0,'incomplete_marked'=>0,'failed'=>0];
            if ($dryRun) { return $result; }
            foreach (array_slice($ids,0,max(1,min(500,$limit))) as $id) {
                try {
                    $closed = $events->finalizeAutomatically($id,$now);
                    if ($closed !== null) {
                        $result['finalized']++;
                        $result['absences_created'] += $closed['absences_created'];
                        $result['incomplete_marked'] += $closed['incomplete_marked'];
                    }
                } catch (Throwable $error) {
                    $result['failed']++;
                    error_log('Automatic event finalization failed: event ' . $id . ', ' . get_class($error));
                }
            }
            $result['completed_at'] = $now->format(DATE_ATOM);
            $directory = BASE_PATH . '/storage/private';
            if (!is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create event worker status directory.');
            }
            if (file_put_contents($directory . '/event-worker-status.json',json_encode($result,JSON_THROW_ON_ERROR),LOCK_EX) === false) {
                throw new RuntimeException('Could not write event worker status.');
            }
            return $result;
        } finally { mysqli_query($pdo,"SELECT RELEASE_LOCK('campus_event_finalize')"); }
    }
}
