<?php
require_once __DIR__ . '/auth_pharmacy.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Dispense Medicines';
$page_subtitle = 'Prepare medicines and add counseling notes';
$current_page  = 'pharmacy_dispense';
$pharm_id      = $_SESSION['user_id'];

$success = $error = '';

// POST: dispense prescription
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['dispense'])){
    $rx_id           = (int)$_POST['rx_id'];
    $counseling_notes= trim($_POST['counseling_notes'] ?? '');

    // Update availability of items
    if(!empty($_POST['available'])){
        foreach($_POST['available'] as $item_id => $val){
            $conn->prepare("UPDATE prescription_items SET is_available=1 WHERE id=?")->execute([(int)$item_id]);
        }
    }
    // Mark unavailable items
    if(!empty($_POST['item_ids'])){
        foreach($_POST['item_ids'] as $item_id){
            if(!isset($_POST['available'][(int)$item_id])){
                $conn->prepare("UPDATE prescription_items SET is_available=0 WHERE id=?")->execute([(int)$item_id]);
            }
        }
    }

    try {
        $stmt = $conn->prepare("UPDATE prescriptions SET status='dispensed', dispensed_by=?, dispensed_at=NOW(), counseling_notes=? WHERE id=? AND status='active'");
        $stmt->execute([$pharm_id, $counseling_notes, $rx_id]);
        if($stmt->rowCount()){
            // Update queue to done
            $conn->query("UPDATE queue q JOIN prescriptions pr ON pr.queue_id=q.id SET q.status='done' WHERE pr.id=$rx_id AND q.status='pharmacy'");
            $success = "Prescription dispensed successfully. Patient marked as done.";
        } else {
            $error = "Could not dispense — already dispensed or not found.";
        }
    } catch(Exception $e){ $error = $e->getMessage(); }
}

// Preload prescription
$rx = null; $items = [];
if(isset($_GET['id'])){
    try {
        $rx = $conn->query("
            SELECT pr.*, CONCAT(p.last_name,', ',p.first_name) AS patient_name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
                   p.allergies, q.queue_number, q.priority,
                   u.full_name AS doctor_name,
                   TIME_FORMAT(pr.created_at,'%h:%i %p') AS rx_time
            FROM prescriptions pr
            JOIN patients p ON p.id=pr.patient_id
            LEFT JOIN queue q ON q.id=pr.queue_id
            LEFT JOIN users u ON u.id=pr.doctor_id
            WHERE pr.id=".(int)$_GET['id']
        )->fetch();
        if($rx) $items = $conn->query("SELECT * FROM prescription_items WHERE prescription_id=".(int)$_GET['id'])->fetchAll();
    } catch(Exception $e){}
}

// Left panel: active prescriptions
$active_rxs = [];
try {
    $active_rxs = $conn->query("
        SELECT pr.id, CONCAT(p.last_name,', ',p.first_name) AS patient_name,
               q.queue_number, q.priority, pr.status,
               TIME_FORMAT(pr.created_at,'%h:%i %p') AS rx_time,
               COUNT(pi.id) AS item_count
        FROM prescriptions pr
        JOIN patients p ON p.id=pr.patient_id
        LEFT JOIN queue q ON q.id=pr.queue_id
        LEFT JOIN prescription_items pi ON pi.prescription_id=pr.id
        WHERE DATE(pr.created_at)=CURDATE() AND pr.status='active'
        GROUP BY pr.id
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), pr.created_at ASC
    ")->fetchAll();
} catch(Exception $e){}

