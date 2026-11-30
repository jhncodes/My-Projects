<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Profile – PIS</title>
<link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
    --purple:#7c3aed;--purple-light:#a78bfa;--purple-dark:#5b21b6;--purple-pale:#ede9fe;
    --pink:#ec4899;--pink-light:#f9a8d4;--pink-pale:#fdf2f8;--pink-dark:#be185d;
    --bg:#faf5ff;--text:#1e1035;--muted:#8b5cf6;--muted-soft:#c4b5fd;--border:#ddd6fe;
    --white:#ffffff;--radius:24px;--radius-sm:14px;--radius-xs:10px;
}
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Nunito',sans-serif;background:var(--bg);min-height:100vh;
    display:flex;align-items:flex-start;justify-content:center;padding:0;overflow-x:hidden;}

/* HERO */
.hero{position:fixed;top:0;left:0;right:0;height:280px;
    background:linear-gradient(135deg,#6d28d9 0%,#7c3aed 40%,#ec4899 100%);z-index:0;overflow:hidden;}
.hero::before{content:'';position:absolute;width:500px;height:500px;background:rgba(255,255,255,0.07);
    border-radius:50%;top:-200px;right:-100px;}
.hero::after{content:'';position:absolute;width:300px;height:300px;background:rgba(255,255,255,0.05);
    border-radius:50%;bottom:-120px;left:60px;}
.hero-dots{position:absolute;inset:0;
    background-image:radial-gradient(circle,rgba(255,255,255,0.15) 1px,transparent 1px);
    background-size:28px 28px;}
.hero-nav{position:relative;z-index:2;padding:20px 28px 0;
    display:flex;align-items:center;justify-content:space-between;}
.hero-logo{display:flex;align-items:center;gap:8px;text-decoration:none;}
.hero-logo-svg{width:160px;display:block;}
.back-btn{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,0.15);
    backdrop-filter:blur(8px);border:1.5px solid rgba(255,255,255,0.3);color:white;
    padding:8px 16px;border-radius:999px;font-size:13px;font-weight:700;
    font-family:'Nunito',sans-serif;cursor:pointer;text-decoration:none;transition:all 0.2s;}
.back-btn:hover{background:rgba(255,255,255,0.25);}

/* LAYOUT */
.page{position:relative;z-index:1;width:100%;max-width:560px;margin:0 auto;padding:190px 20px 60px;}

/* AVATAR */
.avatar-zone{display:flex;flex-direction:column;align-items:center;margin-bottom:-20px;position:relative;z-index:2;}
.avatar-ring{width:110px;height:110px;border-radius:50%;
    background:linear-gradient(135deg,var(--purple),var(--pink));padding:4px;
    box-shadow:0 8px 32px rgba(124,58,237,0.45);cursor:pointer;
    transition:transform 0.2s,box-shadow 0.2s;position:relative;}
.avatar-ring:hover{transform:scale(1.05);box-shadow:0 12px 40px rgba(124,58,237,0.55);}
.avatar-inner{width:100%;height:100%;border-radius:50%;
    background:linear-gradient(135deg,#6d28d9,#ec4899);
    display:flex;align-items:center;justify-content:center;
    font-family:'Fredoka One',cursive;font-size:42px;color:white;
    overflow:hidden;border:3px solid white;}
.avatar-inner img{width:100%;height:100%;object-fit:cover;}
.avatar-cam{position:absolute;bottom:4px;right:4px;width:30px;height:30px;
    background:var(--pink);border-radius:50%;display:flex;align-items:center;
    justify-content:center;font-size:14px;border:2px solid white;color:white;
    box-shadow:0 2px 8px rgba(236,72,153,0.5);}
.avatar-name{margin-top:12px;font-family:'Fredoka One',cursive;font-size:22px;
    color:white;text-shadow:0 2px 8px rgba(0,0,0,0.2);}
.avatar-email{font-size:13px;color:rgba(255,255,255,0.8);font-weight:600;margin-top:2px;}
input[type="file"]{display:none;}

/* CARD */
.card{background:var(--white);border-radius:var(--radius);border:2px solid var(--border);
    box-shadow:0 8px 40px rgba(124,58,237,0.12);overflow:hidden;}
.card-body{padding:40px 32px 32px;}

/* ALERTS */
.alert{padding:13px 16px;border-radius:var(--radius-xs);font-size:13px;font-weight:700;
    margin-bottom:24px;display:flex;align-items:center;gap:10px;}
.alert.success{background:linear-gradient(135deg,#f0fdf4,#dcfce7);border:2px solid #86efac;color:#15803d;}
.alert.error{background:linear-gradient(135deg,#fff1f2,#ffe4e6);border:2px solid #fda4af;color:#be123c;}

/* SECTION HEAD */
.section-head{display:flex;align-items:center;gap:10px;margin-bottom:16px;}
.section-head-icon{width:32px;height:32px;border-radius:10px;display:flex;
    align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
.section-head-icon.purple{background:var(--purple-pale);color:var(--purple);}
.section-head-icon.pink{background:var(--pink-pale);color:var(--pink);}
.section-head-title{font-family:'Fredoka One',cursive;font-size:17px;color:var(--text);}
.section-head-sub{font-size:12px;color:var(--muted-soft);font-weight:600;}
.section-divider{height:2px;background:linear-gradient(to right,var(--border),transparent);
    border-radius:2px;margin:28px 0;}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.form-group{display:flex;flex-direction:column;gap:6px;margin-bottom:0;}
.form-group label{font-size:11px;font-weight:800;color:var(--purple);
    text-transform:uppercase;letter-spacing:1px;}
.input-wrap{position:relative;}
.input-wrap .icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);
    font-size:16px;pointer-events:none;}
.form-group input{width:100%;padding:12px 16px 12px 42px;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;outline:none;transition:all 0.2s;}
.form-group input:focus{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.10);background:white;}

/* SAVE */
.save-btn{width:100%;padding:15px;
    background:linear-gradient(135deg,var(--purple-dark),var(--purple),var(--pink));
    border:none;border-radius:var(--radius-sm);color:white;
    font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;cursor:pointer;
    box-shadow:0 6px 20px rgba(124,58,237,0.40);transition:all 0.25s;
    letter-spacing:0.3px;margin-top:24px;}
.save-btn:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(124,58,237,0.50);}

/* LOGOUT STRIP */
.logout-strip{background:linear-gradient(135deg,#fff1f2,#ffe4e6);border-top:2px solid #fecdd3;
    padding:18px 32px;display:flex;align-items:center;justify-content:space-between;}
.logout-strip p{font-size:13px;color:#9f1239;font-weight:700;}
.logout-strip span{font-size:12px;color:#fda4af;font-weight:600;}
.logout-link{display:inline-flex;align-items:center;gap:7px;
    background:linear-gradient(135deg,#ef4444,#f43f5e);color:white;font-weight:800;
    font-size:13px;font-family:'Nunito',sans-serif;text-decoration:none;
    padding:10px 20px;border-radius:999px;box-shadow:0 4px 14px rgba(239,68,68,0.35);transition:all 0.2s;}
.logout-link:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(239,68,68,0.45);}
@media (max-width: 480px) {
  body{padding:12px;}
  .card{padding:24px 18px;}
  .form-grid{grid-template-columns:1fr;}
}
</style>
</head>
<body>

<!-- HERO -->
<div class="hero">
    <div class="hero-dots"></div>
    <div class="hero-nav">
        <a href="index.php" class="hero-logo">
            <svg class="hero-logo-svg" viewBox="0 0 480 130" xmlns="http://www.w3.org/2000/svg" style="width:220px;">
              <defs>
                <linearGradient id="hcrossGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                  <stop offset="0%" stop-color="#7c3aed"/>
                  <stop offset="100%" stop-color="#ec4899"/>
                </linearGradient>
              </defs>
              <rect x="10" y="10" width="110" height="110" rx="26" fill="white"/>
              <rect x="57" y="35" width="16" height="60" rx="4" fill="url(#hcrossGrad)"/>
              <rect x="35" y="57" width="60" height="16" rx="4" fill="url(#hcrossGrad)"/>
              <text x="150" y="72" font-family="'Nunito', sans-serif" font-weight="800" font-size="46" fill="white" letter-spacing="1">PIS</text>
              <text x="151" y="96" font-family="'Nunito', sans-serif" font-weight="700" font-size="14" letter-spacing="2" fill="rgba(255,255,255,0.85)">PATIENTS INFORMATION SYSTEM</text>
            </svg>
        </a>
        <a href="index.php" class="back-btn">← Dashboard</a>
    </div>
</div>

<div class="page">
    <!-- AVATAR ZONE -->
    <div class="avatar-zone">
        <div class="avatar-ring" onclick="document.getElementById('pic-input').click()">
            <div class="avatar-inner">
                    <span id="avatar-letter"></span>
                    <img id="avatar-img" src="" style="display:none;">
                </div>
            <div class="avatar-cam"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg></div>
        </div>
        <div class="avatar-name" id="avatarName"></div>
        <div class="avatar-email" id="avatarEmail"></div>
        <input type="file" id="pic-input" accept="image/*" onchange="previewImage(this)">
    </div>

    <!-- CARD -->
    <div class="card" style="margin-top:24px;">
        <div class="card-body">

            <div id="alertBox"></div>

            <form method="POST" enctype="multipart/form-data" id="profileForm">
                <input type="file" name="profile_pic" id="real-pic-input" accept="image/*" style="display:none;">

                <!-- BASIC INFO -->
                <div class="section-head">
                    <div class="section-head-icon purple"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></div>
                    <div>
                        <div class="section-head-title">Basic Information</div>
                        <div class="section-head-sub">Your display name and email address</div>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:14px;">
                    <label>Nickname</label>
                    <div class="input-wrap">
                        <input type="text" name="nickname" id="nicknameInput" placeholder="Your display name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Email Address</label>
                    <div class="input-wrap">
                        <input type="email" name="email" id="emailInput" placeholder="your@email.com" required>
                    </div>
                </div>

                <div class="section-divider"></div>

                <!-- CHANGE PASSWORD -->
                <div class="section-head">
                    <div class="section-head-icon pink"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></div>
                    <div>
                        <div class="section-head-title">Change Password</div>
                        <div class="section-head-sub">Leave blank to keep your current password</div>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>New Password</label>
                        <div class="input-wrap">
                            <input type="password" name="new_password" placeholder="Min. 6 characters">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Confirm Password</label>
                        <div class="input-wrap">
                            <input type="password" name="confirm_password" placeholder="Repeat password">
                        </div>
                    </div>
                </div>

                <button type="submit" class="save-btn">Save Changes</button>
            </form>
        </div>

        <!-- LOGOUT STRIP -->
        <div class="logout-strip">
            <div>
                <p>Ready to leave?</p>
                <span>You'll be redirected to the login page</span>
            </div>
            <a href="#" id="logoutLink" class="logout-link">Logout</a>
        </div>
    </div>
</div>

<script src="js/api.js"></script>
<script src="js/auth-guard.js"></script>
<script src="js/profile.js"></script>
<script>
document.getElementById('pic-input').addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const img = document.getElementById('avatar-img');
        const letter = document.getElementById('avatar-letter');
        img.src = e.target.result;
        img.style.display = 'block';
        if (letter) letter.style.display = 'none';
    };
    reader.readAsDataURL(file);
    const dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('real-pic-input').files = dt.files;
});
</script>
</body>
</html>