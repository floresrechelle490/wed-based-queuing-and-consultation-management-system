<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Route Patient';
$page_subtitle = 'Send patients to Laboratory, Treatment Room, Pharmacy, or mark as Done';
$current_page  = 'doctor_routing';

$doctor_id = $_SESSION['user_id'];

// ── Route Patient ─────────────────────────────────────────────────────
$route_success = ''; $route_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['route_patient'])) {
    $r_qid  = intval($_POST['r_queue_id']  ?? 0);
    $r_dest = trim($_POST['destination']   ?? '');
    $r_note = trim($_POST['routing_note']  ?? '');
    $valid  = ['laboratory','treatment','pharmacy','done'];
    if ($r_qid && in_array($r_dest, $valid)) {
        try {
            $conn->prepare("UPDATE queue SET status=:st,updated_at=NOW() WHERE id=:id")->execute([':st'=>$r_dest,':id'=>$r_qid]);
            try {
                $conn->prepare("INSERT INTO routing_logs(queue_id,doctor_id,destination,note,created_at) VALUES(:qid,:did,:dest,:note,NOW())")->execute([':qid'=>$r_qid,':did'=>$doctor_id,':dest'=>$r_dest,':note'=>$r_note]);
            } catch (Exception $e2) {}
            $labels = ['laboratory'=>'Laboratory','treatment'=>'Treatment Room','pharmacy'=>'Pharmacy','done'=>'Completed (Done)'];
            $route_success = "Patient successfully routed to " . ($labels[$r_dest] ?? $r_dest) . "!";
        } catch (Exception $e) { $route_error = "Error: " . $e->getMessage(); }
    } else { $route_error = "Please select a valid destination."; }
}

// ── Patients in doctor queue ──────────────────────────────────────────
$queue_patients = [];
try {
    $qp = $conn->query("
        SELECT q.id, q.queue_number, q.priority, q.status,
               p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               v.reason,
               vs.blood_pressure, vs.temperature, vs.pulse_rate,
               (SELECT COUNT(*) FROM consultations c WHERE c.queue_id=q.id) AS has_consult,
               (SELECT COUNT(*) FROM lab_requests lr WHERE lr.queue_id=q.id) AS lab_count,
               (SELECT COUNT(*) FROM prescriptions rx WHERE rx.queue_id=q.id) AS rx_count
        FROM queue q JOIN patients p ON p.id=q.patient_id
        LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
        LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.recorded_at)=CURDATE()
        WHERE DATE(q.created_at)=CURDATE() AND q.status='doctor'
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC
        LIMIT 30
    ")->fetchAll(PDO::FETCH_ASSOC);
    $queue_patients = $qp;
} catch (Exception $e) {}

$preselect_qid    = intval($_GET['queue_id'] ?? (isset($queue_patients[0]) ? $queue_patients[0]['id'] : 0));
$selected_patient = null;
if ($preselect_qid) {
    foreach ($queue_patients as $qp) {
        if ($qp['id'] == $preselect_qid) { $selected_patient = $qp; break; }
    }
}

