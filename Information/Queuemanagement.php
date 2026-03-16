<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

$page_title    = 'Queue Management';
$page_subtitle = 'Two-lane queue — Priority (P) and Regular (R) with fair alternating call';
$current_page  = 'queue_management';
$success = $error = '';

if (!isset($_SESSION['last_called_type'])) $_SESSION['last_called_type'] = 'R';

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
    $action   = $_POST['action'];
    $queue_id = (int)($_POST['queue_id'] ?? 0);
    try {
        if ($action === 'call_next') {
            $last   = $_SESSION['last_called_type'];
            $pCount = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='waiting' AND priority IN ('Emergency','Senior','PWD','Pregnant')")->fetchColumn();
            $rCount = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='waiting' AND priority='Regular'")->fetchColumn();
            if ($pCount===0 && $rCount===0) {
                $error = "No patients waiting.";
            } else {
                if ($pCount>0 && $rCount>0)  { $callType = ($last==='R') ? 'P' : 'R'; }
                elseif ($pCount>0)            { $callType = 'P'; }
                else                          { $callType = 'R'; }
                $filter  = $callType==='P' ? "AND priority IN ('Emergency','Senior','PWD','Pregnant')" : "AND priority='Regular'";
                $orderBy = $callType==='P' ? "FIELD(priority,'Emergency','Pregnant','PWD','Senior'), created_at ASC" : "created_at ASC";
                $next = $conn->query("SELECT id,queue_number FROM queue WHERE DATE(created_at)=CURDATE() AND status='waiting' $filter ORDER BY $orderBy LIMIT 1")->fetch();
                if ($next) {
                    $conn->prepare("UPDATE queue SET status='vitals',updated_at=NOW() WHERE id=?")->execute([$next['id']]);
                    $_SESSION['last_called_type'] = $callType;
                    $success = "Called: <strong>{$next['queue_number']}</strong> — Please proceed to Vital Signs.";
                }
            }
        } elseif ($action==='call_specific' && $queue_id) {
            $row = $conn->query("SELECT queue_number,priority FROM queue WHERE id=$queue_id")->fetch();
            $conn->prepare("UPDATE queue SET status='vitals',updated_at=NOW() WHERE id=?")->execute([$queue_id]);
            $_SESSION['last_called_type'] = in_array($row['priority']??'',['Emergency','Senior','PWD','Pregnant']) ? 'P' : 'R';
            $success = "Called: <strong>{$row['queue_number']}</strong>";
        } elseif ($action==='no_show' && $queue_id) {
            $conn->prepare("UPDATE queue SET status='cancelled',updated_at=NOW() WHERE id=?")->execute([$queue_id]);
            $success = "Marked as No Show.";
        } elseif ($action==='restore' && $queue_id) {
            $conn->prepare("UPDATE queue SET status='waiting',updated_at=NOW() WHERE id=?")->execute([$queue_id]);
            $success = "Patient restored to waiting queue.";
        }
    } catch (Exception $e) { $error = $e->getMessage(); }
}

