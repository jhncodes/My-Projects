<?php

declare (strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/class.user.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../classes/class.rfid.php';
require_once __DIR__ . '/../includes/errors.php';
// Public entry point; implementation lives in Controller.
require_once __DIR__ . '/../includes/initialization.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
$currentUser = auth_user($database);
if (!$currentUser) {
    json_response(['ok' => false, 'message' => 'Your session has expired. Sign in again.'], 401);
}
if (!auth_can($database, 'manage_users') && !($_SERVER['REQUEST_METHOD'] === 'GET' && array_key_exists('q', $_GET) && auth_can($database, 'manage_rfid'))) {
    json_response(['ok' => false, 'message' => 'You do not have permission to manage users.'], 403);
}
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (array_key_exists('q', $_GET)) {
            $users = (new User($database))->searchForSelection((string) $_GET['q']);
            json_response(['ok' => true, 'users' => $users]);
        }
        $userId = (int) ($_GET['id'] ?? 0);
        $managedUser = (new User($database))->findForManagement($userId);
        if (!$managedUser) {
            throw new DomainException('The selected user could not be found.');
        }
        json_response(['ok' => true, 'user' => $managedUser]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
    }
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');
    $userId = (int) ($_POST['user_id'] ?? 0);
    switch ($action) {
        case 'update_user':
            $managedUser = (new User($database))->update($_POST, (int) $currentUser['id']);
            json_response(['ok' => true, 'message' => 'User details updated.', 'user' => $managedUser]);
        case 'update_user_profile_image':
            $managedUser = (new User($database))->updateProfileImage($userId, $_FILES['profile_image'] ?? null, (int) $currentUser['id']);
            json_response(['ok' => true, 'message' => 'Profile picture updated.', 'user' => $managedUser]);
        case 'update_user_rfid':
            if (!auth_can($database, 'manage_rfid')) {
                json_response(['ok' => false, 'message' => 'You do not have permission to manage RFID assignments.'], 403);
            }
            $uid = trim((string) ($_POST['rfid_uid'] ?? ''));
            if ($uid === '') {
                (new Rfid($database))->unassign($userId, (int) $currentUser['id']);
                $message = 'RFID assignment removed.';
            } else {
                $uid = (new Rfid($database))->assign($userId, $uid, (int) $currentUser['id']);
                $message = "RFID {$uid} assigned.";
            }
            $managedUser = (new User($database))->findForManagement($userId);
            if (!$managedUser) {
                throw new DomainException('The selected user could not be found.');
            }
            json_response(['ok' => true, 'message' => $message, 'user' => $managedUser]);
        case 'reset_user_password':
            $newPassword = (string) ($_POST['new_password'] ?? '');
            if (!hash_equals($newPassword, (string) ($_POST['confirm_password'] ?? ''))) {
                throw new DomainException('The password confirmation does not match.');
            }
            (new User($database))->resetPassword($userId, $newPassword, (int) $currentUser['id']);
            json_response(['ok' => true, 'message' => 'User password updated.']);
        case 'delete_user':
            json_response(['ok' => true, 'message' => 'User account deleted.', 'deleted' => (new User($database))->delete($userId, (int) $currentUser['id'])]);
        default:
            throw new DomainException('That user management action is not available.');
    }
} catch (DeletionConflictException $exception) {
    json_response($exception->payload(), 409);
} catch (DomainException $exception) {
    json_response(['ok' => false, 'message' => $exception->getMessage()], 422);
} catch (RuntimeException $exception) {
    json_response(['ok' => false, 'message' => $exception->getMessage()], 419);
} catch (mysqli_sql_exception $exception) {
    error_log('User deletion database failure: ' . $exception->getMessage());
    json_response(['ok' => false, 'message' => 'The user could not be updated.'], 500);
} catch (Throwable $exception) {
    $message = (require BASE_PATH . '/config/app.php')['debug'] ? $exception->getMessage() : 'The user could not be updated.';
    json_response(['ok' => false, 'message' => $message], 500);
}
