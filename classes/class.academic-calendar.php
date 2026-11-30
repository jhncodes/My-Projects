<?php

declare (strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/class.teacher-time-off.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/class.audit.php';
const ACADEMIC_CALENDAR_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
final class AcademicCalendar
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function campusHoliday(string $date): ?string
    {
        $statement_sql = 'SELECT title FROM campus_holidays WHERE holiday_date = ? AND no_classes = 1';
        $statement = database_query(database_open($this->database), $statement_sql, [$date]);
        $title = mysqli_fetch_column($statement, 0);
        return $title === false ? null : (string) $title;
    }
    public function scheduleForOfferingDate(int $offeringId, string $date): array
    {
        $dateValue = date_create_immutable_from_format('!Y-m-d', $date);
        if (!$dateValue || $dateValue->format('Y-m-d') !== $date) {
            throw new DomainException('Select a valid attendance date.');
        }
        $holidayTitle = $this->campusHoliday($date);
        if ($holidayTitle !== null) {
            throw new DomainException("No classes on {$date}: {$holidayTitle}. Students will not be marked absent.");
        }
        $day = $dateValue->format('l');
        $statement_sql = 'SELECT offerings.id AS offering_id, departments.id AS department_id,
                    departments.name AS department_name, schedules.id AS schedule_id,
                    schedules.start_time, schedules.end_time, days_off.day_of_week AS off_day
             FROM class_offerings AS offerings
             JOIN sections ON sections.id = offerings.section_id
             JOIN programs ON programs.id = sections.program_id
             JOIN departments ON departments.id = programs.department_id
             LEFT JOIN class_schedules AS schedules
               ON schedules.class_offering_id = offerings.id AND schedules.day_of_week = :schedule_day
             LEFT JOIN department_days_off AS days_off
               ON days_off.department_id = departments.id AND days_off.day_of_week = :off_day
             WHERE offerings.id = :offering_id
             ORDER BY schedules.start_time
             LIMIT 1';
        $statement = database_query(database_open($this->database), $statement_sql, ['schedule_day' => $day, 'off_day' => $day, 'offering_id' => $offeringId]);
        $schedule = mysqli_fetch_assoc($statement) ?? false;
        if (!$schedule) {
            throw new DomainException('The selected class offering could not be found.');
        }
        if ($schedule['off_day'] !== null) {
            throw new DomainException("{$schedule['department_name']} has {$day} configured as a day off.");
        }
        if ($schedule['schedule_id'] === null) {
            throw new DomainException("This class is not scheduled on {$day}.");
        }
        $timeOff = (new TeacherTimeOff($this->database))->affectingOffering($offeringId, $date);
        if ($timeOff) {
            $reason = trim((string) ($timeOff['reason'] ?? ''));
            $message = "Class is cancelled on {$date} because {$timeOff['teacher_name']} scheduled teaching time off.";
            if ($reason !== '') {
                $message .= " Reason: {$reason}.";
            }
            $message .= ' Students will not be marked absent.';
            throw new DomainException($message);
        }
        return $schedule;
    }
    public function assertScheduleAllowed(int $sectionId, string $day): void
    {
        if (!in_array($day, ACADEMIC_CALENDAR_DAYS, true)) {
            throw new DomainException('Select a valid class day.');
        }
        $statement_sql = 'SELECT departments.name, days_off.day_of_week AS off_day
             FROM sections
             JOIN programs ON programs.id = sections.program_id
             JOIN departments ON departments.id = programs.department_id
             LEFT JOIN department_days_off AS days_off
               ON days_off.department_id = departments.id AND days_off.day_of_week = :day
             WHERE sections.id = :section_id';
        $statement = database_query(database_open($this->database), $statement_sql, ['day' => $day, 'section_id' => $sectionId]);
        $department = mysqli_fetch_assoc($statement) ?? false;
        if (!$department) {
            throw new DomainException('The selected section could not be found.');
        }
        if ($department['off_day'] !== null) {
            throw new DomainException("{$department['name']} has {$day} configured as a day off.");
        }
    }
    public function policies(): array
    {
        $rows = mysqli_fetch_all(mysqli_query(database_open($this->database), 'SELECT departments.id, departments.code, departments.name, departments.color_key, days_off.day_of_week
             FROM departments
             LEFT JOIN department_days_off AS days_off ON days_off.department_id = departments.id
             ORDER BY departments.name,
                      FIELD(days_off.day_of_week, "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday")'), MYSQLI_ASSOC);
        $policies = [];
        foreach ($rows as $row) {
            $departmentId = (int) $row['id'];
            $policies[$departmentId] ??= ['id' => $departmentId, 'code' => $row['code'], 'name' => $row['name'], 'color_key' => $row['color_key'], 'days_off' => []];
            if ($row['day_of_week'] !== null) {
                $policies[$departmentId]['days_off'][] = $row['day_of_week'];
            }
        }
        return array_values($policies);
    }
    public function setDaysOff(int $departmentId, array $daysOff, int $actorId): void
    {
        permission_assert_action($this->database, 'update_department_days_off');
        $daysOff = array_values(array_unique(array_filter(array_map('strval', $daysOff), static fn(string $day): bool => in_array($day, ACADEMIC_CALENDAR_DAYS, true))));
        $pdo = database_open($this->database);
        $department_sql = 'SELECT name FROM departments WHERE id = :id';
        $department = database_query($pdo, $department_sql, ['id' => $departmentId]);
        $departmentName = mysqli_fetch_column($department, 0);
        if ($departmentName === false) {
            throw new DomainException('The selected department could not be found.');
        }
        if ($daysOff) {
            $placeholders = implode(',', array_fill(0, count($daysOff), '?'));
            $conflicts_sql = "SELECT DISTINCT schedules.day_of_week\r\n                 FROM class_schedules AS schedules\r\n                 JOIN class_offerings AS offerings ON offerings.id = schedules.class_offering_id\r\n                 JOIN sections ON sections.id = offerings.section_id\r\n                 JOIN programs ON programs.id = sections.program_id\r\n                 WHERE programs.department_id = ? AND schedules.day_of_week IN ({$placeholders})";
            $conflicts = database_query($pdo, $conflicts_sql, [$departmentId, ...$daysOff]);
            $conflictingDays = array_column(mysqli_fetch_all($conflicts, MYSQLI_NUM), 0);
            if ($conflictingDays) {
                throw new DomainException('Move or remove existing classes scheduled on: ' . implode(', ', $conflictingDays) . '.');
            }
        }
        $ownsTransaction = !transaction_active($pdo);
        if ($ownsTransaction) {
            transaction_begin($pdo);
        }
        try {
            database_query($pdo, 'DELETE FROM department_days_off WHERE department_id = :department_id', ['department_id' => $departmentId]);
            $insert_sql = 'INSERT INTO department_days_off (department_id, day_of_week, reason)
                 VALUES (:department_id, :day, "Department weekly day off")';
            foreach ($daysOff as $day) {
                $insert = database_query($pdo, $insert_sql, ['department_id' => $departmentId, 'day' => $day]);
            }
            (new Audit($this->database))->log($actorId, 'update_department_days_off', 'department', $departmentId, implode(',', $daysOff));
            if ($ownsTransaction) {
                transaction_commit($pdo);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && transaction_active($pdo)) {
                transaction_rollback($pdo);
            }
            throw $exception;
        }
    }
}
