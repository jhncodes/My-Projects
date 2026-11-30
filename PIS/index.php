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
    --pink:#ec4899;--pink-light:#f9a8d4;--pink-dark:#be185d;
    --bg:#fdf4ff;--card-bg:#ffffff;--text:#2d1b4e;--muted:#9d7bb8;
    --border:#e9d5ff;--radius:20px;--radius-sm:12px;
    --shadow:0 4px 20px rgba(124,58,237,0.10);
}
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Nunito',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;
    background-image:radial-gradient(circle at 10% 20%,rgba(167,139,250,0.15) 0%,transparent 40%),
    radial-gradient(circle at 90% 80%,rgba(249,168,212,0.15) 0%,transparent 40%);}
.container{display:flex;min-height:100vh;}

/* SIDEBAR */
.sidebar{width:290px;background:#ffffff;border-right:2px solid var(--border);padding:24px 18px;
    display:flex;flex-direction:column;justify-content:space-between;
    box-shadow:4px 0 24px rgba(124,58,237,0.07);flex-shrink:0;}
.logo-wrap{margin-bottom:20px;padding-bottom:16px;border-bottom:2px dashed var(--border);}
.pis-logo-svg{width:100%;max-width:220px;display:block;margin:0 auto;}
.menu{display:flex;flex-direction:column;gap:10px;}
.menu-btn{width:100%;padding:13px 16px;border:2px solid transparent;border-radius:var(--radius-sm);
    background:var(--bg);color:var(--muted);cursor:pointer;font-size:14px;font-weight:700;
    font-family:'Nunito',sans-serif;text-align:left;display:flex;align-items:center;gap:10px;transition:all 0.2s;}
.menu-btn:hover,.menu-btn.active{background:linear-gradient(135deg,var(--purple),var(--pink));
    color:white;box-shadow:0 4px 14px rgba(124,58,237,0.3);transform:translateX(4px);}
.badge{margin-left:auto;background:var(--purple);color:white;font-size:11px;font-weight:800;
    padding:2px 8px;border-radius:999px;}
.menu-btn.active .badge{background:white;color:var(--purple);}
.profile-section{border-top:2px dashed var(--border);padding-top:16px;}
.profile-card{display:flex;align-items:center;gap:10px;padding:12px;
    background:linear-gradient(135deg,rgba(124,58,237,0.06),rgba(236,72,153,0.06));
    border-radius:var(--radius-sm);border:1.5px solid var(--border);margin-bottom:10px;}
.avatar{width:40px;height:40px;border-radius:50%;
    background:linear-gradient(135deg,var(--purple),var(--pink));
    display:flex;align-items:center;justify-content:center;
    font-family:'Fredoka One',cursive;font-size:17px;color:white;
    flex-shrink:0;overflow:hidden;box-shadow:0 2px 8px rgba(124,58,237,0.3);}
.avatar img{width:100%;height:100%;object-fit:cover;}
.profile-info .name{font-size:13px;font-weight:800;color:var(--text);}
.profile-info .email{font-size:11px;color:var(--muted);word-break:break-all;}
.edit-profile-btn,.logout-btn{width:100%;padding:9px;border-radius:var(--radius-sm);
    font-size:13px;font-weight:700;font-family:'Nunito',sans-serif;cursor:pointer;
    margin-bottom:7px;transition:all 0.2s;display:flex;align-items:center;
    justify-content:center;gap:6px;text-decoration:none;text-align:center;}
