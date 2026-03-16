<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Consultation';
$page_subtitle = 'Record diagnosis, treatment plan and clinical notes';
$current_page  = 'doctor_consultation';

$doctor_id = $_SESSION['user_id'];

// ── Save Consultation ─────────────────────────────────────────────────
$cons_success = ''; $cons_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_consultation'])) {
    $c_pid   = intval($_POST['c_patient_id']  ?? 0);
    $c_qid   = intval($_POST['c_queue_id']    ?? 0);
    $c_cc    = trim($_POST['chief_complaint'] ?? '');
    $c_diag  = trim($_POST['diagnosis']       ?? '');
    $c_icd   = trim($_POST['icd_code']        ?? '');
    $c_tp    = trim($_POST['treatment_plan']  ?? '');
    $c_notes = trim($_POST['consult_notes']   ?? '');
    if ($c_pid && $c_qid && $c_diag) {
        try {
            $ins = $conn->prepare("
                INSERT INTO consultations(patient_id,queue_id,doctor_id,chief_complaint,diagnosis,icd_code,treatment_plan,notes,status,created_at)
                VALUES(:pid,:qid,:did,:cc,:diag,:icd,:tp,:notes,'completed',NOW())
                ON DUPLICATE KEY UPDATE chief_complaint=:cc2,diagnosis=:diag2,icd_code=:icd2,treatment_plan=:tp2,notes=:notes2,updated_at=NOW()
            ");
            $ins->execute([
                ':pid'=>$c_pid,':qid'=>$c_qid,':did'=>$doctor_id,
                ':cc'=>$c_cc,':diag'=>$c_diag,':icd'=>$c_icd,':tp'=>$c_tp,':notes'=>$c_notes,
                ':cc2'=>$c_cc,':diag2'=>$c_diag,':icd2'=>$c_icd,':tp2'=>$c_tp,':notes2'=>$c_notes,
            ]);
            $cons_success = "Consultation saved successfully!";
        } catch (Exception $e) { $cons_error = "Error: " . $e->getMessage(); }
    } else { $cons_error = "Diagnosis and patient are required."; }
}

