<?php
require_once __DIR__ . '/auth_nurse.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Route Patient';
$page_subtitle = 'Send patients to Doctor or Pharmacy after treatment';
$current_page  = 'nurse_routing';
$nurse_id      = $_SESSION['user_id'];

$success = $error = '';

// POST: route patient
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['route'])) {
    $queue_id = (int)$_POST['queue_id'];
    $dest     = $_POST['destination'];
    $note     = trim($_POST['note'] ?? '');

    if (!in_array($dest, ['doctor','pharmacy','done'])) {
        $error = "Please select a valid destination.";
    } else {
        try {
            $new_status = $dest === 'done' ? 'done' : $dest;
            $conn->prepare("UPDATE queue SET status=? WHERE id=?")->execute([$new_status, $queue_id]);
            $conn->prepare("INSERT INTO routing_logs (queue_id, routed_by, from_status, destination, note) VALUES (?,?,'treatment',?,?)")
                 ->execute([$queue_id, $nurse_id, $dest, $note]);
            $success = "Patient successfully routed to " . ucfirst($dest) . ".";
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

// Preload
$preload = null;
if (isset($_GET['queue_id'])) {
    try {
        $preload = $conn->query("
            SELECT q.id AS queue_id, q.queue_number, q.priority, q.status,
                   p.id AS patient_id, CONCAT(p.last_name,', ',p.first_name) AS name,
                   TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
                   c.diagnosis, c.treatment_plan,
                   tr.procedure_done, tr.notes AS tx_notes
            FROM queue q
            JOIN patients p ON p.id=q.patient_id
            LEFT JOIN consultations c ON c.queue_id=q.id
            LEFT JOIN treatment_records tr ON tr.queue_id=q.id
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
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS arrived_at,
               tr.procedure_done
        FROM queue q
        JOIN patients p ON p.id=q.patient_id
        LEFT JOIN treatment_records tr ON tr.queue_id=q.id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='treatment'
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'), q.updated_at ASC
    ")->fetchAll();
} catch (Exception $e) {}

// Today's routing history
$history = [];
try {
    $history = $conn->query("
        SELECT rl.destination, rl.note, rl.routed_at,
               q.queue_number,
               CONCAT(p.last_name,', ',p.first_name) AS patient_name
        FROM routing_logs rl
        JOIN queue q ON q.id=rl.queue_id
        JOIN patients p ON p.id=q.patient_id
        WHERE DATE(rl.routed_at)=CURDATE() AND rl.routed_by={$nurse_id}
        ORDER BY rl.routed_at DESC LIMIT 10
    ")->fetchAll();
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:300px 1fr;gap:1.5rem" class="animate-2">

    <!-- LEFT: Queue -->
    <div class="panel" style="height:fit-content">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-list-ol"></i> Treatment Queue</div></div>
        <div style="max-height:500px;overflow-y:auto">
            <?php if (empty($queue_list)): ?>
                <div class="empty-state"><i class="fas fa-check-circle"></i><p>No patients to route</p></div>
            <?php else: foreach ($queue_list as $q):
                $pc='badge-regular';
                if ($q['priority']==='Emergency') $pc='badge-emergency';
                elseif ($q['priority']==='Senior') $pc='badge-senior';
                elseif ($q['priority']==='PWD')    $pc='badge-pwd';
                elseif ($q['priority']==='Pregnant') $pc='badge-pregnant';
                $selected = isset($_GET['queue_id']) && (int)$_GET['queue_id']===$q['id'];
            ?>
            <a href="nurse_routing.php?queue_id=<?php echo $q['id']; ?>" style="display:block;padding:1rem 1.25rem;border-bottom:1px solid var(--border-color);text-decoration:none;color:inherit;background:<?php echo $selected?'rgba(245,158,11,.06)':'transparent'; ?>">
                <div style="display:flex;justify-content:space-between;margin-bottom:.25rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($q['name']); ?></div>
                    <span class="badge <?php echo $pc; ?>" style="font-size:.65rem"><?php echo $q['priority']; ?></span>
                </div>
                <div style="font-size:.75rem;color:#64748B;margin-bottom:.2rem"><?php echo $q['procedure_done']?htmlspecialchars(substr($q['procedure_done'],0,40)).'...':'No procedure yet'; ?></div>
                <div style="display:flex;justify-content:space-between">
                    <span class="queue-number"><?php echo $q['queue_number']; ?></span>
                    <span class="time-mono" style="font-size:.7rem"><?php echo $q['arrived_at']; ?></span>
                </div>
            </a>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- RIGHT -->
    <div style="display:flex;flex-direction:column;gap:1.5rem">
        <?php if ($preload): ?>

        <!-- Patient summary -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-title"><i class="fas fa-user"></i> <?php echo htmlspecialchars($preload['name']); ?></div>
                <span class="queue-number"><?php echo htmlspecialchars($preload['queue_number']); ?></span>
            </div>
            <div class="panel-body">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem">
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Age / Sex</div>
                        <div style="font-weight:700"><?php echo $preload['age']; ?> yrs · <?php echo $preload['sex']; ?></div>
                    </div>
                    <div>
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Diagnosis</div>
                        <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($preload['diagnosis']??'N/A'); ?></div>
                    </div>
                    <?php if ($preload['procedure_done']): ?>
                    <div style="grid-column:1/-1">
                        <div style="font-size:.7rem;color:#64748B;font-weight:600;text-transform:uppercase;margin-bottom:.25rem">Treatment Done</div>
                        <div style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:.875rem;font-size:.875rem"><?php echo htmlspecialchars($preload['procedure_done']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Routing Form -->
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-share-nodes"></i> Select Destination</div></div>
            <div class="panel-body">
                <form method="POST">
                    <input type="hidden" name="queue_id" value="<?php echo $preload['queue_id']; ?>">
                    <input type="hidden" name="destination" id="destInput" value="">

                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1.5rem">
                        <?php
                        $dests = [
                            'doctor'   => ['linear-gradient(135deg,#0EA5E9,#3B82F6)', 'fa-user-doctor',  'Doctor',   'Further consultation needed'],
                            'pharmacy' => ['linear-gradient(135deg,#10B981,#059669)', 'fa-pills',        'Pharmacy', 'Medicines to be dispensed'],
                            'done'     => ['linear-gradient(135deg,#8B5CF6,#6366F1)', 'fa-check-circle', 'Discharge','Treatment fully complete'],
                        ];
                        foreach ($dests as $key=>[$grad,$icon,$label,$sub]):
                        ?>
                        <div class="dest-card" id="dest-<?php echo $key; ?>" onclick="selectDest('<?php echo $key; ?>')">
                            <div class="dest-icon" style="background:<?php echo $grad; ?>"><i class="fas <?php echo $icon; ?>"></i></div>
                            <div style="font-weight:700;font-size:.95rem;margin-bottom:.3rem"><?php echo $label; ?></div>
                            <div style="font-size:.78rem;color:#64748B"><?php echo $sub; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-group" style="margin-bottom:1.5rem">
                        <label class="form-label">Routing Note (optional)</label>
                        <textarea name="note" class="form-textarea" rows="2" placeholder="Additional notes for the receiving station..."></textarea>
                    </div>

                    <div class="form-actions" style="border:none;padding:0;margin:0">
                        <a href="nurse_queue.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                        <button type="submit" name="route" id="routeBtn" class="btn btn-primary" disabled style="opacity:.5;pointer-events:none"><i class="fas fa-share-nodes"></i> Route Patient</button>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>
        <div class="panel">
            <div class="empty-state" style="padding:4rem">
                <i class="fas fa-share-nodes"></i>
                <p>Select a patient from the left panel to route</p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Routing History -->
        <?php if (!empty($history)): ?>
        <div class="panel">
            <div class="panel-header"><div class="panel-title"><i class="fas fa-history"></i> Today's Routing History</div></div>
            <div style="overflow-x:auto">
                <table class="data-table">
                    <thead><tr><th>Queue #</th><th>Patient</th><th>Sent To</th><th>Note</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $h):
                        $dc = $h['destination']==='doctor'?'badge-doctor':($h['destination']==='pharmacy'?'badge-pharmacy':'badge-done');
                    ?>
                    <tr>
                        <td><span class="queue-number"><?php echo htmlspecialchars($h['queue_number']); ?></span></td>
                        <td style="font-weight:600"><?php echo htmlspecialchars($h['patient_name']); ?></td>
                        <td><span class="badge <?php echo $dc; ?>"><?php echo ucfirst($h['destination']); ?></span></td>
                        <td style="font-size:.8rem;color:#64748B"><?php echo htmlspecialchars($h['note']??'—'); ?></td>
                        <td><span class="time-mono"><?php echo date('h:i A', strtotime($h['routed_at'])); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function selectDest(key) {
    document.querySelectorAll('.dest-card').forEach(c => {
        c.style.borderColor = '#E2E8F0';
        c.style.background  = '#fff';
    });
    const card = document.getElementById('dest-' + key);
    card.style.borderColor = '#F59E0B';
    card.style.background  = '#FFFBEB';
    document.getElementById('destInput').value = key;
    const btn = document.getElementById('routeBtn');
    btn.style.opacity        = '1';
    btn.style.pointerEvents  = 'auto';
    btn.disabled             = false;
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>