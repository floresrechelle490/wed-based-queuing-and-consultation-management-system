<?php
require_once __DIR__ . '/auth_nurse.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Perform Treatment';
$page_subtitle = 'Record treatment procedures and patient notes';
$current_page  = 'nurse_treatment';
$nurse_id      = $_SESSION['user_id'];

$success = $error = '';

// POST: save treatment record
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_treatment'])) {
    $queue_id       = (int)$_POST['queue_id'];
    $patient_id     = (int)$_POST['patient_id'];
    $procedure_done = trim($_POST['procedure_done']);
    $notes          = trim($_POST['notes'] ?? '');
    $next_dest      = $_POST['next_destination'];

    if (!$procedure_done) {
        $error = "Procedure performed is required.";
    } elseif (!in_array($next_dest, ['doctor','pharmacy','done'])) {
        $error = "Please select where to send the patient.";
    } else {
        try {
            // Insert or update treatment record
            $stmt = $conn->prepare("
                INSERT INTO treatment_records (patient_id, queue_id, nurse_id, procedure_done, notes, next_destination, status)
                VALUES (?,?,?,?,?,?,'completed')
                ON DUPLICATE KEY UPDATE procedure_done=VALUES(procedure_done), notes=VALUES(notes), next_destination=VALUES(next_destination), status='completed'
            ");
            $stmt->execute([$patient_id, $queue_id, $nurse_id, $procedure_done, $notes, $next_dest]);

            // Route patient
            $new_status = $next_dest === 'done' ? 'done' : $next_dest;
            $conn->prepare("UPDATE queue SET status=? WHERE id=?")->execute([$new_status, $queue_id]);

            // Log routing
            $conn->prepare("INSERT INTO routing_logs (queue_id, routed_by, from_status, destination, note) VALUES (?,?,'treatment',?,?)")
                 ->execute([$queue_id, $nurse_id, $next_dest, "Treatment completed by nurse."]);

            $success = "Treatment recorded. Patient sent to " . ucfirst($next_dest) . ".";
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

// Preload patient
$preload = null;
if (isset($_GET['queue_id'])) {
    try {
        $preload = $conn->query("
            SELECT q.id AS queue_id, q.queue_number, q.priority, q.status,
                   p.id AS patient_id, CONCAT(p.last_name,', ',p.first_name) AS name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
                   p.blood_type, p.allergies,
                   vs.blood_pressure, vs.heart_rate, vs.temperature, vs.oxygen_saturation, vs.weight,
                   c.diagnosis, c.treatment_plan, c.chief_complaint,
                   tr.procedure_done AS prev_procedure, tr.notes AS prev_notes
            FROM queue q
            JOIN patients p ON p.id=q.patient_id
            LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.taken_at)=CURDATE()
            LEFT JOIN consultations c ON c.queue_id=q.id
            LEFT JOIN treatment_records tr ON tr.queue_id=q.id AND tr.nurse_id={$nurse_id}
            WHERE q.id=" . (int)$_GET['queue_id']
        )->fetch();
    } catch (Exception $e) {}
}

// Treatment queue patients for left panel
$queue_list = [];
try {
    $queue_list = $conn->query("
        SELECT q.id, q.queue_number, q.priority,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS arrived_at
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='treatment'
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), q.updated_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

// Common procedures for quick-select
$procedures = [
    'Wound dressing and cleaning',
    'IV line insertion',
    'Nebulization',
    'Injection administration',
    'Blood pressure monitoring',
    'Blood glucose monitoring',
    'Wound suturing',
    'Catheter insertion',
    'Oxygen therapy',
    'Hot/Cold compress application',
    'ECG monitoring',
    'Specimen collection assistance',
];

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:300px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: Patient list -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-list-ol"></i> Queue (<?php echo count($queue_list); ?>)</div></div>
        <div style="max-height:650px;overflow-y:auto">
            <?php if (empty($queue_list)): ?>
                <div class="empty-state"><i class="fas fa-user-clock"></i><p>No patients in queue</p></div>
            <?php else: foreach ($queue_list as $q):
                $pc = 'badge-regular';
                if ($q['priority']==='Emergency') $pc='badge-emergency';
                elseif ($q['priority']==='Senior') $pc='badge-senior';
                elseif ($q['priority']==='PWD')    $pc='badge-pwd';
                elseif ($q['priority']==='Pregnant') $pc='badge-pregnant';
                $selected = isset($_GET['queue_id']) && (int)$_GET['queue_id']===$q['id'];
            ?>
            <a href="nurse_treatment.php?queue_id=<?php echo $q['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $selected?'rgba(245,158,11,.06)':'transparent'; ?>">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.25rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($q['name']); ?></div>
                    <span class="badge <?php echo $pc; ?>" style="font-size:.65rem"><?php echo $q['priority']; ?></span>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <span class="queue-number"><?php echo htmlspecialchars($q['queue_number']); ?></span>
                    <span class="time-mono" style="font-size:.7rem"><?php echo $q['arrived_at']; ?></span>
                </div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT -->
    <div>
        <?php if ($preload): ?>

        <!-- Patient Info -->
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-user"></i> Patient Information</div>
                <?php $pc='badge-regular';
                if ($preload['priority']==='Emergency') $pc='badge-emergency';
                elseif ($preload['priority']==='Senior') $pc='badge-senior';
                elseif ($preload['priority']==='PWD') $pc='badge-pwd';
                elseif ($preload['priority']==='Pregnant') $pc='badge-pregnant';
                ?><span class="badge <?php echo $pc; ?>"><?php echo $preload['priority']; ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1.25rem;margin-bottom:1.25rem">
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Patient</div>
                        <div style="font-weight:800;font-size:1rem"><?php echo htmlspecialchars($preload['name']); ?></div>
                        <div style="font-size:.8rem;color:#64748B"><?php echo $preload['age']; ?> yrs · <?php echo $preload['sex']; ?><?php if ($preload['blood_type']): ?> · <?php echo $preload['blood_type']; ?><?php endif; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Queue #</div>
                        <span class="queue-number" style="font-size:1.1rem"><?php echo htmlspecialchars($preload['queue_number']); ?></span>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Doctor's Diagnosis</div>
                        <div style="font-size:.875rem;font-weight:600;color:#0F172A"><?php echo htmlspecialchars($preload['diagnosis'] ?? 'No diagnosis recorded'); ?></div>
                    </div>
                </div>

                <!-- Vitals chips -->
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:<?php echo $preload['allergies']?'1rem':'0'; ?>">
                    <?php if ($preload['blood_pressure']): ?><span style="background:#FFF;border:1.5px solid #E2E8F0;border-radius:8px;padding:.3rem .75rem;font-size:.75rem;font-weight:600;color:#334155"><i class="fas fa-heart" style="color:#EF4444"></i> <?php echo $preload['blood_pressure']; ?></span><?php endif; ?>
                    <?php if ($preload['heart_rate']): ?><span style="background:#FFF;border:1.5px solid #E2E8F0;border-radius:8px;padding:.3rem .75rem;font-size:.75rem;font-weight:600;color:#334155"><i class="fas fa-heartbeat" style="color:#F59E0B"></i> <?php echo $preload['heart_rate']; ?> bpm</span><?php endif; ?>
                    <?php if ($preload['temperature']): ?><span style="background:#FFF;border:1.5px solid #E2E8F0;border-radius:8px;padding:.3rem .75rem;font-size:.75rem;font-weight:600;color:#334155"><i class="fas fa-thermometer-half" style="color:#0EA5E9"></i> <?php echo $preload['temperature']; ?>°C</span><?php endif; ?>
                    <?php if ($preload['oxygen_saturation']): ?><span style="background:#FFF;border:1.5px solid #E2E8F0;border-radius:8px;padding:.3rem .75rem;font-size:.75rem;font-weight:600;color:#334155"><i class="fas fa-lungs" style="color:#8B5CF6"></i> SpO2: <?php echo $preload['oxygen_saturation']; ?>%</span><?php endif; ?>
                </div>

                <?php if ($preload['allergies']): ?>
                <div style="background:#FEF2F2;border:1.5px solid #FCA5A5;border-radius:8px;padding:.75rem 1rem;font-size:.875rem;color:#DC2626"><i class="fas fa-exclamation-triangle"></i> <strong>Allergies:</strong> <?php echo htmlspecialchars($preload['allergies']); ?></div>
                <?php endif; ?>

                <?php if ($preload['treatment_plan']): ?>
                <div style="margin-top:1rem;background:#FFFBEB;border:1.5px solid #FDE68A;border-radius:8px;padding:.875rem 1rem">
                    <div style="font-size:.75rem;font-weight:700;color:#92400E;margin-bottom:.3rem"><i class="fas fa-clipboard-list"></i> Doctor's Treatment Plan</div>
                    <div style="font-size:.875rem;color:#78350F"><?php echo htmlspecialchars($preload['treatment_plan']); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Treatment Form -->
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-notes-medical"></i> Record Treatment</div></div>
            <div class="panel-body">
                <!-- Quick procedure chips -->
                <div style="margin-bottom:1.25rem">
                    <div style="font-size:.8rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.75rem">Quick Select Procedure</div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                        <?php foreach ($procedures as $proc): ?>
                        <button type="button" onclick="setProcedure(<?php echo json_encode($proc); ?>)"
                            style="padding:.35rem .875rem;border:2px solid #E2E8F0;border-radius:20px;background:#fff;font-size:.78rem;font-weight:600;color:#475569;cursor:pointer;transition:all .2s"
                            onmouseover="this.style.borderColor='#0EA5E9';this.style.color='#D97706'"
                            onmouseout="this.style.borderColor='#E2E8F0';this.style.color='#475569'">
                            <?php echo htmlspecialchars($proc); ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="queue_id" value="<?php echo $preload['queue_id']; ?>">
                    <input type="hidden" name="patient_id" value="<?php echo $preload['patient_id']; ?>">

                    <div class="form-grid" style="margin-bottom:1.5rem">
                        <div class="form-group full">
                            <label class="form-label">Procedure Performed <span class="req">*</span></label>
                            <textarea name="procedure_done" id="procedureField" class="form-textarea" rows="3" placeholder="Describe the treatment procedure performed..." required><?php echo htmlspecialchars($preload['prev_procedure'] ?? $_POST['procedure_done'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group full">
                            <label class="form-label">Notes & Observations</label>
                            <textarea name="notes" class="form-textarea" rows="3" placeholder="Patient response, observations, special notes..."><?php echo htmlspecialchars($preload['prev_notes'] ?? $_POST['notes'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <!-- Send Patient To -->
                    <div style="margin-bottom:1.5rem">
                        <div style="font-size:.875rem;font-weight:700;color:#0F172A;margin-bottom:1rem"><i class="fas fa-share-nodes" style="color:#F59E0B"></i> Send Patient To <span class="req">*</span></div>
                        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem">
                            <?php
                            $dests = [
                                'doctor'   => ['linear-gradient(135deg,#0EA5E9,#3B82F6)', 'fa-user-doctor',   'Doctor',   'For further consultation'],
                                'pharmacy' => ['linear-gradient(135deg,#10B981,#059669)', 'fa-pills',         'Pharmacy', 'Pick up medicines'],
                                'done'     => ['linear-gradient(135deg,#8B5CF6,#6366F1)', 'fa-check-circle',  'Discharge','Treatment complete'],
                            ];
                            foreach ($dests as $key=>[$grad,$icon,$label,$sub]):
                            ?>
                            <label style="cursor:pointer">
                                <input type="radio" name="next_destination" value="<?php echo $key; ?>" required style="display:none"
                                       onchange="document.querySelectorAll('.dest-card').forEach(c=>{c.style.borderColor='#E2E8F0';c.style.background='#fff'});this.closest('.dest-card').style.borderColor='#0EA5E9';this.closest('.dest-card').style.background='#EFF6FF'">
                                <div class="dest-card">
                                    <div class="dest-icon" style="background:<?php echo $grad; ?>"><i class="fas <?php echo $icon; ?>"></i></div>
                                    <div style="font-weight:700;font-size:.9rem;color:#0F172A;margin-bottom:.25rem"><?php echo $label; ?></div>
                                    <div style="font-size:.75rem;color:#64748B"><?php echo $sub; ?></div>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-actions" style="border:none;padding:0;margin:0">
                        <a href="nurse_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                        <button type="submit" name="save_treatment" class="btn btn-primary"><i class="fas fa-save"></i> Save & Route Patient</button>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-notes-medical"></i>
                <p>Select a patient from the left queue to begin treatment</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function setProcedure(text) {
    const field = document.getElementById('procedureField');
    field.value = field.value ? field.value + '\n' + text : text;
    field.focus();
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>