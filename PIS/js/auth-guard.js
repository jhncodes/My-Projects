/**
 * auth-guard.js — include on every page that requires a logged-in user.
 */
(async function requireAuth() {
  try {
    const result = await Api.get('api/auth.php?action=session');
    if (!result.authenticated) {
      window.location.href = 'login.php';
      return;
    }
    window.currentUser = result.user;
    document.dispatchEvent(new CustomEvent('auth-ready', { detail: result.user }));
  } catch (e) {
    window.location.href = 'login.php';
  }
})();