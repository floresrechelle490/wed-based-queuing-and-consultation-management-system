<?php
require_once __DIR__ . '/auth_nurse.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Treatment Room Dashboard';
$page_subtitle = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 18 ? 'afternoon' : 'evening')) . ', ' . htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? '')[0] ?? '');
$current_page  = 'nurse_dashboard';
$nurse_id      = $_SESSION['user_id'];

// Stats
$stats = ['waiting'=>0, 'in_treatment'=>0, 'completed'=>0, 'routed'=>0];
try {
    $row = $conn->query("
        SELECT
            SUM(status='treatment') AS waiting,
            SUM(status IN ('done','pharmacy','doctor')) AS completed
        FROM queue WHERE DATE(created_at)=CURDATE()
    ")->fetch();
    $stats['waiting']   = (int)($row['waiting'] ?? 0);
    $stats['completed'] = (int)($row['completed'] ?? 0);

    $stats['in_treatment'] = (int)$conn->query("
        SELECT COUNT(*) FROM treatment_records
        WHERE DATE(created_at)=CURDATE() AND status='ongoing' AND nurse_id={$nurse_id}
    ")->fetchColumn();

    $stats['routed'] = (int)$conn->query("
        SELECT COUNT(*) FROM treatment_records
        WHERE DATE(created_at)=CURDATE() AND status='completed' AND nurse_id={$nurse_id}
    ")->fetchColumn();
} catch (Exception $e) {}

// Patients in treatment queue
$queue = [];
try {
    $queue = $conn->query("
        SELECT q.id, q.queue_number, q.priority, q.status,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS arrived_at,
               v.reason,
               vs.blood_pressure, vs.heart_rate, vs.temperature
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
        LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.taken_at)=CURDATE()
        WHERE DATE(q.created_at)=CURDATE() AND q.status='treatment'
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), q.updated_at ASC
        LIMIT 6
    ")->fetchAll();
} catch (Exception $e) {}

// Recent treatments done today
$recent = [];
try {
    $recent = $conn->query("
        SELECT tr.id, tr.procedure_done, tr.next_destination, tr.status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIME_FORMAT(tr.created_at,'%h:%i %p') AS done_at
        FROM treatment_records tr
        JOIN patients p ON p.id=tr.patient_id
        WHERE DATE(tr.created_at)=CURDATE() AND tr.nurse_id={$nurse_id}
        ORDER BY tr.created_at DESC LIMIT 5
    ")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- STAT CARDS -->
<div class="stats-grid animate-2">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
        <div class="stat-value"><?php echo $stats['waiting']; ?></div>
        <div class="stat-label">Awaiting Treatment</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#F59E0B;font-size:.5rem"></i> In treatment queue</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-icon"><i class="fas fa-notes-medical"></i></div>
        <div class="stat-value"><?php echo $stats['in_treatment']; ?></div>
        <div class="stat-label">Currently Treating</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#0EA5E9;font-size:.5rem"></i> Ongoing procedures</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?php echo $stats['routed']; ?></div>
        <div class="stat-label">Treatments Done</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i> Completed today</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon"><i class="fas fa-share-nodes"></i></div>
        <div class="stat-value"><?php echo $stats['completed']; ?></div>
        <div class="stat-label">Patients Routed Out</div>
        <div class="stat-sub"><i class="fas fa-circle" style="color:#8B5CF6;font-size:.5rem"></i> Sent to next station</div>
    </div>
</div>

<!-- TWO COLUMN -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">

    <!-- Treatment Queue -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-list-ol"></i> Treatment Queue</div>
            <a href="nurse_queue.php" class="btn btn-primary btn-xs"><i class="fas fa-arrow-right"></i> View All</a>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($queue)): ?>
                <div class="empty-state"><i class="fas fa-user-clock"></i><p>No patients in treatment queue</p></div>
            <?php else: foreach ($queue as $q):
                $pc = 'badge-regular';
                if ($q['priority']==='Emergency') $pc='badge-emergency';
                elseif ($q['priority']==='Senior')    $pc='badge-senior';
                elseif ($q['priority']==='PWD')       $pc='badge-pwd';
                elseif ($q['priority']==='Pregnant')  $pc='badge-pregnant';
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                <div style="width:42px;height:42px;border-radius:11px;background:<?php echo $q['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#F59E0B,#D97706)'; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:.9rem;flex-shrink:0"><?php echo strtoupper(substr(explode(',',$q['name'])[0],0,1).(substr(trim(explode(',',$q['name'])[1]??'?'),0,1))); ?></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($q['name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $q['age']; ?> yrs · <?php echo $q['sex']; ?></div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <span class="badge <?php echo $pc; ?>"><?php echo $q['priority']; ?></span>
                    <div style="font-size:.7rem;color:#94A3B8;margin-top:.25rem;font-family:'JetBrains Mono',monospace"><?php echo htmlspecialchars($q['queue_number']); ?></div>
                </div>
                <a href="nurse_treatment.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-primary btn-xs" style="flex-shrink:0"><i class="fas fa-notes-medical"></i></a>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- Recent Treatments -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-clipboard-check"></i> Recent Treatments</div>
        </div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($recent)): ?>
                <div class="empty-state"><i class="fas fa-notes-medical"></i><p>No treatments recorded yet</p></div>
            <?php else: foreach ($recent as $r):
                $dc = $r['next_destination']==='doctor'?'#0284C7':($r['next_destination']==='pharmacy'?'#059669':'#D97706');
                $di = $r['next_destination']==='doctor'?'fa-user-doctor':($r['next_destination']==='pharmacy'?'fa-pills':'fa-check-circle');
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;justify-content:space-between;gap:.75rem">
                <div>
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo htmlspecialchars(substr($r['procedure_done'],0,45)); ?>...</div>
                </div>
                <div style="text-align:right;flex-shrink:0">
                    <span style="background:rgba(<?php echo $r['next_destination']==='doctor'?'2,132,199':'('. ($r['next_destination']==='pharmacy'?'5,150,105':'245,158,11') .')'; ?>,.1);color:<?php echo $dc; ?>;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><i class="fas <?php echo $di; ?>"></i> <?php echo ucfirst($r['next_destination']); ?></span>
                    <div class="time-mono" style="margin-top:.2rem"><?php echo $r['done_at']; ?></div>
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
                ['nurse_queue.php',     'fa-list-ol',       'Treatment Queue',   'linear-gradient(135deg,#F59E0B,#D97706)'],
                ['nurse_treatment.php', 'fa-notes-medical', 'Perform Treatment', 'linear-gradient(135deg,#0EA5E9,#3B82F6)'],
                ['nurse_routing.php',   'fa-share-nodes',   'Route Patient',     'linear-gradient(135deg,#10B981,#059669)'],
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