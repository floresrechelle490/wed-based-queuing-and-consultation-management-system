<?php
require_once __DIR__ . '/auth_doctor.php';
require_once __DIR__ . '/db.php';

$page_title    = 'E-Prescriptions';
$page_subtitle = 'Create and send electronic prescriptions to pharmacy';
$current_page  = 'doctor_prescriptions';

$doctor_id = $_SESSION['user_id'];

// ── Save Prescription ─────────────────────────────────────────────────
$rx_success = ''; $rx_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prescription'])) {
    $rx_pid    = intval($_POST['rx_patient_id'] ?? 0);
    $rx_qid    = intval($_POST['rx_queue_id']   ?? 0);
    $rx_notes  = trim($_POST['rx_notes']         ?? '');
    $medicines = $_POST['medicine']              ?? [];
    if ($rx_pid && $rx_qid && !empty(array_filter($medicines))) {
        try {
            $rxins = $conn->prepare("INSERT INTO prescriptions(patient_id,queue_id,doctor_id,notes,status,created_at) VALUES(:pid,:qid,:did,:notes,'active',NOW())");
            $rxins->execute([':pid'=>$rx_pid,':qid'=>$rx_qid,':did'=>$doctor_id,':notes'=>$rx_notes]);
            $rx_id = $conn->lastInsertId();
            $added = 0;
            foreach ($medicines as $i => $med) {
                if (!trim($med)) continue;
                $rxi = $conn->prepare("INSERT INTO prescription_items(prescription_id,medicine_name,dosage,frequency,duration,route,instructions) VALUES(:rid,:med,:dos,:freq,:dur,:rt,:ins)");
                $rxi->execute([
                    ':rid'  => $rx_id,
                    ':med'  => trim($med),
                    ':dos'  => trim($_POST['dosage'][$i]       ?? ''),
                    ':freq' => trim($_POST['frequency'][$i]    ?? ''),
                    ':dur'  => trim($_POST['duration'][$i]     ?? ''),
                    ':rt'   => trim($_POST['route_med'][$i]    ?? 'Oral'),
                    ':ins'  => trim($_POST['instructions'][$i] ?? ''),
                ]);
                $added++;
            }
            $conn->prepare("UPDATE queue SET status='pharmacy',updated_at=NOW() WHERE id=:id")->execute([':id'=>$rx_qid]);
            $rx_success = "Prescription with {$added} medicine(s) sent to pharmacy!";
        } catch (Exception $e) { $rx_error = "Error: " . $e->getMessage(); }
    } else { $rx_error = "Please add at least one medicine."; }
}

