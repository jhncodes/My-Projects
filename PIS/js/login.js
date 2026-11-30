// login.js — wires the login/register forms to the API

function showAlert(message, type) {
  const box = document.getElementById('alertBox');
  const icon = type === 'error' ? '⚠️' : '✅';
  box.innerHTML = `<div class="alert ${type}">${icon} ${message}</div>`;
}
function clearAlert() { document.getElementById('alertBox').innerHTML = ''; }

(function showOauthError() {
  const params = new URLSearchParams(window.location.search);
  const errorCode = params.get('error');
  if (!errorCode) return;
  const messages = {
    token_failed: 'Google sign-in failed. Please try again.',
    userinfo_failed: 'Could not retrieve Google account info.',
    not_gmail: 'Only @gmail.com accounts are accepted.',
  };
  showAlert(messages[errorCode] || 'An error occurred. Please try again.', 'error');
})();

(async function redirectIfLoggedIn() {
  try {
    const result = await Api.get('api/auth.php?action=session');
    if (result.authenticated) window.location.href = 'index.php';
  } catch (e) {}
})();

document.getElementById('loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  clearAlert();
  const form = e.target;
  const email = form.querySelector('input[name="email"]').value;
  const password = form.querySelector('input[name="password"]').value;
  try {
    await Api.post('api/auth.php?action=login', { email, password });
    window.location.href = 'index.php';
  } catch (err) {
    showAlert(err.message, 'error');
  }
});

document.getElementById('registerForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  clearAlert();
  const form = e.target;
  const email = form.querySelector('input[name="email"]').value;
  const password = form.querySelector('input[name="password"]').value;
  const confirm_password = form.querySelector('input[name="confirm_password"]').value;
  try {
    const result = await Api.post('api/auth.php?action=register', { email, password, confirm_password });
    showAlert(result.message, 'success');
    form.reset();
    showLogin();
  } catch (err) {
    showAlert(err.message, 'error');
  }
});