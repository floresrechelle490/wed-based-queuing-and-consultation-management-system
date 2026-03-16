<?php
require_once __DIR__ . '/auth_admin.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Administrator Dashboard';
$page_subtitle = 'System overview and management for RHU Inabanga OPD';
$current_page  = 'admin_dashboard';

$stats = ['total_users'=>0,'active_users'=>0,'total_patients'=>0,'today_queue'=>0,'today_consultations'=>0,'pending_labs'=>0];
try {
    $stats['total_users']        = (int)$conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['active_users']       = (int)$conn->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();
    $stats['total_patients']     = (int)$conn->query("SELECT COUNT(*) FROM patients")->fetchColumn();
    $stats['today_queue']        = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE()")->fetchColumn();
    $stats['today_consultations']= (int)$conn->query("SELECT COUNT(*) FROM consultations WHERE DATE(created_at)=CURDATE()")->fetchColumn();
    $stats['pending_labs']       = (int)$conn->query("SELECT COUNT(*) FROM lab_requests WHERE status='pending'")->fetchColumn();
} catch (Exception $e) {}

$by_role = [];
try {
    $by_role = $conn->query("SELECT role, COUNT(*) AS total, SUM(status='active') AS active FROM users GROUP BY role ORDER BY role")->fetchAll();
} catch (Exception $e) {}

