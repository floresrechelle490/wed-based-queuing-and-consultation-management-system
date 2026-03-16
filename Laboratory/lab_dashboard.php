<?php
require_once __DIR__ . '/auth_lab.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Laboratory Dashboard';
$page_subtitle = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 18 ? 'afternoon' : 'evening')) . ', ' . htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? '')[0] ?? '');
$current_page  = 'lab_dashboard';
$lab_id = $_SESSION['user_id'];

// Stats
$stats = ['pending'=>0,'collected'=>0,'in_progress'=>0,'completed'=>0,'abnormal'=>0];
try {
    $row = $conn->query("
        SELECT
            SUM(status='pending') AS pending,
            SUM(status='collected') AS collected,
            SUM(status='in_progress') AS in_progress,
            SUM(status='completed') AS completed,
            SUM(status='completed' AND result_status='abnormal') AS abnormal
        FROM lab_requests WHERE DATE(created_at)=CURDATE()
    ")->fetch();
    foreach ($stats as $k=>$v) $stats[$k] = (int)($row[str_replace('_','',$k==='in_progress'?'in_progress':$k)] ?? $row[$k] ?? 0);
    $stats['pending']     = (int)($row['pending'] ?? 0);
    $stats['collected']   = (int)($row['collected'] ?? 0);
    $stats['in_progress'] = (int)($row['in_progress'] ?? 0);
    $stats['completed']   = (int)($row['completed'] ?? 0);
    $stats['abnormal']    = (int)($row['abnormal'] ?? 0);
} catch (Exception $e) {}

// Recent pending requests
$pending = [];
try {
    $pending = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency, lr.status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               TIME_FORMAT(lr.created_at,'%h:%i %p') AS requested_at,
               CONCAT(u.full_name) AS doctor_name
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        LEFT JOIN queue q ON q.id=lr.queue_id
        LEFT JOIN users u ON u.id=lr.doctor_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.status='pending'
        ORDER BY FIELD(lr.urgency,'STAT','Urgent','Routine'), lr.created_at ASC
        LIMIT 8
    ")->fetchAll();
} catch (Exception $e) {}

// Recently completed with results
$recent_results = [];
try {
    $recent_results = $conn->query("
        SELECT lr.id, lr.test_type, lr.result_status, lr.result_value,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIME_FORMAT(lr.result_at,'%h:%i %p') AS result_time
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.status='completed'
        ORDER BY lr.result_at DESC LIMIT 5
    ")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- STAT CARDS -->
<div class="stats-grid animate-2">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-inbox"></i></div>
        <div class="stat-value"><?php echo $stats['pending']; ?></div>
        <div class="stat-label">Pending Requests</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> Awaiting collection</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-icon"><i class="fas fa-vial"></i></div>
        <div class="stat-value"><?php echo $stats['collected']; ?></div>
        <div class="stat-label">Specimens Collected</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#0EA5E9;font-size:.5rem"></i> Ready for processing</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon"><i class="fas fa-microscope"></i></div>
        <div class="stat-value"><?php echo $stats['in_progress']; ?></div>
        <div class="stat-label">In Progress</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#8B5CF6;font-size:.5rem"></i> Currently processing</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-vials"></i></div>
        <div class="stat-value"><?php echo $stats['completed']; ?></div>
        <div class="stat-label">Completed Today</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> Results uploaded</div>
    </div>
</div>

<!-- TWO COLUMN -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">

    <!-- Pending Requests -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-inbox"></i> Pending Requests</div>
            <a href="lab_requests.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($pending)): ?>
                <div class="empty-state"><i class="fas fa-check-circle"></i><p>No pending requests</p></div>
            <?php else: foreach ($pending as $r):
                $uc = $r['urgency']==='STAT'?'badge-stat':($r['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                $pc = 'badge-regular';
                if ($r['priority']==='Emergency') $pc='badge-emergency';
                elseif ($r['priority']==='Senior') $pc='badge-senior';
                elseif ($r['priority']==='PWD')    $pc='badge-pwd';
                elseif ($r['priority']==='Pregnant') $pc='badge-pregnant';
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#10B981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas fa-flask"></i></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.875rem;color:#0F172A"><?php echo htmlspecialchars($r['test_type']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo htmlspecialchars($r['patient_name']); ?> · <?php echo htmlspecialchars($r['doctor_name']); ?></div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <span class="badge <?php echo $uc; ?>"><?php echo $r['urgency']; ?></span>
                    <div class="time-mono" style="margin-top:.2rem"><?php echo $r['requested_at']; ?></div>
                </div>
                <a href="lab_specimen.php?id=<?php echo $r['id']; ?>" class="btn btn-primary btn-xs" style="flex-shrink:0"><i class="fas fa-vial"></i></a>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- Recent Results -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-vials"></i> Recent Results</div>
            <a href="lab_results.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($recent_results)): ?>
                <div class="empty-state"><i class="fas fa-vials"></i><p>No results yet today</p></div>
            <?php else: foreach ($recent_results as $rr):
                $rc = $rr['result_status']==='abnormal'?'#DC2626':($rr['result_status']==='inconclusive'?'#D97706':'#059669');
                $rb = $rr['result_status']==='abnormal'?'rgba(220,38,38,.1)':($rr['result_status']==='inconclusive'?'rgba(245,158,11,.1)':'rgba(5,150,105,.1)');
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;justify-content:space-between;gap:.75rem">
                <div>
                    <div style="font-weight:700;font-size:.875rem;color:#0F172A"><?php echo htmlspecialchars($rr['test_type']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo htmlspecialchars($rr['patient_name']); ?></div>
                </div>
                <div style="text-align:right">
                    <span style="background:<?php echo $rb; ?>;color:<?php echo $rc; ?>;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><?php echo ucfirst($rr['result_status'] ?? 'normal'); ?></span>
                    <div class="time-mono" style="margin-top:.2rem"><?php echo $rr['result_time']; ?></div>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<!-- QUICK ACTIONS -->
<div class="panel animate-4">
    <div class="panel-header"><div class="panel-title"><i class="fas fa-bolt"></i> Quick Actions</div></div>
    <div class="panel-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
            <?php
            $actions = [
                ['lab_requests.php', 'fa-inbox',     'Incoming Requests',   'linear-gradient(135deg,#10B981,#059669)'],
                ['lab_specimen.php', 'fa-vial',      'Collect Specimen',    'linear-gradient(135deg,#0EA5E9,#3B82F6)'],
                ['lab_process.php',  'fa-microscope','Process Tests',       'linear-gradient(135deg,#8B5CF6,#6366F1)'],
                ['lab_results.php',  'fa-vials',     'Upload Results',      'linear-gradient(135deg,#F59E0B,#D97706)'],
            ];
            foreach ($actions as [$href,$icon,$label,$grad]):
            ?>
            <a href="<?php echo $href; ?>" style="display:flex;align-items:center;gap:1rem;padding:1.1rem 1.25rem;border:2px solid var(--border-color);border-radius:12px;text-decoration:none;color:var(--text-primary);font-weight:700;font-size:.9rem;transition:all .3s"
               onmouseover="this.style.borderColor='#10B981';this.style.transform='translateY(-3px)';this.style.boxShadow='0 8px 20px rgba(0,0,0,.1)'"
               onmouseout="this.style.borderColor='#E2E8F0';this.style.transform='';this.style.boxShadow=''">
                <div style="width:40px;height:40px;border-radius:10px;background:<?php echo $grad; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas <?php echo $icon; ?>"></i></div>
                <span><?php echo $label; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>