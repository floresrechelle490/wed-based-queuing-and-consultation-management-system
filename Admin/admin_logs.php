<?php
require_once __DIR__ . '/auth_admin.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Activity Logs';
$page_subtitle = 'Track all user actions and system events';
$current_page  = 'admin_logs';

$filter_role = $_GET['role'] ?? 'all';
$filter_date = $_GET['date'] ?? date('Y-m-d');
$search      = trim($_GET['search'] ?? '');

$where = "WHERE 1=1";
if ($filter_date) $where .= " AND DATE(al.timestamp)=" . $conn->quote($filter_date);
if ($filter_role !== 'all') $where .= " AND u.role=" . $conn->quote($filter_role);
if ($search) $where .= " AND (u.full_name LIKE " . $conn->quote('%'.$search.'%') . " OR al.action LIKE " . $conn->quote('%'.$search.'%') . ")";

$logs = [];
try {
    $logs = $conn->query("
        SELECT al.id, al.action, al.timestamp, al.ip_address,
               u.full_name, u.username, u.role
        FROM activity_logs al
        LEFT JOIN users u ON u.id=al.user_id
        $where
        ORDER BY al.timestamp DESC
        LIMIT 200
    ")->fetchAll();
} catch (Exception $e) {}

// Stats for today
$log_stats = ['total'=>0,'logins'=>0,'logouts'=>0,'other'=>0];
try {
    $rows = $conn->query("SELECT action, COUNT(*) AS cnt FROM activity_logs WHERE DATE(timestamp)=CURDATE() GROUP BY action")->fetchAll();
    foreach ($rows as $r) {
        $log_stats['total'] += (int)$r['cnt'];
        if (stripos($r['action'],'logged in')!==false)  $log_stats['logins']  += (int)$r['cnt'];
        elseif (stripos($r['action'],'logged out')!==false) $log_stats['logouts'] += (int)$r['cnt'];
        else $log_stats['other'] += (int)$r['cnt'];
    }
} catch (Exception $e) {}

$roles = ['Information Desk','Doctor','Laboratory','Treatment Room','Pharmacy','Administrator'];
$roleColors = ['Information Desk'=>'#0EA5E9','Doctor'=>'#6366F1','Laboratory'=>'#10B981','Treatment Room'=>'#F59E0B','Pharmacy'=>'#14B8A6','Administrator'=>'#EF4444'];

require_once __DIR__ . '/header.php';
?>

<!-- STATS -->
<div class="stats-grid animate-2" style="grid-template-columns:repeat(4,1fr)">
    <div class="stat-card"><div class="stat-icon"><i class="fas fa-clipboard-list"></i></div><div class="stat-value"><?php echo $log_stats['total']; ?></div><div class="stat-label">Total Logs Today</div></div>
    <div class="stat-card green"><div class="stat-icon"><i class="fas fa-sign-in-alt"></i></div><div class="stat-value"><?php echo $log_stats['logins']; ?></div><div class="stat-label">Logins</div></div>
    <div class="stat-card warning"><div class="stat-icon"><i class="fas fa-sign-out-alt"></i></div><div class="stat-value"><?php echo $log_stats['logouts']; ?></div><div class="stat-label">Logouts</div></div>
    <div class="stat-card blue"><div class="stat-icon"><i class="fas fa-bolt"></i></div><div class="stat-value"><?php echo $log_stats['other']; ?></div><div class="stat-label">Other Actions</div></div>
</div>

<!-- FILTERS -->
<div class="panel animate-3" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center">
            <input type="date" name="date" value="<?php echo htmlspecialchars($filter_date); ?>" class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:160px">
            <select name="role" class="form-select" style="padding:.5rem 1rem;font-size:.875rem;width:180px">
                <option value="all" <?php echo $filter_role==='all'?'selected':''; ?>>All Roles</option>
                <?php foreach ($roles as $r): ?><option value="<?php echo $r; ?>" <?php echo $filter_role===$r?'selected':''; ?>><?php echo $r; ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search user or action..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:220px">
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Filter</button>
            <a href="admin_logs.php" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i> Reset</a>
        </form>
    </div>
</div>

<!-- LOGS TABLE -->
<div class="panel animate-4">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-clipboard-list"></i> Activity Logs (<?php echo count($logs); ?>)</div>
    </div>
    <?php if (empty($logs)): ?>
        <div class="empty-state"><i class="fas fa-clipboard-list"></i><p>No logs found for the selected filters</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>#</th><th>User</th><th>Role</th><th>Action</th><th>Date & Time</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $i=>$log):
                $col = $roleColors[$log['role']??''] ?? '#64748B';
                $isLogin  = stripos($log['action'],'logged in')!==false;
                $isLogout = stripos($log['action'],'logged out')!==false;
                $actionColor = $isLogin?'#059669':($isLogout?'#DC2626':'#475569');
                $actionBg    = $isLogin?'rgba(16,185,129,.1)':($isLogout?'rgba(239,68,68,.1)':'rgba(100,116,139,.08)');
                $actionIcon  = $isLogin?'fa-sign-in-alt':($isLogout?'fa-sign-out-alt':'fa-bolt');
            ?>
            <tr>
                <td style="font-family:'JetBrains Mono',monospace;color:#94A3B8;font-size:.75rem"><?php echo $i+1; ?></td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($log['full_name']??'System'); ?></div>
                    <div style="font-size:.75rem;color:#94A3B8;font-family:'JetBrains Mono',monospace"><?php echo htmlspecialchars($log['username']??'—'); ?></div>
                </td>
                <td>
                    <?php if ($log['role']): ?>
                    <span style="background:<?php echo $col; ?>22;color:<?php echo $col; ?>;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><?php echo htmlspecialchars($log['role']); ?></span>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                    <span style="background:<?php echo $actionBg; ?>;color:<?php echo $actionColor; ?>;padding:.25rem .75rem;border-radius:8px;font-size:.8rem;font-weight:600;display:inline-flex;align-items:center;gap:.35rem">
                        <i class="fas <?php echo $actionIcon; ?>"></i>
                        <?php echo htmlspecialchars($log['action']); ?>
                    </span>
                </td>
                <td>
                    <div class="time-mono"><?php echo date('M d, Y', strtotime($log['timestamp'])); ?></div>
                    <div class="time-mono" style="font-size:.75rem"><?php echo date('h:i:s A', strtotime($log['timestamp'])); ?></div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>