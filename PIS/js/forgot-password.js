// forgot-password.js — powers forgot-password.php

function showAlert(message, type) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert ${type}">${type === 'error' ? '⚠️' : '✅'} ${message}</div>`;
}

document.getElementById('sendCodeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const email = e.target.querySelector('input[name="email"]').value;
  try {
    const result = await Api.post('api/password.php?action=send_code', { email });
    showAlert(result.message, 'success');
    document.getElementById('sendCodeForm').classList.add('hidden-section');
    document.getElementById('successSection').classList.remove('hidden-section');
  } catch (err) {
    showAlert(err.message, 'error');
  }
});