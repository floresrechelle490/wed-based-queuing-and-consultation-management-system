<?php
require_once __DIR__ . '/auth_lab.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Specimen Collection';
$page_subtitle = 'Record and confirm specimen collection from patients';
$current_page  = 'lab_specimen';
$lab_id = $_SESSION['user_id'];

$success = $error = '';

// Handle POST — mark specimen as collected
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['collect'])) {
    $id = (int)$_POST['request_id'];
    try {
        $stmt = $conn->prepare("UPDATE lab_requests SET status='collected', collected_by=?, collected_at=NOW() WHERE id=? AND status='pending'");
        $stmt->execute([$lab_id, $id]);
        if ($stmt->rowCount()) {
            $success = "Specimen collection recorded successfully.";
        } else {
            $error = "Request not found or already collected.";
        }
    } catch (Exception $e) { $error = "Error: " . $e->getMessage(); }
}

// Preload specific request if ?id= passed
$preload = null;
if (isset($_GET['id'])) {
    try {
        $preload = $conn->query("
            SELECT lr.*, CONCAT(p.last_name,', ',p.first_name) AS patient_name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex, p.blood_type,
                   q.queue_number, q.priority, u.full_name AS doctor_name
            FROM lab_requests lr
            JOIN patients p ON p.id=lr.patient_id
            LEFT JOIN queue q ON q.id=lr.queue_id
            LEFT JOIN users u ON u.id=lr.doctor_id
            WHERE lr.id=" . (int)$_GET['id']
        )->fetch();
    } catch (Exception $e) {}
}

