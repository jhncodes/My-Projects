// edit-patient.js — powers edit-patient.php

function showAlert(message, type) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert ${type}">${type === 'error' ? '⚠️' : '✅'} ${message}</div>`;
}

const patientId = new URLSearchParams(window.location.search).get('id');
if (!patientId) window.location.href = 'index.php';

document.addEventListener('auth-ready', async () => {
  try {
    const result = await Api.get(`api/patients.php?id=${patientId}`);
    const p = result.patient;
    document.getElementById('f-name').value = p.name || '';
    document.getElementById('f-age').value = p.age || '';
    document.getElementById('f-dob').value = p.dob || '';
    document.getElementById('f-contact').value = p.contact || '';
    document.getElementById('f-address').value = p.address || '';
    document.getElementById('f-father').value = p.father || '';
    document.getElementById('f-mother').value = p.mother || '';
    document.getElementById('f-appointment').value = p.appointment || '';
  } catch (err) {
    showAlert(err.message, 'error');
  }
});

document.getElementById('editPatientForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const data = {
    name: form.name.value, age: form.age.value, dob: form.dob.value,
    contact: form.contact.value, address: form.address.value,
    father_name: form.father_name.value, mother_name: form.mother_name.value,
    appointment: form.appointment.value,
  };
  try {
    await Api.put(`api/patients.php?id=${patientId}`, data);
    window.location.href = 'index.php';
  } catch (err) {
    showAlert(err.message, 'error');
  }
});