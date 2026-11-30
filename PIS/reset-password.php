<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password – PIS</title>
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
.logo-badge{display:flex;justify-content:center;margin-bottom:24px;}
.logo-badge-inner{background:linear-gradient(135deg,var(--purple),var(--pink));
    border-radius:16px;padding:12px 24px;display:inline-block;}
.logo-badge-inner span{font-family:'Fredoka One',cursive;font-size:28px;
    color:white;letter-spacing:3px;}
.page-title{font-family:'Fredoka One',cursive;font-size:24px;color:var(--purple);
    text-align:center;margin-bottom:6px;}
.page-sub{font-size:13px;color:var(--muted);font-weight:600;text-align:center;margin-bottom:24px;}
.email-badge{display:inline-block;background:linear-gradient(135deg,#f3e8ff,#fdf2f8);
    border:1.5px solid var(--border);border-radius:999px;padding:6px 16px;
    font-size:13px;font-weight:700;color:var(--purple);margin:0 auto 20px;
    display:flex;align-items:center;gap:6px;justify-content:center;}
.alert{padding:12px 16px;border-radius:var(--radius-sm);font-size:13px;font-weight:700;
    margin-bottom:20px;display:flex;align-items:center;gap:8px;}
.alert.error{background:#fff1f2;border:2px solid #fda4af;color:#be123c;}
.alert.success{background:#f0fdf4;border:2px solid #86efac;color:#15803d;}
.form-group{display:flex;flex-direction:column;gap:6px;margin-bottom:16px;}
.form-group label{font-size:12px;font-weight:800;color:var(--purple);
    text-transform:uppercase;letter-spacing:0.8px;}
/* Code boxes */
.code-inputs{display:flex;gap:10px;justify-content:center;margin-bottom:20px;}
.code-inputs input{width:52px;height:60px;text-align:center;font-size:24px;font-weight:900;
    border:2px solid var(--border);border-radius:var(--radius-sm);background:var(--bg);
    color:var(--purple);font-family:'Fredoka One',cursive;outline:none;
    transition:border-color 0.2s,box-shadow 0.2s;}
.code-inputs input:focus{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.12);background:white;}
.form-group input[type="password"]{padding:12px 16px;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;outline:none;
    transition:border-color 0.2s,box-shadow 0.2s;}
.form-group input[type="password"]:focus{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.10);background:white;}
.submit-btn{width:100%;padding:14px;
    background:linear-gradient(135deg,var(--purple),var(--pink));border:none;
    border-radius:var(--radius-sm);color:white;font-family:'Nunito',sans-serif;
    font-size:15px;font-weight:800;cursor:pointer;
    box-shadow:0 4px 14px rgba(124,58,237,0.35);transition:all 0.2s;}
.submit-btn:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(124,58,237,0.45);}
.back-link{text-align:center;margin-top:18px;font-size:13px;color:var(--muted);font-weight:600;}
.back-link a{color:var(--purple);font-weight:800;text-decoration:none;}
.resend{text-align:center;margin-top:12px;font-size:12px;color:var(--muted);font-weight:600;}
.resend a{color:var(--pink);font-weight:800;text-decoration:none;}
.login-btn{display:block;width:100%;padding:14px;margin-top:4px;
    background:linear-gradient(135deg,var(--purple),var(--pink));border:none;
    border-radius:var(--radius-sm);color:white;font-family:'Nunito',sans-serif;
    font-size:15px;font-weight:800;cursor:pointer;text-align:center;text-decoration:none;
    box-shadow:0 4px 14px rgba(124,58,237,0.35);transition:all 0.2s;}
.login-btn:hover{transform:translateY(-2px);}
/* Steps indicator */
.steps{display:flex;align-items:center;justify-content:center;gap:0;margin-bottom:28px;}
.step{display:flex;align-items:center;gap:8px;}
.step-circle{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;
    justify-content:center;font-size:13px;font-weight:800;font-family:'Nunito',sans-serif;}
.step-circle.done{background:linear-gradient(135deg,var(--purple),var(--pink));color:white;}
.step-circle.active{background:linear-gradient(135deg,var(--purple),var(--pink));color:white;
    box-shadow:0 0 0 4px rgba(124,58,237,0.20);}
.step-circle.inactive{background:#f3e8ff;color:var(--muted);}
.step-label{font-size:11px;font-weight:800;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;}
.step-label.active{color:var(--purple);}
.step-line{width:40px;height:2px;background:var(--border);margin:0 4px;}
.step-line.done{background:linear-gradient(to right,var(--purple),var(--pink));}
@media (max-width: 480px) {
  body{padding:12px;}
  .card{padding:24px 16px;}
  .code-inputs{gap:6px;}
  .code-inputs input{width:38px;height:48px;font-size:19px;}
  .steps{flex-wrap:wrap;justify-content:center;}
  .step-line{width:24px;}
}
</style>
</head>
<body>
<div class="card">

    <div class="logo-badge">
        <div class="logo-badge-inner"><span>PIS</span></div>
    </div>

        <div id="alertBox"></div>

    <div id="stepDone" class="hidden-section">
        <div class="page-title">🎉 Password Changed!</div>
        <div class="page-sub">Your password has been successfully updated.</div>
        <a href="login.php" class="login-btn">🔐 Go to Login</a>
    </div>

    <div id="stepNewPass" class="hidden-section">
        <div class="steps">
            <div class="step"><div class="step-circle done">✓</div><div class="step-label">Code</div></div>
            <div class="step-line done"></div>
            <div class="step"><div class="step-circle active">2</div><div class="step-label active">New Password</div></div>
        </div>
        <div class="page-title">🔒 Set New Password</div>
        <div class="page-sub">Choose a strong new password for your account.</div>
        <form id="newPassForm">
            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password" placeholder="Min. 6 characters" required>
            </div>
            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" placeholder="Repeat your password" required>
            </div>
            <button type="submit" class="submit-btn">🔐 Change Password</button>
        </form>
    </div>

    <div id="stepCode" class="hidden-section">
        <div class="steps">
            <div class="step"><div class="step-circle active">1</div><div class="step-label active">Enter Code</div></div>
            <div class="step-line"></div>
            <div class="step"><div class="step-circle inactive">2</div><div class="step-label">New Password</div></div>
        </div>
        <div class="page-title">📬 Enter Reset Code</div>
        <div class="page-sub">We sent a 6-digit code to:</div>
        <div class="email-badge" id="emailBadge">📧</div>
        <form id="codeForm">
            <div class="code-inputs">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
                <input type="text" maxlength="1" class="code-box" inputmode="numeric" pattern="[0-9]" autocomplete="off">
            </div>
            <input type="hidden" name="code" id="codeHidden">
            <button type="submit" class="submit-btn">✅ Verify Code</button>
        </form>
        <div class="resend">Didn't receive it? <a href="forgot-password.php">Send again</a></div>
    </div>

    <div class="back-link"><a href="login.php">← Back to Login</a></div>
</div>

<script src="js/api.js"></script>
<script src="js/reset-password.js"></script>
</body>
</html>