$priority_waiting = $regular_waiting = $active = [];
$stats = ['p_wait'=>0,'r_wait'=>0,'vitals'=>0,'doctor'=>0,'done'=>0,'no_show'=>0];
try {
    $priority_waiting = $conn->query("
        SELECT q.id,q.queue_number,q.priority,q.status,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.created_at,'%h:%i %p') AS time_in
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='waiting'
        AND q.priority IN ('Emergency','Senior','PWD','Pregnant')
        ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior'), q.created_at ASC
    ")->fetchAll();
    $regular_waiting = $conn->query("
        SELECT q.id,q.queue_number,q.priority,q.status,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age, p.sex,
               TIME_FORMAT(q.created_at,'%h:%i %p') AS time_in
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='waiting' AND q.priority='Regular'
        ORDER BY q.created_at ASC
    ")->fetchAll();
    $active = $conn->query("
        SELECT q.id,q.queue_number,q.priority,q.status,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIME_FORMAT(q.updated_at,'%h:%i %p') AS called_at
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status NOT IN ('waiting','done','cancelled')
        ORDER BY q.updated_at DESC LIMIT 10
    ")->fetchAll();
    $stats['p_wait']  = count($priority_waiting);
    $stats['r_wait']  = count($regular_waiting);
    $stats['vitals']  = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='vitals'")->fetchColumn();
    $stats['doctor']  = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='doctor'")->fetchColumn();
    $stats['done']    = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='done'")->fetchColumn();
    $stats['no_show'] = (int)$conn->query("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() AND status='cancelled'")->fetchColumn();
} catch (Exception $e) {}

$next_call = ($_SESSION['last_called_type']==='R') ? '⭐ Priority (P)' : '👤 Regular (R)';

function pBadge($p){
    $m=['Emergency'=>['#DC2626','rgba(220,38,38,.12)'],'Senior'=>['#D97706','rgba(245,158,11,.12)'],'PWD'=>['#059669','rgba(16,185,129,.12)'],'Pregnant'=>['#DB2777','rgba(236,72,153,.12)'],'Regular'=>['#0284C7','rgba(14,165,233,.12)']];
    [$c,$b]=$m[$p]??['#64748B','rgba(100,116,139,.12)'];
    return "<span style='background:{$b};color:{$c};padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700'>{$p}</span>";
}
function sBadge($s){
    $m=['vitals'=>['#0284C7','rgba(2,132,199,.1)','fa-heartbeat','In Vitals'],'doctor'=>['#7C3AED','rgba(124,58,237,.1)','fa-user-doctor','Doctor'],'laboratory'=>['#059669','rgba(5,150,105,.1)','fa-microscope','Lab'],'treatment'=>['#D97706','rgba(245,158,11,.1)','fa-notes-medical','Treatment'],'pharmacy'=>['#0D9488','rgba(13,148,136,.1)','fa-pills','Pharmacy']];
    [$c,$b,$i,$l]=$m[$s]??['#64748B','rgba(100,116,139,.1)','fa-circle',ucfirst($s)];
    return "<span style='background:{$b};color:{$c};padding:.25rem .7rem;border-radius:20px;font-size:.72rem;font-weight:700;display:inline-flex;align-items:center;gap:.3rem'><i class='fas {$i}'></i>{$l}</span>";
}

require_once 'includes/header.php';
?>

<?php if($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<div class="stats-grid animate-2" style="grid-template-columns:repeat(6,1fr);margin-bottom:1.5rem">
    <div class="stat-card purple"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-value"><?php echo $stats['p_wait']; ?></div><div class="stat-label">Priority Waiting</div></div>
    <div class="stat-card"><div class="stat-icon"><i class="fas fa-user"></i></div><div class="stat-value"><?php echo $stats['r_wait']; ?></div><div class="stat-label">Regular Waiting</div></div>
    <div class="stat-card blue"><div class="stat-icon"><i class="fas fa-heartbeat"></i></div><div class="stat-value"><?php echo $stats['vitals']; ?></div><div class="stat-label">In Vitals</div></div>
    <div class="stat-card warning"><div class="stat-icon"><i class="fas fa-user-doctor"></i></div><div class="stat-value"><?php echo $stats['doctor']; ?></div><div class="stat-label">With Doctor</div></div>
    <div class="stat-card green"><div class="stat-icon"><i class="fas fa-check-circle"></i></div><div class="stat-value"><?php echo $stats['done']; ?></div><div class="stat-label">Done</div></div>
    <div class="stat-card danger"><div class="stat-icon"><i class="fas fa-ban"></i></div><div class="stat-value"><?php echo $stats['no_show']; ?></div><div class="stat-label">No Show</div></div>
</div>

<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1.25rem 1.5rem">
        <div style="display:flex;align-items:center;gap:1.25rem;flex-wrap:wrap">
            <form method="POST"><input type="hidden" name="action" value="call_next">
                <button type="submit" class="btn btn-primary" style="font-size:1rem;padding:1rem 2.5rem"><i class="fas fa-bell"></i> Call Next Patient</button>
            </form>
            <div style="background:rgba(14,165,233,.06);border:1.5px solid rgba(14,165,233,.15);border-radius:10px;padding:.75rem 1.25rem">
                <div style="font-size:.68rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.2rem">Next call will be</div>
                <div style="font-weight:800;font-size:1rem;color:#0EA5E9"><?php echo $next_call; ?></div>
            </div>
            <div style="font-size:.78rem;color:#94A3B8;font-weight:500"><i class="fas fa-shuffle" style="color:#0EA5E9"></i> Alternates P→R→P→R for equal service</div>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">
    <div class="panel">
        <div class="panel-header" style="background:linear-gradient(135deg,rgba(139,92,246,.07),rgba(109,40,217,.03))">
            <div class="panel-title" style="color:#7C3AED"><i class="fas fa-star" style="color:#8B5CF6"></i> Priority Lane — P__
                <span style="background:rgba(139,92,246,.15);color:#7C3AED;padding:.15rem .6rem;border-radius:20px;font-size:.7rem;font-weight:800;margin-left:.4rem"><?php echo count($priority_waiting); ?></span>
            </div>
            <span style="font-size:.7rem;color:#94A3B8">Senior · PWD · Pregnant · Emergency</span>
        </div>
        <div style="max-height:420px;overflow-y:auto">
            <?php if(empty($priority_waiting)): ?>
                <div class="empty-state" style="padding:2.5rem"><i class="fas fa-star"></i><p>No priority patients waiting</p></div>
            <?php else: foreach($priority_waiting as $q): ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:.875rem">
                <div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#8B5CF6,#7C3AED);display:flex;align-items:center;justify-content:center;color:#fff;font-family:'JetBrains Mono',monospace;font-weight:800;font-size:.8rem;flex-shrink:0"><?php echo htmlspecialchars($q['queue_number']); ?></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($q['name']); ?></div>
                    <div style="font-size:.72rem;color:#64748B"><?php echo $q['age']; ?> yrs · <?php echo $q['sex']; ?> · <?php echo $q['time_in']; ?></div>
                </div>
                <?php echo pBadge($q['priority']); ?>
                <form method="POST" style="display:flex;gap:.35rem;flex-shrink:0">
                    <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                    <button type="submit" name="action" value="call_specific" class="btn btn-purple btn-xs"><i class="fas fa-bell"></i> Call</button>
                    <button type="submit" name="action" value="no_show" class="btn btn-danger btn-xs" onclick="return confirm('Mark as No Show?')"><i class="fas fa-ban"></i></button>
                </form>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header">
            <div class="panel-title"><i class="fas fa-user"></i> Regular Lane — R__
                <span style="background:rgba(14,165,233,.12);color:#0284C7;padding:.15rem .6rem;border-radius:20px;font-size:.7rem;font-weight:800;margin-left:.4rem"><?php echo count($regular_waiting); ?></span>
            </div>
        </div>
        <div style="max-height:420px;overflow-y:auto">
            <?php if(empty($regular_waiting)): ?>
                <div class="empty-state" style="padding:2.5rem"><i class="fas fa-user"></i><p>No regular patients waiting</p></div>
            <?php else: foreach($regular_waiting as $q): ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color);display:flex;align-items:center;gap:.875rem">
                <div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;color:#fff;font-family:'JetBrains Mono',monospace;font-weight:800;font-size:.8rem;flex-shrink:0"><?php echo htmlspecialchars($q['queue_number']); ?></div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($q['name']); ?></div>
                    <div style="font-size:.72rem;color:#64748B"><?php echo $q['age']; ?> yrs · <?php echo $q['sex']; ?> · <?php echo $q['time_in']; ?></div>
                </div>
                <?php echo pBadge($q['priority']); ?>
                <form method="POST" style="display:flex;gap:.35rem;flex-shrink:0">
                    <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                    <button type="submit" name="action" value="call_specific" class="btn btn-primary btn-xs"><i class="fas fa-bell"></i> Call</button>
                    <button type="submit" name="action" value="no_show" class="btn btn-danger btn-xs" onclick="return confirm('Mark as No Show?')"><i class="fas fa-ban"></i></button>
                </form>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<?php if(!empty($active)): ?>
<div class="panel animate-4">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-spinner fa-spin"></i> Currently Being Processed</div>
        <span style="font-size:.8rem;color:#64748B"><?php echo count($active); ?> patients</span>
    </div>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>Queue #</th><th>Patient</th><th>Priority</th><th>Station</th><th>Called At</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach($active as $q): ?>
            <tr>
                <td><span style="font-family:'JetBrains Mono',monospace;font-weight:800"><?php echo htmlspecialchars($q['queue_number']); ?></span></td>
                <td style="font-weight:600;font-size:.875rem"><?php echo htmlspecialchars($q['name']); ?></td>
                <td><?php echo pBadge($q['priority']); ?></td>
                <td><?php echo sBadge($q['status']); ?></td>
                <td><span class="time-mono"><?php echo $q['called_at']; ?></span></td>
                <td>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="action" value="restore">
                        <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                        <button type="submit" class="btn btn-secondary btn-xs" onclick="return confirm('Return to waiting?')"><i class="fas fa-undo"></i> Return</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>