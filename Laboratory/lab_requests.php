<?php
require_once __DIR__ . '/auth_lab.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Incoming Lab Requests';
$page_subtitle = 'View and manage all laboratory test requests from doctors';
$current_page  = 'lab_requests';

$filter = $_GET['filter'] ?? 'pending';
$search = trim($_GET['search'] ?? '');

$where = "WHERE DATE(lr.created_at)=CURDATE()";
if (in_array($filter, ['pending','collected','in_progress','completed','cancelled'])) {
    $where .= " AND lr.status='" . $filter . "'";
}
if ($search) {
    $s = $conn->quote('%' . $search . '%');
    $where .= " AND (p.last_name LIKE $s OR p.first_name LIKE $s OR lr.test_type LIKE $s OR q.queue_number LIKE $s)";
}

$requests = [];
try {
    $requests = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency, lr.status, lr.notes,
               lr.collected_at, lr.result_status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               TIME_FORMAT(lr.created_at,'%h:%i %p') AS requested_at,
               u.full_name AS doctor_name
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        LEFT JOIN queue q ON q.id=lr.queue_id
        LEFT JOIN users u ON u.id=lr.doctor_id
        $where
        ORDER BY FIELD(lr.urgency,'STAT','Urgent','Routine'), lr.created_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

// Counts per filter
$counts = ['pending'=>0,'collected'=>0,'in_progress'=>0,'completed'=>0,'cancelled'=>0];
try {
    $rows = $conn->query("SELECT status, COUNT(*) AS cnt FROM lab_requests WHERE DATE(created_at)=CURDATE() GROUP BY status")->fetchAll();
    foreach ($rows as $r) if (isset($counts[$r['status']])) $counts[$r['status']] = (int)$r['cnt'];
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- FILTER TABS -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;justify-content:space-between">
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <?php
                $tabs = ['pending'=>'Pending','collected'=>'Collected','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
                foreach ($tabs as $key=>$label):
                    $active = $filter===$key;
                    $color = $active?'btn-primary':'btn-secondary';
                ?>
                <a href="?filter=<?php echo $key; ?>" class="btn <?php echo $color; ?> btn-sm">
                    <?php echo $label; ?>
                    <span style="background:<?php echo $active?'rgba(255,255,255,.3)':'var(--border-color)'; ?>;color:<?php echo $active?'#fff':'var(--text-muted)'; ?>;padding:.1rem .5rem;border-radius:12px;font-size:.7rem;font-weight:700"><?php echo $counts[$key]; ?></span>
                </a>
                <?php endforeach; ?>
            </div>
            <form method="GET" style="display:flex;gap:.5rem">
                <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search patient or test..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:250px">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                <?php if ($search): ?><a href="?filter=<?php echo $filter; ?>" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i></a><?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- REQUESTS TABLE -->
<div class="panel animate-3">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-inbox"></i> <?php echo ucfirst(str_replace('_',' ',$filter)); ?> Requests (<?php echo count($requests); ?>)</div>
    </div>
    <?php if (empty($requests)): ?>
        <div class="empty-state"><i class="fas fa-flask"></i><p>No <?php echo str_replace('_',' ',$filter); ?> requests today</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Queue #</th>
                    <th>Patient</th>
                    <th>Test</th>
                    <th>Urgency</th>
                    <th>Doctor</th>
                    <th>Requested</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r):
                $uc = $r['urgency']==='STAT'?'badge-stat':($r['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                $sc = 'badge-' . str_replace(' ','_',$r['status']);
            ?>
            <tr>
                <td><span class="queue-number"><?php echo htmlspecialchars($r['queue_number'] ?? '—'); ?></span></td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $r['age']; ?> yrs · <?php echo htmlspecialchars($r['sex']); ?></div>
                </td>
                <td>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['test_type']); ?></div>
                    <?php if ($r['notes']): ?><div style="font-size:.75rem;color:#64748B"><?php echo htmlspecialchars(substr($r['notes'],0,40)); ?>...</div><?php endif; ?>
                </td>
                <td><span class="badge <?php echo $uc; ?>"><?php echo $r['urgency']; ?></span></td>
                <td style="font-size:.875rem;color:#475569"><?php echo htmlspecialchars($r['doctor_name']); ?></td>
                <td><span class="time-mono"><?php echo $r['requested_at']; ?></span></td>
                <td><span class="badge <?php echo $sc; ?>"><?php echo str_replace('_',' ',ucfirst($r['status'])); ?></span></td>
                <td>
                    <div style="display:flex;gap:.4rem">
                        <?php if ($r['status']==='pending'): ?>
                            <a href="lab_specimen.php?id=<?php echo $r['id']; ?>" class="btn btn-primary btn-xs"><i class="fas fa-vial"></i> Collect</a>
                        <?php elseif ($r['status']==='collected'): ?>
                            <a href="lab_process.php?id=<?php echo $r['id']; ?>" class="btn btn-purple btn-xs"><i class="fas fa-microscope"></i> Process</a>
                        <?php elseif ($r['status']==='in_progress'): ?>
                            <a href="lab_results.php?id=<?php echo $r['id']; ?>" class="btn btn-warning btn-xs"><i class="fas fa-upload"></i> Upload</a>
                        <?php elseif ($r['status']==='completed'): ?>
                            <a href="lab_results.php?id=<?php echo $r['id']; ?>" class="btn btn-secondary btn-xs"><i class="fas fa-eye"></i> View</a>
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