// ── Fetch patients in doctor queue ────────────────────────────────────
$queue_patients = [];
try {
    $qp = $conn->query("
        SELECT q.id, q.queue_number, q.priority,
               p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='doctor'
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC
        LIMIT 30
    ")->fetchAll(PDO::FETCH_ASSOC);
    $queue_patients = $qp;
} catch (Exception $e) {}

// ── Pre-select from URL ───────────────────────────────────────────────
$preselect_qid = intval($_GET['queue_id'] ?? (isset($queue_patients[0]) ? $queue_patients[0]['id'] : 0));
$selected_patient = null;
if ($preselect_qid) {
    try {
        $sp = $conn->prepare("
            SELECT q.id AS queue_id, q.queue_number, q.priority,
                   p.id AS patient_id, p.first_name, p.middle_name, p.last_name,
                   p.date_of_birth, p.sex, p.contact_no, p.patient_type,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age,
                   vs.blood_pressure, vs.temperature, vs.pulse_rate,
                   vs.respiratory_rate, vs.weight, vs.height, vs.bmi,
                   v.reason
            FROM queue q JOIN patients p ON p.id=q.patient_id
            LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.recorded_at)=CURDATE()
            LEFT JOIN visits v ON v.patient_id=p.id AND v.visit_date=CURDATE()
            WHERE q.id=:qid LIMIT 1
        ");
        $sp->execute([':qid'=>$preselect_qid]);
        $selected_patient = $sp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// Previous consultations
$prev_consults = [];
if ($selected_patient) {
    try {
        $pc = $conn->prepare("SELECT c.chief_complaint,c.diagnosis,c.icd_code,c.treatment_plan,DATE(c.created_at) AS visit_date FROM consultations c WHERE c.patient_id=:pid ORDER BY c.created_at DESC LIMIT 5");
        $pc->execute([':pid'=>$selected_patient['patient_id']]);
        $prev_consults = $pc->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// Existing consultation for this visit
$existing_consult = null;
if ($preselect_qid) {
    try {
        $ec = $conn->prepare("SELECT * FROM consultations WHERE queue_id=:qid LIMIT 1");
        $ec->execute([':qid'=>$preselect_qid]);
        $existing_consult = $ec->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

require_once __DIR__ . '/header.php';
?>

<?php if ($cons_success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($cons_success); ?></div><?php endif; ?>
<?php if ($cons_error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($cons_error); ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:1.5rem" class="animate-2">

    <!-- ── Patient Selector ── -->
    <div style="display:flex;flex-direction:column;gap:1rem">
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-user-clock"></i> Doctor Queue</div></div>
            <div style="max-height:480px;overflow-y:auto">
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
                <a href="doctor_consultation.php?queue_id=<?php echo $qp['id']; ?>"
                   style="display:block;padding:.875rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;transition:all .2s;background:<?php echo $isActive?'linear-gradient(135deg,#EFF6FF,#F0FEFF)':'transparent'; ?>;border-left:3px solid <?php echo $isActive?'#0EA5E9':'transparent'; ?>">
                    <div style="display:flex;align-items:center;gap:.625rem">
                        <span class="queue-number" style="font-size:.8rem"><?php echo htmlspecialchars($qp['queue_number']); ?></span>
                        <span class="badge <?php echo $pc; ?>" style="font-size:.6rem;padding:.15rem .45rem"><?php echo htmlspecialchars($qp['priority']); ?></span>
                    </div>
                    <div style="font-weight:700;font-size:.875rem;color:#0F172A;margin-top:.25rem"><?php echo htmlspecialchars($qp['name']); ?></div>
                    <div style="font-size:.75rem;color:#64748B"><?php echo $qp['age']; ?> yrs · <?php echo htmlspecialchars($qp['sex']); ?></div>
                </a>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ── Consultation Form ── -->
    <div style="display:flex;flex-direction:column;gap:1.25rem">

        <?php if ($selected_patient): ?>
        <!-- Patient Info Strip -->
        <div class="patient-info-strip">
            <?php
            $n = $selected_patient;
            $initials = strtoupper(substr($n['first_name'],0,1).substr($n['last_name'],0,1));
            $avatarBg = $n['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)';
            ?>
            <div class="patient-avatar" style="background:<?php echo $avatarBg; ?>"><?php echo $initials; ?></div>
            <div style="flex:1">
                <div class="patient-info-name"><?php echo htmlspecialchars($n['last_name'].', '.$n['first_name'].' '.($n['middle_name']??'')); ?></div>
                <div class="patient-info-meta"><?php echo $n['age']; ?> yrs old · <?php echo htmlspecialchars($n['sex']); ?> · <?php echo htmlspecialchars($n['patient_type']??''); ?> · Queue <?php echo htmlspecialchars($n['queue_number']); ?></div>
                <div class="vitals-chips">
                    <?php if ($n['blood_pressure']): ?><span class="vital-chip"><i class="fas fa-heart-pulse"></i><?php echo htmlspecialchars($n['blood_pressure']); ?> mmHg</span><?php endif; ?>
                    <?php if ($n['temperature']): ?><span class="vital-chip"><i class="fas fa-thermometer-half"></i><?php echo htmlspecialchars($n['temperature']); ?>°C</span><?php endif; ?>
                    <?php if ($n['pulse_rate']): ?><span class="vital-chip"><i class="fas fa-heartbeat"></i><?php echo htmlspecialchars($n['pulse_rate']); ?> bpm</span><?php endif; ?>
                    <?php if ($n['bmi']): ?><span class="vital-chip"><i class="fas fa-calculator"></i>BMI <?php echo htmlspecialchars($n['bmi']); ?></span><?php endif; ?>
                </div>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <a href="lab_request.php?queue_id=<?php echo $n['queue_id']; ?>" class="btn btn-purple btn-sm"><i class="fas fa-flask"></i> Lab</a>
                <a href="doctor_prescriptions.php?queue_id=<?php echo $n['queue_id']; ?>" class="btn btn-warning btn-sm"><i class="fas fa-prescription"></i> Rx</a>
                <a href="doc_routing.php?queue_id=<?php echo $n['queue_id']; ?>" class="btn btn-accent btn-sm"><i class="fas fa-share-nodes"></i> Route</a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Reason for visit (read-only) -->
        <?php if ($selected_patient && $selected_patient['reason']): ?>
        <div style="background:#FFF7ED;border:1.5px solid #FDE68A;border-radius:10px;padding:.875rem 1.25rem;display:flex;align-items:center;gap:.625rem">
            <i class="fas fa-clipboard" style="color:#D97706"></i>
            <div><strong style="font-size:.8rem;color:#92400E">CHIEF COMPLAINT (from registration):</strong>
            <span style="font-size:.875rem;color:#1E293B;margin-left:.5rem"><?php echo htmlspecialchars($selected_patient['reason']); ?></span></div>
        </div>
        <?php endif; ?>

        <!-- Consultation Form -->
        <div class="form-card">
            <div class="section-title"><i class="fas fa-stethoscope"></i> Consultation Form</div>
            <form method="POST" action="doctor_consultation.php<?php echo $preselect_qid ? '?queue_id='.$preselect_qid : ''; ?>">
                <input type="hidden" name="save_consultation" value="1">
                <input type="hidden" name="c_patient_id" value="<?php echo $selected_patient['patient_id'] ?? ''; ?>">
                <input type="hidden" name="c_queue_id"   value="<?php echo $selected_patient['queue_id']   ?? ''; ?>">
                <div class="form-grid">
                    <div class="form-group full">
                        <label class="form-label"><i class="fas fa-comment-medical"></i> Chief Complaint <span class="req">*</span></label>
                        <input type="text" name="chief_complaint" class="form-input" placeholder="Patient's main complaint in their own words" required value="<?php echo htmlspecialchars($existing_consult['chief_complaint'] ?? $selected_patient['reason'] ?? ''); ?>">
                    </div>
                    <div class="form-group full">
                        <label class="form-label"><i class="fas fa-diagnoses"></i> Diagnosis <span class="req">*</span></label>
                        <textarea name="diagnosis" class="form-textarea" rows="3" placeholder="Clinical diagnosis and findings..." required><?php echo htmlspecialchars($existing_consult['diagnosis'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><i class="fas fa-code"></i> ICD-10 Code</label>
                        <input type="text" name="icd_code" class="form-input" placeholder="e.g. J06.9, A09" value="<?php echo htmlspecialchars($existing_consult['icd_code'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><i class="fas fa-pills"></i> Treatment Plan</label>
                        <input type="text" name="treatment_plan" class="form-input" placeholder="Medications, procedures, follow-up..." value="<?php echo htmlspecialchars($existing_consult['treatment_plan'] ?? ''); ?>">
                    </div>
                    <div class="form-group full">
                        <label class="form-label"><i class="fas fa-notes-medical"></i> Clinical Notes</label>
                        <textarea name="consult_notes" class="form-textarea" placeholder="Additional observations, physical exam findings, instructions..."><?php echo htmlspecialchars($existing_consult['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="doctor_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Queue</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Consultation</button>
                </div>
            </form>
        </div>

        <!-- Previous Consultations -->
        <?php if (!empty($prev_consults)): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-history"></i> Previous Consultations</div></div>
            <div class="panel-body" style="padding:0">
                <?php foreach ($prev_consults as $pc): ?>
                <div style="padding:1rem 1.5rem;border-bottom:1px solid var(--border-color)">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem">
                        <span style="font-size:.75rem;font-weight:700;color:#64748B;font-family:'JetBrains Mono',monospace"><?php echo date('M d, Y', strtotime($pc['visit_date'])); ?></span>
                        <?php if ($pc['icd_code']): ?><span style="background:#F1F5F9;color:#475569;padding:.15rem .6rem;border-radius:8px;font-size:.72rem;font-weight:600;font-family:'JetBrains Mono',monospace"><?php echo htmlspecialchars($pc['icd_code']); ?></span><?php endif; ?>
                    </div>
                    <div style="font-weight:700;font-size:.9rem;color:#0F172A;margin-bottom:.3rem"><?php echo htmlspecialchars($pc['diagnosis']); ?></div>
                    <?php if ($pc['treatment_plan']): ?><div style="font-size:.8rem;color:#475569"><?php echo htmlspecialchars($pc['treatment_plan']); ?></div><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>