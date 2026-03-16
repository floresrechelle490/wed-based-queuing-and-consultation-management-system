<?php
$current_date = date('l, F j, Y');
$current_time = date('h:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?php echo htmlspecialchars($page_title ?? 'Doctor Portal'); ?> — RHU Inabanga</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
*{margin:0;padding:0;box-sizing:border-box}
:root{--primary-color:#6366F1;--primary-dark:#4F46E5;--primary-light:#818CF8;--success-color:#10B981;--blue-color:#0EA5E9;--purple-color:#8B5CF6;--warning-color:#F59E0B;--danger-color:#EF4444;--bg-main:#F5F3FF;--bg-card:#FFFFFF;--text-primary:#0F172A;--text-secondary:#475569;--text-muted:#64748B;--border-color:#E2E8F0;--shadow-sm:0 1px 3px rgba(0,0,0,.12);--shadow-md:0 4px 6px rgba(0,0,0,.1);--shadow-lg:0 10px 25px rgba(0,0,0,.15);--shadow-xl:0 20px 60px rgba(0,0,0,.15);--sidebar-width:280px;--header-height:70px}
body{font-family:'Inter',sans-serif;background:var(--bg-main);color:var(--text-primary);overflow-x:hidden}
::-webkit-scrollbar{width:8px;height:8px}::-webkit-scrollbar-track{background:var(--bg-main)}::-webkit-scrollbar-thumb{background:linear-gradient(135deg,#6366F1,#4F46E5);border-radius:4px}
.header{position:fixed;top:0;left:0;right:0;height:var(--header-height);background:#fff;border-bottom:3px solid transparent;border-image:linear-gradient(90deg,#6366F1,#818CF8,#8B5CF6) 1;display:flex;align-items:center;justify-content:space-between;padding:0 2rem;z-index:1000;box-shadow:var(--shadow-md)}
.header-left{display:flex;align-items:center;gap:1.5rem}
.logo{display:flex;align-items:center;gap:.75rem;font-weight:700;font-size:1.2rem;background:linear-gradient(135deg,#6366F1,#4F46E5);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.logo i{font-size:1.75rem;background:linear-gradient(135deg,#6366F1,#8B5CF6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.menu-toggle{display:none;background:none;border:none;font-size:1.5rem;color:#6366F1;cursor:pointer;padding:.5rem;border-radius:8px}
.header-right{display:flex;align-items:center;gap:1.5rem}
.datetime-display{display:flex;flex-direction:column;align-items:flex-end;padding-right:1.5rem;border-right:2px solid var(--border-color)}
.current-date{font-size:.875rem;color:var(--text-secondary);font-weight:500}
.current-time{font-size:1.125rem;font-weight:700;font-family:'JetBrains Mono',monospace;background:linear-gradient(135deg,#6366F1,#4F46E5);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.user-avatar{width:45px;height:45px;border-radius:50%;background:linear-gradient(135deg,#6366F1,#4F46E5);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:1rem;box-shadow:0 4px 12px rgba(99,102,241,.3)}
.user-details{display:flex;flex-direction:column}
.user-name{font-weight:700;font-size:.9375rem}
.doctor-badge{background:linear-gradient(135deg,rgba(99,102,241,.15),rgba(79,70,229,.15));color:#4F46E5;padding:.2rem .75rem;border-radius:20px;font-size:.7rem;font-weight:700;border:1px solid rgba(99,102,241,.25)}
.sidebar{position:fixed;top:var(--header-height);left:0;width:var(--sidebar-width);height:calc(100vh - var(--header-height));background:#fff;border-right:1px solid var(--border-color);overflow-y:auto;transition:transform .3s ease;z-index:900}
.sidebar-nav{padding:1.5rem 0}
.nav-section{padding:.5rem 1.5rem .25rem;font-size:.65rem;font-weight:800;color:var(--text-muted);text-transform:uppercase;letter-spacing:1px;margin-top:.5rem}
.nav-item{margin:.25rem .75rem}
.nav-link{display:flex;align-items:center;gap:1rem;padding:.875rem 1.25rem;color:var(--text-secondary);text-decoration:none;border-radius:10px;transition:all .3s;font-weight:600;font-size:.9375rem}
.nav-link i{font-size:1.125rem;width:24px;text-align:center}
.nav-link:hover{background:rgba(99,102,241,.08);color:#6366F1;transform:translateX(4px)}
.nav-link.active{background:linear-gradient(135deg,#6366F1,#4F46E5);color:#fff;box-shadow:0 4px 12px rgba(99,102,241,.3)}
.nav-link.active:hover{transform:none}
.logout-link{color:#DC2626}.logout-link:hover{background:rgba(220,38,38,.1)}
.main-content{margin-left:var(--sidebar-width);margin-top:var(--header-height);padding:2rem;min-height:calc(100vh - var(--header-height))}
.page-header{margin-bottom:2rem;padding-bottom:1.5rem;border-bottom:2px solid var(--border-color);animation:fadeInUp .6s ease-out}
.page-title{font-family:'Poppins',sans-serif;font-size:2rem;font-weight:800;background:linear-gradient(135deg,#6366F1,#4F46E5);-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:.5rem}
.page-subtitle{color:var(--text-muted);font-size:.9375rem;font-weight:500}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1.5rem;margin-bottom:2rem}
.stat-card{background:#fff;border-radius:16px;padding:1.75rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color);transition:all .3s;position:relative;overflow:hidden}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,#6366F1,#818CF8)}
.stat-card:hover{transform:translateY(-4px);box-shadow:var(--shadow-xl)}
.stat-card.blue::before{background:linear-gradient(90deg,#0EA5E9,#3B82F6)}
.stat-card.green::before{background:linear-gradient(90deg,#10B981,#059669)}
.stat-card.warning::before{background:linear-gradient(90deg,#F59E0B,#D97706)}
.stat-card.purple::before{background:linear-gradient(90deg,#8B5CF6,#6366F1)}
.stat-card.danger::before{background:linear-gradient(90deg,#EF4444,#DC2626)}
.stat-icon{width:52px;height:52px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.15);margin-bottom:1.25rem;background:linear-gradient(135deg,#6366F1,#4F46E5)}
.stat-card.blue .stat-icon{background:linear-gradient(135deg,#0EA5E9,#3B82F6)}
.stat-card.green .stat-icon{background:linear-gradient(135deg,#10B981,#059669)}
.stat-card.warning .stat-icon{background:linear-gradient(135deg,#F59E0B,#D97706)}
.stat-card.purple .stat-icon{background:linear-gradient(135deg,#8B5CF6,#6366F1)}
.stat-card.danger .stat-icon{background:linear-gradient(135deg,#EF4444,#DC2626)}
.stat-value{font-size:2.25rem;font-weight:800;font-family:'Poppins',sans-serif;color:var(--text-primary);line-height:1;margin-bottom:.4rem}
.stat-label{color:var(--text-secondary);font-size:.9rem;font-weight:600}
.stat-sub{font-size:.75rem;color:var(--text-muted);margin-top:.35rem;font-weight:500}
.btn{padding:.875rem 2rem;border:none;border-radius:8px;font-weight:700;font-size:.95rem;cursor:pointer;transition:all .3s;display:inline-flex;align-items:center;gap:.5rem;text-decoration:none;font-family:'Inter',sans-serif}
.btn-primary{background:linear-gradient(135deg,#6366F1,#4F46E5);color:#fff;box-shadow:0 4px 12px rgba(99,102,241,.3)}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(99,102,241,.4)}
.btn-secondary{background:#fff;color:var(--text-primary);border:2px solid var(--border-color)}
.btn-secondary:hover{border-color:#6366F1;color:#6366F1}
.btn-blue{background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff}.btn-blue:hover{transform:translateY(-2px)}
.btn-green{background:linear-gradient(135deg,#10B981,#059669);color:#fff}.btn-green:hover{transform:translateY(-2px)}
.btn-warning{background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff}.btn-warning:hover{transform:translateY(-2px)}
.btn-danger{background:linear-gradient(135deg,#EF4444,#DC2626);color:#fff}.btn-danger:hover{transform:translateY(-2px)}
.btn-purple{background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff}.btn-purple:hover{transform:translateY(-2px)}
.btn-sm{padding:.5rem 1rem;font-size:.8rem}.btn-xs{padding:.35rem .75rem;font-size:.75rem}
.form-card{background:#fff;border-radius:16px;padding:2rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color)}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1.5rem}
.form-group{display:flex;flex-direction:column;gap:.5rem}.form-group.full{grid-column:1/-1}
.form-label{font-weight:600;color:var(--text-primary);font-size:.875rem}.form-label .req{color:#EF4444}
.form-input,.form-select,.form-textarea{padding:.875rem 1rem;border:2px solid var(--border-color);border-radius:8px;font-size:.9375rem;font-family:'Inter',sans-serif;transition:all .3s;background:#fff;color:var(--text-primary)}
.form-input:focus,.form-select:focus,.form-textarea:focus{outline:none;border-color:#6366F1;box-shadow:0 0 0 3px rgba(99,102,241,.1)}
.form-textarea{min-height:110px;resize:vertical}
.form-actions{display:flex;gap:1rem;justify-content:flex-end;margin-top:2rem;padding-top:1.5rem;border-top:2px solid var(--border-color)}
.alert{padding:.875rem 1.25rem;border-radius:10px;margin-bottom:1.25rem;font-weight:600;display:flex;align-items:center;gap:.625rem;font-size:.9rem}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7}
.alert-danger{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
.alert-info{background:#e0f2fe;color:#075985;border:1px solid #7dd3fc}
.alert-warning{background:#fef3c7;color:#92400e;border:1px solid #fde68a}
.data-table{width:100%;border-collapse:separate;border-spacing:0}
.data-table thead{background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(79,70,229,.04))}
.data-table th{padding:1rem 1.25rem;text-align:left;font-weight:700;color:var(--text-primary);font-size:.8rem;text-transform:uppercase;letter-spacing:.5px;border-bottom:2px solid var(--border-color)}
.data-table td{padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);vertical-align:middle}
.data-table tbody tr:hover{background:rgba(99,102,241,.03)}
.data-table tbody tr:last-child td{border-bottom:none}
.time-mono{color:var(--text-muted);font-size:.8rem;font-family:'JetBrains Mono',monospace}
.queue-number{font-family:'JetBrains Mono',monospace;font-weight:700;font-size:.95rem;background:linear-gradient(135deg,#6366F1,#4F46E5);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.badge{display:inline-flex;align-items:center;gap:.3rem;padding:.3rem .8rem;border-radius:20px;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;white-space:nowrap}
.badge-active{background:rgba(16,185,129,.12);color:#059669}
.badge-inactive{background:rgba(239,68,68,.12);color:#DC2626}
.badge-pending{background:rgba(245,158,11,.12);color:#D97706}
.badge-completed{background:rgba(16,185,129,.12);color:#059669}
.badge-cancelled{background:rgba(239,68,68,.12);color:#DC2626}
.badge-routine{background:rgba(100,116,139,.12);color:#475569}
.badge-urgent{background:rgba(239,68,68,.12);color:#DC2626}
.badge-stat{background:rgba(220,38,38,.25);color:#991B1B;animation:pulse-badge 1.5s infinite}
.badge-normal{background:rgba(16,185,129,.12);color:#059669}
.badge-abnormal{background:rgba(239,68,68,.15);color:#DC2626}
.badge-emergency{background:rgba(220,38,38,.2);color:#991B1B;animation:pulse-badge 2s infinite}
.badge-senior{background:rgba(245,158,11,.15);color:#D97706}
.badge-pwd{background:rgba(16,185,129,.12);color:#059669}
.badge-pregnant{background:rgba(236,72,153,.12);color:#DB2777}
.badge-regular{background:rgba(14,165,233,.12);color:#0284C7}
.badge-doctor{background:rgba(99,102,241,.12);color:#6366F1}
.badge-laboratory{background:rgba(16,185,129,.12);color:#059669}
.badge-treatment{background:rgba(245,158,11,.12);color:#D97706}
.badge-pharmacy{background:rgba(20,184,166,.12);color:#0D9488}
.badge-done{background:rgba(16,185,129,.12);color:#059669}
@keyframes pulse-badge{0%,100%{opacity:1}50%{opacity:.65}}
.panel{background:#fff;border-radius:16px;border:1px solid var(--border-color);box-shadow:var(--shadow-sm);overflow:hidden}
.panel-header{padding:1.25rem 1.5rem;border-bottom:2px solid var(--border-color);display:flex;align-items:center;justify-content:space-between;background:linear-gradient(135deg,rgba(99,102,241,.04),rgba(79,70,229,.02))}
.panel-title{font-weight:700;font-size:.95rem;color:var(--text-primary);display:flex;align-items:center;gap:.625rem}
.panel-title i{color:#6366F1}
.panel-body{padding:1.5rem}
.empty-state{text-align:center;padding:3.5rem 2rem;color:var(--text-muted)}
.empty-state i{font-size:3.5rem;margin-bottom:1rem;opacity:.25;color:#6366F1;display:block}
.empty-state p{font-size:.9375rem;font-weight:500}
.sidebar-overlay{display:none;position:fixed;top:var(--header-height);left:0;right:0;bottom:0;background:rgba(0,0,0,.5);z-index:850}
.sidebar-overlay.active{display:block}
.dest-card{background:#fff;border:2.5px solid #E2E8F0;border-radius:14px;padding:1.5rem;text-align:center;cursor:pointer;transition:all .25s;user-select:none}
.dest-card:hover{transform:translateY(-4px);box-shadow:var(--shadow-lg)}
.dest-card.selected{border-color:#6366F1;background:var(--bg-main);box-shadow:0 0 0 4px rgba(99,102,241,.1)}
.dest-icon{width:64px;height:64px;border-radius:16px;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center;font-size:1.75rem;color:#fff}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center;padding:1rem}
.modal-overlay.active{display:flex}
.modal{background:#fff;border-radius:20px;padding:2rem;width:100%;max-width:560px;box-shadow:var(--shadow-xl);animation:fadeInUp .3s ease-out;max-height:90vh;overflow-y:auto}
.modal-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.5rem;padding-bottom:1rem;border-bottom:2px solid var(--border-color)}
.modal-title{font-family:'Poppins',sans-serif;font-size:1.25rem;font-weight:800;color:var(--text-primary)}
.modal-close{background:none;border:none;font-size:1.25rem;color:var(--text-muted);cursor:pointer;padding:.25rem;border-radius:6px;transition:all .2s}
.modal-close:hover{color:#EF4444;background:rgba(239,68,68,.1)}
@keyframes fadeInUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.animate-1{animation:fadeInUp .5s ease-out both}
.animate-2{animation:fadeInUp .5s ease-out .1s both}
.animate-3{animation:fadeInUp .5s ease-out .2s both}
.animate-4{animation:fadeInUp .5s ease-out .3s both}
@media(max-width:1024px){.sidebar{transform:translateX(-100%)}.sidebar.active{transform:translateX(0)}.main-content{margin-left:0}.menu-toggle{display:block}.user-details,.datetime-display{display:none}}
@media(max-width:768px){.page-title{font-size:1.5rem}.stats-grid{grid-template-columns:1fr 1fr}.main-content{padding:1rem}.logo span{display:none}.form-grid{grid-template-columns:1fr}.form-actions{flex-direction:column-reverse}.btn{width:100%;justify-content:center}}
@media(max-width:480px){.stats-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="header">
    <div class="header-left">
        <button class="menu-toggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-user-doctor"></i><span>RHU Inabanga — Doctor Portal</span></div>
    </div>
    <div class="header-right">
        <div class="datetime-display">
            <span class="current-date"><?php echo $current_date; ?></span>
            <span class="current-time" id="currentTime"><?php echo $current_time; ?></span>
        </div>
        <div style="display:flex;align-items:center;gap:.75rem">
            <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['full_name']??$_SESSION['username'],0,2)); ?></div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']??$_SESSION['username']); ?></span>
                <span class="doctor-badge"><i class="fas fa-user-doctor"></i> Doctor</span>
            </div>
        </div>
    </div>
</header>
<aside class="sidebar" id="sidebar">
    <nav class="sidebar-nav">
        <div class="nav-section">Main</div>
        <div class="nav-item"><a href="doctor_dashboard.php" class="nav-link <?php echo($current_page==='doctor_dashboard')?'active':''; ?>"><i class="fas fa-chart-line"></i><span>Dashboard</span></a></div>
        <div class="nav-item"><a href="doctor_queue.php" class="nav-link <?php echo($current_page==='doctor_queue')?'active':''; ?>"><i class="fas fa-list-ol"></i><span>Patient Queue</span></a></div>
        <div class="nav-section" style="margin-top:.75rem">Clinical</div>
        <div class="nav-item"><a href="doctor_consultation.php" class="nav-link <?php echo($current_page==='doctor_consultation')?'active':''; ?>"><i class="fas fa-stethoscope"></i><span>Consultation</span></a></div>
        <div class="nav-item"><a href="lab_request.php" class="nav-link <?php echo($current_page==='doctor_lab_request')?'active':''; ?>"><i class="fas fa-flask"></i><span>Lab Requests</span></a></div>
        <div class="nav-item"><a href="doctor_prescriptions.php" class="nav-link <?php echo($current_page==='doctor_prescriptions')?'active':''; ?>"><i class="fas fa-prescription"></i><span>Prescriptions</span></a></div>
        <div class="nav-item"><a href="lab_result.php" class="nav-link <?php echo($current_page==='doctor_lab_results')?'active':''; ?>"><i class="fas fa-vials"></i><span>Lab Results</span></a></div>
        <div class="nav-item"><a href="doc_routing.php" class="nav-link <?php echo($current_page==='doctor_routing')?'active':''; ?>"><i class="fas fa-share-nodes"></i><span>Route Patient</span></a></div>
        <div class="nav-item" style="margin-top:2rem;padding-top:2rem;border-top:1px solid var(--border-color)">
            <a href="../Logout.php" class="nav-link logout-link"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
        </div>
    </nav>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<main class="main-content">
<div class="page-header animate-1">
    <h1 class="page-title"><?php echo htmlspecialchars($page_title??''); ?></h1>
    <p class="page-subtitle"><?php echo htmlspecialchars($page_subtitle??''); ?></p>
</div>