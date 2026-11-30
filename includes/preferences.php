<?php

declare (strict_types=1);
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/../classes/class.user-preference.php';
require_once __DIR__ . '/page.php';
require_once __DIR__ . '/mobile-http.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../classes/class.mobile-student.php';
function preferences_web(&$database, array $user, bool $admin): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            csrf_verify();
            if (($_POST['action'] ?? '') !== 'update_settings') {
                throw new DomainException('That action is not available on this page.');
            }
            permission_require_action($database, 'update_settings');
            flash('success', (new UserPreference($database))->saveForWeb($_POST, (int) $user['id']));
        } catch (DomainException $error) {
            flash('danger', $admin ? $error->getMessage() : ((require BASE_PATH . '/config/app.php')['debug'] ? $error->getMessage() : 'The action could not be completed.'));
        } catch (mysqli_sql_exception $error) {
            error_log('Settings database action failed: ' . $error->getMessage());
            flash('danger', 'The action could not be completed.');
        } catch (Throwable $error) {
            flash('danger', (require BASE_PATH . '/config/app.php')['debug'] ? $error->getMessage() : 'The action could not be completed.');
        }
        redirect(($admin ? '/admin/' : '/index/') . '?page=settings');
    }
    page_render($database, 'settings/preferences', ['title' => 'Settings', 'active' => 'settings', 'user' => $user, 'settings' => (new UserPreference($database))->get((int) $user['id'])]);
}
function preferences_mobile(&$database, array $user): never
{
    $id = (int) $user['id'];
    mobile_permission($database, 'manage_own_settings');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = mobile_write($database);
        $settings = (new UserPreference($database))->update($id, $input);
        if (auth_can($database, 'manage_own_profile') && !auth_has_role($database, 'Administrator') && array_key_exists('profile_public', $input) && is_bool($input['profile_public'])) {
            (new MobileStudent($database))->setVisibility($id, $input['profile_public'] ? 'public' : 'private');
        }
        mobile_respond($database, ['data' => ['settings' => $settings, 'profile_public' => (bool) (mobile_account_profile($database, $id)['is_profile_public'] ?? true)]]);
    }
    mobile_method($database, 'GET');
    mobile_respond($database, ['data' => ['settings' => (new UserPreference($database))->get($id), 'profile_public' => (bool) (mobile_account_profile($database, $id)['is_profile_public'] ?? true)]]);
}
