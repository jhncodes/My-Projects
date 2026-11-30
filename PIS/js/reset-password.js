// reset-password.js — powers reset-password.php (3-step flow)

function showAlert(message, type) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert ${type}">${type === 'error' ? '⚠️' : '✅'} ${message}</div>`;
}

function showStep(name) {
  ['stepDone', 'stepNewPass', 'stepCode'].forEach(id => {
    document.getElementById(id).classList.toggle('hidden-section', id !== name);
  });
}

(async function init() {
  try {
    const state = await Api.get('api/password.php?action=state');
    if (!state.email) {
      window.location.href = 'forgot-password.php';
      return;
    }
    document.getElementById('emailBadge').textContent = '📧 ' + state.email;
    showStep(state.verified ? 'stepNewPass' : 'stepCode');
  } catch (err) {
    window.location.href = 'forgot-password.php';
  }
})();

const boxes = document.querySelectorAll('.code-box');
function updateHidden() {
  const hidden = document.getElementById('codeHidden');
  if (hidden) hidden.value = [...boxes].map(b => b.value).join('');
}
boxes.forEach((box, i) => {
  box.addEventListener('input', () => {
    box.value = box.value.replace(/[^0-9]/g, '').slice(0, 1);
    if (box.value && i < boxes.length - 1) boxes[i + 1].focus();
    updateHidden();
  });
  box.addEventListener('keydown', (e) => {
    if (e.key === 'Backspace') {
      if (!box.value && i > 0) { boxes[i - 1].focus(); boxes[i - 1].value = ''; }
      updateHidden();
    }
  });
  box.addEventListener('paste', (e) => {
    e.preventDefault();
    const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
    [...text].slice(0, 6).forEach((ch, j) => { if (boxes[j]) boxes[j].value = ch; });
    if (boxes[Math.min(text.length, 5)]) boxes[Math.min(text.length, 5)].focus();
    updateHidden();
  });
});

document.getElementById('codeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  updateHidden();
  const code = document.getElementById('codeHidden').value;
  if (code.length < 6) { showAlert('Please enter all 6 digits of the code.', 'error'); return; }
  try {
    await Api.post('api/password.php?action=verify_code', { code });
    showStep('stepNewPass');
  } catch (err) {
    showAlert(err.message, 'error');
  }
});

document.getElementById('newPassForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const new_password = form.new_password.value;
  const confirm_password = form.confirm_password.value;
  try {
    await Api.post('api/password.php?action=set_password', { new_password, confirm_password });
    showStep('stepDone');
  } catch (err) {
    showAlert(err.message, 'error');
  }
});