// ── Today's routing history ───────────────────────────────────────────
$routing_history = [];
try {
    $rh = $conn->query("
        SELECT q.queue_number, q.status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS routed_at
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE()
          AND q.status IN ('laboratory','treatment','pharmacy','done')
        ORDER BY q.updated_at DESC LIMIT 15
    ")->fetchAll(PDO::FETCH_ASSOC);
    $routing_history = $rh;
} catch (Exception $e) {}

$destinations = [
    'laboratory' => [
        'label'   => 'Laboratory',
        'icon'    => 'fa-flask',
        'desc'    => 'Send for lab tests',
        'color'   => '#8B5CF6',
        'bg'      => 'linear-gradient(135deg,#8B5CF6,#6366F1)',
        'bgLight' => 'rgba(139,92,246,.08)',
    ],
    'treatment' => [
        'label'   => 'Treatment Room',
        'icon'    => 'fa-syringe',
        'desc'    => 'Requires treatment / procedure',
        'color'   => '#F59E0B',
        'bg'      => 'linear-gradient(135deg,#F59E0B,#D97706)',
        'bgLight' => 'rgba(245,158,11,.08)',
    ],
    'pharmacy' => [
        'label'   => 'Pharmacy',
        'icon'    => 'fa-pills',
        'desc'    => 'Collect prescribed medicines',
        'color'   => '#10B981',
        'bg'      => 'linear-gradient(135deg,#10B981,#059669)',
        'bgLight' => 'rgba(16,185,129,.08)',
    ],
    'done' => [
        'label'   => 'Done / Discharge',
        'icon'    => 'fa-check-circle',
        'desc'    => 'Consultation complete',
        'color'   => '#0EA5E9',
        'bg'      => 'linear-gradient(135deg,#0EA5E9,#3B82F6)',
        'bgLight' => 'rgba(14,165,233,.08)',
    ],
];

function routeBadge($s) {
    return match($s){
        'laboratory' => '<span class="badge badge-laboratory"><i class="fas fa-flask"></i> Laboratory</span>',
        'treatment'  => '<span class="badge badge-treatment"><i class="fas fa-syringe"></i> Treatment Room</span>',
        'pharmacy'   => '<span class="badge badge-pharmacy"><i class="fas fa-pills"></i> Pharmacy</span>',
        'done'       => '<span class="badge badge-done"><i class="fas fa-check"></i> Done</span>',
        default      => '<span class="badge badge-waiting">'.ucfirst($s).'</span>',
    };
}

require_once __DIR__ . '/header.php';
?>

<?php if ($route_success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($route_success); ?></div><?php endif; ?>
<?php if ($route_error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($route_error); ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:1.5rem" class="animate-2">

    <!-- Patient Selector -->
    <div style="display:flex;flex-direction:column;gap:1rem">
        <div class="panel" style="height:fit-content;position:sticky;top:1rem">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-user-clock"></i> Doctor Queue</div><span style="background:rgba(14,165,233,.1);color:#0284C7;padding:.2rem .625rem;border-radius:12px;font-size:.75rem;font-weight:700"><?php echo count($queue_patients); ?></span></div>
            <div style="max-height:500px;overflow-y:auto">
                <?php if (empty($queue_patients)): ?>
                    <div class="empty-state" style="padding:2rem"><i class="fas fa-user-clock"></i><p style="font-size:.8rem">No patients waiting</p></div>
                <?php else: ?>
                <?php foreach ($queue_patients as $qp):
                    $isActive = $qp['id'] == $preselect_qid;
                    $pc='badge-regular';
                    if($qp['priority']==='Emergency')$pc='badge-emergency';
                    elseif($qp['priority']==='Senior')$pc='badge-senior';
                    elseif($qp['priority']==='Pregnant')$pc='badge-pregnant';
                    elseif($qp['priority']==='PWD')$pc='badge-pwd';
                ?>
                <a href="doc_routing.php?queue_id=<?php echo $qp['id']; ?>"
                   style="display:block;padding:.875rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;transition:background .2s;background:<?php echo $isActive?'linear-gradient(135deg,#EFF6FF,#F0FEFF)':'transparent'; ?>;border-left:3px solid <?php echo $isActive?'#0EA5E9':'transparent'; ?>">
                    <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.2rem">
                        <span class="queue-number" style="font-size:.8rem"><?php echo htmlspecialchars($qp['queue_number']); ?></span>
                        <span class="badge <?php echo $pc; ?>" style="font-size:.6rem;padding:.15rem .45rem"><?php echo htmlspecialchars($qp['priority']); ?></span>
                    </div>
                    <div style="font-weight:700;font-size:.875rem;color:#0F172A"><?php echo htmlspecialchars($qp['name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $qp['age']; ?> yrs · <?php echo htmlspecialchars($qp['sex']); ?></div>
                    <!-- Progress dots -->
                    <div style="display:flex;gap:.3rem;margin-top:.4rem">
                        <span title="Consultation" style="width:8px;height:8px;border-radius:50%;background:<?php echo $qp['has_consult']?'#10B981':'#E2E8F0'; ?>"></span>
                        <span title="Lab Request"  style="width:8px;height:8px;border-radius:50%;background:<?php echo $qp['lab_count']?'#8B5CF6':'#E2E8F0'; ?>"></span>
                        <span title="Prescription" style="width:8px;height:8px;border-radius:50%;background:<?php echo $qp['rx_count']?'#F59E0B':'#E2E8F0'; ?>"></span>
                    </div>
                </a>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Route Panel -->
    <div style="display:flex;flex-direction:column;gap:1.25rem">

        <?php if ($selected_patient): ?>
        <!-- Patient Info Strip -->
        <div class="patient-info-strip">
            <?php
            $n=$selected_patient;
            $avatarBg=$n['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)';
            $nameParts=explode(', ',$n['name'],2);
            $initials=strtoupper(substr($nameParts[0],0,1).(isset($nameParts[1])?substr($nameParts[1],0,1):''));
            ?>
            <div class="patient-avatar" style="background:<?php echo $avatarBg; ?>"><?php echo $initials; ?></div>
            <div style="flex:1">
                <div class="patient-info-name"><?php echo htmlspecialchars($n['name']); ?></div>
                <div class="patient-info-meta"><?php echo $n['age']; ?> yrs · <?php echo htmlspecialchars($n['sex']); ?> · Queue <?php echo htmlspecialchars($n['queue_number']); ?></div>
                <div class="vitals-chips" style="margin-top:.4rem">
                    <?php if ($n['blood_pressure']): ?><span class="vital-chip"><i class="fas fa-heart-pulse"></i><?php echo htmlspecialchars($n['blood_pressure']); ?></span><?php endif; ?>
                    <?php if ($n['temperature']): ?><span class="vital-chip"><i class="fas fa-thermometer-half"></i><?php echo htmlspecialchars($n['temperature']); ?>°C</span><?php endif; ?>
                </div>
            </div>
            <!-- Checklist badges -->
            <div style="display:flex;flex-direction:column;gap:.35rem;font-size:.75rem;font-weight:600">
                <span style="color:<?php echo $n['has_consult']?'#059669':'#94A3B8'; ?>"><i class="fas fa-<?php echo $n['has_consult']?'check-circle':'circle'; ?>"></i> Consultation</span>
                <span style="color:<?php echo $n['lab_count']?'#7C3AED':'#94A3B8'; ?>"><i class="fas fa-<?php echo $n['lab_count']?'check-circle':'circle'; ?>"></i> Lab Request</span>
                <span style="color:<?php echo $n['rx_count']?'#D97706':'#94A3B8'; ?>"><i class="fas fa-<?php echo $n['rx_count']?'check-circle':'circle'; ?>"></i> Prescription</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Destination Selection -->
        <div class="form-card">
            <div class="section-title"><i class="fas fa-share-nodes"></i> Select Destination</div>
            <form method="POST" action="doc_routing.php<?php echo $preselect_qid?'?queue_id='.$preselect_qid:''; ?>" id="routeForm">
                <input type="hidden" name="route_patient" value="1">
                <input type="hidden" name="r_queue_id" value="<?php echo $selected_patient['id'] ?? ''; ?>">
                <input type="hidden" name="destination" id="destinationInput" value="">

                <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:1.25rem;margin-bottom:1.5rem">
                    <?php foreach ($destinations as $key => $d): ?>
                    <div class="dest-card" id="dest_<?php echo $key; ?>" onclick="selectDest('<?php echo $key; ?>')">
                        <div class="dest-icon" style="background:<?php echo $d['bg']; ?>;box-shadow:0 6px 16px rgba(0,0,0,.15)">
                            <i class="fas <?php echo $d['icon']; ?>"></i>
                        </div>
                        <div style="font-weight:800;font-size:1rem;color:#0F172A;margin-bottom:.35rem"><?php echo $d['label']; ?></div>
                        <div style="font-size:.8rem;color:#64748B"><?php echo $d['desc']; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Selected destination preview -->
                <div id="destPreview" style="display:none;background:#EFF6FF;border:1.5px solid #BAE6FD;border-radius:10px;padding:.875rem 1rem;margin-bottom:1.25rem">
                    <div style="font-size:.75rem;font-weight:700;color:#0369A1;margin-bottom:.25rem">ROUTING TO:</div>
                    <div id="destPreviewLabel" style="font-weight:700;font-size:1rem;color:#0F172A"></div>
                </div>

                <div class="form-group" style="margin-bottom:1.5rem">
                    <label class="form-label"><i class="fas fa-sticky-note"></i> Routing Note <span style="color:#94A3B8;font-weight:400;font-size:.8rem">(optional)</span></label>
                    <textarea name="routing_note" class="form-textarea" rows="2" placeholder="Instructions for next staff member (e.g. fasting required, urgent, etc.)..."></textarea>
                </div>

                <div class="form-actions">
                    <a href="doctor_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Queue</a>
                    <button type="submit" class="btn btn-primary" id="routeBtn" disabled style="opacity:.5">
                        <i class="fas fa-paper-plane"></i> Route Patient
                    </button>
                </div>
            </form>
        </div>

        <!-- Routing History -->
        <?php if (!empty($routing_history)): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-clock-rotate-left"></i> Today's Routing Activity</div></div>
            <div style="overflow-x:auto">
                <table class="data-table">
                    <thead><tr><th>Queue #</th><th>Patient</th><th>Destination</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach ($routing_history as $rh): ?>
                    <tr>
                        <td><span class="queue-number" style="font-size:.85rem"><?php echo htmlspecialchars($rh['queue_number']); ?></span></td>
                        <td style="font-weight:600;font-size:.875rem"><?php echo htmlspecialchars($rh['patient_name']); ?></td>
                        <td><?php echo routeBadge($rh['status']); ?></td>
                        <td class="time-mono"><?php echo htmlspecialchars($rh['routed_at']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>

<script>
const destLabels = {
    laboratory : 'Laboratory — For lab tests',
    treatment  : 'Treatment Room — For procedures/medications',
    pharmacy   : 'Pharmacy — To collect medicines',
    done       : 'Done / Discharge — Consultation complete'
};

function selectDest(key) {
    // Clear all
    document.querySelectorAll('.dest-card').forEach(c => c.classList.remove('selected'));
    // Select clicked
    document.getElementById('dest_' + key).classList.add('selected');
    // Update hidden input
    document.getElementById('destinationInput').value = key;
    // Show preview
    document.getElementById('destPreview').style.display = 'block';
    document.getElementById('destPreviewLabel').textContent = destLabels[key];
    // Enable submit
    const btn = document.getElementById('routeBtn');
    btn.disabled = false;
    btn.style.opacity = '1';
}
</script>