$recent_logs = [];
try {
    $recent_logs = $conn->query("
        SELECT al.action, al.timestamp, u.full_name, u.role
        FROM activity_logs al
        LEFT JOIN users u ON u.id=al.user_id
        ORDER BY al.timestamp DESC LIMIT 8
    ")->fetchAll();
} catch (Exception $e) {}

$queue_stats = [];
try {
    $queue_stats = $conn->query("SELECT status, COUNT(*) AS cnt FROM queue WHERE DATE(created_at)=CURDATE() GROUP BY status")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<div class="stats-grid animate-2">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div class="stat-value"><?php echo $stats['total_users']; ?></div>
        <div class="stat-label">Total Users</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> <?php echo $stats['active_users']; ?> active accounts</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-icon"><i class="fas fa-hospital-user"></i></div>
        <div class="stat-value"><?php echo $stats['total_patients']; ?></div>
        <div class="stat-label">Total Patients</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#0EA5E9;font-size:.5rem"></i> Registered in system</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-list-ol"></i></div>
        <div class="stat-value"><?php echo $stats['today_queue']; ?></div>
        <div class="stat-label">Today's Queue</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> Patients served today</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon"><i class="fas fa-stethoscope"></i></div>
        <div class="stat-value"><?php echo $stats['today_consultations']; ?></div>
        <div class="stat-label">Consultations Today</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> Doctor consultations</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-users-cog"></i> Users by Role</div>
            <a href="admin_users.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> Manage</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php
            $roleColors = [
                'Information Desk'=>['#0EA5E9','rgba(14,165,233,.1)','fa-desktop'],
                'Doctor'          =>['#6366F1','rgba(99,102,241,.1)','fa-user-doctor'],
                'Laboratory'      =>['#10B981','rgba(16,185,129,.1)','fa-microscope'],
                'Treatment Room'  =>['#F59E0B','rgba(245,158,11,.1)','fa-notes-medical'],
                'Pharmacy'        =>['#14B8A6','rgba(20,184,166,.1)','fa-pills'],
                'Administrator'   =>['#EF4444','rgba(239,68,68,.1)','fa-shield-halved'],
            ];
            foreach ($by_role as $r):
                [$col,$bg,$icon] = $roleColors[$r['role']] ?? ['#64748B','rgba(100,116,139,.1)','fa-user'];
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:38px;height:38px;border-radius:10px;background:<?php echo $bg; ?>;display:flex;align-items:center;justify-content:center;color:<?php echo $col; ?>;font-size:1rem;flex-shrink:0"><i class="fas <?php echo $icon; ?>"></i></div>
                <div style="flex:1">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['role']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['active']; ?> active of <?php echo $r['total']; ?></div>
                </div>
                <div style="font-weight:800;font-size:1.1rem;font-family:'Poppins',sans-serif;color:<?php echo $col; ?>"><?php echo $r['total']; ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-list-ol"></i> Today's Queue Status</div></div>
        <div class="panel-body" style="padding:0">
            <?php
            $statusColors = ['waiting'=>'#F59E0B','vitals'=>'#0EA5E9','doctor'=>'#6366F1','laboratory'=>'#10B981','treatment'=>'#F59E0B','pharmacy'=>'#14B8A6','done'=>'#10B981','cancelled'=>'#EF4444'];
            if (empty($queue_stats)): ?><div class="empty-state"><i class="fas fa-list-ol"></i><p>No queue data today</p></div>
            <?php else: foreach ($queue_stats as $qs):
                $col = $statusColors[$qs['status']] ?? '#64748B';
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:38px;height:38px;border-radius:10px;background:<?php echo $col; ?>22;display:flex;align-items:center;justify-content:center;color:<?php echo $col; ?>;font-size:.9rem;font-weight:800;flex-shrink:0"><?php echo $qs['cnt']; ?></div>
                <div style="flex:1;font-weight:600;font-size:.875rem"><?php echo ucfirst($qs['status']); ?></div>
                <div style="height:6px;width:120px;background:#F1F5F9;border-radius:3px;overflow:hidden">
                    <div style="height:100%;width:<?php echo min(100,($qs['cnt']/max($stats['today_queue'],1))*100); ?>%;background:<?php echo $col; ?>;border-radius:3px"></div>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 320px;gap:1.5rem" class="animate-4">
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-clipboard-list"></i> Recent Activity</div>
            <a href="admin_logs.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <?php if (empty($recent_logs)): ?>
            <div class="empty-state"><i class="fas fa-clipboard-list"></i><p>No activity logs yet</p></div>
        <?php else: ?>
        <div style="overflow-x:auto">
            <table class="data-table">
                <thead><tr><th>User</th><th>Role</th><th>Action</th><th>Time</th></tr></thead>
                <tbody>
                <?php foreach ($recent_logs as $log): ?>
                <tr>
                    <td style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($log['full_name']??'System'); ?></td>
                    <td style="font-size:.8rem;color:#475569"><?php echo htmlspecialchars($log['role']??'—'); ?></td>
                    <td style="font-size:.8rem;color:#475569"><?php echo htmlspecialchars($log['action']); ?></td>
                    <td><span class="time-mono"><?php echo date('h:i A', strtotime($log['timestamp'])); ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-bolt"></i> Quick Actions</div></div>
        <div class="panel-body">
            <div style="display:flex;flex-direction:column;gap:.75rem">
                <?php foreach ([
                    ['admin_users.php','fa-user-plus','Add New User','linear-gradient(135deg,#EF4444,#DC2626)'],
                    ['admin_users.php','fa-users-cog','Manage Users','linear-gradient(135deg,#0EA5E9,#3B82F6)'],
                    ['admin_logs.php','fa-clipboard-list','View Logs','linear-gradient(135deg,#8B5CF6,#6366F1)'],
                    ['admin_reports.php','fa-chart-bar','Generate Reports','linear-gradient(135deg,#10B981,#059669)'],
                ] as [$href,$icon,$label,$grad]): ?>
                <a href="<?php echo $href; ?>" style="display:flex;align-items:center;gap:1rem;padding:.875rem 1rem;border:2px solid var(--border-color);border-radius:10px;text-decoration:none;color:var(--text-primary);font-weight:700;font-size:.875rem;transition:all .3s"
                   onmouseover="this.style.borderColor='#EF4444';this.style.transform='translateY(-2px)'"
                   onmouseout="this.style.borderColor='#E2E8F0';this.style.transform=''">
                    <div style="width:36px;height:36px;border-radius:9px;background:<?php echo $grad; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1rem;flex-shrink:0"><i class="fas <?php echo $icon; ?>"></i></div>
                    <?php echo $label; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>