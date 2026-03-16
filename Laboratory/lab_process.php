<?php
require_once __DIR__ . '/auth_lab.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Process Tests';
$page_subtitle = 'Mark collected specimens as in-progress or completed';
$current_page  = 'lab_process';
$lab_id = $_SESSION['user_id'];

$success = $error = '';

// POST: start processing
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['start_process'])) {
    $id = (int)$_POST['request_id'];
    try {
        $stmt = $conn->prepare("UPDATE lab_requests SET status='in_progress', processed_by=? WHERE id=? AND status='collected'");
        $stmt->execute([$lab_id, $id]);
        $success = $stmt->rowCount() ? "Test marked as In Progress." : "Could not update — already in progress?";
    } catch (Exception $e) { $error = $e->getMessage(); }
}

// Preload
$preload = null;
if (isset($_GET['id'])) {
    try {
        $preload = $conn->query("
            SELECT lr.*, CONCAT(p.last_name,', ',p.first_name) AS patient_name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex, p.blood_type, p.allergies,
                   q.queue_number, q.priority, u.full_name AS doctor_name,
                   TIME_FORMAT(lr.collected_at,'%h:%i %p') AS collected_time
            FROM lab_requests lr
            JOIN patients p ON p.id=lr.patient_id
            LEFT JOIN queue q ON q.id=lr.queue_id
            LEFT JOIN users u ON u.id=lr.doctor_id
            WHERE lr.id=" . (int)$_GET['id']
        )->fetch();
    } catch (Exception $e) {}
}

// Collected specimens ready for processing
$collected = [];
try {
    $collected = $conn->query("
        SELECT lr.id, lr.test_type, lr.urgency, lr.status,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               q.queue_number,
               TIME_FORMAT(lr.collected_at,'%h:%i %p') AS collected_time
        FROM lab_requests lr
        JOIN patients p ON p.id=lr.patient_id
        LEFT JOIN queue q ON q.id=lr.queue_id
        WHERE DATE(lr.created_at)=CURDATE() AND lr.status IN ('collected','in_progress')
        ORDER BY FIELD(lr.urgency,'STAT','Urgent','Routine'), lr.collected_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:340px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: Collected list -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-vials"></i> Collected (<?php echo count($collected); ?>)</div></div>
        <div style="max-height:620px;overflow-y:auto">
            <?php if (empty($collected)): ?>
                <div class="empty-state"><i class="fas fa-microscope"></i><p>No specimens to process</p></div>
            <?php else: foreach ($collected as $r):
                $uc = $r['urgency']==='STAT'?'badge-stat':($r['urgency']==='Urgent'?'badge-urgent':'badge-routine');
                $sc = $r['status']==='in_progress'?'badge-in_progress':'badge-collected';
                $selected = isset($_GET['id']) && (int)$_GET['id']===$r['id'];
            ?>
            <a href="lab_process.php?id=<?php echo $r['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $selected?'rgba(16,185,129,.06)':'transparent'; ?>">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.3rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <span class="badge <?php echo $uc; ?>"><?php echo $r['urgency']; ?></span>
                </div>
                <div style="font-size:.8rem;color:#64748B;margin-bottom:.25rem"><i class="fas fa-flask" style="color:#10B981"></i> <?php echo htmlspecialchars($r['test_type']); ?></div>
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <span class="time-mono" style="font-size:.7rem"><?php echo $r['collected_time']; ?></span>
                    <span class="badge <?php echo $sc; ?>"><?php echo str_replace('_',' ',ucfirst($r['status'])); ?></span>
                </div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT: Process detail -->
    <div>
        <?php if ($preload): ?>

        <!-- Patient + Test Info -->
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-user"></i> Test Details</div>
                <span class="badge badge-<?php echo str_replace(' ','_',$preload['status']); ?>"><?php echo str_replace('_',' ',ucfirst($preload['status'])); ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1.5rem">
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Patient</div>
                        <div style="font-weight:800;font-size:1rem"><?php echo htmlspecialchars($preload['patient_name']); ?></div>
                        <div style="font-size:.8rem;color:#64748B"><?php echo $preload['age']; ?> yrs · <?php echo $preload['sex']; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Test</div>
                        <div style="font-weight:800;font-size:1rem;color:#059669"><?php echo htmlspecialchars($preload['test_type']); ?></div>
                        <div style="font-size:.8rem;color:#64748B">By Dr. <?php echo htmlspecialchars($preload['doctor_name']); ?></div>
                    </div>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Urgency</div>
                        <?php $uc = $preload['urgency']==='STAT'?'badge-stat':($preload['urgency']==='Urgent'?'badge-urgent':'badge-routine'); ?>
                        <span class="badge <?php echo $uc; ?>" style="font-size:.8rem"><?php echo $preload['urgency']; ?></span>
                    </div>
                    <?php if ($preload['blood_type']): ?>
                    <div>
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Blood Type</div>
                        <div style="font-weight:700;font-size:1rem"><?php echo $preload['blood_type']; ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($preload['allergies']): ?>
                    <div style="grid-column:1/-1">
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Known Allergies</div>
                        <div style="background:#FEF2F2;border:1px solid #FCA5A5;border-radius:8px;padding:.75rem;font-size:.875rem;color:#DC2626"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($preload['allergies']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($preload['notes']): ?>
                    <div style="grid-column:1/-1">
                        <div style="font-size:.75rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.3rem">Doctor's Notes</div>
                        <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:.875rem;font-size:.875rem"><?php echo htmlspecialchars($preload['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Action -->
        <?php if ($preload['status']==='collected'): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-microscope"></i> Start Processing</div></div>
            <div class="panel-body">
                <div style="background:linear-gradient(135deg,rgba(139,92,246,.08),rgba(99,102,241,.04));border:1.5px solid #C4B5FD;border-radius:12px;padding:1.25rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem">
                    <div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#8B5CF6,#6366F1);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.4rem;flex-shrink:0"><i class="fas fa-microscope"></i></div>
                    <div>
                        <div style="font-weight:700;color:#4C1D95">Begin test processing for:</div>
                        <div style="font-size:.875rem;color:#6D28D9"><?php echo htmlspecialchars($preload['test_type']); ?> — <?php echo htmlspecialchars($preload['patient_name']); ?></div>
                    </div>
                </div>
                <form method="POST" style="display:flex;gap:1rem;justify-content:flex-end">
                    <input type="hidden" name="request_id" value="<?php echo $preload['id']; ?>">
                    <a href="lab_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <button type="submit" name="start_process" class="btn btn-purple"><i class="fas fa-play"></i> Mark as In Progress</button>
                </form>
            </div>
        </div>
        <?php elseif ($preload['status']==='in_progress'): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-spinner fa-spin"></i> Currently In Progress</div></div>
            <div class="panel-body">
                <div class="alert alert-info"><i class="fas fa-info-circle"></i> Test is in progress. When done, upload the results.</div>
                <div style="display:flex;gap:1rem;justify-content:flex-end">
                    <a href="lab_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <a href="lab_results.php?id=<?php echo $preload['id']; ?>" class="btn btn-primary"><i class="fas fa-upload"></i> Upload Results</a>
                </div>
            </div>
        </div>
        <?php elseif ($preload['status']==='completed'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> Test completed. <a href="lab_results.php?id=<?php echo $preload['id']; ?>" class="btn btn-primary btn-sm" style="margin-left:.5rem">View Results</a></div>
        <?php endif; ?>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-microscope"></i>
                <p>Select a collected specimen from the left to begin processing</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>