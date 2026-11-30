// profile.js — powers profile.php

function showAlert(message, type) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert ${type}">${type === 'error' ? '⚠️' : '✅'} ${message}</div>`;
}

function setAvatar(nickname, email, picUrl) {
  const letter = document.getElementById('avatar-letter');
  const img = document.getElementById('avatar-img');
  if (picUrl) {
    img.src = picUrl;
    img.style.display = 'block';
    letter.style.display = 'none';
  } else {
    letter.textContent = (nickname || email || 'U').charAt(0).toUpperCase();
    letter.style.display = 'block';
    img.style.display = 'none';
  }
}

document.addEventListener('auth-ready', async () => {
  try {
    const result = await Api.get('api/profile.php');
    const user = result.user;
    document.getElementById('nicknameInput').value = user.nickname || '';
    document.getElementById('emailInput').value = user.email || '';
    document.getElementById('avatarName').textContent = user.nickname || 'Your Name';
    document.getElementById('avatarEmail').textContent = user.email;
    setAvatar(user.nickname, user.email, user.profile_pic_url);
  } catch (err) {
    showAlert(err.message, 'error');
  }
});

document.getElementById('profileForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const formData = new FormData(form);
  try {
    const result = await Api.postForm('api/profile.php', formData);
    showAlert(result.message, 'success');
    if (result.profile_pic_url) {
      setAvatar(form.nickname.value, form.email.value, result.profile_pic_url);
    }
  } catch (err) {
    showAlert(err.message, 'error');
  }
});

document.getElementById('logoutLink').addEventListener('click', async (e) => {
  e.preventDefault();
  try {
    await Api.post('api/auth.php?action=logout', {});
  } finally {
    window.location.href = 'login.php';
  }
});