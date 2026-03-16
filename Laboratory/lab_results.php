<?php
require_once __DIR__ . '/auth_lab.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Upload Lab Results';
$page_subtitle = 'Enter test results and notify the requesting doctor';
$current_page  = 'lab_results';
$lab_id = $_SESSION['user_id'];

$success = $error = '';

// POST: upload result
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['upload_result'])) {
    $id            = (int)$_POST['request_id'];
    $result_value  = trim($_POST['result_value']);
    $result_status = $_POST['result_status'];
    $result_notes  = trim($_POST['result_notes'] ?? '');

    if (!$result_value) {
        $error = "Result value is required.";
    } elseif (!in_array($result_status, ['normal','abnormal','inconclusive'])) {
        $error = "Please select a valid result status.";
    } else {
        try {
            $stmt = $conn->prepare("
                UPDATE lab_requests
                SET status='completed', result_value=?, result_status=?, result_notes=?,
                    processed_by=?, result_at=NOW()
                WHERE id=? AND status IN ('in_progress','collected')
            ");
            $stmt->execute([$result_value, $result_status, $result_notes, $lab_id, $id]);
            if ($stmt->rowCount()) {
                // Update queue status back to doctor if result is completed
                $conn->query("
                    UPDATE queue q
                    JOIN lab_requests lr ON lr.queue_id=q.id
                    SET q.status='doctor'
                    WHERE lr.id=$id AND q.status='laboratory'
                ");
                $success = "Results uploaded successfully! Doctor has been notified.";
            } else {
                $error = "Could not upload results. Test may not be in progress.";
            }
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

// Preload
$preload = null;
if (isset($_GET['id'])) {
    try {
        $preload = $conn->query("
            SELECT lr.*, CONCAT(p.last_name,', ',p.first_name) AS patient_name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
                   q.queue_number, u.full_name AS doctor_name,
                   TIME_FORMAT(lr.collected_at,'%h:%i %p') AS collected_time,
                   TIME_FORMAT(lr.result_at,'%h:%i %p') AS result_time
            FROM lab_requests lr
            JOIN patients p ON p.id=lr.patient_id
            LEFT JOIN queue q ON q.id=lr.queue_id
            LEFT JOIN users u ON u.id=lr.doctor_id
            WHERE lr.id=" . (int)$_GET['id']
        )->fetch();
    } catch (Exception $e) {}
}

// All in_progress + today's completed
$in_progress = [];
try {
    $in_progress = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency, lr.status, lr.result_status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               q.queue_number
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        LEFT JOIN queue q ON q.id=lr.queue_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.status IN ('in_progress','completed')
        ORDER BY FIELD(lr.status,'in_progress','completed'), FIELD(lr.urgency,'STAT','Urgent','Routine')
    ")->fetchAll();
} catch (Exception $e) {}

// Reference ranges (for display)
$reference = [
    'Complete Blood Count (CBC)' => 'WBC: 4.5–11.0 ×10³/µL | RBC: 4.5–5.5 ×10⁶/µL | Hgb: 13.5–17.5 g/dL | Hct: 41–53% | Plt: 150–400 ×10³/µL',
    'Blood Glucose (FBS)'        => 'Normal: 70–100 mg/dL | Prediabetes: 100–125 mg/dL | Diabetes: ≥126 mg/dL',
    'Urinalysis'                 => 'Color: Pale yellow | Clarity: Clear | pH: 4.5–8.0 | Protein: Negative | Glucose: Negative',
    'Creatinine'                 => 'Male: 0.74–1.35 mg/dL | Female: 0.59–1.04 mg/dL',
    'Uric Acid'                  => 'Male: 3.5–7.2 mg/dL | Female: 2.6–6.0 mg/dL',
    'Cholesterol'                => 'Desirable: <200 mg/dL | Borderline: 200–239 mg/dL | High: ≥240 mg/dL',
    'Blood Typing'               => 'ABO Group: A/B/AB/O | Rh Factor: Positive/Negative',
];

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:320px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: In Progress + Completed list -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-list"></i> Today's Tests</div></div>
        <div style="max-height:680px;overflow-y:auto">
            <?php if (empty($in_progress)): ?>
                <div class="empty-state"><i class="fas fa-microscope"></i><p>No tests to show</p></div>
            <?php else: foreach ($in_progress as $r):
                $uc = $r['urgency']==='STAT'?'badge-stat':($r['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                $sc = $r['status']==='in_progress'?'badge-in_progress':'badge-completed';
                $selected = isset($_GET['id']) && (int)$_GET['id']===$r['id'];
            ?>
            <a href="lab_results.php?id=<?php echo $r['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $selected?'rgba(16,185,129,.06)':'transparent'; ?>">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.3rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <span class="badge <?php echo $uc; ?>"><?php echo $r['urgency']; ?></span>
                </div>
                <div style="font-size:.8rem;color:#64748B;margin-bottom:.3rem"><?php echo htmlspecialchars($r['test_type']); ?></div>
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <span class="badge <?php echo $sc; ?>"><?php echo str_replace('_',' ',ucfirst($r['status'])); ?></span>
                    <?php if ($r['result_status']): ?>
                    <span class="badge badge-<?php echo $r['result_status']; ?>"><?php echo ucfirst($r['result_status']); ?></span>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT -->
    <div>
        <?php if ($preload): ?>

        <!-- Test Info -->
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-flask"></i> <?php echo htmlspecialchars($preload['test_type']); ?></div>
                <span class="badge badge-<?php echo str_replace(' ','_',$preload['status']); ?>"><?php echo str_replace('_',' ',ucfirst($preload['status'])); ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1.25rem">
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Patient</div>
                        <div style="font-weight:700"><?php echo htmlspecialchars($preload['patient_name']); ?></div>
                        <div style="font-size:.75rem;color:#64748B"><?php echo $preload['age']; ?> yrs · <?php echo $preload['sex']; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Requesting Doctor</div>
                        <div style="font-weight:700"><?php echo htmlspecialchars($preload['doctor_name']); ?></div>
                        <div style="font-size:.75rem;color:#64748B">Queue: <?php echo htmlspecialchars($preload['queue_number']??'N/A'); ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Collected</div>
                        <div style="font-weight:700"><?php echo $preload['collected_time'] ?? 'N/A'; ?></div>
                    </div>
                </div>

                <?php
                // Show reference range if available
                $ref_key = null;
                foreach (array_keys($reference) as $k) {
                    if (stripos($preload['test_type'], explode('(',$k)[0]) !== false) { $ref_key = $k; break; }
                }
                if ($ref_key):
                ?>
                <div style="margin-top:1.25rem;background:#F0FDF4;border:1.5px solid #6EE7B7;border-radius:10px;padding:1rem">
                    <div style="font-size:.75rem;font-weight:700;color:#065f46;margin-bottom:.4rem"><i class="fas fa-info-circle"></i> Reference Range</div>
                    <div style="font-size:.8rem;color:#047857;font-family:'JetBrains Mono',monospace"><?php echo $reference[$ref_key]; ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (in_array($preload['status'], ['in_progress','collected'])): ?>
        <!-- Upload Form -->
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-upload"></i> Enter Results</div></div>
            <div class="panel-body">
                <form method="POST">
                    <input type="hidden" name="request_id" value="<?php echo $preload['id']; ?>">
                    <div class="form-grid" style="grid-template-columns:1fr 1fr;margin-bottom:1.5rem">
                        <div class="form-group full">
                            <label class="form-label">Result Value <span class="req">*</span></label>
                            <textarea name="result_value" class="form-textarea" rows="4" placeholder="Enter the test result values here (e.g., WBC: 5.2, RBC: 4.8, Hgb: 14.2...)" required><?php echo htmlspecialchars($_POST['result_value'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Result Status <span class="req">*</span></label>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:.75rem;margin-top:.25rem">
                                <?php foreach (['normal'=>['#059669','#D1FAE5','#6EE7B7','fa-check-circle'],'abnormal'=>['#DC2626','#FEE2E2','#FCA5A5','fa-exclamation-circle'],'inconclusive'=>['#D97706','#FEF3C7','#FDE68A','fa-question-circle']] as $val=>[$col,$bg,$border,$icon]): ?>
                                <label style="cursor:pointer">
                                    <input type="radio" name="result_status" value="<?php echo $val; ?>" required style="display:none" class="rs-radio"
                                           onchange="document.querySelectorAll('.rs-card').forEach(c=>c.style.borderColor='#E2E8F0');this.closest('.rs-card').style.borderColor='<?php echo $col; ?>'">
                                    <div class="rs-card" style="background:<?php echo $bg; ?>;border:2.5px solid #E2E8F0;border-radius:10px;padding:1rem;text-align:center;transition:all .2s">
                                        <i class="fas <?php echo $icon; ?>" style="font-size:1.5rem;color:<?php echo $col; ?>;display:block;margin-bottom:.4rem"></i>
                                        <div style="font-weight:700;font-size:.8rem;color:<?php echo $col; ?>"><?php echo ucfirst($val); ?></div>
                                    </div>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Additional Notes</label>
                            <textarea name="result_notes" class="form-textarea" rows="4" placeholder="Remarks, observations, or special notes..."><?php echo htmlspecialchars($_POST['result_notes'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <!-- Notify doctor info box -->
                    <div style="background:linear-gradient(135deg,rgba(16,185,129,.08),rgba(5,150,105,.04));border:1.5px solid #6EE7B7;border-radius:10px;padding:1rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.875rem">
                        <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#10B981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas fa-bell"></i></div>
                        <div>
                            <div style="font-weight:700;color:#065f46;font-size:.875rem">Doctor will be automatically notified</div>
                            <div style="font-size:.8rem;color:#059669">Results will appear on Dr. <?php echo htmlspecialchars($preload['doctor_name']); ?>'s Lab Results page immediately.</div>
                        </div>
                    </div>

                    <div class="form-actions" style="border:none;padding:0;margin:0">
                        <a href="lab_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                        <button type="submit" name="upload_result" class="btn btn-primary"><i class="fas fa-upload"></i> Upload & Notify Doctor</button>
                    </div>
                </form>
            </div>
        </div>

        <?php elseif ($preload['status']==='completed'): ?>
        <!-- View completed result -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-vials"></i> Test Result</div>
                <?php $rc = $preload['result_status']; ?>
                <span class="badge badge-<?php echo $rc; ?>"><?php echo ucfirst($rc); ?></span>
            </div>
            <div class="panel-body">
                <div style="background:<?php echo $rc==='abnormal'?'#FEF2F2':($rc==='inconclusive'?'#FFFBEB':'#F0FDF4'); ?>;border:2px solid <?php echo $rc==='abnormal'?'#FCA5A5':($rc==='inconclusive'?'#FDE68A':'#6EE7B7'); ?>;border-radius:12px;padding:1.5rem;margin-bottom:1.25rem">
                    <div style="font-size:.75rem;font-weight:700;color:<?php echo $rc==='abnormal'?'#DC2626':($rc==='inconclusive'?'#D97706':'#059669'); ?>;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.75rem"><i class="fas <?php echo $rc==='abnormal'?'fa-exclamation-circle':($rc==='inconclusive'?'fa-question-circle':'fa-check-circle'); ?>"></i> Result Value</div>
                    <div style="font-family:'JetBrains Mono',monospace;font-size:.9rem;white-space:pre-wrap;color:#0F172A"><?php echo htmlspecialchars($preload['result_value']); ?></div>
                </div>
                <?php if ($preload['result_notes']): ?>
                <div style="margin-bottom:1.25rem">
                    <div style="font-size:.75rem;font-weight:600;color:#64748B;text-transform:uppercase;margin-bottom:.5rem">Notes</div>
                    <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:.875rem;font-size:.875rem"><?php echo htmlspecialchars($preload['result_notes']); ?></div>
                </div>
                <?php endif; ?>
                <div style="display:flex;gap:.75rem;align-items:center;font-size:.8rem;color:#64748B">
                    <i class="fas fa-clock"></i> Completed: <?php echo $preload['result_time']; ?>
                    &nbsp;·&nbsp; <i class="fas fa-bell" style="color:#10B981"></i> Doctor notified
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-upload"></i>
                <p>Select a test from the left to upload results</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>