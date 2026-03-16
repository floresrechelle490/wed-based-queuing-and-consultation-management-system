<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Doctor Dashboard';
$page_subtitle = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 18 ? 'afternoon' : 'evening')) . ', Dr. ' . htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? '')[0] ?? '');
$current_page  = 'doctor_dashboard';

$doctor_id = $_SESSION['user_id'];

// ── Today's Stats ─────────────────────────────────────────────────────
$stats = ['waiting'=>0,'seen'=>0,'lab_pending'=>0,'prescriptions'=>0];
try {
    $ds = $conn->query("
        SELECT SUM(status='doctor') AS waiting,
               SUM(status IN ('done','pharmacy','treatment')) AS seen
        FROM queue WHERE DATE(created_at)=CURDATE()
    ")->fetch(PDO::FETCH_ASSOC);
    $stats['waiting'] = (int)($ds['waiting'] ?? 0);
    $stats['seen']    = (int)($ds['seen']    ?? 0);

    $stats['lab_pending'] = (int)$conn->query("
        SELECT COUNT(*) FROM lab_requests WHERE DATE(created_at)=CURDATE() AND status='pending' AND doctor_id={$doctor_id}
    ")->fetchColumn();

    $stats['prescriptions'] = (int)$conn->query("
        SELECT COUNT(*) FROM prescriptions WHERE DATE(created_at)=CURDATE() AND doctor_id={$doctor_id}
    ")->fetchColumn();
} catch (Exception $e) {}

// ── Patients currently with doctor ───────────────────────────────────
$active_patients = [];
try {
    $ap = $conn->query("
        SELECT q.id, q.queue_number, q.priority,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS called_at,
               v.reason
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
        WHERE DATE(q.created_at)=CURDATE() AND q.status='doctor'
        ORDER BY q.updated_at ASC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
    $active_patients = $ap;
} catch (Exception $e) {}

// ── Waiting queue count by priority ──────────────────────────────────
$priority_counts = ['Emergency'=>0,'Senior'=>0,'PWD'=>0,'Pregnant'=>0,'Regular'=>0];
try {
    $pc = $conn->query("
        SELECT priority, COUNT(*) AS cnt FROM queue
        WHERE DATE(created_at)=CURDATE() AND status='doctor'
        GROUP BY priority
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($pc as $row) {
        if (isset($priority_counts[$row['priority']])) $priority_counts[$row['priority']] = (int)$row['cnt'];
    }
} catch (Exception $e) {}

// ── Recent lab results (unread) ───────────────────────────────────────
$new_results = [];
try {
    $nr = $conn->query("
        SELECT lr.id, lr.test_type, lr.result_value, lr.result_status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIME_FORMAT(lr.updated_at,'%h:%i %p') AS result_time
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        WHERE DATE(lr.updated_at)=CURDATE() AND lr.status='completed' AND lr.doctor_id={$doctor_id}
        ORDER BY lr.updated_at DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
    $new_results = $nr;
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- ══ STAT CARDS ══ -->
<div class="stats-grid animate-2">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
        <div class="stat-value"><?php echo $stats['waiting']; ?></div>
        <div class="stat-label">Awaiting Consultation</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> Currently in doctor queue</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-user-check"></i></div>
        <div class="stat-value"><?php echo $stats['seen']; ?></div>
        <div class="stat-label">Patients Seen Today</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> Completed consultations</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon"><i class="fas fa-flask"></i></div>
        <div class="stat-value"><?php echo $stats['lab_pending']; ?></div>
        <div class="stat-label">Pending Lab Requests</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#8B5CF6;font-size:.5rem"></i> Awaiting results</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon"><i class="fas fa-prescription"></i></div>
        <div class="stat-value"><?php echo $stats['prescriptions']; ?></div>
        <div class="stat-label">Prescriptions Issued</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> Today's e-prescriptions</div>
    </div>
</div>

<!-- ══ TWO-COLUMN LAYOUT ══ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">

    <!-- Active Patients -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-user-doctor"></i> Patients In Consultation</div>
            <a href="doctor_queue.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View Queue</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($active_patients)): ?>
                <div class="empty-state"><i class="fas fa-user-clock"></i><p>No patients currently assigned</p></div>
            <?php else: ?>
            <?php foreach ($active_patients as $ap):
                $pc = 'badge-regular';
                if ($ap['priority']==='Emergency')$pc='badge-emergency';
                elseif($ap['priority']==='Senior') $pc='badge-senior';
                elseif($ap['priority']==='Pregnant')$pc='badge-pregnant';
                elseif($ap['priority']==='PWD')    $pc='badge-pwd';
            ?>
            <div style="padding:1rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:42px;height:42px;border-radius:11px;background:<?php echo $ap['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)'; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:.9rem;flex-shrink:0"><?php echo strtoupper(substr(explode(',',$ap['name'])[0]??'?',0,1).(substr(trim(explode(',',$ap['name'])[1]??'?'),0,1))); ?></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.9rem;color:#0F172A;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($ap['name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $ap['age']; ?> yrs · <?php echo htmlspecialchars($ap['sex']); ?></div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <span class="badge <?php echo $pc; ?>"><?php echo htmlspecialchars($ap['priority']); ?></span>
                    <div style="font-size:.7rem;color:#94A3B8;margin-top:.25rem;font-family:'JetBrains Mono',monospace"><?php echo htmlspecialchars($ap['queue_number']); ?></div>
                </div>
                <a href="doctor_consultation.php?queue_id=<?php echo $ap['id']; ?>" class="btn btn-primary btn-xs" style="flex-shrink:0"><i class="fas fa-stethoscope"></i></a>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Priority Breakdown + New Lab Results -->
    <div style="display:flex;flex-direction:column;gap:1.25rem">
        <!-- Priority breakdown -->
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-star"></i> Queue Priority Breakdown</div></div>
            <div class="panel-body" style="padding:1rem 1.5rem">
                <?php
                $pColors = ['Emergency'=>['#DC2626','rgba(220,38,38,.1)'],'Senior'=>['#D97706','rgba(245,158,11,.1)'],'PWD'=>['#059669','rgba(16,185,129,.1)'],'Pregnant'=>['#DB2777','rgba(236,72,153,.1)'],'Regular'=>['#0284C7','rgba(14,165,233,.1)']];
                $pIcons  = ['Emergency'=>'fa-bolt','Senior'=>'fa-star','PWD'=>'fa-wheelchair','Pregnant'=>'fa-heart','Regular'=>'fa-user'];
                foreach ($priority_counts as $pr => $cnt):
                    [$col,$bg] = $pColors[$pr];
                ?>
                <div style="display:flex;align-items:center;gap:.875rem;padding:.6rem 0;border-bottom:1px solid #F8FAFC">
                    <div style="width:32px;height:32px;border-radius:8px;background:<?php echo $bg; ?>;display:flex;align-items:center;justify-content:center;color:<?php echo $col; ?>;font-size:.875rem"><i class="fas <?php echo $pIcons[$pr]; ?>"></i></div>
                    <div style="flex:1;font-weight:600;font-size:.875rem;color:#334155"><?php echo $pr; ?></div>
                    <div style="font-weight:800;font-size:1.1rem;font-family:'Poppins',sans-serif;color:<?php echo $col; ?>"><?php echo $cnt; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- New lab results alert -->
        <?php if (!empty($new_results)): ?>
        <div class="panel" style="border-color:#C4B5FD">
            <div class="panel-header" style="background:linear-gradient(135deg,rgba(139,92,246,.06),rgba(99,102,241,.06))">
                <div class="panel-title" style="color:#7C3AED"><i class="fas fa-vials" style="color:#8B5CF6"></i> New Lab Results</div>
                <a href="lab_result.php" class="btn btn-xs btn-purple"><i class="fas fa-arrow-right"></i> View All</a>
            </div>
            <div class="panel-body" style="padding:0">
                <?php foreach ($new_results as $nr): ?>
                <div style="padding:.875rem 1.5rem;border-bottom:1px solid #F1F5F9;display:flex;align-items:center;justify-content:space-between;gap:.75rem">
                    <div>
                        <div style="font-weight:700;font-size:.875rem;color:#0F172A"><?php echo htmlspecialchars($nr['test_type']); ?></div>
                        <div style="font-size:.75rem;color:#64748B"><?php echo htmlspecialchars($nr['patient_name']); ?></div>
                    </div>
                    <div style="text-align:right">
                        <?php $rs=$nr['result_status']??'normal'; $rc=$rs==='abnormal'?'#DC2626':'#059669'; ?>
                        <span style="background:<?php echo $rs==='abnormal'?'rgba(220,38,38,.1)':'rgba(5,150,105,.1)'; ?>;color:<?php echo $rc; ?>;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><?php echo ucfirst($rs); ?></span>
                        <div class="time-mono" style="margin-top:.2rem"><?php echo htmlspecialchars($nr['result_time']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ══ QUICK ACTIONS ══ -->
<div class="panel animate-4">
    <div class="panel-header"><div class="panel-title"><i class="fas fa-bolt"></i> Quick Actions</div></div>
    <div class="panel-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
            <?php
            $actions = [
                ['doctor_queue.php',        'fa-list-ol',     'Patient Queue',     'linear-gradient(135deg,#0EA5E9,#3B82F6)'],
                ['doctor_consultation.php', 'fa-stethoscope', 'New Consultation',  'linear-gradient(135deg,#10B981,#059669)'],
                ['lab_request.php',  'fa-flask',       'Request Lab Test',  'linear-gradient(135deg,#8B5CF6,#6366F1)'],
                ['doctor_prescriptions.php','fa-prescription','Write Prescription','linear-gradient(135deg,#F59E0B,#D97706)'],
                ['lab_result.php',  'fa-vials',       'View Lab Results',  'linear-gradient(135deg,#14B8A6,#0D9488)'],
                ['doc_routing.php',      'fa-share-nodes', 'Route Patient',     'linear-gradient(135deg,#EF4444,#DC2626)'],
            ];
            foreach ($actions as [$href,$icon,$label,$grad]):
            ?>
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