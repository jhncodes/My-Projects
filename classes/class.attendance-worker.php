<?php

declare(strict_types=1);
require_once __DIR__ . '/class.attendance.php';

final class AttendanceWorker
{
    private $database;

    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }

    public function run(?DateTimeImmutable $now = null, int $limit = 100, bool $dryRun = false): array
    {
        $pdo = database_open($this->database);
        $now ??= new DateTimeImmutable('now', new DateTimeZone((require __DIR__ . '/../config/app.php')['timezone']));
        if (transaction_active($pdo)) {
            throw new LogicException('The attendance worker must own its transactions.');
        }
        if (!mysqli_fetch_column(mysqli_query($pdo, "SELECT GET_LOCK('campus_attendance_finalize',0)"))) {
            return ['locked' => true, 'finalized' => 0, 'absences_created' => 0];
        }
        try {
            $attendance = new Attendance($this->database);
            $candidates = $attendance->automaticCandidates($now);
            $result = ['locked' => false, 'dry_run' => $dryRun, 'pending' => count($candidates), 'finalized' => 0, 'absences_created' => 0, 'failed' => 0];
            if ($dryRun) {
                return $result;
            }
            foreach (array_slice($candidates, 0, max(1, min(500, $limit))) as $candidate) {
                try {
                    $created = $attendance->finalizeAutomatically($candidate['offering_id'], $candidate['date'], $now);
                    if ($created !== null) {
                        $result['finalized']++;
                        $result['absences_created'] += $created;
                    }
                } catch (DomainException) {
                    // A calendar change since the candidate query can cancel a meeting.
                } catch (Throwable $error) {
                    $result['failed']++;
                    preg_match('/CONSTRAINT `([A-Za-z0-9_]+)`/', $error->getMessage(), $constraint);
                    $result['errors'][] = ['offering_id' => $candidate['offering_id'], 'date' => $candidate['date'], 'type' => get_class($error), 'code' => (int) $error->getCode(), 'constraint' => $constraint[1] ?? null];
                    error_log('Automatic attendance finalization failed: ' . get_class($error) . ' ' . $error->getCode());
                }
            }
            $result['completed_at'] = date(DATE_ATOM);
            $directory = BASE_PATH . '/storage/private';
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create attendance worker status directory.');
            }
            if (file_put_contents($directory . '/attendance-worker-status.json', json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                throw new RuntimeException('Could not write attendance worker status.');
            }
            return $result;
        } finally {
            mysqli_query($pdo, "SELECT RELEASE_LOCK('campus_attendance_finalize')");
        }
    }
}