// All pending requests
$pending = [];
try {
    $pending = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               q.queue_number, q.priority,
               TIME_FORMAT(lr.created_at,'%h:%i %p') AS requested_at,
               u.full_name AS doctor_name
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        LEFT JOIN queue q ON q.id=lr.queue_id
        LEFT JOIN users u ON u.id=lr.doctor_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.status='pending'
        ORDER BY FIELD(lr.urgency,'STAT','Urgent','Routine'), lr.created_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:340px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: Pending list -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-inbox"></i> Pending (<?php echo count($pending); ?>)</div></div>
        <div style="max-height:620px;overflow-y:auto">
            <?php if (empty($pending)): ?>
                <div class="empty-state"><i class="fas fa-check-circle"></i><p>All specimens collected!</p></div>
            <?php else: foreach ($pending as $r):
                $uc = $r['urgency']==='STAT'?'badge-stat':($r['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                $selected = isset($_GET['id']) && (int)$_GET['id']===$r['id'];
            ?>
            <a href="lab_specimen.php?id=<?php echo $r['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $selected?'linear-gradient(135deg,rgba(16,185,129,.08),rgba(5,150,105,.04))':'transparent'; ?>;transition:background .2s"
               onmouseover="if(!<?php echo $selected?'true':'false'; ?>)this.style.background='rgba(16,185,129,.04)'"
               onmouseout="if(!<?php echo $selected?'true':'false'; ?>)this.style.background='transparent'">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.25rem">
                    <div style="font-weight:700;font-size:.875rem;color:#0F172A"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <span class="badge <?php echo $uc; ?>"><?php echo $r['urgency']; ?></span>
                </div>
                <div style="font-size:.8rem;color:#64748B;margin-bottom:.25rem"><i class="fas fa-flask" style="color:#10B981"></i> <?php echo htmlspecialchars($r['test_type']); ?></div>
                <div style="font-size:.75rem;color:#94A3B8"><span class="queue-number"><?php echo htmlspecialchars($r['queue_number']??''); ?></span> · <?php echo $r['requested_at']; ?></div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT: Collection form -->
    <div>
        <?php if ($preload): ?>
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-user"></i> Patient Information</div>
                <?php
                $uc = $preload['urgency']==='STAT'?'badge-stat':($preload['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                ?><span class="badge <?php echo $uc; ?>"><?php echo $preload['urgency']; ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem">
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.3rem">Patient Name</div>
                        <div style="font-weight:800;font-size:1.1rem;color:#0F172A"><?php echo htmlspecialchars($preload['patient_name']); ?></div>
                        <div style="font-size:.8rem;color:#64748B;margin-top:.2rem"><?php echo $preload['age']; ?> yrs · <?php echo $preload['sex']; ?> <?php if ($preload['blood_type']): ?>· Blood Type: <?php echo $preload['blood_type']; ?><?php endif; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.3rem">Test Requested</div>
                        <div style="font-weight:800;font-size:1.1rem;color:#059669"><?php echo htmlspecialchars($preload['test_type']); ?></div>
                        <div style="font-size:.8rem;color:#64748B;margin-top:.2rem">Requested by: Dr. <?php echo htmlspecialchars($preload['doctor_name']); ?></div>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.3rem">Queue Number</div>
                        <span class="queue-number" style="font-size:1.1rem"><?php echo htmlspecialchars($preload['queue_number']??'N/A'); ?></span>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.3rem">Status</div>
                        <span class="badge badge-<?php echo $preload['status']; ?>"><?php echo ucfirst($preload['status']); ?></span>
                    </div>
                    <?php if ($preload['notes']): ?>
                    <div style="grid-column:1/-1">
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.3rem">Doctor's Notes</div>
                        <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:.875rem;font-size:.875rem;color:#334155"><?php echo htmlspecialchars($preload['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($preload['status']==='pending'): ?>
        <!-- Collection Form -->
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-vial"></i> Record Specimen Collection</div></div>
            <div class="panel-body">
                <div style="background:linear-gradient(135deg,rgba(16,185,129,.08),rgba(5,150,105,.04));border:1.5px solid #6EE7B7;border-radius:12px;padding:1.25rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem">
                    <div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#10B981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.4rem;flex-shrink:0"><i class="fas fa-vial"></i></div>
                    <div>
                        <div style="font-weight:700;color:#065f46">Ready to collect specimen for:</div>
                        <div style="font-size:.875rem;color:#059669"><?php echo htmlspecialchars($preload['test_type']); ?> — <?php echo htmlspecialchars($preload['patient_name']); ?></div>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="request_id" value="<?php echo $preload['id']; ?>">
                    <div style="background:#FFF7ED;border:1.5px solid #FED7AA;border-radius:10px;padding:1rem;margin-bottom:1.5rem">
                        <div style="font-weight:700;color:#92400E;margin-bottom:.5rem"><i class="fas fa-exclamation-triangle"></i> Specimen Collection Checklist</div>
                        <div style="display:flex;flex-direction:column;gap:.5rem;font-size:.875rem;color:#78350F">
                            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer"><input type="checkbox" required> Patient identity verified (name + queue number)</label>
                            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer"><input type="checkbox" required> Correct specimen container selected</label>
                            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer"><input type="checkbox" required> Specimen labelled with patient name and date</label>
                        </div>
                    </div>
                    <div class="form-actions" style="border:none;padding:0;margin:0">
                        <a href="lab_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                        <button type="submit" name="collect" class="btn btn-primary"><i class="fas fa-vial"></i> Confirm Specimen Collected</button>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif ($preload['status']==='collected'): ?>
        <div class="alert alert-info"><i class="fas fa-info-circle"></i> Specimen already collected. <a href="lab_process.php?id=<?php echo $preload['id']; ?>" class="btn btn-primary btn-sm" style="margin-left:.5rem"><i class="fas fa-microscope"></i> Proceed to Process</a></div>
        <?php elseif ($preload['status']==='completed'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> This test is already completed. <a href="lab_results.php?id=<?php echo $preload['id']; ?>" class="btn btn-primary btn-sm" style="margin-left:.5rem"><i class="fas fa-eye"></i> View Results</a></div>
        <?php endif; ?>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-vial"></i>
                <p>Select a pending request from the left panel to begin specimen collection</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>