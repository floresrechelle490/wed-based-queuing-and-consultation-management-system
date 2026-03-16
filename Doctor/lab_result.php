<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Lab Results';
$page_subtitle = 'View and review patient laboratory results';
$current_page  = 'doctor_lab_results';

$doctor_id = $_SESSION['user_id'];

// ── Filters ───────────────────────────────────────────────────────────
$filter_date   = $_GET['date']   ?? date('Y-m-d');
$filter_status = $_GET['status'] ?? 'all';
$search        = trim($_GET['search'] ?? '');

$allowed_status = ['all','pending','completed'];
if (!in_array($filter_status, $allowed_status)) $filter_status = 'all';

// ── Fetch lab results ─────────────────────────────────────────────────
$lab_results = [];
try {
    $where = "DATE(lr.created_at)=:dt AND lr.doctor_id=:did";
    if ($filter_status !== 'all') $where .= " AND lr.status=:st";
    if ($search) $where .= " AND (p.first_name LIKE :s OR p.last_name LIKE :s2 OR lr.test_type LIKE :s3)";

    $sql = "
        SELECT lr.id, lr.test_type, lr.urgency, lr.status, lr.notes,
               lr.result_value, lr.result_status, lr.result_notes,
               TIME_FORMAT(lr.created_at,'%h:%i %p') AS requested_at,
               TIME_FORMAT(lr.updated_at,'%h:%i %p') AS resulted_at,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        JOIN queue q ON q.id=lr.queue_id
        WHERE {$where}
        ORDER BY FIELD(lr.urgency,'STAT','Urgent','Routine'), lr.created_at DESC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bindValue(':dt', $filter_date);
    $stmt->bindValue(':did', $doctor_id);
    if ($filter_status !== 'all') $stmt->bindValue(':st', $filter_status);
    if ($search) {
        $stmt->bindValue(':s',  "%{$search}%");
        $stmt->bindValue(':s2', "%{$search}%");
        $stmt->bindValue(':s3', "%{$search}%");
    }
    $stmt->execute();
    $lab_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// ── Summary counts ────────────────────────────────────────────────────
$summary = ['total'=>0,'pending'=>0,'completed'=>0,'abnormal'=>0];
try {
    $sc = $conn->prepare("
        SELECT status, result_status, COUNT(*) AS cnt
        FROM lab_requests WHERE DATE(created_at)=:dt AND doctor_id=:did
        GROUP BY status, result_status
    ");
    $sc->execute([':dt'=>$filter_date,':did'=>$doctor_id]);
    foreach ($sc->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $summary['total']    += (int)$row['cnt'];
        if ($row['status']==='pending')   $summary['pending']   += (int)$row['cnt'];
        if ($row['status']==='completed') $summary['completed'] += (int)$row['cnt'];
        if ($row['result_status']==='abnormal') $summary['abnormal'] += (int)$row['cnt'];
    }
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- ══ SUMMARY STATS ══ -->
<div class="stats-grid animate-2" style="grid-template-columns:repeat(4,1fr)">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-flask"></i></div>
        <div class="stat-value"><?php echo $summary['total']; ?></div>
        <div class="stat-label">Total Requested</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon"><i class="fas fa-clock"></i></div>
        <div class="stat-value"><?php echo $summary['pending']; ?></div>
        <div class="stat-label">Pending Results</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?php echo $summary['completed']; ?></div>
        <div class="stat-label">Results Available</div>
    </div>
    <div class="stat-card danger">
        <div class="stat-icon"><i class="fas fa-triangle-exclamation"></i></div>
        <div class="stat-value"><?php echo $summary['abnormal']; ?></div>
        <div class="stat-label">Abnormal Results</div>
    </div>
</div>

<!-- ══ FILTER BAR ══ -->
<div class="panel animate-3" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <form method="GET" action="lab_result.php" style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:180px;margin-bottom:0">
                <label class="form-label" style="font-size:.8rem"><i class="fas fa-calendar"></i> Date</label>
                <input type="date" name="date" class="form-input" style="padding:.625rem .875rem;font-size:.875rem" value="<?php echo htmlspecialchars($filter_date); ?>">
            </div>
            <div class="form-group" style="min-width:160px;margin-bottom:0">
                <label class="form-label" style="font-size:.8rem"><i class="fas fa-filter"></i> Status</label>
                <select name="status" class="form-select" style="padding:.625rem .875rem;font-size:.875rem">
                    <option value="all"      <?php echo $filter_status==='all'      ?'selected':''; ?>>All Results</option>
                    <option value="pending"  <?php echo $filter_status==='pending'  ?'selected':''; ?>>Pending</option>
                    <option value="completed"<?php echo $filter_status==='completed'?'selected':''; ?>>Completed</option>
                </select>
            </div>
            <div class="form-group" style="flex:2;min-width:200px;margin-bottom:0">
                <label class="form-label" style="font-size:.8rem"><i class="fas fa-search"></i> Search</label>
                <input type="text" name="search" class="form-input" style="padding:.625rem .875rem;font-size:.875rem" placeholder="Patient name or test type..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <button type="submit" class="btn btn-primary" style="padding:.65rem 1.5rem"><i class="fas fa-search"></i> Filter</button>
            <a href="lab_result.php" class="btn btn-secondary" style="padding:.65rem 1.25rem"><i class="fas fa-rotate-left"></i> Reset</a>
        </form>
    </div>
</div>

<!-- ══ RESULTS ══ -->
<div class="animate-4">
    <?php if (empty($lab_results)): ?>
        <div class="panel"><div class="empty-state"><i class="fas fa-vials"></i><p>No lab results found for the selected filters</p></div></div>
    <?php else: ?>

    <!-- Group by patient -->
    <?php
    $grouped = [];
    foreach ($lab_results as $r) {
        $grouped[$r['patient_name']][] = $r;
    }
    foreach ($grouped as $patientName => $results):
        $first = $results[0];
        $avatarBg = $first['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)';
        $nameParts = explode(', ',$patientName,2);
        $initials  = strtoupper(substr($nameParts[0],0,1).(isset($nameParts[1])?substr($nameParts[1],0,1):''));
        $pc='badge-regular';
        if($first['priority']==='Emergency')$pc='badge-emergency';
        elseif($first['priority']==='Senior')$pc='badge-senior';
        elseif($first['priority']==='Pregnant')$pc='badge-pregnant';
        elseif($first['priority']==='PWD')$pc='badge-pwd';
    ?>
    <div class="panel" style="margin-bottom:1.25rem">
        <!-- Patient Header -->
        <div class="panel-header">
            <div style="display:flex;align-items:center;gap:.875rem">
                <div style="width:42px;height:42px;border-radius:11px;background:<?php echo $avatarBg; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:.9rem;flex-shrink:0"><?php echo $initials; ?></div>
                <div>
                    <div style="font-weight:700;color:#0F172A"><?php echo htmlspecialchars($patientName); ?></div>
                    <div style="font-size:.78rem;color:#64748B"><?php echo $first['age']; ?> yrs · <?php echo htmlspecialchars($first['sex']); ?> · <span class="badge <?php echo $pc; ?>" style="font-size:.65rem;padding:.1rem .45rem"><?php echo htmlspecialchars($first['priority']); ?></span></div>
                </div>
            </div>
            <div style="font-family:'JetBrains Mono',monospace;font-weight:700;font-size:.85rem;background:linear-gradient(135deg,#0EA5E9,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent"><?php echo htmlspecialchars($first['queue_number']); ?></div>
        </div>

        <!-- Test Results -->
        <div class="panel-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem">
            <?php foreach ($results as $r):
                $isCompleted = $r['status']==='completed';
                $isAbnormal  = $r['result_status']==='abnormal';
                $isStat      = $r['urgency']==='STAT';
                $isUrgent    = $r['urgency']==='Urgent';
                $borderColor = $isAbnormal?'#FCA5A5':($isCompleted?'#6EE7B7':'#E2E8F0');
                $bg          = $isAbnormal?'rgba(254,226,226,.4)':($isCompleted?'rgba(209,250,229,.3)':'#fff');
            ?>
            <div class="lab-result-card" style="border-color:<?php echo $borderColor; ?>;background:<?php echo $bg; ?>">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem;margin-bottom:.75rem">
                    <div style="font-weight:700;font-size:.9rem;color:#0F172A;flex:1"><?php echo htmlspecialchars($r['test_type']); ?></div>
                    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:.25rem">
                        <?php if ($isStat): ?><span class="badge badge-stat">STAT</span><?php elseif($isUrgent): ?><span class="badge badge-urgent">Urgent</span><?php else: ?><span class="badge badge-routine">Routine</span><?php endif; ?>
                        <?php if ($isCompleted): ?>
                        <span style="background:<?php echo $isAbnormal?'rgba(220,38,38,.1)':'rgba(5,150,105,.1)'; ?>;color:<?php echo $isAbnormal?'#DC2626':'#059669'; ?>;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700">
                            <i class="fas fa-<?php echo $isAbnormal?'triangle-exclamation':'check-circle'; ?>"></i>
                            <?php echo $isAbnormal?'Abnormal':'Normal'; ?>
                        </span>
                        <?php else: ?>
                        <span class="badge badge-pending"><i class="fas fa-clock"></i> Pending</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($isCompleted && $r['result_value']): ?>
                <div style="background:#F8FAFC;border-radius:8px;padding:.75rem;margin-bottom:.625rem">
                    <div style="font-size:.7rem;font-weight:700;color:#64748B;text-transform:uppercase;margin-bottom:.35rem">Result</div>
                    <div style="font-size:1.1rem;font-weight:800;font-family:'JetBrains Mono',monospace;color:<?php echo $isAbnormal?'#DC2626':'#0F172A'; ?>"><?php echo htmlspecialchars($r['result_value']); ?></div>
                    <?php if ($r['result_notes']): ?><div style="font-size:.78rem;color:#475569;margin-top:.3rem"><?php echo htmlspecialchars($r['result_notes']); ?></div><?php endif; ?>
                </div>
                <?php elseif (!$isCompleted): ?>
                <div style="background:#FFF7ED;border-radius:8px;padding:.625rem;margin-bottom:.625rem;font-size:.8rem;color:#92400E;font-weight:600">
                    <i class="fas fa-hourglass-half"></i> Awaiting result from laboratory
                </div>
                <?php endif; ?>

                <div style="display:flex;justify-content:space-between;font-size:.72rem;color:#94A3B8;font-family:'JetBrains Mono',monospace">
                    <span><i class="fas fa-clock"></i> Requested: <?php echo htmlspecialchars($r['requested_at']); ?></span>
                    <?php if ($isCompleted): ?><span><i class="fas fa-check"></i> Result: <?php echo htmlspecialchars($r['resulted_at']); ?></span><?php endif; ?>
                </div>

                <?php if ($r['notes']): ?><div style="font-size:.75rem;color:#64748B;margin-top:.5rem;padding-top:.5rem;border-top:1px solid #F1F5F9"><i class="fas fa-sticky-note"></i> <?php echo htmlspecialchars($r['notes']); ?></div><?php endif; ?>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>