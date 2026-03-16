<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Lab Requests';
$page_subtitle = 'Request laboratory tests for patients';
$current_page  = 'doctor_lab_request';

$doctor_id = $_SESSION['user_id'];

// ── Save Lab Request ──────────────────────────────────────────────────
$lab_success = ''; $lab_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_lab_request'])) {
    $l_pid     = intval($_POST['l_patient_id'] ?? 0);
    $l_qid     = intval($_POST['l_queue_id']   ?? 0);
    $l_tests   = $_POST['test_types']           ?? [];
    $l_urgency = trim($_POST['urgency']         ?? 'Routine');
    $l_notes   = trim($_POST['lab_notes']       ?? '');
    if ($l_pid && $l_qid && !empty($l_tests)) {
        try {
            foreach ($l_tests as $test) {
                $lr = $conn->prepare("INSERT INTO lab_requests(patient_id,queue_id,doctor_id,test_type,urgency,notes,status,created_at) VALUES(:pid,:qid,:did,:test,:urgency,:notes,'pending',NOW())");
                $lr->execute([':pid'=>$l_pid,':qid'=>$l_qid,':did'=>$doctor_id,':test'=>trim($test),':urgency'=>$l_urgency,':notes'=>$l_notes]);
            }
            // Update queue status to laboratory
            $conn->prepare("UPDATE queue SET status='laboratory',updated_at=NOW() WHERE id=:id")->execute([':id'=>$l_qid]);
            $lab_success = count($l_tests) . " lab test(s) requested! Patient sent to laboratory.";
        } catch (Exception $e) { $lab_error = "Error: " . $e->getMessage(); }
    } else { $lab_error = "Please select at least one test."; }
}

