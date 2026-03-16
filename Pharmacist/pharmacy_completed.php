<?php
require_once __DIR__ . '/auth_pharmacy.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Completed Prescriptions';
$page_subtitle = 'All dispensed prescriptions for today';
$current_page  = 'pharmacy_completed';

$search = trim($_GET['search'] ?? '');
$date   = $_GET['date'] ?? date('Y-m-d');

$where = "WHERE DATE(pr.created_at)='$date'  AND pr.status='dispensed'";
if($search){$s=$conn->quote('%'.$search.'%');$where .= " AND (p.last_name LIKE $s OR p.first_name LIKE $s OR q.queue_number LIKE $s)";}

$rxs = [];
try {
    $rxs = $conn->query("
        SELECT pr.id, pr.counseling_notes, pr.dispensed_at,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               u.full_name AS doctor_name,
               ud.full_name AS dispensed_by_name,
               TIME_FORMAT(pr.created_at,'%h:%i %p') AS rx_time,
               TIME_FORMAT(pr.dispensed_at,'%h:%i %p') AS dispensed_time,
               COUNT(pi.id) AS item_count
        FROM prescriptions pr
        JOIN patients p ON p.id=pr.patient_id
        LEFT JOIN queue q ON q.id=pr.queue_id
        LEFT JOIN users u ON u.id=pr.doctor_id
        LEFT JOIN users ud ON ud.id=pr.dispensed_by
        LEFT JOIN prescription_items pi ON pi.prescription_id=pr.id
        $where GROUP BY pr.id
        ORDER BY pr.dispensed_at DESC
    ")->fetchAll();
} catch(Exception $e){}

require_once __DIR__ . '/header.php';
?>
<!-- Search + Date filter -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <form method="GET" style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
            <div style="display:flex;align-items:center;gap:.5rem">
                <label style="font-weight:600;font-size:.875rem;white-space:nowrap">Date:</label>
                <input type="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="form-input" style="padding:.5rem .875rem;font-size:.875rem">
            </div>
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search patient or queue #..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;flex:1;min-width:200px">
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Search</button>
            <?php if($search || $date !== date('Y-m-d')): ?>
            <a href="pharmacy_completed.php" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i> Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Stats -->
<div class="stats-grid animate-2" style="grid-template-columns:repeat(3,1fr);margin-bottom:1.5rem">
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?php echo count($rxs); ?></div>
        <div class="stat-label">Prescriptions Dispensed</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-pills"></i></div>
        <div class="stat-value"><?php echo array_sum(array_column($rxs,'item_count')); ?></div>
        <div class="stat-label">Total Medicine Items</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div class="stat-value"><?php echo count(array_unique(array_column($rxs,'patient_name'))); ?></div>
        <div class="stat-label">Unique Patients</div>
    </div>
</div>

<!-- Completed Table -->
<div class="panel animate-3">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-check-circle"></i> Dispensed Prescriptions (<?php echo count($rxs); ?>)</div>
    </div>
    <?php if(empty($rxs)): ?>
        <div class="empty-state"><i class="fas fa-pills"></i><p>No completed prescriptions for this date</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>Queue #</th><th>Patient</th><th>Doctor</th><th>Items</th><th>Counseling Notes</th><th>Rx Time</th><th>Dispensed</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach($rxs as $r):
                // Get items for this prescription
                $rx_items = [];
                try { $rx_items = $conn->query("SELECT medicine_name, dosage, frequency FROM prescription_items WHERE prescription_id=".(int)$r['id'])->fetchAll(); } catch(Exception $e){}
            ?>
            <tr>
                <td><span class="queue-number"><?php echo htmlspecialchars($r['queue_number']??'—'); ?></span></td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['age']; ?> yrs · <?php echo $r['sex']; ?></div>
                </td>
                <td style="font-size:.875rem">Dr. <?php echo htmlspecialchars($r['doctor_name']); ?></td>
                <td>
                    <div style="font-size:.8rem">
                        <?php foreach($rx_items as $item): ?>
                        <div style="margin-bottom:.2rem"><i class="fas fa-capsules" style="color:#0EA5E9;font-size:.7rem"></i> <?php echo htmlspecialchars($item['medicine_name']); ?><?php if($item['dosage']): ?> <span style="color:#64748B"><?php echo htmlspecialchars($item['dosage']); ?></span><?php endif; ?></div>
                        <?php endforeach; ?>
                    </div>
                </td>
                <td style="font-size:.8rem;color:#64748B;max-width:180px"><?php echo htmlspecialchars(substr($r['counseling_notes']??'—',0,60)); ?></td>
                <td><span class="time-mono"><?php echo $r['rx_time']; ?></span></td>
                <td><span class="time-mono"><?php echo $r['dispensed_time']; ?></span></td>
                <td style="font-size:.8rem;color:#475569"><?php echo htmlspecialchars($r['dispensed_by_name']??'—'); ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>