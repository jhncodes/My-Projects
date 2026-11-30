/**
 * api.js — tiny shared fetch wrapper used by every page.
 */
const Api = {
  async get(url) {
    const res = await fetch(url, { credentials: 'same-origin' });
    return Api._handle(res);
  },
  async post(url, body) {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {}),
    });
    return Api._handle(res);
  },
  async postForm(url, formData) {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    });
    return Api._handle(res);
  },
  async put(url, body) {
    const res = await fetch(url, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {}),
    });
    return Api._handle(res);
  },
  async delete(url) {
    const res = await fetch(url, { method: 'DELETE', credentials: 'same-origin' });
    return Api._handle(res);
  },
  async _handle(res) {
    let data = {};
    try { data = await res.json(); } catch (e) {}
    if (!res.ok) {
      const err = new Error(data.error || 'Something went wrong.');
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  },
};