<?php
require_once __DIR__ . '/auth_pharmacy.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Incoming Prescriptions';
$page_subtitle = 'View all e-prescriptions sent by doctors';
$current_page  = 'pharmacy_prescriptions';

$filter = $_GET['filter'] ?? 'active';
$search = trim($_GET['search'] ?? '');

$where = "WHERE DATE(pr.created_at)=CURDATE()";
if(in_array($filter,['active','dispensed','cancelled'])) $where .= " AND pr.status='$filter'";
if($search){$s=$conn->quote('%'.$search.'%');$where .= " AND (p.last_name LIKE $s OR p.first_name LIKE $s OR q.queue_number LIKE $s)";}

$rxs = [];
try {
    $rxs = $conn->query("
        SELECT pr.id, pr.status, pr.notes,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               u.full_name AS doctor_name,
               TIME_FORMAT(pr.created_at,'%h:%i %p') AS rx_time,
               TIME_FORMAT(pr.dispensed_at,'%h:%i %p') AS dispensed_time,
               COUNT(pi.id) AS item_count
        FROM prescriptions pr
        JOIN patients p ON p.id=pr.patient_id
        LEFT JOIN queue q ON q.id=pr.queue_id
        LEFT JOIN users u ON u.id=pr.doctor_id
        LEFT JOIN prescription_items pi ON pi.prescription_id=pr.id
        $where GROUP BY pr.id
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), pr.created_at ASC
    ")->fetchAll();
} catch(Exception $e){}

$counts = ['active'=>0,'dispensed'=>0,'cancelled'=>0];
try {
    foreach($conn->query("SELECT status,COUNT(*) AS c FROM prescriptions WHERE DATE(created_at)=CURDATE() GROUP BY status")->fetchAll() as $r)
        if(isset($counts[$r['status']])) $counts[$r['status']] = (int)$r['c'];
} catch(Exception $e){}

require_once __DIR__ . '/header.php';
?>
<!-- Filter tabs -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;justify-content:space-between">
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <?php foreach(['active'=>'Active','dispensed'=>'Dispensed','cancelled'=>'Cancelled'] as $k=>$l):
                    $a=$filter===$k; ?>
                <a href="?filter=<?php echo $k; ?>" class="btn <?php echo $a?'btn-primary':'btn-secondary'; ?> btn-sm">
                    <?php echo $l; ?> <span style="background:<?php echo $a?'rgba(255,255,255,.3)':'var(--border-color)'; ?>;color:<?php echo $a?'#fff':'var(--text-muted)'; ?>;padding:.1rem .5rem;border-radius:12px;font-size:.7rem;font-weight:700"><?php echo $counts[$k]; ?></span>
                </a>
                <?php endforeach; ?>
            </div>
            <form method="GET" style="display:flex;gap:.5rem">
                <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search patient or queue #..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:240px">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                <?php if($search): ?><a href="?filter=<?php echo $filter; ?>" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i></a><?php endif; ?>
            </form>
        </div>
    </div>
</div>

<div class="panel animate-3">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-prescription"></i> <?php echo ucfirst($filter); ?> Prescriptions (<?php echo count($rxs); ?>)</div>
    </div>
    <?php if(empty($rxs)): ?>
        <div class="empty-state"><i class="fas fa-prescription"></i><p>No <?php echo $filter; ?> prescriptions today</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>Queue #</th><th>Patient</th><th>Doctor</th><th>Items</th><th>Notes</th><th>Time</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach($rxs as $r):
                $pc='badge-regular';
                if($r['priority']==='Emergency') $pc='badge-emergency';
                elseif($r['priority']==='Senior') $pc='badge-senior';
                elseif($r['priority']==='PWD') $pc='badge-pwd';
                elseif($r['priority']==='Pregnant') $pc='badge-pregnant';
            ?>
            <tr>
                <td><span class="queue-number"><?php echo htmlspecialchars($r['queue_number']??'—'); ?></span></td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['age']; ?> yrs · <?php echo $r['sex']; ?></div>
                    <span class="badge <?php echo $pc; ?>" style="margin-top:.25rem"><?php echo $r['priority']; ?></span>
                </td>
                <td style="font-size:.875rem">Dr. <?php echo htmlspecialchars($r['doctor_name']); ?></td>
                <td><span style="background:rgba(14,165,233,.1);color:#0284C7;padding:.3rem .75rem;border-radius:20px;font-size:.75rem;font-weight:700"><?php echo $r['item_count']; ?> item(s)</span></td>
                <td style="font-size:.8rem;color:#64748B;max-width:150px"><?php echo htmlspecialchars(substr($r['notes']??'—',0,40)); ?></td>
                <td><span class="time-mono"><?php echo $r['rx_time']; ?></span></td>
                <td><span class="badge badge-<?php echo $r['status']; ?>"><?php echo ucfirst($r['status']); ?></span></td>
                <td>
                    <?php if($r['status']==='active'): ?>
                    <a href="pharmacy_dispense.php?id=<?php echo $r['id']; ?>" class="btn btn-primary btn-xs"><i class="fas fa-pills"></i> Dispense</a>
                    <?php else: ?>
                    <a href="pharmacy_dispense.php?id=<?php echo $r['id']; ?>" class="btn btn-secondary btn-xs"><i class="fas fa-eye"></i> View</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>