<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PIS – Patients Information System</title>
<link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
    --purple:#7c3aed;--purple-light:#a78bfa;--purple-dark:#5b21b6;
    --pink:#ec4899;--pink-light:#f9a8d4;
    --bg:#fdf4ff;--text:#2d1b4e;--muted:#9d7bb8;--border:#e9d5ff;
    --radius:20px;--radius-sm:12px;--shadow:0 4px 20px rgba(124,58,237,0.12);
}
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Nunito',sans-serif;background:var(--bg);min-height:100vh;
    display:flex;align-items:center;justify-content:center;padding:20px;
    background-image:radial-gradient(circle at 15% 25%,rgba(167,139,250,0.22) 0%,transparent 45%),
    radial-gradient(circle at 85% 75%,rgba(249,168,212,0.22) 0%,transparent 45%);}
.card{width:100%;max-width:440px;background:white;border-radius:var(--radius);
    border:2px solid var(--border);padding:40px 36px;box-shadow:var(--shadow);}
.logo-wrap{margin-bottom:24px;display:flex;justify-content:center;}
.pis-logo-svg{width:100%;max-width:300px;display:block;}

/* ALERTS */
.alert{padding:12px 16px;border-radius:var(--radius-sm);font-size:13px;font-weight:700;
    margin-bottom:20px;display:flex;align-items:center;gap:8px;}
.alert.error{background:#fff1f2;border:2px solid #fda4af;color:#be123c;}
.alert.success{background:#f0fdf4;border:2px solid #86efac;color:#15803d;}

/* GOOGLE BUTTON */
.google-btn{width:100%;padding:13px 16px;
    background:white;border:2px solid var(--border);
    border-radius:var(--radius-sm);display:flex;align-items:center;
    justify-content:center;gap:10px;cursor:pointer;
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:800;
    color:var(--text);text-decoration:none;transition:all 0.2s;
    box-shadow:0 2px 8px rgba(0,0,0,0.06);}
.google-btn:hover{border-color:var(--purple-light);
    box-shadow:0 4px 14px rgba(124,58,237,0.15);transform:translateY(-1px);}
.google-logo{width:20px;height:20px;flex-shrink:0;}

/* DIVIDER */
.divider{display:flex;align-items:center;gap:12px;margin:20px 0;}
.divider-line{flex:1;height:2px;
    background:linear-gradient(to right,transparent,var(--border),transparent);border-radius:2px;}
.divider-text{font-size:12px;font-weight:800;color:var(--muted);
    text-transform:uppercase;letter-spacing:1px;white-space:nowrap;}

/* FORM */
.form-group{display:flex;flex-direction:column;gap:6px;margin-bottom:14px;}
.form-group label{font-size:12px;font-weight:800;color:var(--purple);
    text-transform:uppercase;letter-spacing:0.8px;}
.form-group input{padding:12px 16px;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;outline:none;
    transition:border-color 0.2s,box-shadow 0.2s;width:100%;box-sizing:border-box;}
.form-group input:focus{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.10);background:white;}
.gmail-hint{font-size:11px;color:var(--muted);font-weight:600;
    margin-top:-8px;margin-bottom:4px;display:flex;align-items:center;gap:4px;}
.forgot-link{text-align:right;margin-top:-8px;margin-bottom:14px;}
.forgot-link a{font-size:12px;font-weight:800;color:var(--pink);text-decoration:none;}
.forgot-link a:hover{text-decoration:underline;}
.submit-btn{width:100%;padding:14px;
    background:linear-gradient(135deg,var(--purple),var(--pink));border:none;
    border-radius:var(--radius-sm);color:white;font-family:'Nunito',sans-serif;
    font-size:15px;font-weight:800;cursor:pointer;
    box-shadow:0 4px 14px rgba(124,58,237,0.35);transition:all 0.2s;margin-top:6px;}
.submit-btn:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(124,58,237,0.45);}
.toggle-link{text-align:center;margin-top:18px;font-size:13px;color:var(--muted);font-weight:600;}
.toggle-link span{color:var(--purple);font-weight:800;cursor:pointer;text-decoration:underline;}
.form-panel{display:none;}
.form-panel.active{display:block;}

/* GMAIL ONLY NOTICE */
.gmail-notice{display:flex;align-items:center;gap:8px;padding:10px 14px;
    background:linear-gradient(135deg,rgba(124,58,237,0.06),rgba(236,72,153,0.06));
    border:1.5px solid var(--border);border-radius:var(--radius-sm);
    margin-bottom:20px;font-size:12px;font-weight:700;color:var(--muted);}
.gmail-notice span{color:var(--purple);}

.pw-wrap{display:flex;align-items:center;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);
    transition:border-color 0.2s,box-shadow 0.2s;overflow:hidden;}
.pw-wrap:focus-within{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.10);background:white;}
.pw-wrap input{flex:1;padding:12px 16px;border:none;outline:none;
    background:transparent;color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;}