.edit-profile-btn{background:transparent;border:2px solid var(--purple-light);color:var(--purple);}
.edit-profile-btn:hover{background:var(--purple);color:white;border-color:var(--purple);}
.logout-btn{background:transparent;border:2px solid #fca5a5;color:#ef4444;}
.logout-btn:hover{background:#ef4444;color:white;border-color:#ef4444;}

/* MAIN */
.main{flex:1;padding:32px;overflow-y:auto;}
.card{background:var(--card-bg);border-radius:var(--radius);border:2px solid var(--border);
    padding:30px;box-shadow:var(--shadow);margin-bottom:22px;}
.page-title{font-family:'Fredoka One',cursive;font-size:26px;color:var(--purple);margin-bottom:4px;}
.page-sub{font-size:13px;color:var(--muted);margin-bottom:24px;font-weight:600;}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.form-grid .full{grid-column:1/-1;}
.form-group{display:flex;flex-direction:column;gap:5px;}
.form-group label{font-size:11px;font-weight:800;color:var(--purple);text-transform:uppercase;letter-spacing:0.8px;}
.form-group input,.form-group textarea{padding:11px 14px;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;outline:none;
    transition:border-color 0.2s,box-shadow 0.2s;width:100%;}
.form-group input:focus,.form-group textarea:focus{border-color:var(--purple-light);
    box-shadow:0 0 0 4px rgba(124,58,237,0.10);background:white;}
.form-group textarea{resize:none;height:90px;}
.section-label{grid-column:1/-1;font-size:11px;font-weight:800;color:var(--pink);
    text-transform:uppercase;letter-spacing:1px;display:flex;align-items:center;gap:8px;margin-top:4px;}
.section-label::after{content:'';flex:1;height:2px;
    background:linear-gradient(to right,var(--pink-light),transparent);border-radius:2px;}
.save-btn{padding:13px 28px;background:linear-gradient(135deg,var(--purple),var(--pink));
    border:none;border-radius:var(--radius-sm);color:white;font-family:'Nunito',sans-serif;
    font-size:15px;font-weight:800;cursor:pointer;
    box-shadow:0 4px 14px rgba(124,58,237,0.35);transition:all 0.2s;margin-top:6px;}
.save-btn:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(124,58,237,0.45);}

/* TABLE */
.search-bar{width:100%;max-width:300px;padding:9px 14px;border:2px solid var(--border);
    border-radius:var(--radius-sm);background:var(--bg);color:var(--text);
    font-family:'Nunito',sans-serif;font-size:14px;font-weight:600;outline:none;
    margin-bottom:18px;transition:border-color 0.2s;}
.search-bar:focus{border-color:var(--purple-light);box-shadow:0 0 0 4px rgba(124,58,237,0.10);}
table{width:100%;border-collapse:collapse;}
table th{padding:12px 14px;text-align:left;font-size:11px;font-weight:800;
    text-transform:uppercase;letter-spacing:0.8px;color:var(--muted);
    background:var(--bg);border-bottom:2px solid var(--border);}
table td{padding:12px 14px;border-bottom:1px solid var(--border);
    font-size:13px;font-weight:600;color:var(--text);}
table tr:last-child td{border-bottom:none;}
table tbody tr:hover{background:rgba(124,58,237,0.04);}
.action-cell{display:flex;gap:8px;align-items:center;flex-wrap:wrap;}
.action-btn{padding:6px 12px;border:none;border-radius:8px;cursor:pointer;
    font-family:'Nunito',sans-serif;font-size:12px;font-weight:800;
    text-decoration:none;transition:all 0.2s;display:inline-flex;align-items:center;gap:4px;}
.appt-btn{background:linear-gradient(135deg,var(--purple),var(--purple-light));color:white;
    box-shadow:0 2px 8px rgba(124,58,237,0.3);}
.appt-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(124,58,237,0.4);}
.delete-btn{background:linear-gradient(135deg,var(--pink-dark),var(--pink));color:white;
    box-shadow:0 2px 8px rgba(236,72,153,0.3);}
.delete-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(236,72,153,0.4);}
.date-chip{display:inline-flex;align-items:center;gap:4px;font-size:12px;
    font-weight:700;color:var(--purple);background:var(--bg);
    border:1.5px solid var(--border);border-radius:999px;padding:3px 10px;}
.hidden{display:none;}
@media (max-width: 768px) {
  .container{flex-direction:column;}
  .sidebar{width:100%;border-right:none;border-bottom:2px solid var(--border);
    flex-direction:row;flex-wrap:wrap;align-items:center;gap:12px;padding:16px;}
  .logo-wrap{width:100%;order:1;margin-bottom:0;padding-bottom:0;border-bottom:none;}
  .pis-logo-svg{max-width:150px;}
  .profile-card{order:2;flex:1;min-width:180px;}
  .menu{flex-direction:row;flex-wrap:wrap;order:4;width:100%;gap:8px;}
  .menu-btn{flex:1;min-width:120px;justify-content:center;font-size:13px;padding:10px;}
  .edit-profile-btn,.logout-btn{order:3;width:auto;padding:8px 14px;font-size:12px;}
  .main{padding:16px;}
  .form-grid{grid-template-columns:1fr;}
  table{display:block;}
  table thead,table tbody,table tr{display:block;}
  table thead{display:none;}
  table tbody tr{margin-bottom:14px;border:1px solid var(--border);border-radius:var(--radius-sm);padding:10px;}
  table td{display:flex;justify-content:space-between;text-align:right;border-bottom:1px solid var(--bg);padding:8px 6px;}
  table td:before{content:attr(data-label);font-weight:700;color:var(--muted);text-align:left;}
  table td:last-child{display:block;text-align:left;}
  table td:last-child:before{display:none;}
  .action-cell{flex-direction:column;align-items:stretch;}
}
@media (max-width: 420px) {
  .page-title{font-size:20px;}
  .card{padding:16px;}
}
.action-btn{display:inline-flex;align-items:center;gap:5px;}
.patient-row{cursor:pointer;}

