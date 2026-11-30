# PIS — Frontend/Backend Split — Migration Guide

## What changed

Your app used to mix PHP logic and HTML output in the same files
(`login.php`, `index.php`, `edit_profile.php`, etc.). It's now split
into two clean layers:

- **`api/`** — pure PHP, returns only JSON, never renders HTML.
  This is your entire backend.
- **Everything else** (`.html` + `js/`) — static pages that call the
  API with `fetch()`. This is your entire frontend.

The visual design is unchanged — every page looks exactly like it
did before. Only the plumbing underneath is different.

`google_auth.php` stays as a PHP file at the project root (not in
`api/`) because Google's redirect flow requires a real page it can
send the browser back to — it can't be a JSON endpoint. It's already
updated to point at the new `api/config.php` and to redirect to
`index.html` when finished.

## New page → old page map

| New file | Replaces |
|---|---|
| `login.html` | `login.php` |
| `index.html` | `index.php` |
| `profile.html` | `edit_profile.php` |
| `forgot-password.html` | `forgot_password.php` |
| `reset-password.html` | `reset_password.php` |
| `edit-patient.html` | `edit_patient.php` |
| `add-appointment.html` | `add_appointment.php` |

## Files to delete from your server after uploading this

These are now fully replaced and no longer used by anything:

- `login.php`, `index.php`, `edit_profile.php`, `profile.php` (the
  old unstyled leftover), `forgot_password.php`, `reset_password.php`,
  `edit_patient.php`, `add_appointment.php`
- `delete_patient.php` — folded into `api/patients.php` (DELETE method)
- `PatientData.php` — folded into `api/patients.php` (POST method)
- `logout.php` — no longer needed; logout is now a JS call to
  `api/auth.php?action=logout`
- The root-level `config.php` — replaced by `api/config.php`. Nothing
  outside `api/` needs a database connection anymore.
- **The unused `Controller/`, `Model/`, `View/` folders and
  `PatientData.js`, `PatientHandler.js`, `UI.js`** — this was the old,
  never-wired-up parallel attempt at an API split I found earlier.
  It's fully superseded now.

## Files to keep as-is

- `PHPMailer/` folder (and the leftover top-level `src/` folder, your
  call whether to delete that duplicate) — `api/password.php` still
  requires files from `PHPMailer/src/`.
- `uploads/` folder — profile pictures still go here, referenced by
  `api/profile.php`.
- `.htaccess` — no changes needed, still protects `PHPMailer/`, `src/`,
  and `mail_error.log` correctly.
- `style.css` — not used by any of these pages directly (they keep
  their original inline `<style>` blocks), but harmless to leave in
  place.

## One data-model fix worth knowing about

Your old code had two different, inconsistent ways of creating a
patient record: `PatientModel.php` (unused) wrote to a column called
`appointment_reason`, while `PatientData.php`, `edit_patient.php`, and
`add_appointment.php` all used a column called `appointment` instead.
Since the second group was actually running in production, the new
`api/patients.php` uses `appointment` consistently everywhere. If your
`patients` table has both columns, `appointment_reason` is now
unused — safe to ignore or drop later.

## Deployment steps

1. Upload the entire contents of this zip into `public_html/`,
   keeping the folder structure (`api/` and `js/` become real
   subfolders there).
2. Delete the old files listed above.
3. Visit `https://drlucero-gullien.com/login.html` and log in to
   confirm everything works: login, dashboard, add patient, edit
   patient, add appointment, profile edit (with picture), forgot/reset
   password, and Google sign-in.
4. Once confirmed, you may want to set `index.html` as your default
   document instead of `index.php` in Hostinger's settings, or just
   bookmark/link `index.html` going forward.

## If something breaks

The most likely failure point is a typo in a file path after upload
(case sensitivity matters on Linux servers — `Index.php` and
`index.php` are different files). If a page loads blank or a button
does nothing, open your browser's DevTools → Console tab and look for
a red error — it'll usually point straight at the problem file.
