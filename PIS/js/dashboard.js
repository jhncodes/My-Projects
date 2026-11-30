// dashboard.js — powers index.php (add patient + patient records)

let allPatients = [];

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

const ICONS = {
  edit: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
  calendar: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M12 14v4M10 16h4"/></svg>',
  trash: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0-1 14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2L4 6"/></svg>',
};

function renderPatients(patients) {
  const tbody = document.getElementById('patientsTableBody');
  document.getElementById('patientsCountBadge').textContent = patients.length;

  if (patients.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:40px;color:var(--muted);">No patient records yet.</td></tr>`;
    return;
  }

  tbody.innerHTML = patients.map(p => {
    const dateChip = p.appointment_date
      ? `<span class="date-chip">${new Date(p.appointment_date).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })}</span>`
      : `<span style="color:var(--muted);font-size:12px;">—</span>`;
    return `
      <tr class="patient-row" onclick="showPatientDetail(${p.id})">
        <td data-label="Name">${escapeHtml(p.name)}</td>
        <td data-label="Age">${escapeHtml(p.age)}</td>
        <td data-label="Contact">${escapeHtml(p.contact)}</td>
        <td data-label="Reason">${escapeHtml(p.appointment || '—')}</td>
        <td data-label="Date">${dateChip}</td>
        <td data-label="Actions">
          <div class="action-cell">
            <a class="action-btn appt-btn" href="edit-patient.php?id=${p.id}" onclick="event.stopPropagation()">${ICONS.edit} Edit</a>
            <a class="action-btn appt-btn" href="add-appointment.php?id=${p.id}" onclick="event.stopPropagation()">${ICONS.calendar} Add Appointment</a>
            <a class="action-btn delete-btn" href="#" onclick="event.stopPropagation(); deletePatient(${p.id}); return false;">${ICONS.trash} Delete</a>
          </div>
        </td>
      </tr>`;
  }).join('');
}

async function showPatientDetail(id) {
  const modal = document.getElementById('patientDetailModal');
  const body = document.getElementById('patientDetailBody');
  modal.classList.add('open');
  body.innerHTML = `<div style="padding:30px;text-align:center;color:var(--muted);">Loading…</div>`;

  try {
    const result = await Api.get(`api/appointments.php?patient_id=${id}`);
    const p = result.patient;
    const history = result.history || [];

    const latest = history[0];
    const latestHtml = latest
      ? `<div class="detail-latest">
           <div class="detail-latest-label">Latest Appointment</div>
           <div class="detail-latest-date">${new Date(latest.appointment_date).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })}</div>
           <div class="detail-latest-note">${escapeHtml(latest.note)}</div>
         </div>`
      : `<div class="detail-latest detail-latest-empty">No appointments recorded yet.</div>`;

    const historyHtml = history.length > 1
      ? history.slice(1).map(h => `
          <div class="detail-history-item">
            <div class="detail-history-date">${new Date(h.appointment_date).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })}</div>
            <div class="detail-history-note">${escapeHtml(h.note)}</div>
          </div>`).join('')
      : `<div class="detail-history-empty">No earlier appointments.</div>`;

    body.innerHTML = `
      <div class="detail-header">
        <div class="detail-avatar">${escapeHtml((p.name || '?').charAt(0).toUpperCase())}</div>
        <div>
          <div class="detail-name">${escapeHtml(p.name)}</div>
          <div class="detail-meta">Age ${escapeHtml(p.age ?? '—')} &middot; ${escapeHtml(p.contact || '—')}</div>
        </div>
      </div>
      ${latestHtml}
      <div class="detail-history-label">Appointment History</div>
      <div class="detail-history-list">${historyHtml}</div>
      <a class="detail-add-btn" href="add-appointment.php?id=${id}">${ICONS.calendar} Add New Appointment</a>
    `;
  } catch (err) {
    body.innerHTML = `<div style="padding:30px;text-align:center;color:var(--muted);">${escapeHtml(err.message)}</div>`;
  }
}

function closePatientDetail() {
  document.getElementById('patientDetailModal').classList.remove('open');
}

async function loadPatients() {
  try {
    const result = await Api.get('api/patients.php');
    allPatients = result.patients || [];
    renderPatients(allPatients);
  } catch (err) {
    alert(err.message);
  }
}

async function deletePatient(id) {
  if (!confirm('Delete this patient record?')) return;
  try {
    await Api.delete(`api/patients.php?id=${id}`);
    await loadPatients();
  } catch (err) {
    alert(err.message);
  }
}

function searchTable() {
  const q = document.getElementById('searchInput').value.toLowerCase();
  const filtered = allPatients.filter(p => p.name.toLowerCase().includes(q));
  renderPatients(filtered);
}

document.addEventListener('auth-ready', async (e) => {
  const user = e.detail;
  document.getElementById('sidebarName').textContent = user.nickname || 'User';
  document.getElementById('sidebarEmail').textContent = user.email;

  try {
    const profile = await Api.get('api/profile.php');
    const avatarEl = document.getElementById('sidebarAvatar');
    if (profile.user.profile_pic_url) {
      avatarEl.innerHTML = `<img src="${profile.user.profile_pic_url}" alt="Profile">`;
    } else {
      avatarEl.textContent = (user.nickname || user.email || 'U').charAt(0).toUpperCase();
    }
  } catch (err) {
    document.getElementById('sidebarAvatar').textContent = (user.nickname || user.email || 'U').charAt(0).toUpperCase();
  }

  loadPatients();
});

document.getElementById('apptDateInput').value = new Date().toISOString().slice(0, 10);

document.getElementById('addPatientForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const data = {
    name: form.name.value,
    age: form.age.value,
    dob: form.dob.value,
    contact: form.contact.value,
    address: form.address.value,
    father_name: form.father_name.value,
    mother_name: form.mother_name.value,
    appointment_date: form.appointment_date.value,
    appointment: form.appointment.value,
  };
  try {
    await Api.post('api/patients.php', data);
    form.reset();
    document.getElementById('apptDateInput').value = new Date().toISOString().slice(0, 10);
    await loadPatients();
    showRecords();
  } catch (err) {
    alert(err.message);
  }
});

document.getElementById('logoutBtn').addEventListener('click', async (e) => {
  e.preventDefault();
  try {
    await Api.post('api/auth.php?action=logout', {});
  } finally {
    window.location.href = 'login.php';
  }
});