/* PATIENT DETAIL MODAL */
.detail-overlay{display:none;position:fixed;inset:0;background:rgba(45,27,78,0.45);
    align-items:center;justify-content:center;z-index:300;padding:20px;}
.detail-overlay.open{display:flex;}
.detail-modal{background:white;border-radius:var(--radius);max-width:480px;width:100%;
    max-height:85vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,0.25);position:relative;}
.detail-close{position:absolute;top:14px;right:14px;background:none;border:none;
    cursor:pointer;color:var(--muted);font-size:22px;line-height:1;padding:4px;z-index:2;}
.detail-close:hover{color:var(--text);}
.detail-header{display:flex;align-items:center;gap:14px;padding:28px 28px 16px;}
.detail-avatar{width:52px;height:52px;border-radius:50%;flex-shrink:0;
    background:linear-gradient(135deg,var(--purple),var(--pink));color:white;
    display:flex;align-items:center;justify-content:center;font-weight:800;font-size:20px;}
.detail-name{font-size:18px;font-weight:800;}
.detail-meta{font-size:13px;color:var(--muted);margin-top:2px;}
.detail-latest{margin:0 28px 20px;padding:16px;border-radius:var(--radius-sm);
    background:linear-gradient(135deg,rgba(124,58,237,0.08),rgba(236,72,153,0.08));}
.detail-latest-empty{color:var(--muted);font-size:13px;text-align:center;background:var(--bg);}
.detail-latest-label{font-size:11px;font-weight:800;color:var(--purple);text-transform:uppercase;letter-spacing:0.6px;}
.detail-latest-date{font-size:15px;font-weight:800;margin-top:4px;}
.detail-latest-note{font-size:13px;color:var(--text);margin-top:6px;line-height:1.5;}
.detail-history-label{padding:0 28px;font-size:12px;font-weight:800;color:var(--muted);
    text-transform:uppercase;letter-spacing:0.6px;margin-bottom:8px;}
.detail-history-list{padding:0 28px;display:flex;flex-direction:column;gap:10px;}
.detail-history-item{border-left:3px solid var(--border);padding:2px 0 2px 12px;}
.detail-history-date{font-size:12px;font-weight:800;color:var(--purple);}
.detail-history-note{font-size:13px;color:var(--text);margin-top:2px;line-height:1.5;}
.detail-history-empty{font-size:13px;color:var(--muted);padding:6px 0;}
.detail-add-btn{display:flex;align-items:center;justify-content:center;gap:8px;
    margin:22px 28px 28px;padding:12px;border-radius:var(--radius-sm);
    background:linear-gradient(135deg,var(--purple),var(--pink));color:white;
    font-weight:700;font-size:13px;text-decoration:none;}
