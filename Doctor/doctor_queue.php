<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Patient Queue';
$page_subtitle = 'Patients assigned to doctor consultation today';
$current_page  = 'doctor_queue';

// ── Fetch queue ───────────────────────────────────────────────────────
$filter   = $_GET['filter'] ?? 'all';
$allowed_filters = ['all','waiting','in_progress','done'];
if (!in_array($filter, $allowed_filters)) $filter = 'all';

$queue_list = [];
try {
    $where = "DATE(q.created_at)=CURDATE()";
    if ($filter === 'waiting')     $where .= " AND q.status='doctor'";
    elseif ($filter === 'in_progress') $where .= " AND q.status IN ('laboratory','treatment','pharmacy')";
    elseif ($filter === 'done')    $where .= " AND q.status='done'";
    else                           $where .= " AND q.status NOT IN ('waiting','vitals','cancelled')";

    $ql = $conn->query("
        SELECT q.id, q.queue_number, q.priority, q.status,
               p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.created_at,'%h:%i %p') AS time_in,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS last_update,
               v.reason,
               vs.blood_pressure, vs.temperature, vs.pulse_rate,
               (SELECT COUNT(*) FROM consultations c WHERE c.queue_id=q.id) AS has_consult,
               (SELECT COUNT(*) FROM lab_requests lr WHERE lr.queue_id=q.id) AS lab_count,
               (SELECT COUNT(*) FROM prescriptions rx WHERE rx.queue_id=q.id) AS rx_count
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
        LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.recorded_at)=CURDATE()
        WHERE {$where}
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'), q.queue_number ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $queue_list = $ql;
} catch (Exception $e) {}

// ── Counts per tab ────────────────────────────────────────────────────
$tab_counts = ['all'=>0,'waiting'=>0,'in_progress'=>0,'done'=>0];
try {
    $tc = $conn->query("
        SELECT status, COUNT(*) AS cnt FROM queue
        WHERE DATE(created_at)=CURDATE() AND status NOT IN ('waiting','vitals','cancelled')
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tc as $t) {
        $tab_counts['all'] += (int)$t['cnt'];
        if ($t['status']==='doctor') $tab_counts['waiting'] += (int)$t['cnt'];
        elseif (in_array($t['status'],['laboratory','treatment','pharmacy'])) $tab_counts['in_progress'] += (int)$t['cnt'];
        elseif ($t['status']==='done') $tab_counts['done'] += (int)$t['cnt'];
    }
} catch (Exception $e) {}

function statusLabel($s) { return match($s){'doctor'=>'Awaiting Doctor','laboratory'=>'In Laboratory','treatment'=>'Treatment Room','pharmacy'=>'Pharmacy','done'=>'Done',default=>ucfirst($s)}; }
function statusBadgeClass($s) { return match($s){'doctor'=>'badge-doctor','laboratory'=>'badge-laboratory','treatment'=>'badge-treatment','pharmacy'=>'badge-pharmacy','done'=>'badge-done',default=>'badge-waiting'}; }

require_once __DIR__ . '/header.php';
?>

<!-- ══ FILTER TABS ══ -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <div style="display:flex;gap:.625rem;flex-wrap:wrap;align-items:center">
            <?php
            $tabs = ['all'=>'All Patients','waiting'=>'Awaiting Doctor','in_progress'=>'In Progress','done'=>'Done'];
            foreach ($tabs as $val=>$lbl):
                $active = $filter === $val;
            ?>
            <a href="doctor_queue.php?filter=<?php echo $val; ?>"
               style="padding:.6rem 1.25rem;border-radius:8px;font-weight:700;font-size:.85rem;text-decoration:none;display:inline-flex;align-items:center;gap:.5rem;transition:all .2s;
                      background:<?php echo $active?'linear-gradient(135deg,#0EA5E9,#3B82F6)':'#F8FAFC'; ?>;
                      color:<?php echo $active?'#fff':'#475569'; ?>;
                      border:2px solid <?php echo $active?'transparent':'#E2E8F0'; ?>">
                <?php echo $lbl; ?>
                <span style="background:<?php echo $active?'rgba(255,255,255,.25)':'#E2E8F0'; ?>;color:<?php echo $active?'#fff':'#64748B'; ?>;padding:.1rem .5rem;border-radius:12px;font-size:.7rem;font-weight:800"><?php echo $tab_counts[$val]; ?></span>
            </a>
            <?php endforeach; ?>
            <div style="margin-left:auto;font-size:.85rem;color:var(--text-muted);font-weight:600">
                <i class="fas fa-circle" style="color:#10B981;font-size:.5rem"></i>
                <?php echo date('h:i A'); ?> · <?php echo $tab_counts['all']; ?> patients in system
            </div>
        </div>
    </div>