.pw-toggle{padding:0 14px;background:none;border:none;cursor:pointer;
    font-size:18px;color:var(--muted);transition:color 0.2s;flex-shrink:0;
    display:flex;align-items:center;justify-content:center;}
.pw-toggle:hover{color:var(--purple);}
@media (max-width: 480px) {
  body{padding:12px;}
  .card{padding:28px 20px;}
}
</style>
</head>
<body>
<div class="card">

    <!-- LOGO -->
    <div class="logo-wrap">
        <svg class="pis-logo-svg" viewBox="0 0 480 130" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="badgeGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#7c3aed"/>
              <stop offset="100%" stop-color="#ec4899"/>
            </linearGradient>
          </defs>
          <rect x="10" y="10" width="110" height="110" rx="26" fill="url(#badgeGrad)"/>
          <rect x="57" y="35" width="16" height="60" rx="4" fill="white"/>
          <rect x="35" y="57" width="60" height="16" rx="4" fill="white"/>
          <text x="150" y="72" font-family="'Nunito', sans-serif" font-weight="800" font-size="46" fill="#2d1b4e" letter-spacing="1">PIS</text>
          <text x="151" y="96" font-family="'Nunito', sans-serif" font-weight="700" font-size="14" letter-spacing="2" fill="#7c3aed">PATIENTS INFORMATION SYSTEM</text>
        </svg>
    </div>


    <div id="alertBox"></div>

    <!-- LOGIN FORM -->
    <div class="form-panel active" id="loginPanel">
        <form id="loginForm">
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" placeholder="Enter email" required>
            </div>
            <p class="gmail-hint">Only @gmail.com accounts accepted</p>
            <div class="form-group">
                <label>Password</label>
                <div class="pw-wrap">
                    <input type="password" name="password" id="login-pw" placeholder="Enter password" required>
                    <button type="button" class="pw-toggle" onclick="togglePw('login-pw', this)" title="Show/Hide password"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                </div>
            </div>
            <div class="forgot-link"><a href="forgot-password.php">Forgot password?</a></div>
            <button type="submit" class="submit-btn">Login</button>
        </form>

        <!-- DIVIDER -->
        <div class="divider">
            <div class="divider-line"></div>
            <div class="divider-text">or continue with</div>
            <div class="divider-line"></div>
        </div>

        <!-- GOOGLE SIGN-IN BUTTON -->
        <a href="google_auth.php" class="google-btn">
            <svg class="google-logo" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                <path fill="none" d="M0 0h48v48H0z"/>
            </svg>
            Continue with Google
        </a>

        <div class="toggle-link">Don't have an account? <span onclick="showRegister()">Create one</span></div>
    </div>

    <!-- REGISTER FORM -->
    <div class="form-panel" id="registerPanel">
        <form id="registerForm">
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" placeholder="Enter email" required>
            </div>
            <p class="gmail-hint">Only @gmail.com accounts accepted</p>
            <div class="form-group">
                <label>Password</label>
                <div class="pw-wrap">
                    <input type="password" name="password" id="reg-pw" placeholder="Create password" required>
                    <button type="button" class="pw-toggle" onclick="togglePw('reg-pw', this)" title="Show/Hide password"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                </div>
            </div>
            <div class="form-group">
                <label>Confirm Password</label>
                <div class="pw-wrap">
                    <input type="password" name="confirm_password" id="reg-pw2" placeholder="Confirm password" required>
                    <button type="button" class="pw-toggle" onclick="togglePw('reg-pw2', this)" title="Show/Hide password"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                </div>
            </div>
            <button type="submit" class="submit-btn">Create Account</button>
        </form>

        <!-- DIVIDER -->
        <div class="divider">
            <div class="divider-line"></div>
            <div class="divider-text">or continue with</div>
            <div class="divider-line"></div>
        </div>

        <!-- GOOGLE SIGN-IN BUTTON -->
        <a href="google_auth.php" class="google-btn">
            <svg class="google-logo" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                <path fill="none" d="M0 0h48v48H0z"/>
            </svg>
            Continue with Google
        </a>

        <div class="toggle-link">Already have an account? <span onclick="showLogin()">Login here</span></div>
    </div>

</div>
<script src="js/api.js"></script>
<script src="js/login.js"></script>
<script>
function showRegister(){document.getElementById('loginPanel').classList.remove('active');document.getElementById('registerPanel').classList.add('active');}
function showLogin(){document.getElementById('registerPanel').classList.remove('active');document.getElementById('loginPanel').classList.add('active');}
function togglePw(inputId, btn) {
    const input = document.getElementById(inputId);
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btn.innerHTML = isHidden ? `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a21.62 21.62 0 0 1 5.06-6.06M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.62 21.62 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>` : `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/></svg>`;
}
</script>
</body>
</html>