</style>
</head>
<body>
<div class="container">

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div>
            <div class="logo-wrap">
                <svg class="pis-logo-svg" viewBox="0 0 220 165" xmlns="http://www.w3.org/2000/svg">
                  <defs>
                    <linearGradient id="sidebarBadgeGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" stop-color="#7c3aed"/>
                      <stop offset="100%" stop-color="#ec4899"/>
                    </linearGradient>
                  </defs>
                  <rect x="70" y="10" width="80" height="80" rx="20" fill="url(#sidebarBadgeGrad)"/>
                  <rect x="103" y="28" width="14" height="44" rx="3" fill="white"/>
                  <rect x="88" y="43" width="44" height="14" rx="3" fill="white"/>
                  <text x="110" y="122" font-family="'Nunito', sans-serif" font-weight="800" font-size="32" fill="#2d1b4e" text-anchor="middle" letter-spacing="1">PIS</text>
                  <text x="110" y="139" font-family="'Nunito', sans-serif" font-weight="700" font-size="9.5" letter-spacing="1" fill="#7c3aed" text-anchor="middle">PATIENTS INFORMATION</text>
                  <text x="110" y="151" font-family="'Nunito', sans-serif" font-weight="700" font-size="9.5" letter-spacing="1" fill="#7c3aed" text-anchor="middle">SYSTEM</text>
                </svg>
            </div>

            <div class="menu">
                <button class="menu-btn active" id="btn-add" onclick="showAdd()">
                    Add New Patient
                </button>
                <button class="menu-btn" id="btn-records" onclick="showRecords()">
                    Patient Records
                    <span class="badge" id="patientsCountBadge">0</span>
                </button>
            </div>
        </div>

        <div class="profile-section">
            <div class="profile-card">
                <div class="avatar" id="sidebarAvatar"></div>
                <div class="profile-info">
                    <div class="name" id="sidebarName"></div>
                    <div class="email" id="sidebarEmail"></div>
                </div>
            </div>
            <a href="profile.php" class="edit-profile-btn">Edit Profile</a>
            <a href="#" id="logoutBtn" class="logout-btn">Logout</a>
        </div>
    </div>

    <!-- MAIN -->
    <div class="main">

        <!-- ADD PATIENT -->
        <div id="section-add" class="card">
            <div class="page-title">Patient Information Registration</div>
            <div class="page-sub">Register a new patient record into the system.</div>
            <form id="addPatientForm">
                <div class="form-grid">
                    <div class="form-group full">
                        <label>Full Legal Name *</label>
                        <input type="text" name="name" placeholder="e.g. Juan dela Cruz" required>
                    </div>
                    <div class="form-group">
                        <label>Age *</label>
                        <input type="number" name="age" placeholder="Age" required min="0">
                    </div>
                    <div class="form-group">
                        <label>Date of Birth *</label>
                        <input type="date" name="dob" required>
                    </div>
                    <div class="form-group">
                        <label>Contact Number *</label>
                        <input type="text" name="contact" placeholder="09XX XXX XXXX" required>
                    </div>
                    <div class="form-group full">
                        <label>Address *</label>
                        <textarea name="address" placeholder="Full address..." required></textarea>
                    </div>
                    <div class="section-label">Guardian Information</div>
                    <div class="form-group">
                        <label>Father's Full Name</label>
                        <input type="text" name="father_name" placeholder="Father's name">
                    </div>
                    <div class="form-group">
                        <label>Mother's Full Name</label>
                        <input type="text" name="mother_name" placeholder="Mother's name">
                    </div>
                    <div class="section-label">First Appointment</div>
                    <div class="form-group">
                        <label>Appointment Date *</label>
                        <input type="date" name="appointment_date" id="apptDateInput" required>
                    </div>
                    <div class="form-group full">
                        <label>Doctor Notes / Appointment Reason *</label>
                        <textarea name="appointment" placeholder="Symptoms, diagnosis, reason for visit..." required></textarea>
                    </div>
                </div>
                <button type="submit" class="save-btn">Save Record</button>
            </form>
        </div>

        <!-- PATIENT RECORDS -->
        <div id="section-records" class="card hidden">
            <div class="page-title">Patient Records</div>
            <div class="page-sub">Browse and manage all patient records.</div>
            <input type="text" class="search-bar" id="searchInput" placeholder="Search patient by name..." onkeyup="searchTable()">
            <table id="patientsTable">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Age</th>
                        <th>Contact</th>
                        <th>Latest Appointment</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="patientsTableBody"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- PATIENT DETAIL MODAL -->
<div class="detail-overlay" id="patientDetailModal" onclick="if(event.target===this) closePatientDetail()">
    <div class="detail-modal">
        <button class="detail-close" onclick="closePatientDetail()">&times;</button>
        <div id="patientDetailBody"></div>
    </div>
</div>

<script src="js/api.js"></script>
<script src="js/auth-guard.js"></script>
<script src="js/dashboard-v2.js"></script>
<script>
function showAdd(){
    document.getElementById('section-add').classList.remove('hidden');
    document.getElementById('section-records').classList.add('hidden');
    document.getElementById('btn-add').classList.add('active');
    document.getElementById('btn-records').classList.remove('active');
}
function showRecords(){
    document.getElementById('section-records').classList.remove('hidden');
    document.getElementById('section-add').classList.add('hidden');
    document.getElementById('btn-records').classList.add('active');
    document.getElementById('btn-add').classList.remove('active');
}
function searchTable(){
    const input=document.getElementById('searchInput').value.toLowerCase();
    const rows=document.querySelectorAll('#patientsTable tbody tr');
    rows.forEach(row=>{
        const name=row.cells[0]?.textContent.toLowerCase()||'';
        row.style.display=name.includes(input)?'':'none';
    });
}
</script>
</body>
</html>