// ── Patients in doctor queue ──────────────────────────────────────────
$queue_patients = [];
try {
    $qp = $conn->query("
        SELECT q.id, q.queue_number, q.priority,
               p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               p.date_of_birth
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
                   p.id AS patient_id, p.first_name, p.middle_name, p.last_name,
                   p.date_of_birth, p.sex, p.contact_no,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age
            FROM queue q JOIN patients p ON p.id=q.patient_id
            WHERE q.id=:qid LIMIT 1
        ");
        $sp->execute([':qid'=>$preselect_qid]);
        $selected_patient = $sp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// ── Today's prescriptions ─────────────────────────────────────────────
$today_rx = [];
try {
    $tr = $conn->query("
        SELECT rx.id, rx.status, rx.created_at,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               q.queue_number,
               (SELECT COUNT(*) FROM prescription_items WHERE prescription_id=rx.id) AS item_count
        FROM prescriptions rx
        JOIN patients p ON p.id=rx.patient_id
        JOIN queue q ON q.id=rx.queue_id
        WHERE DATE(rx.created_at)=CURDATE() AND rx.doctor_id={$doctor_id}
        ORDER BY rx.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $today_rx = $tr;
} catch (Exception $e) {}

// Common medicines for quick add
$common_meds = [
    'Amoxicillin 500mg','Paracetamol 500mg','Ibuprofen 400mg','Cetirizine 10mg',
    'Metformin 500mg','Amlodipine 5mg','Losartan 50mg','Atorvastatin 20mg',
    'Omeprazole 20mg','Co-Amoxiclav 625mg','Azithromycin 500mg','Prednisone 5mg',
];

require_once __DIR__ . '/header.php';
?>

<?php if ($rx_success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($rx_success); ?></div><?php endif; ?>
<?php if ($rx_error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($rx_error); ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:1.5rem" class="animate-2">

    <!-- Patient Selector -->
    <div style="display:flex;flex-direction:column;gap:1rem">
        <div class="panel" style="height:fit-content;position:sticky;top:1rem">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-user-clock"></i> Doctor Queue</div></div>
            <div style="max-height:400px;overflow-y:auto">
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
                <a href="doctor_prescriptions.php?queue_id=<?php echo $qp['id']; ?>"
                   style="display:block;padding:.875rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;transition:background .2s;background:<?php echo $isActive?'linear-gradient(135deg,#FFF7ED,#FFFBEB)':'transparent'; ?>;border-left:3px solid <?php echo $isActive?'#F59E0B':'transparent'; ?>">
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
    </div>

    <!-- Prescription Form -->
    <div style="display:flex;flex-direction:column;gap:1.25rem">

        <!-- Patient Strip -->
        <?php if ($selected_patient): ?>
        <div class="patient-info-strip" style="background:linear-gradient(135deg,#FFFBEB,#FFF7ED);border-color:#FDE68A">
            <?php $avatarBg=$selected_patient['sex']==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)'; $initials=strtoupper(substr($selected_patient['first_name'],0,1).substr($selected_patient['last_name'],0,1)); ?>
            <div class="patient-avatar" style="background:<?php echo $avatarBg; ?>"><?php echo $initials; ?></div>
            <div style="flex:1">
                <div class="patient-info-name"><?php echo htmlspecialchars($selected_patient['last_name'].', '.$selected_patient['first_name']); ?></div>
                <div class="patient-info-meta"><?php echo $selected_patient['age']; ?> yrs · <?php echo htmlspecialchars($selected_patient['sex']); ?> · DOB: <?php echo date('M d, Y',strtotime($selected_patient['date_of_birth'])); ?></div>
            </div>
            <div style="text-align:right">
                <div style="font-size:.72rem;font-weight:700;color:#92400E;text-transform:uppercase">Queue</div>
                <div class="queue-number"><?php echo htmlspecialchars($selected_patient['queue_number']); ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Rx Header (prescription paper look) -->
        <div class="form-card" style="border-top:5px solid #F59E0B">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.5rem;padding-bottom:1.25rem;border-bottom:2px dashed #E2E8F0">
                <div>
                    <div style="font-family:'Poppins',sans-serif;font-size:1.5rem;font-weight:800;color:#0F172A">℞ Electronic Prescription</div>
                    <div style="font-size:.8rem;color:#64748B">RHU Inabanga · <?php echo date('F j, Y'); ?></div>
                </div>
                <div style="text-align:right;font-size:.8rem;color:#64748B">
                    <div style="font-weight:700;color:#0F172A">Dr. <?php echo htmlspecialchars($_SESSION['full_name'] ?? ''); ?></div>
                    <div>Physician</div>
                </div>
            </div>

            <form method="POST" action="doctor_prescriptions.php<?php echo $preselect_qid?'?queue_id='.$preselect_qid:''; ?>" id="rxForm">
                <input type="hidden" name="save_prescription" value="1">
                <input type="hidden" name="rx_patient_id" value="<?php echo $selected_patient['patient_id'] ?? ''; ?>">
                <input type="hidden" name="rx_queue_id"   value="<?php echo $selected_patient['queue_id']   ?? ''; ?>">

                <!-- Quick add common medicines -->
                <div style="margin-bottom:1.5rem">
                    <div style="font-size:.75rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.4px;margin-bottom:.625rem">Quick Add</div>
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                        <?php foreach ($common_meds as $cm): ?>
                        <button type="button" onclick="addMedicineRow('<?php echo addslashes($cm); ?>')"
                                style="padding:.3rem .75rem;border-radius:20px;border:1.5px solid #E2E8F0;background:#F8FAFC;font-size:.75rem;font-weight:600;color:#475569;cursor:pointer;transition:all .2s"
                                onmouseover="this.style.borderColor='#F59E0B';this.style.background='#FFF7ED';this.style.color='#D97706'"
                                onmouseout="this.style.borderColor='#E2E8F0';this.style.background='#F8FAFC';this.style.color='#475569'">
                            + <?php echo htmlspecialchars($cm); ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Medicine rows -->
                <div id="medicineRows">
                    <!-- Starter row -->
                    <div class="rx-item" id="rxRow0">
                        <button type="button" class="rx-remove" onclick="removeRxRow(0)"><i class="fas fa-times"></i></button>
                        <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:.875rem;margin-bottom:.625rem">
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Medicine Name <span class="req">*</span></label>
                                <input type="text" name="medicine[]" class="form-input" placeholder="e.g. Amoxicillin 500mg" style="font-size:.875rem;padding:.7rem .875rem">
                            </div>
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Dosage</label>
                                <input type="text" name="dosage[]" class="form-input" placeholder="e.g. 1 tablet" style="font-size:.875rem;padding:.7rem .875rem">
                            </div>
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Route</label>
                                <select name="route_med[]" class="form-select" style="font-size:.875rem;padding:.7rem .875rem">
                                    <option>Oral</option><option>IV</option><option>IM</option><option>SQ</option><option>Topical</option><option>Inhalation</option><option>Sublingual</option>
                                </select>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr 2fr;gap:.875rem">
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Frequency</label>
                                <select name="frequency[]" class="form-select" style="font-size:.875rem;padding:.7rem .875rem">
                                    <option>Once daily</option><option>Twice daily (BID)</option><option>Three times daily (TID)</option><option>Four times daily (QID)</option><option>Every 4 hours</option><option>Every 6 hours</option><option>Every 8 hours</option><option>As needed (PRN)</option><option>At bedtime (HS)</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Duration</label>
                                <input type="text" name="duration[]" class="form-input" placeholder="e.g. 7 days" style="font-size:.875rem;padding:.7rem .875rem">
                            </div>
                            <div class="form-group">
                                <label class="form-label" style="font-size:.75rem">Instructions</label>
                                <input type="text" name="instructions[]" class="form-input" placeholder="e.g. Take after meals" style="font-size:.875rem;padding:.7rem .875rem">
                            </div>
                        </div>
                    </div>
                </div>

                <button type="button" onclick="addMedicineRow()" style="width:100%;padding:.75rem;border:2px dashed #E2E8F0;border-radius:10px;background:transparent;color:#64748B;font-weight:600;font-size:.875rem;cursor:pointer;margin:1rem 0;transition:all .2s"
                        onmouseover="this.style.borderColor='#0EA5E9';this.style.color='#0EA5E9'"
                        onmouseout="this.style.borderColor='#E2E8F0';this.style.color='#64748B'">
                    <i class="fas fa-plus"></i> Add Another Medicine
                </button>

                <div class="form-group" style="margin-bottom:1.5rem">
                    <label class="form-label"><i class="fas fa-sticky-note"></i> Prescription Notes</label>
                    <textarea name="rx_notes" class="form-textarea" rows="2" placeholder="Additional instructions for the patient or pharmacist..."></textarea>
                </div>

                <div class="form-actions">
                    <a href="doctor_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-paper-plane"></i> Send to Pharmacy</button>
                </div>
            </form>
        </div>

        <!-- Today's Prescriptions -->
        <?php if (!empty($today_rx)): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-clock-rotate-left"></i> Today's Prescriptions</div></div>
            <div class="panel-body" style="padding:0">
                <?php foreach ($today_rx as $rx):
                    $sc = $rx['status']==='active'?'badge-active':'badge-completed';
                ?>
                <div style="padding:1rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:1rem">
                    <div style="flex:1">
                        <div style="font-weight:700;font-size:.9rem;color:#0F172A"><?php echo htmlspecialchars($rx['patient_name']); ?></div>
                        <div style="font-size:.78rem;color:#64748B"><?php echo $rx['item_count']; ?> medicine(s) · Queue <?php echo htmlspecialchars($rx['queue_number']); ?></div>
                    </div>
                    <span class="badge <?php echo $sc; ?>"><?php echo ucfirst($rx['status']); ?></span>
                    <span class="time-mono"><?php echo date('h:i A',strtotime($rx['created_at'])); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>

<script>
let rowCount = 1;

function addMedicineRow(medName = '') {
    const container = document.getElementById('medicineRows');
    const idx = rowCount++;
    const div = document.createElement('div');
    div.className = 'rx-item';
    div.id = `rxRow${idx}`;
    div.innerHTML = `
        <button type="button" class="rx-remove" onclick="removeRxRow(${idx})"><i class="fas fa-times"></i></button>
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:.875rem;margin-bottom:.625rem">
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Medicine Name <span class="req">*</span></label>
                <input type="text" name="medicine[]" class="form-input" value="${medName}" placeholder="e.g. Amoxicillin 500mg" style="font-size:.875rem;padding:.7rem .875rem">
            </div>
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Dosage</label>
                <input type="text" name="dosage[]" class="form-input" placeholder="e.g. 1 tablet" style="font-size:.875rem;padding:.7rem .875rem">
            </div>
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Route</label>
                <select name="route_med[]" class="form-select" style="font-size:.875rem;padding:.7rem .875rem">
                    <option>Oral</option><option>IV</option><option>IM</option><option>SQ</option><option>Topical</option><option>Inhalation</option><option>Sublingual</option>
                </select>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 2fr;gap:.875rem">
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Frequency</label>
                <select name="frequency[]" class="form-select" style="font-size:.875rem;padding:.7rem .875rem">
                    <option>Once daily</option><option>Twice daily (BID)</option><option>Three times daily (TID)</option><option>Four times daily (QID)</option><option>Every 4 hours</option><option>Every 6 hours</option><option>Every 8 hours</option><option>As needed (PRN)</option><option>At bedtime (HS)</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Duration</label>
                <input type="text" name="duration[]" class="form-input" placeholder="e.g. 7 days" style="font-size:.875rem;padding:.7rem .875rem">
            </div>
            <div class="form-group">
                <label class="form-label" style="font-size:.75rem">Instructions</label>
                <input type="text" name="instructions[]" class="form-input" placeholder="e.g. Take after meals" style="font-size:.875rem;padding:.7rem .875rem">
            </div>
        </div>`;
    container.appendChild(div);
}

function removeRxRow(idx) {
    const rows = document.querySelectorAll('.rx-item');
    if (rows.length <= 1) { alert('At least one medicine is required.'); return; }
    const el = document.getElementById(`rxRow${idx}`);
    if (el) el.remove();
}
</script>