// add-appointment.js — powers add-appointment.php

function showAlert(message, type) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert ${type}">${type === 'error' ? '⚠️' : '✅'} ${message}</div>`;
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

const patientId = new URLSearchParams(window.location.search).get('id');
if (!patientId) window.location.href = 'index.php';

function renderHistory(history) {
  const container = document.getElementById('historyList');

  if (!history || history.length === 0) {
    container.innerHTML = `<div class="history-empty">No appointment history yet. 🩺</div>`;
    return;
  }

  container.innerHTML = history.map((appt, i) => {
    const dateStr = new Date(appt.appointment_date).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    const addedStr = new Date(appt.created_at).toLocaleString('en-US', { year: 'numeric', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    const badgeClass = i === 0 ? 'latest' : 'old';
    const badgeText = i === 0 ? 'Latest' : 'Previous';

    return `
      <div class="appt-item">
        <div class="appt-header" onclick="toggleAppt(${appt.id})">
          <div class="appt-header-left">
            <div class="appt-dot"></div>
            <div>
              <div class="appt-date">📅 ${dateStr}</div>
              <div class="appt-preview">${escapeHtml(appt.note)}</div>
            </div>
          </div>
          <div style="display:flex;align-items:center;gap:8px;">
            <span class="appt-badge ${badgeClass}">${badgeText}</span>
            <span class="appt-chevron" id="chev-${appt.id}">▼</span>
          </div>
        </div>
        <div class="appt-body" id="body-${appt.id}">
          <p>${escapeHtml(appt.note)}</p>
          <div class="appt-meta">Added: ${addedStr}</div>
        </div>
      </div>`;
  }).join('');
}

function toggleAppt(id) {
  const body = document.getElementById('body-' + id);
  const chev = document.getElementById('chev-' + id);
  const open = body.classList.contains('open');
  body.classList.toggle('open', !open);
  chev.classList.toggle('open', !open);
}

async function loadPatientAndHistory() {
  try {
    const result = await Api.get(`api/appointments.php?patient_id=${patientId}`);
    const p = result.patient;

    document.getElementById('patientAvatar').textContent = (p.name || '?').charAt(0).toUpperCase();
    document.getElementById('patientName').textContent = p.name;
    document.getElementById('patientMeta').textContent = `Age: ${p.age ?? '—'}  ·  ${p.contact ?? '—'}`;

    renderHistory(result.history);
  } catch (err) {
    showAlert(err.message, 'error');
  }
}

document.addEventListener('auth-ready', () => {
  document.getElementById('apptDate').value = new Date().toISOString().slice(0, 10);
  loadPatientAndHistory();
});

document.getElementById('addApptForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const note = form.appointment.value;
  const appointment_date = form.appointment_date.value;

  try {
    const result = await Api.post(`api/appointments.php?patient_id=${patientId}`, { note, appointment_date });
    showAlert('Appointment added successfully!', 'success');
    form.reset();
    document.getElementById('apptDate').value = new Date().toISOString().slice(0, 10);
    renderHistory(result.history);
  } catch (err) {
    showAlert(err.message, 'error');
  }
});