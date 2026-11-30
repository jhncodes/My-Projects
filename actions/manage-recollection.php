<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.recollection.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/errors.php';
// Authorized activity management and roster actions.
require_once __DIR__ . '/../includes/initialization.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function recollection_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
$user = auth_user($database);
if (!$user) {
    recollection_json(['ok' => false, 'message' => 'Your session has expired. Sign in again.'], 401);
}
if (!auth_can($database, 'manage_recollections')) {
    recollection_json(['ok' => false, 'message' => 'You do not have permission to manage recollections and retreats.'], 403);
}
try {
    $input = $_SERVER['REQUEST_METHOD'] === 'GET' ? $_GET : $_POST;
    $id = filter_var($input['recollection_id'] ?? 0, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) throw new DomainException('Select a valid recollection or retreat.');
    $roster = new RecollectionRoster($database);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        foreach (['mode','q','view','status','sort','roster_page','user_id'] as $field) if (isset($input[$field]) && !is_scalar($input[$field])) throw new DomainException('Choose valid roster filters.');
        $mode = $input['mode'] ?? 'details';
        if (!is_string($mode)) throw new DomainException('Choose a valid activity view.');
        if ($mode === 'roster') recollection_json($roster->listing($id, $input));
        if ($mode === 'replacements') {
            $studentId = filter_var($input['user_id'] ?? 0, FILTER_VALIDATE_INT);
            if (!$studentId || $studentId < 1) throw new DomainException('Choose a valid student.');
            recollection_json(['ok' => true, 'activities' => $roster->replacements($id, $studentId)]);
        }
        if ($mode !== 'details') throw new DomainException('Choose a valid activity view.');
        $record = (new Recollection($database))->findForManagement($id);
        if (!$record) {
            throw new DomainException('The selected activity could not be found.');
        }
        recollection_json(['ok' => true, 'recollection' => $record]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        recollection_json(['ok' => false, 'message' => 'Method not allowed.'], 405);
    }
    csrf_verify();
    $action = $_POST['action'] ?? '';
    if (!is_string($action)) throw new DomainException('Choose a valid action.');
    if (in_array($action, ['add_student','remove_student','move_student','clear_deficiency','reinstate_deficiency','roster_attendance'], true)) {
        $studentId = filter_var($_POST['user_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!$studentId || $studentId < 1 || !is_string($_POST['reason'] ?? null)) throw new DomainException('Choose a participant and enter a reason.');
        $reason = trim($_POST['reason']);
        if (mb_strlen($reason)<3 || mb_strlen($reason)>255) throw new DomainException('Enter a reason between 3 and 255 characters.');
        if ($action !== 'roster_attendance' && !$roster->canManageStudents()) recollection_json(['ok'=>false,'message'=>'Only Administrator and CELAM roles can change student assignments.'],403);
        $targetId = 0;
        switch ($action) {
            case 'add_student':
                $initial = $_POST['initial_status'] ?? '';
                if (!is_string($initial)) throw new DomainException('Choose a valid attendance outcome.');
                $roster->add($id,$studentId,(int)$user['id'],$reason,$initial);
                $message = 'Student added to this activity. Academic section and enrollment are unchanged.';
                break;
            case 'remove_student':
                $roster->remove($id,$studentId,(int)$user['id'],$reason);
                $message = 'Student removed from this activity roster. Attendance history and any uncleared deficiency are preserved.';
                break;
            case 'move_student':
                $targetId = filter_var($_POST['target_recollection_id'] ?? 0,FILTER_VALIDATE_INT);
                if (!$targetId || $targetId<1) throw new DomainException('Choose a replacement activity.');
                $roster->move($id,$targetId,$studentId,(int)$user['id'],$reason);
                $message = 'Student moved. Any original deficiency remains until CELAM/Admin clears it manually.';
                break;
            case 'clear_deficiency':
            case 'reinstate_deficiency':
                $roster->clearDeficiency($id,$studentId,(int)$user['id'],$reason,$action==='clear_deficiency');
                $message = $action==='clear_deficiency' ? 'Deficiency cleared manually. Original attendance is preserved.' : 'Deficiency reinstated with its reason.';
                break;
            default:
                $status = $_POST['status'] ?? '';
                if (!is_string($status)) throw new DomainException('Choose an attendance status.');
                (new Recollection($database))->recordManual($id,$studentId,$status,(int)$user['id'],$reason);
                $message = 'Attendance correction recorded with its reason.';
        }
        (new Notification($database))->afterActivity('recollection',$id);
        if ($targetId) (new Notification($database))->afterActivity('recollection',$targetId);
        recollection_json(['ok'=>true,'message'=>$message]);
    }

    if (($_POST['action'] ?? '') === 'delete_recollection') {
        recollection_json(['ok' => true, 'message' => 'Activity deleted.', 'deleted' => (new Recollection($database))->delete($id, (int) $user['id'])]);
    }
    if (($_POST['action'] ?? '') === 'cancel_recollection') {
        (new Recollection($database))->setStatus($id, 'cancelled', (int) $user['id']);
        recollection_json(['ok' => true, 'message' => 'Activity cancelled.']);
    }
    if (($_POST['action'] ?? '') !== 'update_recollection') {
        throw new DomainException('That activity action is not available.');
    }
    (new Recollection($database))->update($id, $_POST, (int) $user['id']);
    recollection_json(['ok' => true, 'message' => 'Activity details and involvement updated.', 'recollection' => (new Recollection($database))->findForManagement($id)]);
} catch (DeletionConflictException $exception) {
    recollection_json($exception->payload(), 409);
} catch (DomainException $exception) {
    recollection_json(['ok' => false, 'message' => $exception->getMessage()], 422);
 } catch (mysqli_sql_exception $exception) {
    error_log('Activity update database failure: ' . $exception->getCode());
    recollection_json(['ok' => false, 'message' => 'The activity could not be updated. Refresh and try again.'], 500);
} catch (RuntimeException $exception) {
    recollection_json(['ok' => false, 'message' => 'Your form session could not be verified. Refresh and try again.'], 419);
} catch (Throwable $exception) {
    recollection_json(['ok' => false, 'message' => (require BASE_PATH . '/config/app.php')['debug'] ? $exception->getMessage() : 'The activity could not be updated.'], 500);
}
