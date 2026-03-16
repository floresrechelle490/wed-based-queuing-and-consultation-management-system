<?php
require_once __DIR__ . '/auth_pharmacy.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Pharmacy Dashboard';
$page_subtitle = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 18 ? 'afternoon' : 'evening')) . ', ' . htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? '')[0] ?? '');
$current_page  = 'pharmacy_dashboard';
$pharm_id      = $_SESSION['user_id'];

$stats = ['active'=>0,'dispensed'=>0,'cancelled'=>0,'items'=>0];
try {
    $row = $conn->query("SELECT SUM(status='active') AS active, SUM(status='dispensed') AS dispensed, SUM(status='cancelled') AS cancelled FROM prescriptions WHERE DATE(created_at)=CURDATE()")->fetch();
    $stats['active']    = (int)($row['active'] ?? 0);
    $stats['dispensed'] = (int)($row['dispensed'] ?? 0);
    $stats['cancelled'] = (int)($row['cancelled'] ?? 0);
    $stats['items']     = (int)$conn->query("SELECT COUNT(*) FROM prescription_items pi JOIN prescriptions p ON p.id=pi.prescription_id WHERE DATE(p.created_at)=CURDATE() AND p.status='dispensed'")->fetchColumn();
} catch(Exception $e){}

// Incoming active prescriptions
$incoming = [];
try {
    $incoming = $conn->query("
        SELECT pr.id, pr.status, pr.notes,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               u.full_name AS doctor_name,
               TIME_FORMAT(pr.created_at,'%h:%i %p') AS rx_time,
               COUNT(pi.id) AS item_count
        FROM prescriptions pr
        JOIN patients p ON p.id=pr.patient_id
        LEFT JOIN queue q ON q.id=pr.queue_id
        LEFT JOIN users u ON u.id=pr.doctor_id
        LEFT JOIN prescription_items pi ON pi.prescription_id=pr.id
        WHERE DATE(pr.created_at)=CURDATE() AND pr.status='active'
        GROUP BY pr.id
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), pr.created_at ASC
        LIMIT 6
    ")->fetchAll();
} catch(Exception $e){}

// Recent dispensed
$recent = [];
try {
    $recent = $conn->query("
        SELECT pr.id, TIME_FORMAT(pr.dispensed_at,'%h:%i %p') AS dispensed_time,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               COUNT(pi.id) AS item_count
        FROM prescriptions pr
        JOIN patients p ON p.id=pr.patient_id
        LEFT JOIN prescription_items pi ON pi.prescription_id=pr.id
        WHERE DATE(pr.created_at)=CURDATE() AND pr.status='dispensed'
        GROUP BY pr.id
        ORDER BY pr.dispensed_at DESC LIMIT 5
    ")->fetchAll();
} catch(Exception $e){}

require_once __DIR__ . '/header.php';
?>
<div class="stats-grid animate-2">
    <div class="stat-card warning">
        <div class="stat-icon"><i class="fas fa-prescription"></i></div>
        <div class="stat-value"><?php echo $stats['active']; ?></div>
        <div class="stat-label">Incoming Prescriptions</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> Awaiting dispensing</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?php echo $stats['dispensed']; ?></div>
        <div class="stat-label">Dispensed Today</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> Completed prescriptions</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-pills"></i></div>
        <div class="stat-value"><?php echo $stats['items']; ?></div>
        <div class="stat-label">Medicine Items Given</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#0EA5E9;font-size:.5rem"></i> Total items dispensed</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon"><i class="fas fa-ban"></i></div>
        <div class="stat-value"><?php echo $stats['cancelled']; ?></div>
        <div class="stat-label">Cancelled</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#8B5CF6;font-size:.5rem"></i> Cancelled today</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">
    <!-- Incoming -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-prescription"></i> Incoming Prescriptions</div>
            <a href="pharmacy_prescriptions.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if(empty($incoming)): ?>
                <div class="empty-state"><i class="fas fa-prescription"></i><p>No incoming prescriptions</p></div>
            <?php else: foreach($incoming as $r):
                $pc='badge-regular';
                if($r['priority']==='Emergency') $pc='badge-emergency';
                elseif($r['priority']==='Senior') $pc='badge-senior';
                elseif($r['priority']==='PWD') $pc='badge-pwd';
                elseif($r['priority']==='Pregnant') $pc='badge-pregnant';
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:42px;height:42px;border-radius:11px;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas fa-prescription"></i></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['item_count']; ?> item(s) · Dr. <?php echo htmlspecialchars($r['doctor_name']); ?></div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <span class="badge <?php echo $pc; ?>"><?php echo $r['priority']; ?></span>
                    <div class="time-mono" style="margin-top:.2rem"><?php echo $r['rx_time']; ?></div>
                </div>
                <a href="pharmacy_dispense.php?id=<?php echo $r['id']; ?>" class="btn btn-primary btn-xs" style="flex-shrink:0"><i class="fas fa-pills"></i></a>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- Recently Dispensed -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-check-circle"></i> Recently Dispensed</div>
            <a href="pharmacy_completed.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if(empty($recent)): ?>
                <div class="empty-state"><i class="fas fa-pills"></i><p>No dispensed medicines yet</p></div>
            <?php else: foreach($recent as $r): ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;justify-content:space-between">
                <div>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['item_count']; ?> medicine item(s)</div>
                </div>
                <div style="text-align:right">
                    <span style="background:rgba(16,185,129,.1);color:#059669;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><i class="fas fa-check"></i> Dispensed</span>
                    <div class="time-mono" style="margin-top:.2rem"><?php echo $r['dispensed_time']; ?></div>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="panel animate-4">
    <div class="panel-header"><div class="panel-title"><i class="fas fa-bolt"></i> Quick Actions</div></div>
    <div class="panel-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
            <?php foreach([
                ['pharmacy_prescriptions.php','fa-prescription','Incoming Rx','linear-gradient(135deg,#F59E0B,#D97706)'],
                ['pharmacy_dispense.php','fa-pills','Dispense Medicines','linear-gradient(135deg,#0EA5E9,#3B82F6)'],
                ['pharmacy_completed.php','fa-check-circle','Completed','linear-gradient(135deg,#10B981,#059669)'],
            ] as [$href,$icon,$label,$grad]): ?>
            <a href="<?php echo $href; ?>" style="display:flex;align-items:center;gap:1rem;padding:1.1rem 1.25rem;border:2px solid var(--border-color);border-radius:12px;text-decoration:none;color:var(--text-primary);font-weight:700;font-size:.9rem;transition:all .3s"
               onmouseover="this.style.borderColor='#0EA5E9';this.style.transform='translateY(-3px)';this.style.boxShadow='0 8px 20px rgba(0,0,0,.1)'"
               onmouseout="this.style.borderColor='#E2E8F0';this.style.transform='';this.style.boxShadow=''">
                <div style="width:40px;height:40px;border-radius:10px;background:<?php echo $grad; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas <?php echo $icon; ?>"></i></div>
                <span><?php echo $label; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>