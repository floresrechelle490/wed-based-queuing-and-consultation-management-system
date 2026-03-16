<?php
require_once __DIR__ . '/auth_nurse.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Treatment Queue';
$page_subtitle = 'Patients waiting for treatment procedures';
$current_page  = 'nurse_queue';

$filter = $_GET['filter'] ?? 'treatment';
$search = trim($_GET['search'] ?? '');

$where = "WHERE DATE(q.created_at)=CURDATE()";
if ($filter === 'treatment') $where .= " AND q.status='treatment'";
elseif ($filter === 'done')  $where .= " AND q.status IN ('done','pharmacy','doctor')";
else                         $where .= " AND q.status NOT IN ('waiting','vitals','cancelled')";

if ($search) {
    $s = $conn->quote('%'.$search.'%');
    $where .= " AND (p.last_name LIKE $s OR p.first_name LIKE $s OR q.queue_number LIKE $s)";
}

$patients = [];
try {
    $patients = $conn->query("
        SELECT q.id, q.queue_number, q.priority, q.status,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS arrived_at,
               v.reason,
               vs.blood_pressure, vs.heart_rate, vs.temperature,
               c.diagnosis
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
        LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.taken_at)=CURDATE()
        LEFT JOIN consultations c ON c.queue_id=q.id
        $where
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), q.updated_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

// Counts
$counts = ['treatment'=>0,'all'=>0,'done'=>0];
try {
    $rows = $conn->query("SELECT status, COUNT(*) AS cnt FROM queue WHERE DATE(created_at)=CURDATE() GROUP BY status")->fetchAll();
    foreach ($rows as $r) {
        if ($r['status']==='treatment') $counts['treatment'] += (int)$r['cnt'];
        if (in_array($r['status'],['done','pharmacy','doctor'])) $counts['done'] += (int)$r['cnt'];
        if (!in_array($r['status'],['waiting','vitals','cancelled'])) $counts['all'] += (int)$r['cnt'];
    }
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- FILTER TABS -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;justify-content:space-between">
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <?php foreach (['treatment'=>'Awaiting Treatment','all'=>'All Active','done'=>'Completed'] as $key=>$label):
                    $active = $filter===$key; ?>
                <a href="?filter=<?php echo $key; ?>" class="btn <?php echo $active?'btn-primary':'btn-secondary'; ?> btn-sm">
                    <?php echo $label; ?>
                    <span style="background:<?php echo $active?'rgba(255,255,255,.3)':'var(--border-color)'; ?>;color:<?php echo $active?'#fff':'var(--text-muted)'; ?>;padding:.1rem .5rem;border-radius:12px;font-size:.7rem;font-weight:700"><?php echo $counts[$key]; ?></span>
                </a>
                <?php endforeach; ?>
            </div>
            <form method="GET" style="display:flex;gap:.5rem">
                <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search patient or queue #..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:240px">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                <?php if ($search): ?><a href="?filter=<?php echo $filter; ?>" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i></a><?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- QUEUE TABLE -->
<div class="panel animate-3">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-list-ol"></i> <?php echo $filter==='treatment'?'Awaiting Treatment':($filter==='done'?'Completed':'All Active'); ?> (<?php echo count($patients); ?>)</div>
    </div>
    <?php if (empty($patients)): ?>
        <div class="empty-state"><i class="fas fa-user-clock"></i><p>No patients found</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Queue #</th>
                    <th>Patient</th>
                    <th>Priority</th>
                    <th>Vitals</th>
                    <th>Diagnosis</th>
                    <th>Arrived</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($patients as $q):
                $pc = 'badge-regular';
                if ($q['priority']==='Emergency') $pc='badge-emergency';
                elseif ($q['priority']==='Senior')    $pc='badge-senior';
                elseif ($q['priority']==='PWD')       $pc='badge-pwd';
                elseif ($q['priority']==='Pregnant')  $pc='badge-pregnant';
            ?>
            <tr>
                <td><span class="queue-number"><?php echo htmlspecialchars($q['queue_number']); ?></span></td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($q['name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $q['age']; ?> yrs · <?php echo $q['sex']; ?></div>
                </td>
                <td><span class="badge <?php echo $pc; ?>"><?php echo $q['priority']; ?></span></td>
                <td>
                    <div style="font-size:.75rem;color:#475569">
                        <?php if ($q['blood_pressure']): ?><span style="margin-right:.4rem"><i class="fas fa-heart" style="color:#EF4444"></i> <?php echo $q['blood_pressure']; ?></span><?php endif; ?>
                        <?php if ($q['temperature']): ?><span><i class="fas fa-thermometer-half" style="color:#F59E0B"></i> <?php echo $q['temperature']; ?>°C</span><?php endif; ?>
                    </div>
                </td>
                <td style="font-size:.8rem;color:#475569;max-width:180px">
                    <?php echo htmlspecialchars(substr($q['diagnosis']??'No diagnosis',0,50)); ?>
                </td>
                <td><span class="time-mono"><?php echo $q['arrived_at']; ?></span></td>
                <td><span class="badge badge-<?php echo $q['status']; ?>"><?php echo ucfirst($q['status']); ?></span></td>
                <td>
                    <div style="display:flex;gap:.4rem">
                        <?php if ($q['status']==='treatment'): ?>
                        <a href="nurse_treatment.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-primary btn-xs"><i class="fas fa-notes-medical"></i> Treat</a>
                        <a href="nurse_routing.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-secondary btn-xs"><i class="fas fa-share-nodes"></i></a>
                        <?php else: ?>
                        <a href="nurse_treatment.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-secondary btn-xs"><i class="fas fa-eye"></i> View</a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>