// ── Patients in doctor queue ──────────────────────────────────────────
$queue_patients = [];
try {
    $qp = $conn->query("
        SELECT q.id, q.queue_number, q.priority,
               p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='doctor'
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC LIMIT 30
    ")->fetchAll(PDO::FETCH_ASSOC);
    $queue_patients = $qp;
} catch (Exception $e) {}

$preselect_qid = intval($_GET['queue_id'] ?? (isset($queue_patients[0]) ? $queue_patients[0]['id'] : 0));
$selected_patient = null;
if ($preselect_qid) {
    try {
        $sp = $conn->prepare("
            SELECT q.id AS queue_id, q.queue_number, q.priority,
                   p.id AS patient_id, p.first_name, p.last_name, p.sex,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age
            FROM queue q JOIN patients p ON p.id=q.patient_id
            WHERE q.id=:qid LIMIT 1
        ");
        $sp->execute([':qid'=>$preselect_qid]);
        $selected_patient = $sp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// ── Today's lab requests ──────────────────────────────────────────────
$today_requests = [];
try {
    $tr = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency, lr.status, lr.notes,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               q.queue_number, TIME_FORMAT(lr.created_at,'%h:%i %p') AS requested_at
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        JOIN queue q ON q.id=lr.queue_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.doctor_id={$doctor_id}
        ORDER BY lr.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $today_requests = $tr;
} catch (Exception $e) {}

// ── Available test categories ─────────────────────────────────────────
$test_categories = [
    'Hematology' => ['Complete Blood Count (CBC)','Hemoglobin','Hematocrit','Platelet Count','White Blood Cell Count','Differential Count'],
    'Chemistry'  => ['Blood Glucose (FBS)','Blood Glucose (RBS)','HbA1c','Creatinine','BUN','Uric Acid','Cholesterol','Triglycerides','LDL','HDL','SGPT (ALT)','SGOT (AST)','Total Bilirubin'],
    'Urinalysis' => ['Routine Urinalysis','Urine Culture','Urine Pregnancy Test'],
    'Microbiology'=> ['Fecalysis','Stool Culture','Sputum AFB','Blood Culture'],
    'Serology'   => ['Dengue NS1/IgM/IgG','Typhidot','HBsAg','Anti-HCV','HIV Screening','RPR/VDRL'],
    'Imaging'    => ['Chest X-Ray','Abdominal X-Ray','ECG / 12-Lead'],
];

require_once __DIR__ . '/header.php';
?>

<?php if ($lab_success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($lab_success); ?></div><?php endif; ?>
<?php if ($lab_error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($lab_error); ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:1.5rem" class="animate-2">

    <!-- Patient Selector -->
    <div class="panel" style="height:fit-content;position:sticky;top:1rem">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-user-clock"></i> Doctor Queue</div></div>
        <div style="max-height:420px;overflow-y:auto">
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
            <a href="lab_request.php?queue_id=<?php echo $qp['id']; ?>"
               style="display:block;padding:.875rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;transition:background .2s;background:<?php echo $isActive?'linear-gradient(135deg,#EFF6FF,#F0FEFF)':'transparent'; ?>;border-left:3px solid <?php echo $isActive?'#0EA5E9':'transparent'; ?>">
                <div style="display:flex;align-items:center;gap:.5rem">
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

    <!-- Lab Request Form + Today's Requests -->
    <div style="display:flex;flex-direction:column;gap:1.25rem">

        <!-- Patient info strip -->
        <?php if ($selected_patient): ?>
        <div class="patient-info-strip">
            <?php $avatarBg=$selected_patient['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)'; $initials=strtoupper(substr($selected_patient['first_name'],0,1).substr($selected_patient['last_name'],0,1)); ?>
            <div class="patient-avatar" style="background:<?php echo $avatarBg; ?>"><?php echo $initials; ?></div>
            <div>
                <div class="patient-info-name"><?php echo htmlspecialchars($selected_patient['last_name'].', '.$selected_patient['first_name']); ?></div>
                <div class="patient-info-meta"><?php echo $selected_patient['age']; ?> yrs · <?php echo htmlspecialchars($selected_patient['sex']); ?> · Queue <?php echo htmlspecialchars($selected_patient['queue_number']); ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Test selection form -->
        <div class="form-card">
            <div class="section-title"><i class="fas fa-flask"></i> Select Lab Tests</div>
            <form method="POST" action="lab_request.php<?php echo $preselect_qid?'?queue_id='.$preselect_qid:''; ?>">
                <input type="hidden" name="save_lab_request" value="1">
                <input type="hidden" name="l_patient_id" value="<?php echo $selected_patient['patient_id'] ?? ''; ?>">
                <input type="hidden" name="l_queue_id"   value="<?php echo $selected_patient['queue_id']   ?? ''; ?>">

                <!-- Urgency & Notes -->
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.5rem">
                    <div class="form-group">
                        <label class="form-label"><i class="fas fa-exclamation-circle"></i> Urgency <span class="req">*</span></label>
                        <select name="urgency" class="form-select">
                            <option value="Routine">Routine</option>
                            <option value="Urgent">Urgent</option>
                            <option value="STAT">STAT (Emergency)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><i class="fas fa-sticky-note"></i> Additional Notes</label>
                        <input type="text" name="lab_notes" class="form-input" placeholder="Special instructions...">
                    </div>
                </div>

                <!-- Quick select chips -->
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1.25rem;padding:.875rem;background:#F8FAFC;border-radius:10px;border:1.5px solid #E2E8F0">
                    <span style="font-size:.72rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.4px;width:100%;margin-bottom:.25rem">Quick Select</span>
                    <?php foreach(['Complete Blood Count (CBC)','Routine Urinalysis','Blood Glucose (FBS)','Chest X-Ray','Creatinine','SGPT (ALT)','HBsAg','Dengue NS1/IgM/IgG'] as $qs): ?>
                    <button type="button" onclick="toggleQuickTest(this,'<?php echo addslashes($qs); ?>')"
                            style="padding:.35rem .875rem;border-radius:20px;border:1.5px solid #E2E8F0;background:#fff;font-size:.78rem;font-weight:600;color:#475569;cursor:pointer;transition:all .2s"
                            data-test="<?php echo htmlspecialchars($qs); ?>">
                        <?php echo htmlspecialchars($qs); ?>
                    </button>
                    <?php endforeach; ?>
                </div>

                <!-- Test categories -->
                <?php foreach ($test_categories as $cat => $tests): ?>
                <div style="margin-bottom:1.25rem">
                    <div style="font-weight:700;font-size:.8rem;color:#475569;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.625rem;display:flex;align-items:center;gap:.5rem">
                        <i class="fas fa-vial" style="color:var(--primary-color)"></i> <?php echo $cat; ?>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.5rem">
                        <?php foreach ($tests as $test): ?>
                        <label class="lab-check-item" style="display:flex;align-items:center;gap:.625rem;padding:.625rem .875rem;border:1.5px solid #E2E8F0;border-radius:8px;cursor:pointer;transition:all .2s;font-size:.85rem;font-weight:500;color:#334155"
                               onmouseover="this.style.borderColor='#0EA5E9'" onmouseout="if(!this.querySelector('input').checked)this.style.borderColor='#E2E8F0'">
                            <input type="checkbox" name="test_types[]" value="<?php echo htmlspecialchars($test); ?>"
                                   style="width:16px;height:16px;accent-color:#0EA5E9;flex-shrink:0"
                                   onchange="this.closest('label').style.borderColor=this.checked?'#0EA5E9':'#E2E8F0';this.closest('label').style.background=this.checked?'linear-gradient(135deg,#EFF6FF,#F0FEFF)':'transparent'">
                            <?php echo htmlspecialchars($test); ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Selected tests preview -->
                <div id="selectedTestsPreview" style="display:none;background:#EFF6FF;border:1.5px solid #BAE6FD;border-radius:10px;padding:.875rem 1rem;margin-bottom:1.25rem">
                    <div style="font-size:.75rem;font-weight:700;color:#0369A1;margin-bottom:.5rem">SELECTED TESTS:</div>
                    <div id="selectedTestsList" style="display:flex;flex-wrap:wrap;gap:.375rem"></div>
                </div>

                <div class="form-actions">
                    <a href="doctor_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <button type="submit" class="btn btn-purple"><i class="fas fa-paper-plane"></i> Submit Lab Request</button>
                </div>
            </form>
        </div>

        <!-- Today's Requests -->
        <?php if (!empty($today_requests)): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-clock-rotate-left"></i> Today's Lab Requests</div></div>
            <div style="overflow-x:auto">
                <table class="data-table">
                    <thead><tr><th>Patient</th><th>Queue</th><th>Test</th><th>Urgency</th><th>Status</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach ($today_requests as $tr):
                        $uc = 'badge-routine';
                        if($tr['urgency']==='Urgent')$uc='badge-urgent';
                        elseif($tr['urgency']==='STAT')$uc='badge-stat';
                        $sc = $tr['status']==='completed'?'badge-completed':'badge-pending';
                    ?>
                    <tr>
                        <td style="font-weight:600;font-size:.875rem"><?php echo htmlspecialchars($tr['patient_name']); ?></td>
                        <td><span class="queue-number" style="font-size:.8rem"><?php echo htmlspecialchars($tr['queue_number']); ?></span></td>
                        <td style="font-size:.875rem"><?php echo htmlspecialchars($tr['test_type']); ?></td>
                        <td><span class="badge <?php echo $uc; ?>"><?php echo htmlspecialchars($tr['urgency']); ?></span></td>
                        <td><span class="badge <?php echo $sc; ?>"><?php echo ucfirst($tr['status']); ?></span></td>
                        <td class="time-mono"><?php echo htmlspecialchars($tr['requested_at']); ?></td>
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
function toggleQuickTest(btn, testName) {
    const isOn = btn.dataset.on === '1';
    btn.dataset.on = isOn ? '' : '1';
    btn.style.background = isOn ? '#fff' : 'linear-gradient(135deg,#0EA5E9,#3B82F6)';
    btn.style.color       = isOn ? '#475569' : '#fff';
    btn.style.borderColor = isOn ? '#E2E8F0' : '#0EA5E9';
    // Sync with checkboxes
    document.querySelectorAll('input[type=checkbox]').forEach(cb => {
        if (cb.value === testName) {
            cb.checked = !isOn;
            cb.closest('label').style.borderColor = !isOn ? '#0EA5E9' : '#E2E8F0';
            cb.closest('label').style.background  = !isOn ? 'linear-gradient(135deg,#EFF6FF,#F0FEFF)' : 'transparent';
        }
    });
    updateSelectedPreview();
}

document.querySelectorAll('input[type=checkbox]').forEach(cb => {
    cb.addEventListener('change', updateSelectedPreview);
});

function updateSelectedPreview() {
    const checked = [...document.querySelectorAll('input[name="test_types[]"]:checked')].map(c => c.value);
    const preview = document.getElementById('selectedTestsPreview');
    const list    = document.getElementById('selectedTestsList');
    if (checked.length === 0) { preview.style.display = 'none'; return; }
    preview.style.display = 'block';
    list.innerHTML = checked.map(t => `<span style="background:#fff;border:1.5px solid #BAE6FD;color:#0369A1;padding:.2rem .625rem;border-radius:20px;font-size:.75rem;font-weight:600">${t}</span>`).join('');
}
</script>