require_once __DIR__ . '/header.php';
?>
<?php if($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:300px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: Active prescriptions -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-prescription"></i> Active Rx (<?php echo count($active_rxs); ?>)</div></div>
        <div style="max-height:650px;overflow-y:auto">
            <?php if(empty($active_rxs)): ?>
                <div class="empty-state"><i class="fas fa-check-circle"></i><p>No active prescriptions</p></div>
            <?php else: foreach($active_rxs as $r):
                $pc='badge-regular';
                if($r['priority']==='Emergency') $pc='badge-emergency';
                elseif($r['priority']==='Senior') $pc='badge-senior';
                elseif($r['priority']==='PWD') $pc='badge-pwd';
                elseif($r['priority']==='Pregnant') $pc='badge-pregnant';
                $sel = isset($_GET['id']) && (int)$_GET['id']===$r['id'];
            ?>
            <a href="pharmacy_dispense.php?id=<?php echo $r['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $sel?'rgba(14,165,233,.06)':'transparent'; ?>">
                <div style="display:flex;justify-content:space-between;margin-bottom:.25rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($r['patient_name']); ?></div>
                    <span class="badge <?php echo $pc; ?>" style="font-size:.65rem"><?php echo $r['priority']; ?></span>
                </div>
                <div style="font-size:.75rem;color:#64748B;margin-bottom:.2rem"><i class="fas fa-pills" style="color:#0EA5E9"></i> <?php echo $r['item_count']; ?> medicine item(s)</div>
                <div style="display:flex;justify-content:space-between">
                    <span class="queue-number"><?php echo htmlspecialchars($r['queue_number']??'—'); ?></span>
                    <span class="time-mono" style="font-size:.7rem"><?php echo $r['rx_time']; ?></span>
                </div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT -->
    <div>
        <?php if($rx): ?>

        <!-- Patient Info -->
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-user"></i> Patient Information</div>
                <span class="badge badge-<?php echo $rx['status']; ?>"><?php echo ucfirst($rx['status']); ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1.25rem">
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Patient</div>
                        <div style="font-weight:800;font-size:1rem"><?php echo htmlspecialchars($rx['patient_name']); ?></div>
                        <div style="font-size:.8rem;color:#64748B"><?php echo $rx['age']; ?> yrs · <?php echo $rx['sex']; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Doctor</div>
                        <div style="font-weight:700">Dr. <?php echo htmlspecialchars($rx['doctor_name']); ?></div>
                        <div style="font-size:.75rem;color:#64748B"><?php echo $rx['rx_time']; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Queue #</div>
                        <span class="queue-number" style="font-size:1.1rem"><?php echo htmlspecialchars($rx['queue_number']??'N/A'); ?></span>
                    </div>
                </div>
                <?php if($rx['allergies']): ?>
                <div style="margin-top:1rem;background:#FEF2F2;border:1.5px solid #FCA5A5;border-radius:8px;padding:.875rem;font-size:.875rem;color:#DC2626"><i class="fas fa-exclamation-triangle"></i> <strong>Allergies:</strong> <?php echo htmlspecialchars($rx['allergies']); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Prescription Items -->
        <div class="panel" style="margin-bottom:1.5rem">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-pills"></i> Prescription Items (<?php echo count($items); ?>)</div></div>
            <div class="panel-body" style="padding:1rem 1.5rem">
                <?php if(empty($items)): ?>
                    <div class="empty-state" style="padding:2rem"><i class="fas fa-pills"></i><p>No items</p></div>
                <?php else: foreach($items as $i): ?>
                <div class="rx-item">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                        <div style="flex:1">
                            <div style="font-weight:800;font-size:.95rem;color:#0F172A;margin-bottom:.5rem">
                                <i class="fas fa-capsules" style="color:#0EA5E9;margin-right:.4rem"></i>
                                <?php echo htmlspecialchars($i['medicine_name']); ?>
                                <?php if($i['dosage']): ?><span style="font-weight:500;color:#64748B;font-size:.85rem"> — <?php echo htmlspecialchars($i['dosage']); ?></span><?php endif; ?>
                            </div>
                            <div style="display:flex;gap:.75rem;flex-wrap:wrap;font-size:.8rem;color:#475569">
                                <?php if($i['route']): ?><span><i class="fas fa-route" style="color:#8B5CF6"></i> <?php echo htmlspecialchars($i['route']); ?></span><?php endif; ?>
                                <?php if($i['frequency']): ?><span><i class="fas fa-clock" style="color:#F59E0B"></i> <?php echo htmlspecialchars($i['frequency']); ?></span><?php endif; ?>
                                <?php if($i['duration']): ?><span><i class="fas fa-calendar" style="color:#10B981"></i> <?php echo htmlspecialchars($i['duration']); ?></span><?php endif; ?>
                                <?php if($i['quantity']): ?><span><i class="fas fa-hashtag" style="color:#0EA5E9"></i> Qty: <?php echo $i['quantity']; ?></span><?php endif; ?>
                            </div>
                            <?php if($i['instructions']): ?>
                            <div style="margin-top:.5rem;font-size:.8rem;color:#64748B;background:#F8FAFC;border-radius:6px;padding:.4rem .75rem"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($i['instructions']); ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if($rx['status']==='active'): ?>
                        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;flex-shrink:0">
                            <input type="checkbox" name="available[<?php echo $i['id']; ?>]" form="dispenseForm" value="1" <?php echo $i['is_available']?'checked':''; ?> style="width:18px;height:18px;accent-color:#10B981">
                            <span style="font-size:.8rem;font-weight:600;color:#059669">Available</span>
                        </label>
                        <?php else: ?>
                        <span style="background:<?php echo $i['is_available']?'rgba(16,185,129,.1)':'rgba(239,68,68,.1)'; ?>;color:<?php echo $i['is_available']?'#059669':'#DC2626'; ?>;padding:.3rem .75rem;border-radius:20px;font-size:.75rem;font-weight:700">
                            <?php echo $i['is_available']?'Available':'Unavailable'; ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- Dispense Form -->
        <?php if($rx['status']==='active'): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-comment-medical"></i> Counseling Notes & Dispense</div></div>
            <div class="panel-body">
                <form method="POST" id="dispenseForm">
                    <input type="hidden" name="rx_id" value="<?php echo $rx['id']; ?>">
                    <?php foreach($items as $i): ?>
                    <input type="hidden" name="item_ids[]" value="<?php echo $i['id']; ?>">
                    <?php endforeach; ?>

                    <div class="form-group" style="margin-bottom:1.5rem">
                        <label class="form-label">Counseling Notes <span style="font-weight:400;color:#64748B">(optional)</span></label>
                        <textarea name="counseling_notes" class="form-textarea" rows="3" placeholder="Medicine intake instructions, side effects to watch, storage info, follow-up reminders..."><?php echo htmlspecialchars($rx['counseling_notes']??''); ?></textarea>
                    </div>

                    <div style="background:linear-gradient(135deg,rgba(14,165,233,.08),rgba(59,130,246,.04));border:1.5px solid #BAE6FD;border-radius:10px;padding:1rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.875rem">
                        <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0"><i class="fas fa-info-circle"></i></div>
                        <div style="font-size:.875rem;color:#075985">Dispensing will mark this prescription as <strong>completed</strong> and update the patient's queue status to <strong>Done</strong>.</div>
                    </div>

                    <div class="form-actions" style="border:none;padding:0;margin:0">
                        <a href="pharmacy_prescriptions.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                        <button type="submit" name="dispense" class="btn btn-green"><i class="fas fa-check-circle"></i> Mark as Dispensed</button>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif($rx['status']==='dispensed'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> This prescription was dispensed at <?php echo $rx['dispensed_time'] ?? '—'; ?>.
            <?php if($rx['counseling_notes']): ?><br><strong>Counseling:</strong> <?php echo htmlspecialchars($rx['counseling_notes']); ?><?php endif; ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-pills"></i>
                <p>Select a prescription from the left panel to dispense</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>