</div>

<!-- ══ QUEUE TABLE ══ -->
<div class="panel animate-3">
    <?php if (empty($queue_list)): ?>
        <div class="empty-state"><i class="fas fa-user-clock"></i><p>No patients found for this filter</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Queue #</th>
                    <th>Patient</th>
                    <th>Priority</th>
                    <th>Reason for Visit</th>
                    <th>Vitals</th>
                    <th>Status</th>
                    <th>Progress</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($queue_list as $q):
                $pc = 'badge-regular';
                if ($q['priority']==='Emergency')  $pc='badge-emergency';
                elseif($q['priority']==='Senior')  $pc='badge-senior';
                elseif($q['priority']==='Pregnant')$pc='badge-pregnant';
                elseif($q['priority']==='PWD')     $pc='badge-pwd';
            ?>
            <tr>
                <td><span class="queue-number"><?php echo htmlspecialchars($q['queue_number']); ?></span><br><span class="time-mono"><?php echo htmlspecialchars($q['time_in']); ?></span></td>
                <td>
                    <div style="font-weight:700;color:#0F172A"><?php echo htmlspecialchars($q['name']); ?></div>
                    <div style="font-size:.78rem;color:#64748B"><?php echo $q['age']; ?> yrs · <?php echo htmlspecialchars($q['sex']); ?></div>
                </td>
                <td><span class="badge <?php echo $pc; ?>"><?php echo htmlspecialchars($q['priority']); ?></span></td>
                <td style="max-width:180px;font-size:.85rem;color:#334155"><?php echo htmlspecialchars($q['reason'] ?? '—'); ?></td>
                <td>
                    <?php if ($q['blood_pressure']): ?>
                    <div style="font-size:.75rem;color:#334155">
                        <div><i class="fas fa-heart-pulse" style="color:#EF4444;width:14px"></i> <?php echo htmlspecialchars($q['blood_pressure']); ?></div>
                        <div><i class="fas fa-thermometer-half" style="color:#F59E0B;width:14px"></i> <?php echo htmlspecialchars($q['temperature']); ?>°C</div>
                        <div><i class="fas fa-heartbeat" style="color:#8B5CF6;width:14px"></i> <?php echo htmlspecialchars($q['pulse_rate']); ?> bpm</div>
                    </div>
                    <?php else: ?><span style="color:#94A3B8;font-size:.78rem">Not recorded</span><?php endif; ?>
                </td>
                <td><span class="badge <?php echo statusBadgeClass($q['status']); ?>"><?php echo statusLabel($q['status']); ?></span></td>
                <td>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        <?php if ($q['has_consult']): ?><span style="background:rgba(16,185,129,.1);color:#059669;padding:.15rem .5rem;border-radius:12px;font-size:.65rem;font-weight:700"><i class="fas fa-check"></i> Consult</span><?php endif; ?>
                        <?php if ($q['lab_count']): ?><span style="background:rgba(139,92,246,.1);color:#7C3AED;padding:.15rem .5rem;border-radius:12px;font-size:.65rem;font-weight:700"><i class="fas fa-flask"></i> <?php echo $q['lab_count']; ?> Lab</span><?php endif; ?>
                        <?php if ($q['rx_count']): ?><span style="background:rgba(245,158,11,.1);color:#D97706;padding:.15rem .5rem;border-radius:12px;font-size:.65rem;font-weight:700"><i class="fas fa-prescription"></i> <?php echo $q['rx_count']; ?> Rx</span><?php endif; ?>
                        <?php if (!$q['has_consult'] && !$q['lab_count'] && !$q['rx_count']): ?><span style="color:#94A3B8;font-size:.75rem">Pending</span><?php endif; ?>
                    </div>
                </td>
                <td>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <a href="doctor_consultation.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-primary btn-xs"><i class="fas fa-stethoscope"></i> Consult</a>
                        <a href="doc_routing.php?queue_id=<?php echo $q['id']; ?>" class="btn btn-xs btn-secondary"><i class="fas fa-share-nodes"></i></a>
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