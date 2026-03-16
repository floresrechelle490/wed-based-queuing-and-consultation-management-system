<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Information Desk') {
    header("Location: ../login.php");
    exit();
}

// ── Database Connection ──────────────────────────────────────────────────────
try {
    $conn = new PDO("mysql:host=localhost;dbname=opdsystem;charset=utf8mb4", "root", "");
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// ── Page Routing ─────────────────────────────────────────────────────────────
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
$allowed = ['dashboard','register_patient','vital_signs','queue_management','patient_directory','route_to_doctor','reports'];
if (!in_array($page, $allowed)) $page = 'dashboard';

$current_date = date('l, F j, Y');
$current_time = date('h:i A');

// ════════════════════════════════════════════════════════════════════════════
// REGISTER PATIENT — AJAX HANDLERS (must be before any output)
// ════════════════════════════════════════════════════════════════════════════
if ($page === 'register_patient') {

    // AJAX: Patient lookup search
    if (isset($_GET['lookup']) && isset($_GET['q'])) {
        $q = '%' . trim($_GET['q']) . '%';
        try {
            $ls = $conn->prepare("
                SELECT p.id, p.first_name, p.middle_name, p.last_name,
                       p.date_of_birth AS dob, p.sex, p.contact_no, p.email, p.address,
                       TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age,
                       MAX(DATE(q2.created_at)) AS last_visit,
                       SUM(DATE(q2.created_at) = CURDATE()) AS visited_today
                FROM patients p
                LEFT JOIN queue q2 ON q2.patient_id = p.id
                WHERE p.first_name LIKE :q OR p.last_name LIKE :q2 OR p.contact_no LIKE :q3
                GROUP BY p.id
                ORDER BY p.last_name ASC
                LIMIT 8
            ");
            $ls->execute([':q'=>$q,':q2'=>$q,':q3'=>$q]);
            $results = $ls->fetchAll(PDO::FETCH_ASSOC);
            foreach ($results as &$r) {
                $r['visited_today'] = (bool)$r['visited_today'];
                $r['last_visit']    = $r['last_visit'] ? date('M d, Y', strtotime($r['last_visit'])) : null;
            }
            header('Content-Type: application/json');
            echo json_encode($results);
        } catch(Exception $e) {
            header('Content-Type: application/json');
            echo json_encode([]);
        }
        exit;
    }

    // AJAX: Get single patient for update modal
    if (isset($_GET['get_patient']) && isset($_GET['id'])) {
        try {
            $gp = $conn->prepare("
                SELECT p.*,
                       TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age,
                       MAX(DATE(q2.created_at)) AS last_visit,
                       COUNT(q2.id) AS total_visits
                FROM patients p
                LEFT JOIN queue q2 ON q2.patient_id = p.id
                WHERE p.id = :id
                GROUP BY p.id
            ");
            $gp->execute([':id' => intval($_GET['id'])]);
            $gpr = $gp->fetch(PDO::FETCH_ASSOC);
            header('Content-Type: application/json');
            echo json_encode($gpr ?: []);
        } catch(Exception $e) {
            header('Content-Type: application/json');
            echo json_encode([]);
        }
        exit;
    }
}

// ════════════════════════════════════════════════════════════════════════════
// FORM HANDLERS
// ════════════════════════════════════════════════════════════════════════════

// ── Update Patient ────────────────────────────────────────────────────────
$up_success = '';
$up_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_patient'])) {
    $up_id = intval($_POST['update_patient_id'] ?? 0);
    if ($up_id > 0) {
        try {
            $upd = $conn->prepare("
                UPDATE patients SET
                    first_name    = :first_name,
                    middle_name   = :middle_name,
                    last_name     = :last_name,
                    date_of_birth = :dob,
                    sex           = :sex,
                    contact_no    = :contact_no,
                    email         = :email,
                    address       = :address,
                    patient_type  = :patient_type
                WHERE id = :id
            ");
            $upd->execute([
                ':first_name'  => trim($_POST['up_first_name']   ?? ''),
                ':middle_name' => trim($_POST['up_middle_name']  ?? '') ?: null,
                ':last_name'   => trim($_POST['up_last_name']    ?? ''),
                ':dob'         => trim($_POST['up_dob']          ?? ''),
                ':sex'         => trim($_POST['up_sex']          ?? ''),
                ':contact_no'  => trim($_POST['up_contact']      ?? ''),
                ':email'       => trim($_POST['up_email']        ?? '') ?: null,
                ':address'     => trim($_POST['up_address']      ?? ''),
                ':patient_type'=> trim($_POST['up_patient_type'] ?? 'Returning'),
                ':id'          => $up_id,
            ]);
            $up_success = "Patient record updated successfully!";
        } catch(Exception $e) {
            $up_error = "Error updating record: " . $e->getMessage();
        }
    }
}

// ── Register Patient ──────────────────────────────────────────────────────
$rp_success    = '';
$rp_error      = '';
$rp_queue_no   = '';
$rp_patient_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_patient'])) {
    $first_name   = trim($_POST['first_name']   ?? '');
    $middle_name  = trim($_POST['middle_name']  ?? '');
    $last_name    = trim($_POST['last_name']    ?? '');
    $dob          = trim($_POST['dob']          ?? '');
    $sex          = trim($_POST['sex']          ?? '');
    $contact_no   = trim($_POST['contact']      ?? '');
    $email        = trim($_POST['email']        ?? '');
    $address      = trim($_POST['address']      ?? '');
    $patient_type = trim($_POST['patient_type'] ?? 'New');
    $priority     = trim($_POST['priority']     ?? 'Regular');
    $reason       = trim($_POST['reason']       ?? '');

    if ($first_name && $last_name && $dob && $sex && $contact_no && $address && $patient_type && $reason) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO patients
                    (first_name,middle_name,last_name,date_of_birth,sex,contact_no,email,address,patient_type,created_at)
                VALUES (:fn,:mn,:ln,:dob,:sex,:cn,:em,:ad,:pt,NOW())
            ");
            $stmt->execute([':fn'=>$first_name,':mn'=>$middle_name?:null,':ln'=>$last_name,':dob'=>$dob,
                            ':sex'=>$sex,':cn'=>$contact_no,':em'=>$email?:null,':ad'=>$address,':pt'=>$patient_type]);
            $rp_patient_id = $conn->lastInsertId();

            $is_priority = !in_array($priority,['Regular']);
            $prefix      = $is_priority ? 'P' : 'R';
            $filter      = $is_priority ? "AND priority IN ('Senior','Pregnant','PWD','Emergency')" : "AND priority='Regular'";
            $s2 = $conn->prepare("SELECT COUNT(*) FROM queue WHERE DATE(created_at)=CURDATE() {$filter}");
            $s2->execute();
            $rp_queue_no = $prefix.'-'.str_pad($s2->fetchColumn()+1,3,'0',STR_PAD_LEFT);

            $s3 = $conn->prepare("INSERT INTO queue(patient_id,queue_number,priority,status,created_at) VALUES(:pid,:qno,:pr,'waiting',NOW())");
            $s3->execute([':pid'=>$rp_patient_id,':qno'=>$rp_queue_no,':pr'=>$priority]);
            $last_queue_id = $conn->lastInsertId();

            try {
                $s4 = $conn->prepare("INSERT INTO visits(patient_id,queue_id,reason,visit_date,created_by) VALUES(:pid,:qid,:r,CURDATE(),:cb)");
                $s4->execute([':pid'=>$rp_patient_id,':qid'=>$last_queue_id,':r'=>$reason,':cb'=>$_SESSION['user_id']??1]);
            } catch(Exception $e){}

            $rp_success = "Patient registered! Queue Number: <strong>{$rp_queue_no}</strong>";
        } catch(Exception $e) {
            $rp_error = "Error: " . $e->getMessage();
        }
    } else {
        $rp_error = "Please fill in all required fields.";
    }
}

// ── Vital Signs ───────────────────────────────────────────────────────────
$vs_success = '';
$vs_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_vitals'])) {
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $bp         = trim($_POST['bp']           ?? '');
    $temp       = floatval($_POST['temperature']      ?? 0);
    $pulse      = intval($_POST['pulse']              ?? 0);
    $rr         = intval($_POST['respiratory_rate']   ?? 0);
    $weight     = floatval($_POST['weight']           ?? 0);
    $height     = floatval($_POST['height']           ?? 0);
    $notes      = trim($_POST['notes']                ?? '');
    $bmi        = ($height > 0) ? round($weight/(($height/100)**2),2) : null;
    if ($patient_id > 0) {
        try {
            $sv = $conn->prepare("
                INSERT INTO vital_signs(patient_id,blood_pressure,temperature,pulse_rate,respiratory_rate,weight,height,bmi,notes,recorded_by,recorded_at)
                VALUES(:pid,:bp,:temp,:pulse,:rr,:wt,:ht,:bmi,:notes,:rb,NOW())
            ");
            $sv->execute([':pid'=>$patient_id,':bp'=>$bp,':temp'=>$temp,':pulse'=>$pulse,
                          ':rr'=>$rr,':wt'=>$weight,':ht'=>$height,':bmi'=>$bmi,
                          ':notes'=>$notes,':rb'=>$_SESSION['user_id']??1]);
            $vs_success = "Vital signs saved successfully!";
        } catch(Exception $e){ $vs_error = "Error: ".$e->getMessage(); }
    } else { $vs_error = "Please select a patient."; }
}

// ── Queue Management Actions ──────────────────────────────────────────────
$qm_success = '';
$qm_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['queue_action'])) {
    $action   = $_POST['queue_action'];
    $queue_id = intval($_POST['queue_id'] ?? 0);
    try {
        if (in_array($action,['call_next','call_next_priority','call_next_regular'])) {
            $lf = $action==='call_next_priority' ? "AND priority IN ('Senior','Pregnant','PWD','Emergency')"
                : ($action==='call_next_regular' ? "AND priority='Regular'" : '');
            $sn = $conn->prepare("SELECT id FROM queue WHERE DATE(created_at)=CURDATE() AND status='waiting' {$lf} ORDER BY FIELD(priority,'Emergency','Senior','Pregnant','PWD','Regular'),queue_number ASC LIMIT 1");
            $sn->execute();
            $next = $sn->fetch(PDO::FETCH_ASSOC);
            if ($next) {
                $conn->prepare("UPDATE queue SET status='waiting',updated_at=NOW() WHERE status='vitals' AND DATE(created_at)=CURDATE() {$lf}")->execute();
                $conn->prepare("UPDATE queue SET status='vitals',updated_at=NOW() WHERE id=:id")->execute([':id'=>$next['id']]);
                $qm_success = "Next patient called!";
            } else { $qm_error = "No more patients in queue."; }
        } elseif ($queue_id > 0) {
            if ($action==='call') {
                $conn->prepare("UPDATE queue SET status='waiting',updated_at=NOW() WHERE status='vitals' AND DATE(created_at)=CURDATE()")->execute();
                $conn->prepare("UPDATE queue SET status='vitals',updated_at=NOW() WHERE id=:id")->execute([':id'=>$queue_id]);
                $qm_success = "Patient called!";
            } elseif ($action==='no_show') {
                $conn->prepare("UPDATE queue SET status='cancelled',updated_at=NOW() WHERE id=:id")->execute([':id'=>$queue_id]);
                $qm_success = "Marked as No Show.";
            } elseif ($action==='send_doctor') {
                $conn->prepare("UPDATE queue SET status='doctor',updated_at=NOW() WHERE id=:id")->execute([':id'=>$queue_id]);
                $qm_success = "Sent to doctor!";
            }
        }
    } catch(Exception $e){ $qm_error = "Error: ".$e->getMessage(); }
}

// ── Route to Doctor Actions ───────────────────────────────────────────────
$rd_success = '';
$rd_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['route_action'])) {
    $rd_qid = intval($_POST['rd_queue_id']  ?? 0);
    $rd_did = intval($_POST['rd_doctor_id'] ?? 0);
    if ($rd_qid > 0 && $rd_did > 0) {
        try {
            $conn->prepare("UPDATE queue SET status='doctor',updated_at=NOW() WHERE id=:id")->execute([':id'=>$rd_qid]);
            $rd_success = "Patient routed to doctor!";
        } catch(Exception $e){ $rd_error = "Error: ".$e->getMessage(); }
    } else { $rd_error = "Please select both patient and doctor."; }
}

// ════════════════════════════════════════════════════════════════════════════
// DATA FETCHES
// ════════════════════════════════════════════════════════════════════════════

// ── Queue patients for vitals ─────────────────────────────────────────────
$queue_patients = [];
try {
    $qp = $conn->prepare("
        SELECT q.id, q.queue_number AS queue_no, p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age
        FROM queue q JOIN patients p ON q.patient_id=p.id
        WHERE DATE(q.created_at)=CURDATE() AND q.status IN ('waiting','vitals')
        ORDER BY q.queue_number ASC LIMIT 20
    ");
    $qp->execute();
    $queue_patients = $qp->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e){}

// ── Queue management data ─────────────────────────────────────────────────
$qm_list    = [];
$qm_current = null;
try {
    $qc = $conn->prepare("
        SELECT q.id,q.queue_number AS queue_no,q.status,q.priority,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIME_FORMAT(q.created_at,'%h:%i %p') AS time_in
        FROM queue q JOIN patients p ON q.patient_id=p.id
        WHERE DATE(q.created_at)=CURDATE() AND q.status='vitals' LIMIT 1
    ");
    $qc->execute();
    $qm_current = $qc->fetch(PDO::FETCH_ASSOC);

    $ql = $conn->prepare("
        SELECT q.id,q.queue_number AS queue_no,q.status,q.priority,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIME_FORMAT(q.created_at,'%h:%i %p') AS time_in
        FROM queue q JOIN patients p ON q.patient_id=p.id
        WHERE DATE(q.created_at)=CURDATE() AND q.status NOT IN ('done','cancelled')
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC
    ");
    $ql->execute();
    $qm_list = $ql->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e){}

// ── Patient directory ─────────────────────────────────────────────────────
$pd_search = trim($_GET['pd_search'] ?? '');
$pd_filter = trim($_GET['pd_filter'] ?? 'all');
$pd_list   = [];
try {
    $where  = "WHERE 1=1";
    $params = [];
    if ($pd_search) {
        $where .= " AND (p.first_name LIKE :s OR p.last_name LIKE :s2 OR p.contact_no LIKE :s3)";
        $params[':s'] = $params[':s2'] = $params[':s3'] = "%{$pd_search}%";
    }
    if ($pd_filter==='today')    $where .= " AND DATE(p.created_at)=CURDATE()";
    if ($pd_filter==='priority') $where .= " AND q.priority!='Regular'";
    $pd = $conn->prepare("
        SELECT p.id,p.first_name,p.middle_name,p.last_name,p.date_of_birth,p.sex,
               p.contact_no,p.address,p.patient_type,p.created_at,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age,
               q.queue_number,q.priority,q.status
        FROM patients p
        LEFT JOIN queue q ON q.patient_id=p.id AND DATE(q.created_at)=CURDATE()
        {$where} ORDER BY p.created_at DESC LIMIT 50
    ");
    $pd->execute($params);
    $pd_list = $pd->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e){}

// ── Route to doctor data ──────────────────────────────────────────────────
$rd_ready = [];
try {
    $rd = $conn->prepare("
        SELECT q.id AS queue_id,q.queue_number,q.priority,p.id AS patient_id,
               CONCAT(p.last_name,', ',p.first_name) AS name,
               TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age,
               vs.blood_pressure,vs.temperature,vs.pulse_rate,vs.respiratory_rate,vs.weight,vs.height,vs.bmi,
               v.reason
        FROM queue q
        JOIN patients p   ON p.id=q.patient_id
        LEFT JOIN vital_signs vs ON vs.patient_id=p.id AND DATE(vs.recorded_at)=CURDATE()
        LEFT JOIN visits v       ON v.patient_id=p.id  AND v.visit_date=CURDATE()
        WHERE DATE(q.created_at)=CURDATE() AND q.status IN ('vitals','waiting') AND vs.id IS NOT NULL
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC
    ");
    $rd->execute();
    $rd_ready = $rd->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e){}

// ── Reports data ──────────────────────────────────────────────────────────
$rpt_date_from = $_GET['rpt_from'] ?? date('Y-m-d');
$rpt_date_to   = $_GET['rpt_to']   ?? date('Y-m-d');
$rpt_stats     = ['total'=>0,'completed'=>0,'no_show'=>0,'avg_wait_min'=>0,'avg_wait_label'=>'—'];
$rpt_table     = [];
$hourly_chart  = array_fill(0,24,0);
$rpt_comp_pct  = 0;
$rpt_noshow_pct= 0;
try {
    $rs = $conn->prepare("
        SELECT COUNT(*) AS total, SUM(status='done') AS completed,
               SUM(status='cancelled') AS no_show,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at) BETWEEN :from AND :to
    ");
    $rs->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
    $row = $rs->fetch(PDO::FETCH_ASSOC);
    $avg_min = (int)($row['avg_wait_minutes'] ?? 0);
    $rpt_stats = [
        'total'          => (int)($row['total']     ?? 0),
        'completed'      => (int)($row['completed'] ?? 0),
        'no_show'        => (int)($row['no_show']   ?? 0),
        'avg_wait_min'   => $avg_min,
        'avg_wait_label' => $avg_min > 0 ? ($avg_min>=60 ? floor($avg_min/60).'h '.($avg_min%60).'m' : $avg_min.' min') : '—',
    ];

    // Fallback: use vital_signs.recorded_at if updated_at not available
    if ($rpt_stats['avg_wait_min'] === 0) {
        try {
            $wf = $conn->prepare("
                SELECT ROUND(AVG(TIMESTAMPDIFF(MINUTE,q.created_at,vs.recorded_at))) AS avg_wait
                FROM queue q JOIN vital_signs vs ON vs.patient_id=q.patient_id
                WHERE DATE(q.created_at) BETWEEN :from AND :to AND vs.recorded_at > q.created_at
            ");
            $wf->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
            $avg_min2 = (int)($wf->fetch(PDO::FETCH_ASSOC)['avg_wait'] ?? 0);
            if ($avg_min2 > 0) {
                $rpt_stats['avg_wait_min']   = $avg_min2;
                $rpt_stats['avg_wait_label'] = $avg_min2>=60 ? floor($avg_min2/60).'h '.($avg_min2%60).'m' : $avg_min2.' min';
            }
        } catch(Exception $e){}
    }

    $rpt_comp_pct   = $rpt_stats['total']>0 ? round(($rpt_stats['completed']/$rpt_stats['total'])*100) : 0;
    $rpt_noshow_pct = $rpt_stats['total']>0 ? round(($rpt_stats['no_show']/$rpt_stats['total'])*100)   : 0;

    $rs2 = $conn->prepare("
        SELECT DATE(created_at) AS day, COUNT(*) AS total, SUM(status='done') AS completed,
               SUM(status='cancelled') AS no_show,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at) BETWEEN :from AND :to
        GROUP BY DATE(created_at) ORDER BY DATE(created_at) DESC
    ");
    $rs2->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
    $rpt_table = $rs2->fetchAll(PDO::FETCH_ASSOC);

    $rs3 = $conn->query("SELECT HOUR(created_at) AS hr, COUNT(*) AS cnt FROM queue WHERE DATE(created_at)=CURDATE() GROUP BY HOUR(created_at)");
    foreach($rs3->fetchAll(PDO::FETCH_ASSOC) as $h) $hourly_chart[(int)$h['hr']] = (int)$h['cnt'];
} catch(Exception $e){}

// Yesterday comparison
$yesterday_stats = ['total'=>0,'completed'=>0,'avg_wait_minutes'=>0];
try {
    $sy = $conn->query("
        SELECT COUNT(*) AS total, SUM(status='done') AS completed,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at)=CURDATE()-INTERVAL 1 DAY
    ")->fetch(PDO::FETCH_ASSOC);
    $yesterday_stats = ['total'=>(int)($sy['total']??0),'completed'=>(int)($sy['completed']??0),'avg_wait_minutes'=>(int)($sy['avg_wait_minutes']??0)];
} catch(Exception $e){}

// ── Dashboard live stats ──────────────────────────────────────────────────
$stats = ['total_today'=>0,'waiting'=>0,'completed'=>0,'priority'=>0,'total_yesterday'=>0,'waiting_yesterday'=>0,'completed_yesterday'=>0];
try {
    $ds = $conn->query("
        SELECT COUNT(*) AS total_today, SUM(status IN ('waiting','vitals')) AS waiting,
               SUM(status='done') AS completed,
               SUM(priority NOT IN ('Regular') AND priority IS NOT NULL) AS priority
        FROM queue WHERE DATE(created_at)=CURDATE()
    ")->fetch(PDO::FETCH_ASSOC);
    $stats['total_today'] = (int)($ds['total_today']??0);
    $stats['waiting']     = (int)($ds['waiting']    ??0);
    $stats['completed']   = (int)($ds['completed']  ??0);
    $stats['priority']    = (int)($ds['priority']   ??0);

    $dy = $conn->query("
        SELECT COUNT(*) AS ty, SUM(status IN ('waiting','vitals')) AS wy, SUM(status='done') AS cy
        FROM queue WHERE DATE(created_at)=CURDATE()-INTERVAL 1 DAY
    ")->fetch(PDO::FETCH_ASSOC);
    $stats['total_yesterday']     = (int)($dy['ty']??0);
    $stats['waiting_yesterday']   = (int)($dy['wy']??0);
    $stats['completed_yesterday'] = (int)($dy['cy']??0);
} catch(Exception $e){}

$total_trend     = $stats['total_yesterday']>0   ? (($stats['total_today']-$stats['total_yesterday'])/$stats['total_yesterday'])*100 : 0;
$waiting_trend   = $stats['waiting_yesterday']>0 ? (($stats['waiting']-$stats['waiting_yesterday'])/$stats['waiting_yesterday'])*100   : 0;
$completion_pct  = $stats['total_today']>0       ? round(($stats['completed']/$stats['total_today'])*100,1)                           : 0;

// ── Recent queue for dashboard ────────────────────────────────────────────
$recent_queue = [];
try {
    $rq = $conn->query("
        SELECT q.queue_number AS queue_no, CONCAT(p.first_name,' ',p.last_name) AS name,
               q.priority, TIME_FORMAT(q.created_at,'%h:%i %p') AS time, q.status
        FROM queue q JOIN patients p ON p.id=q.patient_id
        WHERE DATE(q.created_at)=CURDATE() AND q.status!='cancelled'
        ORDER BY FIELD(q.priority,'Emergency','Senior','Pregnant','PWD','Regular'),q.queue_number ASC LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
    $map = ['waiting'=>'Waiting','vitals'=>'In Progress','doctor'=>'With Doctor','done'=>'Completed'];
    foreach($rq as $r) {
        $recent_queue[] = [
            'queue_no' => $r['queue_no'],
            'name'     => $r['name'],
            'priority' => $r['priority']==='Senior' ? 'Senior Citizen' : $r['priority'],
            'time'     => $r['time'],
            'status'   => $map[$r['status']] ?? ucfirst($r['status']),
        ];
    }
} catch(Exception $e){}

// Helper: trend badge for reports
function trendBadge($today,$yesterday,$invert=false){
    if($yesterday==0) return '<span style="font-size:.72rem;font-weight:700;color:#94A3B8">No prior data</span>';
    $diff=$today-$yesterday; $pct=round(abs($diff/$yesterday)*100,1);
    $up=$diff>=0; if($invert)$up=!$up;
    $color=$up?'#059669':'#DC2626'; $bg=$up?'rgba(5,150,105,.1)':'rgba(220,38,38,.1)';
    $icon=$diff>=0?'fa-arrow-up':'fa-arrow-down'; $sign=$diff>=0?'+':'';
    return "<span style='background:{$bg};color:{$color};padding:.2rem .6rem;border-radius:20px;font-size:.72rem;font-weight:700;display:inline-flex;align-items:center;gap:.25rem'><i class='fas {$icon}'></i>{$sign}{$pct}% vs yesterday</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Information Desk - RHU Inabanga</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
*{margin:0;padding:0;box-sizing:border-box}
:root{
    --primary-color:#0EA5E9;--primary-dark:#0284C7;--primary-light:#3B82F6;
    --accent-color:#10B981;--danger-color:#EF4444;--warning-color:#F59E0B;
    --bg-main:#F8FAFC;--bg-card:#FFFFFF;
    --text-primary:#0F172A;--text-secondary:#475569;--text-muted:#64748B;
    --border-color:#E2E8F0;
    --shadow-sm:0 1px 3px rgba(0,0,0,.12);--shadow-md:0 4px 6px rgba(0,0,0,.1);
    --shadow-lg:0 10px 25px rgba(0,0,0,.15);--shadow-xl:0 20px 60px rgba(0,0,0,.15);
    --sidebar-width:280px;--header-height:70px;
}
body{font-family:'Inter',sans-serif;background:var(--bg-main);color:var(--text-primary);overflow-x:hidden}
::-webkit-scrollbar{width:8px;height:8px}
::-webkit-scrollbar-track{background:var(--bg-main)}
::-webkit-scrollbar-thumb{background:linear-gradient(135deg,var(--primary-color),var(--primary-light));border-radius:4px}

/* ── Header ── */
.header{position:fixed;top:0;left:0;right:0;height:var(--header-height);background:var(--bg-card);border-bottom:3px solid transparent;border-image:linear-gradient(90deg,#0EA5E9,#3B82F6,#6366F1) 1;display:flex;align-items:center;justify-content:space-between;padding:0 2rem;z-index:1000;box-shadow:var(--shadow-md)}
.header-left{display:flex;align-items:center;gap:1.5rem}
.logo{display:flex;align-items:center;gap:.75rem;font-weight:700;font-size:1.25rem;background:linear-gradient(135deg,#0EA5E9,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.logo i{font-size:1.75rem;background:linear-gradient(135deg,#0EA5E9,#6366F1);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.menu-toggle{display:none;background:none;border:none;font-size:1.5rem;color:var(--primary-color);cursor:pointer;padding:.5rem;border-radius:8px}
.header-right{display:flex;align-items:center;gap:1.5rem}
.datetime-display{display:flex;flex-direction:column;align-items:flex-end;padding-right:1.5rem;border-right:2px solid var(--border-color)}
.current-date{font-size:.875rem;color:var(--text-secondary);font-weight:500}
.current-time{font-size:1.125rem;font-weight:700;font-family:'JetBrains Mono',monospace;background:linear-gradient(135deg,#0EA5E9,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.user-avatar{width:45px;height:45px;border-radius:50%;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:1rem;box-shadow:0 4px 12px rgba(14,165,233,.3)}
.user-details{display:flex;flex-direction:column}
.user-name{font-weight:700;font-size:.9375rem}
.user-role{font-size:.75rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;font-weight:600}

/* ── Sidebar ── */
.sidebar{position:fixed;top:var(--header-height);left:0;width:var(--sidebar-width);height:calc(100vh - var(--header-height));background:var(--bg-card);border-right:1px solid var(--border-color);overflow-y:auto;transition:transform .3s ease;z-index:900}
.sidebar-nav{padding:1.5rem 0}
.nav-item{margin:.25rem .75rem}
.nav-link{display:flex;align-items:center;gap:1rem;padding:.875rem 1.25rem;color:var(--text-secondary);text-decoration:none;border-radius:10px;transition:all .3s;font-weight:600;font-size:.9375rem}
.nav-link i{font-size:1.125rem;width:24px;text-align:center}
.nav-link:hover{background:rgba(14,165,233,.08);color:var(--primary-color);transform:translateX(4px)}
.nav-link.active{background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff;box-shadow:0 4px 12px rgba(14,165,233,.3)}
.nav-link.active:hover{transform:none}
.logout-link{color:var(--danger-color)}
.logout-link:hover{background:rgba(239,68,68,.1);color:var(--danger-color)}

/* ── Main ── */
.main-content{margin-left:var(--sidebar-width);margin-top:var(--header-height);padding:2rem;min-height:calc(100vh - var(--header-height))}
.page-header{margin-bottom:2rem;padding-bottom:1.5rem;border-bottom:2px solid var(--border-color);animation:fadeInUp .6s ease-out}
.page-title{font-family:'Poppins',sans-serif;font-size:2rem;font-weight:800;background:linear-gradient(135deg,#0EA5E9,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:.5rem}
.page-subtitle{color:var(--text-muted);font-size:.9375rem;font-weight:500}

/* ── Stat Cards ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1.5rem;margin-bottom:2rem;animation:fadeInUp .6s ease-out .1s both}
.stat-card{background:var(--bg-card);border-radius:16px;padding:1.75rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color);transition:all .3s;position:relative;overflow:hidden}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--primary-color),var(--primary-light))}
.stat-card:hover{transform:translateY(-6px);box-shadow:var(--shadow-xl)}
.stat-card.accent::before{background:linear-gradient(90deg,#10B981,#059669)}
.stat-card.warning::before{background:linear-gradient(90deg,#F59E0B,#D97706)}
.stat-card.danger::before{background:linear-gradient(90deg,#EF4444,#DC2626)}
.stat-icon{width:56px;height:56px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.75rem;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.15)}
.stat-card .stat-icon{background:linear-gradient(135deg,#0EA5E9,#3B82F6)}
.stat-card.accent .stat-icon{background:linear-gradient(135deg,#10B981,#059669)}
.stat-card.warning .stat-icon{background:linear-gradient(135deg,#F59E0B,#D97706)}
.stat-card.danger .stat-icon{background:linear-gradient(135deg,#EF4444,#DC2626)}
.stat-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem}
.stat-value{font-size:2.5rem;font-weight:800;font-family:'Poppins',sans-serif;color:var(--text-primary);line-height:1;margin-bottom:.5rem}
.stat-label{color:var(--text-secondary);font-size:.9375rem;font-weight:600}
.stat-badge{display:inline-flex;align-items:center;gap:.25rem;padding:.25rem .625rem;border-radius:20px;font-size:.75rem;font-weight:700;margin-top:.5rem}
.stat-badge.up{background:rgba(16,185,129,.15);color:#059669}
.stat-badge.down{background:rgba(239,68,68,.15);color:#DC2626}
.stat-badge.neutral{background:rgba(100,116,139,.15);color:#475569}

/* ── Buttons ── */
.btn{padding:.875rem 2rem;border:none;border-radius:8px;font-weight:700;font-size:.95rem;cursor:pointer;transition:all .3s;display:inline-flex;align-items:center;gap:.5rem;text-decoration:none;font-family:'Inter',sans-serif}
.btn-primary{background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff;box-shadow:0 4px 12px rgba(14,165,233,.3)}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(14,165,233,.4)}
.btn-secondary{background:var(--bg-card);color:var(--text-primary);border:2px solid var(--border-color)}
.btn-secondary:hover{border-color:var(--primary-color);color:var(--primary-color)}
.btn-accent{background:linear-gradient(135deg,#10B981,#059669);color:#fff;box-shadow:0 4px 12px rgba(16,185,129,.3)}
.btn-accent:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(16,185,129,.4)}
.btn-danger{background:linear-gradient(135deg,#EF4444,#DC2626);color:#fff}
.btn-sm{padding:.5rem 1rem;font-size:.8rem}

/* ── Forms ── */
.form-container{max-width:900px;background:var(--bg-card);border-radius:12px;padding:2rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color)}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:1.5rem;margin-bottom:1.5rem}
.form-group{display:flex;flex-direction:column;gap:.5rem}
.form-group.full-width{grid-column:1/-1}
.form-label{font-weight:600;color:var(--text-primary);font-size:.9rem;display:flex;align-items:center;gap:.5rem}
.required{color:var(--danger-color)}
.form-input,.form-select,.form-textarea{padding:.875rem 1rem;border:2px solid var(--border-color);border-radius:8px;font-size:.95rem;font-family:'Inter',sans-serif;transition:all .3s;background:var(--bg-card);color:var(--text-primary)}
.form-input:focus,.form-select:focus,.form-textarea:focus{outline:none;border-color:var(--primary-color);box-shadow:0 0 0 3px rgba(14,165,233,.1)}
.form-textarea{min-height:100px;resize:vertical}
.form-actions{display:flex;gap:1rem;justify-content:flex-end;margin-top:2rem;padding-top:2rem;border-top:1px solid var(--border-color)}

/* ── Alerts ── */
.alert{padding:.875rem 1.25rem;border-radius:8px;margin-bottom:1.25rem;font-weight:500;display:flex;align-items:center;gap:.5rem}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7}
.alert-danger{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}

/* ── Queue table ── */
.queue-table{width:100%;border-collapse:separate;border-spacing:0}
.queue-table thead{background:linear-gradient(135deg,rgba(14,165,233,.1),rgba(59,130,246,.1))}
.queue-table th{padding:1rem 1.25rem;text-align:left;font-weight:700;color:var(--text-primary);font-size:.875rem;text-transform:uppercase;letter-spacing:.5px;border-bottom:2px solid var(--border-color)}
.queue-table td{padding:1.125rem 1.25rem;border-bottom:1px solid var(--border-color)}
.queue-table tbody tr:hover{background:rgba(14,165,233,.05)}
.queue-number{font-family:'JetBrains Mono',monospace;font-weight:700;font-size:1rem;background:linear-gradient(135deg,#0EA5E9,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.priority-badge{display:inline-block;padding:.375rem .875rem;border-radius:20px;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px}
.priority-senior{background:rgba(245,158,11,.15);color:#D97706}
.priority-regular{background:rgba(14,165,233,.15);color:#0284C7}
.priority-pregnant{background:rgba(239,68,68,.15);color:#DC2626}
.priority-pwd{background:rgba(16,185,129,.15);color:#059669}
.priority-emergency{background:rgba(220,38,38,.2);color:#991B1B;animation:pulse-p 2s infinite}
@keyframes pulse-p{0%,100%{opacity:1}50%{opacity:.7}}
.time-text{color:var(--text-muted);font-size:.875rem;font-family:'JetBrains Mono',monospace}
.empty-state{text-align:center;padding:3rem 2rem;color:var(--text-muted)}
.empty-state i{font-size:4rem;margin-bottom:1rem;opacity:.3;color:var(--primary-color);display:block}

/* ── Section titles ── */
.section-title{font-family:'Poppins',sans-serif;font-size:1.375rem;font-weight:700;color:var(--text-primary);margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem}
.section-title i{color:var(--primary-color);font-size:1.5rem}
.quick-actions{background:var(--bg-card);border-radius:16px;padding:2rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color);margin-bottom:2rem;animation:fadeInUp .6s ease-out .2s both}
.action-buttons{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem}
.action-btn{display:flex;align-items:center;gap:1rem;padding:1.125rem 1.5rem;border:2px solid var(--border-color);border-radius:12px;background:var(--bg-card);color:var(--text-primary);text-decoration:none;font-weight:700;transition:all .3s;cursor:pointer;font-size:.9375rem}
.action-btn i{font-size:1.375rem;width:40px;height:40px;display:flex;align-items:center;justify-content:center;border-radius:10px;background:var(--bg-main);transition:all .3s}
.action-btn:hover{transform:translateY(-4px);box-shadow:var(--shadow-lg);border-color:var(--primary-color);color:var(--primary-color)}
.action-btn:hover i{background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff}
.current-queue{background:var(--bg-card);border-radius:16px;padding:2rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color);animation:fadeInUp .6s ease-out .3s both}
.queue-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem}
.refresh-btn{padding:.625rem 1.25rem;background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff;border:none;border-radius:8px;font-weight:700;font-size:.875rem;cursor:pointer;display:flex;align-items:center;gap:.5rem;transition:all .3s}
.refresh-btn:hover{transform:translateY(-2px)}

/* ── Vitals ── */
.vitals-container{display:grid;grid-template-columns:280px 1fr;gap:1.5rem}
.patient-selector{background:var(--bg-card);border-radius:12px;padding:1.5rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color);height:fit-content;position:sticky;top:1rem}
.patient-list{display:flex;flex-direction:column;gap:.6rem;max-height:420px;overflow-y:auto}
.patient-item{padding:.875rem;border:2px solid var(--border-color);border-radius:8px;cursor:pointer;transition:all .2s}
.patient-item:hover{border-color:var(--primary-color);background:rgba(14,165,233,.05)}
.patient-item.active{background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff;border-color:var(--primary-color)}
.vitals-form-container{background:var(--bg-card);border-radius:12px;padding:2rem;box-shadow:var(--shadow-sm);border:1px solid var(--border-color)}
.vitals-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1.25rem;margin-bottom:1.5rem}
.vital-card{background:var(--bg-main);padding:1.25rem;border-radius:10px;border:2px solid var(--border-color);transition:all .3s}
.vital-card:focus-within{border-color:var(--primary-color);background:var(--bg-card)}
.vital-label{display:flex;align-items:center;gap:.5rem;font-weight:600;color:var(--text-primary);margin-bottom:.75rem;font-size:.875rem}
.vital-label i{color:var(--primary-color)}
.vital-input-wrapper{position:relative}
.vital-input{width:100%;padding:.7rem 3rem .7rem .9rem;border:2px solid var(--border-color);border-radius:8px;font-size:1.1rem;font-weight:600;font-family:'JetBrains Mono',monospace;background:transparent;color:var(--text-primary);transition:all .2s;box-sizing:border-box}
.vital-input:focus{outline:none;border-color:var(--primary-color)}
.vital-unit{position:absolute;right:.75rem;top:50%;transform:translateY(-50%);color:var(--text-muted);font-size:.75rem;font-weight:600;pointer-events:none}
.vital-help{margin-top:.4rem;font-size:.72rem;color:var(--text-muted)}
.bmi-display{text-align:center}
.bmi-value{font-size:2rem;font-weight:700;color:var(--primary-color);font-family:'JetBrains Mono',monospace}

/* ── Reports ── */
.rpt-filter-bar{background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1.25rem 1.5rem;margin-bottom:1.5rem;display:flex;align-items:flex-end;gap:1rem;flex-wrap:wrap;box-shadow:0 1px 4px rgba(0,0,0,.05)}
.rpt-fgroup{display:flex;flex-direction:column;gap:.35rem;min-width:150px}
.rpt-fgroup label{font-size:.72rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.4px}
.rpt-input{padding:.6rem .9rem;border:1.5px solid #E2E8F0;border-radius:8px;font-size:.875rem;background:#fff;color:#0F172A;transition:border .2s;font-family:'Inter',sans-serif}
.rpt-input:focus{outline:none;border-color:#0EA5E9}
/* Hero stat cards — 4-column grid (In Progress, Priority, Regular removed) */
.rpt-hero-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1.25rem;margin-bottom:1.5rem}
.rpt-hero{background:#fff;border-radius:16px;padding:1.5rem;border:1.5px solid #E2E8F0;box-shadow:0 2px 8px rgba(0,0,0,.06);position:relative;overflow:hidden;transition:transform .2s,box-shadow .2s}
.rpt-hero:hover{transform:translateY(-4px);box-shadow:0 8px 24px rgba(0,0,0,.1)}
.rpt-hero::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;border-radius:16px 16px 0 0}
.rpt-hero.c-blue::before{background:linear-gradient(90deg,#3B82F6,#0EA5E9)}
.rpt-hero.c-green::before{background:linear-gradient(90deg,#10B981,#059669)}
.rpt-hero.c-red::before{background:linear-gradient(90deg,#EF4444,#DC2626)}
.rpt-hero.c-teal::before{background:linear-gradient(90deg,#14B8A6,#0D9488)}
.rpt-hero-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.25rem;color:#fff;margin-bottom:1rem}
.rpt-hero-val{font-size:2.25rem;font-weight:900;font-family:'Poppins',sans-serif;line-height:1;color:#0F172A;margin-bottom:.25rem}
.rpt-hero-lbl{font-size:.8rem;font-weight:600;color:#64748B;margin-bottom:.5rem}
.rpt-two-col{display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.5rem}
.rpt-panel{background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.05)}
.rpt-panel-hdr{padding:1rem 1.25rem;border-bottom:1.5px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;background:#F8FAFC}
.rpt-panel-title{font-weight:700;font-size:.9rem;color:#0F172A;display:flex;align-items:center;gap:.5rem}
.rpt-bar-wrap{padding:1.25rem;display:flex;flex-direction:column;gap:.9rem}
.rpt-bar-row{display:flex;flex-direction:column;gap:.3rem}
.rpt-bar-label{display:flex;justify-content:space-between;font-size:.8rem;font-weight:600;color:#334155}
.rpt-bar-track{height:10px;background:#F1F5F9;border-radius:5px;overflow:hidden}
.rpt-bar-fill{height:100%;border-radius:5px;transition:width .8s ease}
.rpt-compare-row{display:grid;grid-template-columns:repeat(3,1fr);gap:1rem;margin-bottom:1.5rem}
.rpt-compare-card{background:#fff;border:1.5px solid #E2E8F0;border-radius:12px;padding:1.25rem;box-shadow:0 1px 4px rgba(0,0,0,.05)}
.rpt-compare-title{font-size:.72rem;text-transform:uppercase;font-weight:700;color:#94A3B8;letter-spacing:.4px;margin-bottom:.75rem}
.rpt-compare-vals{display:flex;align-items:flex-end;gap:1rem;flex-wrap:wrap}
.rpt-compare-today{font-size:2rem;font-weight:900;font-family:'Poppins',sans-serif;color:#0F172A;line-height:1}
.rpt-compare-yesterday{font-size:.85rem;font-weight:600;color:#94A3B8}
.rpt-table{width:100%;border-collapse:collapse}
.rpt-table th{padding:.75rem 1rem;text-align:left;font-size:.75rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.4px;background:#F8FAFC;white-space:nowrap}
.rpt-table td{padding:.875rem 1rem;border-top:1px solid #F1F5F9;font-size:.85rem;color:#334155}
.rpt-table tr:hover td{background:#F8FAFC}
.hourly-bars{display:flex;align-items:flex-end;gap:4px;height:120px;padding:0 .25rem}
.hourly-bar-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px}
.hourly-bar{width:100%;border-radius:4px 4px 0 0;background:linear-gradient(180deg,#0EA5E9,#3B82F6);min-height:2px;transition:height .6s ease}
.hourly-lbl{font-size:.55rem;color:#94A3B8;font-weight:600;text-align:center;white-space:nowrap}
.hourly-val{font-size:.6rem;color:#475569;font-weight:700}

/* ── Patient Directory ── */
.patients-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:1.25rem}
.patient-card{background:#fff;border-radius:14px;padding:1.5rem;border:1.5px solid #E2E8F0;box-shadow:0 2px 8px rgba(0,0,0,.06);transition:all .25s}
.patient-card:hover{transform:translateY(-4px);box-shadow:0 8px 24px rgba(0,0,0,.1);border-color:#BAE6FD}

/* ── Overlay & sidebar mobile ── */
.sidebar-overlay{display:none;position:fixed;top:var(--header-height);left:0;right:0;bottom:0;background:rgba(0,0,0,.5);z-index:850}
.sidebar-overlay.active{display:block}

@keyframes fadeInUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
@keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}

@media(max-width:1024px){
    .sidebar{transform:translateX(-100%)}.sidebar.active{transform:translateX(0)}
    .main-content{margin-left:0}.menu-toggle{display:block}
    .user-details,.datetime-display{display:none}
    .vitals-container{grid-template-columns:1fr}.patient-selector{position:static}
    .rpt-two-col,.rpt-compare-row{grid-template-columns:1fr}
}
@media(max-width:768px){
    .page-title{font-size:1.5rem}.stats-grid,.action-buttons{grid-template-columns:1fr}
    .main-content{padding:1rem}.logo span{display:none}
    .form-grid{grid-template-columns:1fr}.form-actions{flex-direction:column-reverse}
    .btn{width:100%;justify-content:center}.vitals-grid{grid-template-columns:1fr 1fr}
    .rpt-hero-grid{grid-template-columns:1fr 1fr}
}
</style>
</head>
<body>

<!-- ════════ HEADER ════════ -->
<header class="header">
    <div class="header-left">
        <button class="menu-toggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-hospital"></i><span>RHU Inabanga - Information Desk</span></div>
    </div>
    <div class="header-right">
        <div class="datetime-display">
            <span class="current-date"><?php echo $current_date; ?></span>
            <span class="current-time" id="currentTime"><?php echo $current_time; ?></span>
        </div>
        <div style="display:flex;align-items:center;gap:.75rem">
            <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['full_name']??$_SESSION['username'],0,2)); ?></div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']??$_SESSION['username']); ?></span>
                <span class="user-role">Information Desk</span>
            </div>
        </div>
    </div>
</header>

<!-- ════════ SIDEBAR ════════ -->
<aside class="sidebar" id="sidebar">
    <nav class="sidebar-nav">
        <?php
        $nav = [
            'dashboard'         => ['fa-chart-line',   'Dashboard'],
            'register_patient'  => ['fa-user-plus',    'Register Patient'],
            'vital_signs'       => ['fa-heartbeat',    'Vital Signs'],
            'queue_management'  => ['fa-list-ol',      'Queue Management'],
            'patient_directory' => ['fa-folder-open',  'Patient Directory'],
            'route_to_doctor'   => ['fa-route',        'Route to Doctor'],
            'reports'           => ['fa-chart-bar',    'Reports'],
        ];
        foreach($nav as $key=>[$icon,$label]):
        ?>
        <div class="nav-item">
            <a href="?page=<?php echo $key; ?>" class="nav-link <?php echo $page===$key?'active':''; ?>">
                <i class="fas <?php echo $icon; ?>"></i><span><?php echo $label; ?></span>
            </a>
        </div>
        <?php endforeach; ?>
        <div class="nav-item" style="margin-top:2rem;padding-top:2rem;border-top:1px solid var(--border-color)">
            <a href="logout.php" class="nav-link logout-link"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
        </div>
    </nav>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- ════════ UPDATE PATIENT MODAL ════════ -->
<div id="updateModal" style="display:none;position:fixed;inset:0;z-index:2000;align-items:center;justify-content:center;background:rgba(15,23,42,.55);backdrop-filter:blur(4px)">
    <div style="background:#fff;border-radius:20px;width:100%;max-width:780px;max-height:90vh;overflow-y:auto;margin:1rem;box-shadow:0 25px 60px rgba(0,0,0,.25);animation:slideUp .3s ease">

        <!-- Modal Header -->
        <div style="padding:1.5rem 2rem;border-bottom:2px solid #F1F5F9;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:#fff;z-index:10;border-radius:20px 20px 0 0">
            <div style="display:flex;align-items:center;gap:1rem">
                <div id="modalAvatar" style="width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:1.1rem"></div>
                <div>
                    <div id="modalPatientName" style="font-size:1.1rem;font-weight:800;color:#0F172A"></div>
                    <div id="modalPatientMeta" style="font-size:.8rem;color:#64748B;margin-top:.15rem"></div>
                </div>
            </div>
            <button onclick="closeModal()" style="width:36px;height:36px;border-radius:10px;border:2px solid #E2E8F0;background:#F8FAFC;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:1rem;color:#64748B">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Visit Summary Strip -->
        <div id="modalVisitStrip" style="background:linear-gradient(135deg,#EFF6FF,#F0FEFF);border-bottom:1px solid #E2E8F0;padding:.875rem 2rem;display:flex;gap:2rem;flex-wrap:wrap"></div>

        <!-- Modal Alert -->
        <div id="modalAlert" style="display:none;margin:1rem 2rem 0;padding:.875rem 1rem;border-radius:10px;font-weight:600;font-size:.875rem;align-items:center;gap:.5rem"></div>

        <!-- Update Form -->
        <form method="POST" action="?page=register_patient" style="padding:1.5rem 2rem 2rem">
            <input type="hidden" name="update_patient" value="1">
            <input type="hidden" name="update_patient_id" id="up_patient_id">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1.25rem;margin-bottom:1.25rem">
                <div class="form-group">
                    <label class="form-label">First Name <span class="required">*</span></label>
                    <input type="text" name="up_first_name" id="up_first_name" class="form-input" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Middle Name</label>
                    <input type="text" name="up_middle_name" id="up_middle_name" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Last Name <span class="required">*</span></label>
                    <input type="text" name="up_last_name" id="up_last_name" class="form-input" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Date of Birth <span class="required">*</span></label>
                    <input type="date" name="up_dob" id="up_dob" class="form-input" required onchange="upCalcAge(this.value)">
                </div>
                <div class="form-group">
                    <label class="form-label">Age</label>
                    <input type="text" id="up_age_display" class="form-input" readonly style="background:#F8FAFC;cursor:not-allowed">
                </div>
                <div class="form-group">
                    <label class="form-label">Sex <span class="required">*</span></label>
                    <select name="up_sex" id="up_sex" class="form-select" required>
                        <option value="">Select sex</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Contact Number <span class="required">*</span></label>
                    <input type="tel" name="up_contact" id="up_contact" class="form-input" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="up_email" id="up_email" class="form-input">
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Address <span class="required">*</span></label>
                    <input type="text" name="up_address" id="up_address" class="form-input" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Patient Type</label>
                    <select name="up_patient_type" id="up_patient_type" class="form-select">
                        <option value="New">New Patient</option>
                        <option value="Returning">Returning Patient</option>
                    </select>
                </div>
            </div>
            <div style="display:flex;gap:.75rem;justify-content:flex-end;padding-top:1.25rem;border-top:2px solid #F1F5F9;flex-wrap:wrap">
                <button type="button" onclick="closeModal()" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i> Cancel</button>
                <button type="button" onclick="registerReturning()" class="btn btn-accent btn-sm"><i class="fas fa-plus"></i> Add to Today's Queue</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- ════════ MAIN CONTENT ════════ -->
<main class="main-content">
<?php switch($page):

// ════════════════════════════════════════
// DASHBOARD
// ════════════════════════════════════════
case 'dashboard': ?>
<div class="page-header">
    <h1 class="page-title">Dashboard Overview</h1>
    <p class="page-subtitle">Real-time monitoring of today's patient flow</p>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-header"><div class="stat-icon"><i class="fas fa-users"></i></div></div>
        <div class="stat-value"><?php echo $stats['total_today']; ?></div>
        <div class="stat-label">Total Patients Today</div>
        <div class="stat-badge <?php echo $total_trend>0?'up':($total_trend<0?'down':'neutral'); ?>">
            <i class="fas fa-arrow-<?php echo $total_trend>=0?'up':'down'; ?>"></i>
            <?php echo $total_trend!=0 ? abs(round($total_trend,1)).'% vs yesterday' : 'No data yesterday'; ?>
        </div>
    </div>
    <div class="stat-card warning">
        <div class="stat-header"><div class="stat-icon"><i class="fas fa-clock"></i></div></div>
        <div class="stat-value"><?php echo $stats['waiting']; ?></div>
        <div class="stat-label">Waiting for Doctor</div>
        <div class="stat-badge <?php echo $waiting_trend>0?'up':($waiting_trend<0?'down':'neutral'); ?>">
            <i class="fas fa-arrow-<?php echo $waiting_trend>=0?'up':'down'; ?>"></i>
            <?php echo $waiting_trend!=0 ? abs(round($waiting_trend,1)).'% vs yesterday' : 'No data yesterday'; ?>
        </div>
    </div>
    <div class="stat-card accent">
        <div class="stat-header"><div class="stat-icon"><i class="fas fa-check-circle"></i></div></div>
        <div class="stat-value"><?php echo $stats['completed']; ?></div>
        <div class="stat-label">Completed Visits</div>
        <div class="stat-badge up"><i class="fas fa-check"></i> <?php echo $completion_pct; ?>% completion</div>
    </div>
    <div class="stat-card danger">
        <div class="stat-header"><div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div></div>
        <div class="stat-value"><?php echo $stats['priority']; ?></div>
        <div class="stat-label">Priority Patients</div>
        <div class="stat-badge <?php echo $stats['priority']>0?'down':'up'; ?>">
            <i class="fas fa-star"></i>
            <?php echo $stats['priority']>0 ? 'Requires attention' : 'None today'; ?>
        </div>
    </div>
</div>

<div class="quick-actions">
    <h2 class="section-title"><i class="fas fa-bolt"></i> Quick Actions</h2>
    <div class="action-buttons">
        <a href="?page=register_patient" class="action-btn"><i class="fas fa-user-plus"></i><span>Register Patient</span></a>
        <a href="?page=vital_signs"      class="action-btn"><i class="fas fa-heartbeat"></i><span>Add Vital Signs</span></a>
        <a href="?page=queue_management" class="action-btn"><i class="fas fa-bell"></i><span>Call Next Patient</span></a>
        <a href="?page=route_to_doctor"  class="action-btn"><i class="fas fa-paper-plane"></i><span>Route to Doctor</span></a>
    </div>
</div>

<div class="current-queue">
    <div class="queue-header">
        <h2 class="section-title" style="margin-bottom:0"><i class="fas fa-list-ol"></i> Current Queue</h2>
        <button class="refresh-btn" onclick="location.reload()"><i class="fas fa-sync-alt"></i> Refresh</button>
    </div>
    <?php if(empty($recent_queue)): ?>
        <div class="empty-state"><i class="fas fa-inbox"></i><p>No patients in queue today</p></div>
    <?php else: ?>
    <table class="queue-table">
        <thead><tr><th>Queue #</th><th>Patient Name</th><th>Priority</th><th>Time</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach($recent_queue as $q):
            $pc='priority-regular';
            if($q['priority']==='Senior Citizen')$pc='priority-senior';
            elseif($q['priority']==='Pregnant')  $pc='priority-pregnant';
            elseif($q['priority']==='PWD')        $pc='priority-pwd';
            elseif($q['priority']==='Emergency')  $pc='priority-emergency';
            $sc='priority-regular';$ic='fa-clock';
            if($q['status']==='In Progress'){ $sc='priority-pwd';$ic='fa-stethoscope'; }
            if($q['status']==='With Doctor'){ $sc='priority-regular';$ic='fa-user-doctor'; }
            if($q['status']==='Completed')  { $sc='priority-pwd';$ic='fa-check'; }
        ?>
        <tr>
            <td><span class="queue-number"><?php echo htmlspecialchars($q['queue_no']); ?></span></td>
            <td><strong><?php echo htmlspecialchars($q['name']); ?></strong></td>
            <td><span class="priority-badge <?php echo $pc; ?>"><?php echo htmlspecialchars($q['priority']); ?></span></td>
            <td><span class="time-text"><?php echo htmlspecialchars($q['time']); ?></span></td>
            <td><span class="priority-badge <?php echo $sc; ?>"><i class="fas <?php echo $ic; ?>"></i> <?php echo htmlspecialchars($q['status']); ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php break;

// ════════════════════════════════════════
// REGISTER PATIENT
// ════════════════════════════════════════
case 'register_patient': ?>
<div class="page-header">
    <h1 class="page-title">Register Patient</h1>
    <p class="page-subtitle">Check existing records first, then register or update</p>
</div>

<?php if($up_success): ?>
<div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($up_success); ?></div>
<?php endif; ?>
<?php if($up_error): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($up_error); ?></div>
<?php endif; ?>
<?php if($rp_success): ?>
<div style="background:#d1fae5;border-left:4px solid #10B981;border-radius:10px;padding:1.25rem 1.5rem;margin-bottom:1.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
    <div style="display:flex;align-items:center;gap:.75rem">
        <div style="width:40px;height:40px;background:linear-gradient(135deg,#10B981,#059669);border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0"><i class="fas fa-check" style="color:#fff"></i></div>
        <div>
            <div style="font-weight:700;color:#065f46">Patient Registered Successfully!</div>
            <div style="color:#047857;font-size:.875rem;margin-top:.15rem"><?php echo $rp_success; ?></div>
        </div>
    </div>
    <div style="display:flex;gap:.75rem;flex-wrap:wrap">
        <a href="?page=register_patient" style="padding:.625rem 1.25rem;background:#fff;color:#065f46;border:2px solid #6ee7b7;border-radius:8px;font-weight:600;text-decoration:none;font-size:.875rem"><i class="fas fa-plus"></i> Register Another</a>
        <a href="?page=vital_signs&new_patient=<?php echo $rp_patient_id; ?>" style="padding:.625rem 1.25rem;background:linear-gradient(135deg,#10B981,#059669);color:#fff;border-radius:8px;font-weight:600;text-decoration:none;font-size:.875rem"><i class="fas fa-arrow-right"></i> Proceed to Vital Signs</a>
    </div>
</div>
<?php endif; ?>
<?php if($rp_error): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($rp_error); ?></div>
<?php endif; ?>

<!-- Patient Lookup Box -->
<div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1.5rem;margin-bottom:1.5rem;box-shadow:0 1px 4px rgba(0,0,0,.05)">
    <div style="font-weight:700;font-size:1rem;color:#0F172A;margin-bottom:.4rem;display:flex;align-items:center;gap:.5rem">
        <i class="fas fa-search" style="color:#0EA5E9"></i> Check Existing Patient First
    </div>
    <div style="font-size:.82rem;color:#64748B;margin-bottom:1rem">Search by name or contact number before registering to avoid duplicates.</div>
    <div style="position:relative;max-width:480px">
        <i class="fas fa-search" style="position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:#94A3B8;pointer-events:none"></i>
        <input type="text" id="patientLookupInput" placeholder="Type name or contact number..."
               style="width:100%;padding:.75rem 1rem .75rem 2.5rem;border:2px solid #E2E8F0;border-radius:10px;font-size:.9rem;font-family:'Inter',sans-serif;transition:border .2s"
               oninput="lookupPatient(this.value)"
               onfocus="this.style.borderColor='#0EA5E9'"
               onblur="this.style.borderColor='#E2E8F0'">
    </div>

    <!-- Results -->
    <div id="lookupResults" style="margin-top:1rem;display:none">
        <div style="font-size:.75rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.4px;margin-bottom:.5rem">Matching Patients</div>
        <div id="lookupList" style="display:flex;flex-direction:column;gap:.5rem;max-height:300px;overflow-y:auto"></div>
    </div>
    <div id="lookupNone" style="margin-top:1rem;display:none;background:#F0FDF4;border:1.5px solid #86EFAC;border-radius:10px;padding:.875rem 1rem;align-items:center;gap:.6rem">
        <i class="fas fa-user-plus" style="color:#16A34A"></i>
        <span style="font-size:.875rem;font-weight:600;color:#15803D">No existing patient found — register as <strong>New Patient</strong> below.</span>
    </div>
</div>

<!-- Registration Form -->
<div class="form-container">
    <form method="POST" action="?page=register_patient">
        <input type="hidden" name="register_patient" value="1">
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">First Name <span class="required">*</span></label>
                <input type="text" name="first_name" class="form-input" required placeholder="First name" value="<?php echo htmlspecialchars($_POST['first_name']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Middle Name</label>
                <input type="text" name="middle_name" class="form-input" placeholder="Optional" value="<?php echo htmlspecialchars($_POST['middle_name']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Last Name <span class="required">*</span></label>
                <input type="text" name="last_name" class="form-input" required placeholder="Last name" value="<?php echo htmlspecialchars($_POST['last_name']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Date of Birth <span class="required">*</span></label>
                <input type="date" name="dob" class="form-input" required value="<?php echo htmlspecialchars($_POST['dob']??''); ?>" onchange="calcAge(this.value)">
            </div>
            <div class="form-group">
                <label class="form-label">Age</label>
                <input type="number" name="age" id="rp_age" class="form-input" readonly placeholder="Auto-calculated" style="background:var(--bg-main);cursor:not-allowed" value="<?php echo htmlspecialchars($_POST['age']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Sex <span class="required">*</span></label>
                <select name="sex" class="form-select" required>
                    <option value="">Select sex</option>
                    <option value="Male"   <?php echo(($_POST['sex']??'')==='Male')?'selected':''; ?>>Male</option>
                    <option value="Female" <?php echo(($_POST['sex']??'')==='Female')?'selected':''; ?>>Female</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Contact Number <span class="required">*</span></label>
                <input type="tel" name="contact" class="form-input" required placeholder="09XX XXX XXXX" value="<?php echo htmlspecialchars($_POST['contact']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-input" placeholder="patient@example.com" value="<?php echo htmlspecialchars($_POST['email']??''); ?>">
            </div>
            <div class="form-group full-width">
                <label class="form-label">Address <span class="required">*</span></label>
                <input type="text" name="address" class="form-input" required placeholder="Complete address" value="<?php echo htmlspecialchars($_POST['address']??''); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Patient Type <span class="required">*</span></label>
                <select name="patient_type" class="form-select" required>
                    <option value="">Select type</option>
                    <option value="New"       <?php echo(($_POST['patient_type']??'')==='New')?'selected':''; ?>>New Patient</option>
                    <option value="Returning" <?php echo(($_POST['patient_type']??'')==='Returning')?'selected':''; ?>>Returning Patient</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Priority Tag</label>
                <select name="priority" class="form-select">
                    <?php foreach(['Regular','Senior','PWD','Pregnant','Emergency'] as $pr): ?>
                    <option value="<?php echo $pr; ?>" <?php echo(($_POST['priority']??'Regular')===$pr)?'selected':''; ?>>
                        <?php echo $pr==='Senior'?'Senior Citizen (60+)':$pr; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full-width">
                <label class="form-label">Reason for Visit <span class="required">*</span></label>
                <textarea name="reason" class="form-textarea" required placeholder="Describe the reason for visit..."><?php echo htmlspecialchars($_POST['reason']??''); ?></textarea>
            </div>
        </div>
        <div class="form-actions">
            <button type="reset" class="btn btn-secondary" onclick="document.getElementById('rp_age').value=''"><i class="fas fa-redo"></i> Reset</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save &amp; Register</button>
        </div>
    </form>
</div>
<?php break;

// ════════════════════════════════════════
// VITAL SIGNS
// ════════════════════════════════════════
case 'vital_signs': ?>
<div class="page-header">
    <h1 class="page-title">Vital Signs</h1>
    <p class="page-subtitle">Record patient vital signs and measurements</p>
</div>
<?php if($vs_success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($vs_success); ?></div><?php endif; ?>
<?php if($vs_error):   ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($vs_error); ?></div><?php endif; ?>

<div class="vitals-container">
    <div class="patient-selector">
        <div style="font-weight:600;color:var(--text-primary);margin-bottom:1rem;display:flex;align-items:center;gap:.5rem;font-size:.95rem"><i class="fas fa-user-injured" style="color:var(--primary-color)"></i> Today's Queue</div>
        <div class="patient-list">
            <?php if(empty($queue_patients)): ?>
                <div style="text-align:center;padding:2rem;color:var(--text-muted);font-size:.875rem">No patients in queue today</div>
            <?php else: ?>
            <?php foreach($queue_patients as $i=>$p): ?>
            <div class="patient-item <?php echo $i===0?'active':''; ?>" onclick="selectPatient(this,<?php echo intval($p['patient_id']); ?>)">
                <div style="font-family:'JetBrains Mono',monospace;font-weight:600;font-size:.8rem;margin-bottom:.2rem"><?php echo htmlspecialchars($p['queue_no']); ?></div>
                <div style="font-weight:600;margin-bottom:.2rem;font-size:.9rem"><?php echo htmlspecialchars($p['name']); ?></div>
                <div style="font-size:.8rem;opacity:.75"><?php echo intval($p['age']); ?> years old</div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="vitals-form-container">
        <div style="font-weight:600;color:var(--text-primary);margin-bottom:1.25rem;display:flex;align-items:center;gap:.5rem;padding-bottom:.75rem;border-bottom:2px solid var(--border-color)"><i class="fas fa-stethoscope" style="color:var(--primary-color)"></i> Enter Vital Signs</div>
        <form method="POST" action="?page=vital_signs">
            <input type="hidden" name="save_vitals" value="1">
            <input type="hidden" name="patient_id" id="patient_id" value="<?php echo !empty($queue_patients)?intval($queue_patients[0]['patient_id']):''; ?>">
            <div class="vitals-grid">
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-heart-pulse"></i> Blood Pressure</label>
                    <div class="vital-input-wrapper">
                        <input type="text" name="bp" class="vital-input" placeholder="120/80">
                        <span class="vital-unit">mmHg</span>
                    </div>
                    <div class="vital-help">Format: Systolic/Diastolic</div>
                </div>
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-thermometer-half"></i> Temperature</label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="temperature" class="vital-input" placeholder="36.5" step="0.1" min="30" max="45">
                        <span class="vital-unit">°C</span>
                    </div>
                    <div class="vital-help">Normal: 36.5–37.5°C</div>
                </div>
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-heartbeat"></i> Pulse Rate</label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="pulse" class="vital-input" placeholder="72" min="40" max="200">
                        <span class="vital-unit">bpm</span>
                    </div>
                    <div class="vital-help">Normal: 60–100 bpm</div>
                </div>
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-lungs"></i> Respiratory Rate</label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="respiratory_rate" class="vital-input" placeholder="16" min="8" max="40">
                        <span class="vital-unit">rpm</span>
                    </div>
                    <div class="vital-help">Normal: 12–20 rpm</div>
                </div>
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-weight-scale"></i> Weight</label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="weight" id="vs_weight" class="vital-input" placeholder="65.5" step="0.1" oninput="calcBMI()">
                        <span class="vital-unit">kg</span>
                    </div>
                </div>
                <div class="vital-card">
                    <label class="vital-label"><i class="fas fa-ruler-vertical"></i> Height</label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="height" id="vs_height" class="vital-input" placeholder="165" step="0.1" oninput="calcBMI()">
                        <span class="vital-unit">cm</span>
                    </div>
                </div>
                <div class="vital-card bmi-display">
                    <div class="vital-label" style="justify-content:center"><i class="fas fa-calculator"></i> BMI</div>
                    <div class="bmi-value" id="bmiValue">—</div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:600;margin-top:.25rem">Body Mass Index</div>
                    <div id="bmiCategory" style="font-size:.8rem;font-weight:600;margin-top:.35rem"></div>
                </div>
            </div>
            <div class="form-group" style="margin-bottom:1.5rem">
                <label class="form-label"><i class="fas fa-notes-medical"></i> Additional Notes</label>
                <textarea name="notes" class="form-textarea" rows="3" placeholder="Any observations..."></textarea>
            </div>
            <div class="form-actions">
                <button type="reset" class="btn btn-secondary" onclick="resetBMI()"><i class="fas fa-redo"></i> Clear</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Vitals</button>
                <a href="?page=queue_management" class="btn btn-accent"><i class="fas fa-paper-plane"></i> Send to Doctor</a>
            </div>
        </form>
    </div>
</div>
<?php break;

// ════════════════════════════════════════
// QUEUE MANAGEMENT
// ════════════════════════════════════════
case 'queue_management':
    $lane_priority = array_values(array_filter($qm_list,fn($r)=>$r['priority']!=='Regular'));
    $lane_regular  = array_values(array_filter($qm_list,fn($r)=>$r['priority']==='Regular'));
    function pIcon($p){ return match($p){'Emergency'=>'fa-bolt','Senior'=>'fa-star','Pregnant'=>'fa-heart','PWD'=>'fa-wheelchair',default=>'fa-user'}; }
    function pColor($p){ return match($p){'Emergency'=>'#DC2626','Senior'=>'#D97706','Pregnant'=>'#DB2777','PWD'=>'#059669',default=>'#0284C7'}; }
    function sLabel($s){ return match($s){'vitals'=>'In Progress','doctor'=>'With Doctor','cancelled'=>'No Show','done'=>'Done',default=>'Waiting'}; }
    function sColor($s){ return match($s){'vitals'=>'#059669','doctor'=>'#0284C7','cancelled'=>'#DC2626','done'=>'#7C3AED',default=>'#D97706'}; }
    function sBg($s){    return match($s){'vitals'=>'rgba(5,150,105,.12)','doctor'=>'rgba(2,132,199,.12)','cancelled'=>'rgba(220,38,38,.12)','done'=>'rgba(124,58,237,.12)',default=>'rgba(217,119,6,.12)'}; }
    function sIcon($s){  return match($s){'vitals'=>'fa-stethoscope','doctor'=>'fa-user-doctor','cancelled'=>'fa-user-slash','done'=>'fa-check-circle',default=>'fa-clock'}; }
?>
<div class="page-header">
    <h1 class="page-title">Queue Management</h1>
    <p class="page-subtitle">Manage and control today's patient queue</p>
</div>
<?php if($qm_success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($qm_success); ?></div><?php endif; ?>
<?php if($qm_error):   ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($qm_error); ?></div><?php endif; ?>

<!-- Call Next Buttons -->
<div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1.5rem;margin-bottom:1.5rem;display:flex;gap:1rem;flex-wrap:wrap;align-items:center">
    <form method="POST" style="display:contents">
        <input type="hidden" name="queue_action" value="call_next">
        <button type="submit" class="btn btn-primary"><i class="fas fa-bell"></i> Call Next (All)</button>
    </form>
    <form method="POST" style="display:contents">
        <input type="hidden" name="queue_action" value="call_next_priority">
        <button type="submit" class="btn" style="background:linear-gradient(135deg,#8B5CF6,#7C3AED);color:#fff"><i class="fas fa-star"></i> Call Next Priority</button>
    </form>
    <form method="POST" style="display:contents">
        <input type="hidden" name="queue_action" value="call_next_regular">
        <button type="submit" class="btn btn-secondary"><i class="fas fa-user"></i> Call Next Regular</button>
    </form>
    <div style="margin-left:auto;display:flex;gap:1rem;flex-wrap:wrap">
        <div style="text-align:center;padding:.5rem 1rem;background:#F8FAFC;border-radius:10px;border:1px solid #E2E8F0">
            <div style="font-size:1.5rem;font-weight:800;color:#0F172A"><?php echo count($qm_list); ?></div>
            <div style="font-size:.72rem;color:#64748B;font-weight:600">In Queue</div>
        </div>
        <div style="text-align:center;padding:.5rem 1rem;background:#FEF3C7;border-radius:10px;border:1px solid #FDE68A">
            <div style="font-size:1.5rem;font-weight:800;color:#D97706"><?php echo count(array_filter($qm_list,fn($r)=>$r['status']==='waiting')); ?></div>
            <div style="font-size:.72rem;color:#92400E;font-weight:600">Waiting</div>
        </div>
    </div>
</div>

<!-- Queue Table -->
<div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.05)">
    <?php if(empty($qm_list)): ?>
        <div class="empty-state"><i class="fas fa-inbox"></i><p>No patients in queue today</p></div>
    <?php else: ?>
    <table class="queue-table">
        <thead><tr><th>Queue #</th><th>Patient</th><th>Priority</th><th>Time In</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($qm_list as $q):
            $pc='priority-regular';
            if($q['priority']==='Emergency')  $pc='priority-emergency';
            elseif(in_array($q['priority'],['Senior','Pregnant','PWD'])) $pc='priority-'.strtolower($q['priority']);
        ?>
        <tr>
            <td><span class="queue-number"><?php echo htmlspecialchars($q['queue_no']); ?></span></td>
            <td><strong><?php echo htmlspecialchars($q['name']); ?></strong></td>
            <td><span class="priority-badge <?php echo $pc; ?>"><?php echo htmlspecialchars($q['priority']); ?></span></td>
            <td><span class="time-text"><?php echo htmlspecialchars($q['time_in']); ?></span></td>
            <td>
                <span style="background:<?php echo sBg($q['status']); ?>;color:<?php echo sColor($q['status']); ?>;padding:.3rem .75rem;border-radius:20px;font-size:.75rem;font-weight:700;display:inline-flex;align-items:center;gap:.3rem">
                    <i class="fas <?php echo sIcon($q['status']); ?>"></i> <?php echo sLabel($q['status']); ?>
                </span>
            </td>
            <td>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    <?php if($q['status']==='waiting'): ?>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="queue_action" value="call">
                        <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-bell"></i> Call</button>
                    </form>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="queue_action" value="no_show">
                        <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-user-slash"></i> No Show</button>
                    </form>
                    <?php elseif($q['status']==='vitals'): ?>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="queue_action" value="send_doctor">
                        <input type="hidden" name="queue_id" value="<?php echo $q['id']; ?>">
                        <button type="submit" class="btn btn-accent btn-sm"><i class="fas fa-stethoscope"></i> Send to Doctor</button>
                    </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php break;

// ════════════════════════════════════════
// PATIENT DIRECTORY
// ════════════════════════════════════════
case 'patient_directory': ?>
<div class="page-header">
    <h1 class="page-title">Patient Directory</h1>
    <p class="page-subtitle">Browse and search all registered patients</p>
</div>

<!-- Search & Filter -->
<form method="GET" action="">
    <input type="hidden" name="page" value="patient_directory">
    <div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1.25rem 1.5rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap;box-shadow:0 1px 4px rgba(0,0,0,.05)">
        <div style="flex:1;min-width:240px;position:relative">
            <i class="fas fa-search" style="position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:#94A3B8"></i>
            <input type="text" name="pd_search" value="<?php echo htmlspecialchars($pd_search); ?>" placeholder="Search by name or contact..." style="width:100%;padding:.7rem 1rem .7rem 2.5rem;border:2px solid #E2E8F0;border-radius:10px;font-size:.875rem;font-family:'Inter',sans-serif" onfocus="this.style.borderColor='#0EA5E9'" onblur="this.style.borderColor='#E2E8F0'">
        </div>
        <?php foreach(['all'=>'All','today'=>'Today','priority'=>'Priority'] as $val=>$lbl): ?>
        <button type="submit" name="pd_filter" value="<?php echo $val; ?>"
                style="padding:.625rem 1.25rem;border-radius:8px;font-weight:700;font-size:.875rem;cursor:pointer;transition:all .2s;display:flex;align-items:center;gap:.4rem;border:2px solid <?php echo $pd_filter===$val?'#0EA5E9':'#E2E8F0'; ?>;background:<?php echo $pd_filter===$val?'linear-gradient(135deg,#0EA5E9,#3B82F6)':'#fff'; ?>;color:<?php echo $pd_filter===$val?'#fff':'#334155'; ?>">
            <?php echo $val==='all'?'<i class="fas fa-users"></i>':($val==='today'?'<i class="fas fa-calendar-day"></i>':'<i class="fas fa-star"></i>'); ?>
            <?php echo $lbl; ?>
        </button>
        <?php endforeach; ?>
        <span style="font-size:.8rem;color:#94A3B8;margin-left:auto;font-weight:600"><?php echo count($pd_list); ?> patients</span>
        <a href="?page=register_patient" class="btn btn-primary btn-sm"><i class="fas fa-user-plus"></i> Add Patient</a>
    </div>
</form>

<?php if(empty($pd_list)): ?>
    <div class="empty-state"><i class="fas fa-users"></i><p>No patients found</p></div>
<?php else: ?>
<div class="patients-grid">
<?php foreach($pd_list as $p):
    $initials = strtoupper(substr($p['first_name'],0,1).substr($p['last_name'],0,1));
    $avatarBg = $p['sex']==='Female' ? 'linear-gradient(135deg,#EC4899,#DB2777)' : 'linear-gradient(135deg,#3B82F6,#0EA5E9)';
    $pc='priority-regular';
    if($p['priority']==='Emergency')  $pc='priority-emergency';
    elseif($p['priority']==='Senior') $pc='priority-senior';
    elseif($p['priority']==='Pregnant')$pc='priority-pregnant';
    elseif($p['priority']==='PWD')    $pc='priority-pwd';
    $statusColor='#0284C7'; $statusBg='rgba(2,132,199,.1)'; $statusLabel='No Queue Today';
    if($p['status']==='waiting')   { $statusColor='#D97706'; $statusBg='rgba(217,119,6,.1)';  $statusLabel='Waiting'; }
    if($p['status']==='vitals')    { $statusColor='#059669'; $statusBg='rgba(5,150,105,.1)';  $statusLabel='In Progress'; }
    if($p['status']==='doctor')    { $statusColor='#0284C7'; $statusBg='rgba(2,132,199,.1)';  $statusLabel='With Doctor'; }
    if($p['status']==='done')      { $statusColor='#7C3AED'; $statusBg='rgba(124,58,237,.1)'; $statusLabel='Completed'; }
    if($p['status']==='cancelled') { $statusColor='#DC2626'; $statusBg='rgba(220,38,38,.1)';  $statusLabel='No Show'; }
?>
<div class="patient-card">
    <div style="display:flex;align-items:center;gap:.875rem;margin-bottom:1rem">
        <div style="width:48px;height:48px;border-radius:12px;background:<?php echo $avatarBg; ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:1rem;flex-shrink:0"><?php echo $initials; ?></div>
        <div style="flex:1;min-width:0">
            <div style="font-weight:700;font-size:.95rem;color:#0F172A;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($p['last_name'].', '.$p['first_name'].' '.($p['middle_name']??'')); ?></div>
            <div style="font-size:.78rem;color:#64748B"><?php echo $p['age']; ?> yrs old &nbsp;·&nbsp; <?php echo htmlspecialchars($p['sex']); ?></div>
        </div>
        <?php if($p['queue_number']): ?><span class="queue-number" style="font-size:.85rem"><?php echo htmlspecialchars($p['queue_number']); ?></span><?php endif; ?>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-bottom:.875rem;font-size:.78rem">
        <div><div style="color:#94A3B8;font-weight:600;text-transform:uppercase;font-size:.65rem;letter-spacing:.3px">CONTACT</div><div style="color:#334155;font-weight:600"><?php echo htmlspecialchars($p['contact_no']); ?></div></div>
        <div><div style="color:#94A3B8;font-weight:600;text-transform:uppercase;font-size:.65rem;letter-spacing:.3px">QUEUE NO.</div><div style="color:#334155;font-weight:600"><?php echo $p['queue_number'] ? htmlspecialchars($p['queue_number']) : '—'; ?></div></div>
        <div style="grid-column:1/-1"><div style="color:#94A3B8;font-weight:600;text-transform:uppercase;font-size:.65rem;letter-spacing:.3px">ADDRESS</div><div style="color:#334155;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo htmlspecialchars($p['address']); ?></div></div>
        <?php if($p['priority'] && $p['priority']!=='Regular'): ?>
        <div><div style="color:#94A3B8;font-weight:600;text-transform:uppercase;font-size:.65rem;letter-spacing:.3px">PRIORITY</div><span class="priority-badge <?php echo $pc; ?>" style="font-size:.65rem;padding:.2rem .5rem"><?php echo htmlspecialchars($p['priority']); ?></span></div>
        <?php endif; ?>
    </div>
    <div style="display:flex;align-items:center;justify-content:space-between;padding-top:.75rem;border-top:1px solid #F1F5F9">
        <span style="background:<?php echo $p['patient_type']==='New'?'rgba(16,185,129,.12)':'rgba(14,165,233,.12)'; ?>;color:<?php echo $p['patient_type']==='New'?'#059669':'#0284C7'; ?>;padding:.2rem .625rem;border-radius:20px;font-size:.7rem;font-weight:700"><?php echo htmlspecialchars($p['patient_type']); ?></span>
        <span style="font-size:.75rem;color:#94A3B8"><?php echo date('M d, Y',strtotime($p['created_at'])); ?></span>
        <?php if($p['status']): ?><span style="background:<?php echo $statusBg; ?>;color:<?php echo $statusColor; ?>;padding:.2rem .625rem;border-radius:20px;font-size:.7rem;font-weight:700"><?php echo $statusLabel; ?></span><?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php break;

// ════════════════════════════════════════
// ROUTE TO DOCTOR
// ════════════════════════════════════════
case 'route_to_doctor': ?>
<div class="page-header">
    <h1 class="page-title">Route to Doctor</h1>
    <p class="page-subtitle">Send patients with completed vitals to the doctor queue</p>
</div>
<?php if($rd_success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($rd_success); ?></div><?php endif; ?>
<?php if($rd_error):   ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($rd_error); ?></div><?php endif; ?>
<?php if(empty($rd_ready)): ?>
    <div class="empty-state"><i class="fas fa-stethoscope"></i><p>No patients ready for routing. Make sure vitals are recorded first.</p></div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach($rd_ready as $r):
    $pc='priority-regular';
    if($r['priority']==='Emergency')  $pc='priority-emergency';
    elseif($r['priority']==='Senior') $pc='priority-senior';
    elseif($r['priority']==='Pregnant')$pc='priority-pregnant';
    elseif($r['priority']==='PWD')    $pc='priority-pwd';
?>
<div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1.5rem;box-shadow:0 1px 4px rgba(0,0,0,.05)">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
        <div style="display:flex;align-items:center;gap:1rem">
            <div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.25rem;flex-shrink:0"><i class="fas fa-user"></i></div>
            <div>
                <div style="font-weight:700;font-size:1rem;color:#0F172A"><?php echo htmlspecialchars($r['name']); ?></div>
                <div style="font-size:.8rem;color:#64748B"><?php echo $r['age']; ?> yrs &nbsp;·&nbsp; <span class="priority-badge <?php echo $pc; ?>" style="font-size:.65rem;padding:.15rem .5rem"><?php echo htmlspecialchars($r['priority']); ?></span></div>
            </div>
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;font-size:.78rem">
            <?php if($r['blood_pressure']): ?><span style="background:#F0F9FF;color:#0369A1;padding:.3rem .7rem;border-radius:8px;font-weight:600"><i class="fas fa-heart-pulse"></i> <?php echo htmlspecialchars($r['blood_pressure']); ?></span><?php endif; ?>
            <?php if($r['temperature']): ?><span style="background:#FFF7ED;color:#C2410C;padding:.3rem .7rem;border-radius:8px;font-weight:600"><i class="fas fa-thermometer-half"></i> <?php echo htmlspecialchars($r['temperature']); ?>°C</span><?php endif; ?>
            <?php if($r['pulse_rate']): ?><span style="background:#FDF4FF;color:#7E22CE;padding:.3rem .7rem;border-radius:8px;font-weight:600"><i class="fas fa-heartbeat"></i> <?php echo htmlspecialchars($r['pulse_rate']); ?> bpm</span><?php endif; ?>
        </div>
        <form method="POST">
            <input type="hidden" name="route_action" value="1">
            <input type="hidden" name="rd_queue_id" value="<?php echo $r['queue_id']; ?>">
            <input type="hidden" name="rd_doctor_id" value="1">
            <button type="submit" class="btn btn-accent"><i class="fas fa-paper-plane"></i> Route to Doctor</button>
        </form>
    </div>
    <?php if($r['reason']): ?>
    <div style="margin-top:.875rem;padding:.75rem;background:#F8FAFC;border-radius:8px;border-left:3px solid #0EA5E9;font-size:.82rem;color:#334155"><strong>Reason:</strong> <?php echo htmlspecialchars($r['reason']); ?></div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php break;

// ════════════════════════════════════════
// REPORTS
// ════════════════════════════════════════
case 'reports': ?>
<div class="page-header">
    <h1 class="page-title">Reports</h1>
    <p class="page-subtitle">Patient flow statistics, wait times and consultation data</p>
</div>

<!-- Filter Bar -->
<form method="GET" action="">
    <input type="hidden" name="page" value="reports">
    <div class="rpt-filter-bar">
        <div class="rpt-fgroup"><label>Date From</label><input type="date" name="rpt_from" class="rpt-input" value="<?php echo htmlspecialchars($rpt_date_from); ?>"></div>
        <div class="rpt-fgroup"><label>Date To</label><input type="date" name="rpt_to" class="rpt-input" value="<?php echo htmlspecialchars($rpt_date_to); ?>"></div>
        <button type="submit" class="btn btn-primary" style="align-self:flex-end"><i class="fas fa-search"></i> Generate</button>
        <a href="?page=reports" class="btn btn-secondary" style="align-self:flex-end"><i class="fas fa-redo"></i> Reset</a>
        <span style="font-size:.8rem;color:#94A3B8;margin-left:auto;align-self:center">
            <?php echo date('M d, Y',strtotime($rpt_date_from)); if($rpt_date_from!==$rpt_date_to) echo ' — '.date('M d, Y',strtotime($rpt_date_to)); ?>
        </span>
    </div>
</form>

<!-- Today vs Yesterday Comparison (Total, Completed, Avg Wait only) -->
<div class="rpt-compare-row">
    <div class="rpt-compare-card">
        <div class="rpt-compare-title"><i class="fas fa-users" style="color:#3B82F6;margin-right:.3rem"></i> Total Patients</div>
        <div class="rpt-compare-vals">
            <div class="rpt-compare-today"><?php echo $rpt_stats['total']; ?></div>
            <div style="display:flex;flex-direction:column;gap:.25rem">
                <div class="rpt-compare-yesterday">Yesterday: <?php echo $yesterday_stats['total']; ?></div>
                <?php echo trendBadge($rpt_stats['total'],$yesterday_stats['total']); ?>
            </div>
        </div>
    </div>
    <div class="rpt-compare-card">
        <div class="rpt-compare-title"><i class="fas fa-stethoscope" style="color:#10B981;margin-right:.3rem"></i> Completed Consultations</div>
        <div class="rpt-compare-vals">
            <div class="rpt-compare-today" style="color:#10B981"><?php echo $rpt_stats['completed']; ?></div>
            <div style="display:flex;flex-direction:column;gap:.25rem">
                <div class="rpt-compare-yesterday">Yesterday: <?php echo $yesterday_stats['completed']; ?></div>
                <?php echo trendBadge($rpt_stats['completed'],$yesterday_stats['completed']); ?>
            </div>
        </div>
    </div>
    <div class="rpt-compare-card">
        <div class="rpt-compare-title"><i class="fas fa-hourglass-half" style="color:#F59E0B;margin-right:.3rem"></i> Avg. Wait Time</div>
        <div class="rpt-compare-vals">
            <div class="rpt-compare-today" style="color:#F59E0B;font-size:1.6rem"><?php echo $rpt_stats['avg_wait_label']; ?></div>
            <div style="display:flex;flex-direction:column;gap:.25rem">
                <?php $ywl=$yesterday_stats['avg_wait_minutes']>0?($yesterday_stats['avg_wait_minutes']>=60?floor($yesterday_stats['avg_wait_minutes']/60).'h '.($yesterday_stats['avg_wait_minutes']%60).'m':$yesterday_stats['avg_wait_minutes'].' min'):'—'; ?>
                <div class="rpt-compare-yesterday">Yesterday: <?php echo $ywl; ?></div>
                <?php echo trendBadge($rpt_stats['avg_wait_min'],$yesterday_stats['avg_wait_minutes'],true); ?>
            </div>
        </div>
    </div>
</div>

<!-- Hero Stat Cards: Total, Completed, Avg Wait, No Show ONLY -->
<div class="rpt-hero-grid">
    <div class="rpt-hero c-blue">
        <div class="rpt-hero-icon" style="background:linear-gradient(135deg,#3B82F6,#0EA5E9)"><i class="fas fa-users"></i></div>
        <div class="rpt-hero-val"><?php echo $rpt_stats['total']; ?></div>
        <div class="rpt-hero-lbl">Total Patients</div>
    </div>
    <div class="rpt-hero c-green">
        <div class="rpt-hero-icon" style="background:linear-gradient(135deg,#10B981,#059669)"><i class="fas fa-stethoscope"></i></div>
        <div class="rpt-hero-val"><?php echo $rpt_stats['completed']; ?></div>
        <div class="rpt-hero-lbl">Completed Consultations</div>
        <div style="font-size:.72rem;font-weight:700;color:#059669;background:rgba(5,150,105,.1);display:inline-block;padding:.15rem .5rem;border-radius:20px"><?php echo $rpt_comp_pct; ?>% rate</div>
    </div>
    <div class="rpt-hero c-teal">
        <div class="rpt-hero-icon" style="background:linear-gradient(135deg,#14B8A6,#0D9488)"><i class="fas fa-hourglass-half"></i></div>
        <div class="rpt-hero-val" style="font-size:1.6rem"><?php echo $rpt_stats['avg_wait_label']; ?></div>
        <div class="rpt-hero-lbl">Avg. Wait Time</div>
        <div style="font-size:.7rem;color:#94A3B8;margin-top:.2rem">Registration → First Service</div>
    </div>
    <div class="rpt-hero c-red">
        <div class="rpt-hero-icon" style="background:linear-gradient(135deg,#EF4444,#DC2626)"><i class="fas fa-user-slash"></i></div>
        <div class="rpt-hero-val"><?php echo $rpt_stats['no_show']; ?></div>
        <div class="rpt-hero-lbl">No Show</div>
        <div style="font-size:.72rem;font-weight:700;color:#DC2626;background:rgba(220,38,38,.1);display:inline-block;padding:.15rem .5rem;border-radius:20px"><?php echo $rpt_noshow_pct; ?>% rate</div>
    </div>
</div>

<!-- Charts Row -->
<div class="rpt-two-col">
    <!-- Completion Breakdown (In Progress, Priority, Regular removed) -->
    <div class="rpt-panel">
        <div class="rpt-panel-hdr"><div class="rpt-panel-title"><i class="fas fa-chart-bar" style="color:#0EA5E9"></i> Completion Breakdown</div></div>
        <div class="rpt-bar-wrap">
            <?php
            $bars=[
                ['Completed', $rpt_stats['completed'], '#10B981'],
                ['No Show',   $rpt_stats['no_show'],   '#EF4444'],
            ];
            $max=max(1,$rpt_stats['total']);
            foreach($bars as[$lbl,$val,$col]):$pct=round(($val/$max)*100);
            ?>
            <div class="rpt-bar-row">
                <div class="rpt-bar-label"><span><?php echo $lbl; ?></span><span style="color:<?php echo $col; ?>;font-weight:700"><?php echo $val; ?> <small style="color:#94A3B8">(<?php echo $pct; ?>%)</small></span></div>
                <div class="rpt-bar-track"><div class="rpt-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $col; ?>"></div></div>
            </div>
            <?php endforeach; ?>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:.75rem">
                <div style="text-align:center;padding:.875rem;background:rgba(16,185,129,.07);border-radius:10px;border:1.5px solid rgba(16,185,129,.2)">
                    <div style="font-size:1.75rem;font-weight:900;font-family:'Poppins',sans-serif;color:#059669"><?php echo $rpt_comp_pct; ?>%</div>
                    <div style="font-size:.7rem;color:#64748B;font-weight:700;margin-top:.2rem"><i class="fas fa-check-circle" style="color:#10B981"></i> Completion Rate</div>
                </div>
                <div style="text-align:center;padding:.875rem;background:rgba(239,68,68,.07);border-radius:10px;border:1.5px solid rgba(239,68,68,.2)">
                    <div style="font-size:1.75rem;font-weight:900;font-family:'Poppins',sans-serif;color:#DC2626"><?php echo $rpt_noshow_pct; ?>%</div>
                    <div style="font-size:.7rem;color:#64748B;font-weight:700;margin-top:.2rem"><i class="fas fa-user-slash" style="color:#EF4444"></i> No-Show Rate</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hourly Distribution -->
    <div class="rpt-panel">
        <div class="rpt-panel-hdr"><div class="rpt-panel-title"><i class="fas fa-chart-column" style="color:#8B5CF6"></i> Hourly Distribution (Today)</div></div>
        <div style="padding:1.25rem">
            <?php $maxH=max(1,max($hourly_chart)); ?>
            <div class="hourly-bars">
                <?php foreach(range(6,18) as $hr):
                    $cnt=$hourly_chart[$hr]; $bH=max(2,round(($cnt/$maxH)*110));
                    $lbl=$hr>12?($hr-12).'PM':($hr==12?'12PM':$hr.'AM');
                ?>
                <div class="hourly-bar-col">
                    <div class="hourly-val"><?php echo $cnt>0?$cnt:''; ?></div>
                    <div class="hourly-bar" style="height:<?php echo $bH; ?>px;opacity:<?php echo $cnt>0?'1':'.15'; ?>" title="<?php echo $lbl.': '.$cnt; ?>"></div>
                    <div class="hourly-lbl"><?php echo $lbl; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div style="text-align:center;font-size:.72rem;color:#94A3B8;margin-top:.75rem;font-weight:600">
                Peak: <?php $ph=array_search(max($hourly_chart),$hourly_chart); $pkl=$ph>12?($ph-12).':00 PM':($ph==12?'12:00 PM':$ph.':00 AM'); echo max($hourly_chart)>0?$pkl.' ('.max($hourly_chart).' patients)':'No data yet'; ?>
            </div>
        </div>
    </div>
</div>

<!-- Wait Time Breakdown + Key Metrics -->
<div class="rpt-two-col">
    <div class="rpt-panel">
        <div class="rpt-panel-hdr"><div class="rpt-panel-title"><i class="fas fa-hourglass" style="color:#14B8A6"></i> Wait Time Breakdown</div></div>
        <?php
        $wt_buckets=['<15 min'=>0,'15–30 min'=>0,'30–60 min'=>0,'>60 min'=>0];
        try {
            $wt=$conn->prepare("SELECT SUM(CASE WHEN diff<15 THEN 1 ELSE 0 END) AS lt15,SUM(CASE WHEN diff BETWEEN 15 AND 30 THEN 1 ELSE 0 END) AS bt1530,SUM(CASE WHEN diff BETWEEN 31 AND 60 THEN 1 ELSE 0 END) AS bt3060,SUM(CASE WHEN diff>60 THEN 1 ELSE 0 END) AS gt60 FROM (SELECT TIMESTAMPDIFF(MINUTE,created_at,updated_at) AS diff FROM queue WHERE DATE(created_at) BETWEEN :from AND :to AND status IN ('vitals','doctor','done') AND updated_at>created_at) t");
            $wt->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
            $wr=$wt->fetch(PDO::FETCH_ASSOC);
            $wt_buckets=['<15 min'=>(int)($wr['lt15']??0),'15–30 min'=>(int)($wr['bt1530']??0),'30–60 min'=>(int)($wr['bt3060']??0),'>60 min'=>(int)($wr['gt60']??0)];
        } catch(Exception $e){}
        $wt_colors=['#10B981','#0EA5E9','#F59E0B','#EF4444'];
        $wt_max=max(1,array_sum($wt_buckets));
        ?>
        <div class="rpt-bar-wrap">
            <?php foreach(array_keys($wt_buckets) as $i=>$bucket): $v=$wt_buckets[$bucket]; $pct=round(($v/$wt_max)*100); $col=$wt_colors[$i]; ?>
            <div class="rpt-bar-row">
                <div class="rpt-bar-label"><span><?php echo $bucket; ?></span><span style="color:<?php echo $col; ?>;font-weight:700"><?php echo $v; ?> patients</span></div>
                <div class="rpt-bar-track"><div class="rpt-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $col; ?>"></div></div>
            </div>
            <?php endforeach; ?>
            <div style="margin-top:.75rem;padding:.75rem;background:#F8FAFC;border-radius:8px;border-left:3px solid #14B8A6">
                <div style="font-size:.75rem;color:#64748B;font-weight:600">Overall Average</div>
                <div style="font-size:1.5rem;font-weight:800;color:#14B8A6;font-family:'Poppins',sans-serif"><?php echo $rpt_stats['avg_wait_label']; ?></div>
                <div style="font-size:.7rem;color:#94A3B8">Registration → First service call</div>
            </div>
        </div>
    </div>

    <!-- Key Metrics (In Progress, Priority, Regular removed) -->
    <div class="rpt-panel">
        <div class="rpt-panel-hdr"><div class="rpt-panel-title"><i class="fas fa-chart-pie" style="color:#8B5CF6"></i> Key Metrics</div></div>
        <div style="padding:1.25rem">
            <?php
            $metrics=[
                ['Completion Rate',           $rpt_comp_pct.'%',              '#10B981'],
                ['No Show Rate',              $rpt_noshow_pct.'%',            '#EF4444'],
                ['Avg. Wait Time',            $rpt_stats['avg_wait_label'],   '#F59E0B'],
                ['Completed Consultations',   $rpt_stats['completed'],        '#10B981'],
                ['No Show Count',             $rpt_stats['no_show'],          '#EF4444'],
                ['Total Registered',          $rpt_stats['total'],            '#3B82F6'],
            ];
            foreach($metrics as $i=>[$lbl,$val,$col]):
                $border=$i<count($metrics)-1?'border-bottom:1px solid #F1F5F9':'';
            ?>
            <div style="display:flex;align-items:center;justify-content:space-between;padding:.7rem .5rem;<?php echo $border; ?>">
                <span style="font-size:.85rem;color:#64748B;font-weight:600"><?php echo $lbl; ?></span>
                <span style="font-weight:800;font-size:1rem;color:<?php echo $col; ?>"><?php echo $val; ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Daily Breakdown Table (Priority, Regular columns removed) -->
<div class="rpt-panel" style="margin-bottom:1.25rem">
    <div class="rpt-panel-hdr">
        <div class="rpt-panel-title"><i class="fas fa-table" style="color:#0EA5E9"></i> Daily Breakdown</div>
    </div>
    <div style="overflow-x:auto">
        <table class="rpt-table">
            <thead><tr><th>Date</th><th>Total</th><th>Completed</th><th>No Show</th><th>Avg Wait</th><th>Completion %</th></tr></thead>
            <tbody>
            <?php if(empty($rpt_table)): ?>
                <tr><td colspan="6" style="text-align:center;color:#94A3B8;padding:2.5rem">No data for selected range</td></tr>
            <?php else: foreach($rpt_table as $row):
                $cp=($row['total']>0)?round(($row['completed']/$row['total'])*100):0;
                $awm=(int)($row['avg_wait_minutes']??0);
                $awl=$awm>0?($awm>=60?floor($awm/60).'h '.($awm%60).'m':$awm.' min'):'—';
            ?>
            <tr>
                <td><strong><?php echo date('M d, Y',strtotime($row['day'])); ?></strong></td>
                <td><strong><?php echo $row['total']; ?></strong></td>
                <td><span style="color:#10B981;font-weight:700"><?php echo $row['completed']; ?></span></td>
                <td><span style="color:#EF4444;font-weight:700"><?php echo $row['no_show']; ?></span></td>
                <td><span style="font-family:'JetBrains Mono',monospace;font-weight:700;color:#14B8A6;font-size:.82rem"><?php echo $awl; ?></span></td>
                <td>
                    <div style="display:flex;align-items:center;gap:.5rem">
                        <div style="flex:1;height:7px;background:#F1F5F9;border-radius:4px;overflow:hidden;min-width:60px"><div style="height:100%;width:<?php echo $cp; ?>%;background:<?php echo $cp>=80?'#10B981':($cp>=50?'#F59E0B':'#EF4444'); ?>;border-radius:4px"></div></div>
                        <span style="font-weight:700;font-size:.8rem;color:<?php echo $cp>=80?'#10B981':($cp>=50?'#D97706':'#DC2626'); ?>"><?php echo $cp; ?>%</span>
                    </div>
                </td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Export Bar -->
<div style="background:#fff;border:1.5px solid #E2E8F0;border-radius:14px;padding:1rem 1.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
    <span style="font-weight:600;font-size:.875rem;color:#334155"><i class="fas fa-download" style="color:#0EA5E9;margin-right:.4rem"></i> Export Report</span>
    <div style="display:flex;gap:.75rem;flex-wrap:wrap">
        <button onclick="window.print()" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Print</button>
        <button onclick="exportCSV()" class="btn btn-secondary btn-sm"><i class="fas fa-file-csv"></i> Export CSV</button>
    </div>
</div>

<script>
function exportCSV(){
    const rows=[['Date','Total','Completed','No Show','Avg Wait (min)','Completion%']];
    <?php foreach($rpt_table as $row): $cp2=$row['total']>0?round(($row['completed']/$row['total'])*100):0; ?>
    rows.push(['<?php echo $row['day'];?>',<?php echo $row['total'];?>,<?php echo $row['completed'];?>,<?php echo $row['no_show'];?>,<?php echo (int)($row['avg_wait_minutes']??0);?>,'<?php echo $cp2;?>%']);
    <?php endforeach; ?>
    const csv=rows.map(r=>r.join(',')).join('\n');
    const a=document.createElement('a');
    a.href='data:text/csv;charset=utf-8,'+encodeURIComponent(csv);
    a.download='opd_report_<?php echo $rpt_date_from; ?>_to_<?php echo $rpt_date_to; ?>.csv';
    a.click();
}
</script>
<?php break;
endswitch; ?>
</main>

<!-- ════════ GLOBAL SCRIPTS ════════ -->
<script>
// Clock
function updateClock(){
    const now=new Date();
    let h=now.getHours(),m=now.getMinutes(),am=h>=12?'PM':'AM';
    h=h%12||12; m=m.toString().padStart(2,'0');
    const el=document.getElementById('currentTime');
    if(el) el.textContent=h+':'+m+' '+am;
}
setInterval(updateClock,1000);

// Sidebar toggle
function toggleSidebar(){
    document.getElementById('sidebar').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

// Age calculator
function calcAge(dob){
    if(!dob)return;
    const today=new Date(),birth=new Date(dob);
    let age=today.getFullYear()-birth.getFullYear();
    if(today.getMonth()-birth.getMonth()<0||(today.getMonth()===birth.getMonth()&&today.getDate()<birth.getDate()))age--;
    const el=document.getElementById('rp_age');
    if(el)el.value=age>=0?age:'';
    const prio=document.querySelector('select[name="priority"]');
    if(prio&&age>=60&&prio.value==='Regular')prio.value='Senior';
}

// BMI
function calcBMI(){
    const w=parseFloat(document.getElementById('vs_weight')?.value||0);
    const h=parseFloat(document.getElementById('vs_height')?.value||0);
    const bmiEl=document.getElementById('bmiValue');
    const catEl=document.getElementById('bmiCategory');
    if(!bmiEl)return;
    if(w>0&&h>0){
        const bmi=w/((h/100)**2);
        bmiEl.textContent=bmi.toFixed(1);
        let cat='',col='';
        if(bmi<18.5){cat='Underweight';col='#3B82F6';}
        else if(bmi<25){cat='Normal';col='#10B981';}
        else if(bmi<30){cat='Overweight';col='#F59E0B';}
        else{cat='Obese';col='#EF4444';}
        catEl.textContent=cat; catEl.style.color=col;
    } else { bmiEl.textContent='—'; catEl.textContent=''; }
}
function resetBMI(){
    const b=document.getElementById('bmiValue'),c=document.getElementById('bmiCategory');
    if(b)b.textContent='—'; if(c)c.textContent='';
}

// Vitals patient selector
function selectPatient(el,pid){
    document.querySelectorAll('.patient-item').forEach(i=>i.classList.remove('active'));
    el.classList.add('active');
    const f=document.getElementById('patient_id');
    if(f)f.value=pid;
}

// ── Patient Lookup ──────────────────────────────────────────────────────
let lookupTimer=null;
function lookupPatient(val){
    clearTimeout(lookupTimer);
    const results=document.getElementById('lookupResults');
    const none=document.getElementById('lookupNone');
    const list=document.getElementById('lookupList');
    if(!results)return;
    if(val.trim().length<2){ results.style.display='none'; none.style.display='none'; return; }
    lookupTimer=setTimeout(()=>{
        fetch(`?page=register_patient&lookup=1&q=${encodeURIComponent(val)}`)
        .then(r=>r.json())
        .then(data=>{
            list.innerHTML='';
            if(data.length===0){ results.style.display='none'; none.style.display='flex'; return; }
            none.style.display='none'; results.style.display='block';
            data.forEach(p=>{
                const card=document.createElement('div');
                card.style.cssText='background:#F8FAFC;border:1.5px solid #E2E8F0;border-radius:10px;padding:.875rem 1rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;transition:all .2s';
                card.onmouseover=()=>{card.style.borderColor='#0EA5E9';card.style.background='#EFF6FF';}
                card.onmouseout=()=>{card.style.borderColor='#E2E8F0';card.style.background='#F8FAFC';}
                const avatarBg=p.sex==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)';
                const initials=(p.first_name.charAt(0)+p.last_name.charAt(0)).toUpperCase();
                const visitBadge=p.visited_today
                    ?`<span style="background:#FEF3C7;color:#D97706;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><i class="fas fa-calendar-check"></i> Visited Today</span>`
                    :`<span style="background:#DCFCE7;color:#15803D;padding:.2rem .6rem;border-radius:20px;font-size:.7rem;font-weight:700"><i class="fas fa-history"></i> Last: ${p.last_visit??'N/A'}</span>`;
                card.innerHTML=`
                    <div style="display:flex;align-items:center;gap:.75rem">
                        <div style="width:40px;height:40px;border-radius:10px;background:${avatarBg};display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:.9rem;flex-shrink:0">${initials}</div>
                        <div>
                            <div style="font-weight:700;font-size:.9rem;color:#0F172A">${p.last_name}, ${p.first_name} ${p.middle_name??''}</div>
                            <div style="font-size:.75rem;color:#64748B">${p.age} yrs · ${p.sex} · ${p.contact_no}</div>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                        ${visitBadge}
                        <span style="background:#F8FAFC;color:#334155;border:2px solid #E2E8F0;padding:.3rem .8rem;border-radius:8px;font-size:.75rem;font-weight:700;cursor:pointer"
                              onclick="openUpdateModal(${p.id})">
                            <i class="fas fa-eye"></i> View &amp; Update
                        </span>
                        <span style="background:linear-gradient(135deg,#0EA5E9,#3B82F6);color:#fff;padding:.3rem .8rem;border-radius:8px;font-size:.75rem;font-weight:700;cursor:pointer"
                              onclick="fillReturning(${p.id},'${escJ(p.first_name)}','${escJ(p.middle_name??'')}','${escJ(p.last_name)}','${escJ(p.dob)}','${escJ(p.sex)}','${escJ(p.contact_no)}','${escJ(p.email??'')}','${escJ(p.address)}')">
                            <i class="fas fa-plus"></i> Add to Queue
                        </span>
                    </div>`;
                list.appendChild(card);
            });
        }).catch(()=>{});
    },400);
}

function escJ(s){ return (s||'').replace(/'/g,"\\'").replace(/"/g,'&quot;'); }

function fillReturning(id,fname,mname,lname,dob,sex,contact,email,address){
    const f=(n,v)=>{ const el=document.querySelector(`[name="${n}"]`); if(el)el.value=v; };
    f('first_name',fname); f('middle_name',mname); f('last_name',lname);
    f('dob',dob); f('contact',contact); f('email',email); f('address',address);
    const sx=document.querySelector('select[name="sex"]'); if(sx)sx.value=sex;
    const pt=document.querySelector('select[name="patient_type"]'); if(pt)pt.value='Returning';
    calcAge(dob);
    document.getElementById('lookupResults').style.display='none';
    document.getElementById('lookupNone').style.display='none';
    document.getElementById('patientLookupInput').value='';
    const fc=document.querySelector('.form-container');
    if(fc){ fc.scrollIntoView({behavior:'smooth'}); fc.style.border='2px solid #0EA5E9'; fc.style.boxShadow='0 0 0 4px rgba(14,165,233,.15)'; setTimeout(()=>{fc.style.border='1px solid #E2E8F0';fc.style.boxShadow='';},3000); }
}

// ── Update Patient Modal ────────────────────────────────────────────────
function openUpdateModal(patientId){
    const modal=document.getElementById('updateModal');
    modal.style.display='flex'; document.body.style.overflow='hidden';
    document.getElementById('modalPatientName').textContent='Loading...';
    document.getElementById('modalPatientMeta').textContent='';
    document.getElementById('modalVisitStrip').innerHTML='';
    document.getElementById('modalAlert').style.display='none';
    fetch(`?page=register_patient&get_patient=1&id=${patientId}`)
    .then(r=>r.json())
    .then(p=>{
        if(!p||!p.id)return;
        const initials=(p.first_name.charAt(0)+p.last_name.charAt(0)).toUpperCase();
        const avatarBg=p.sex==='Female'?'linear-gradient(135deg,#EC4899,#DB2777)':'linear-gradient(135deg,#3B82F6,#0EA5E9)';
        const av=document.getElementById('modalAvatar');
        av.style.background=avatarBg; av.textContent=initials;
        document.getElementById('modalPatientName').textContent=`${p.last_name}, ${p.first_name} ${p.middle_name??''}`.trim();
        document.getElementById('modalPatientMeta').textContent=`${p.age} yrs old · ${p.sex} · ${p.patient_type} Patient`;
        const strip=document.getElementById('modalVisitStrip');
        const items=[
            {icon:'fa-calendar-plus', label:'Registered',   val:fmtDate(p.created_at), color:'#0EA5E9'},
            {icon:'fa-calendar-check',label:'Last Visit',   val:p.last_visit??'—',     color:'#10B981'},
            {icon:'fa-hashtag',       label:'Total Visits', val:p.total_visits??'0',   color:'#8B5CF6'},
            {icon:'fa-id-badge',      label:'Patient ID',   val:'#'+String(p.id).padStart(4,'0'), color:'#F59E0B'},
        ];
        strip.innerHTML=items.map(s=>`<div style="display:flex;align-items:center;gap:.5rem"><i class="fas ${s.icon}" style="color:${s.color};font-size:.9rem"></i><div><div style="font-size:.65rem;font-weight:700;color:#94A3B8;text-transform:uppercase;letter-spacing:.3px">${s.label}</div><div style="font-size:.85rem;font-weight:700;color:#334155">${s.val}</div></div></div>`).join('<div style="width:1px;background:#E2E8F0;height:32px"></div>');
        document.getElementById('up_patient_id').value   = p.id;
        document.getElementById('up_first_name').value   = p.first_name??'';
        document.getElementById('up_middle_name').value  = p.middle_name??'';
        document.getElementById('up_last_name').value    = p.last_name??'';
        document.getElementById('up_dob').value          = p.date_of_birth??'';
        document.getElementById('up_sex').value          = p.sex??'';
        document.getElementById('up_contact').value      = p.contact_no??'';
        document.getElementById('up_email').value        = p.email??'';
        document.getElementById('up_address').value      = p.address??'';
        document.getElementById('up_patient_type').value = p.patient_type??'Returning';
        document.getElementById('up_age_display').value  = (p.age??'')+' yrs old';
    }).catch(()=>{ document.getElementById('modalPatientName').textContent='Error loading patient'; });
}

function closeModal(){
    document.getElementById('updateModal').style.display='none';
    document.body.style.overflow='';
}
document.getElementById('updateModal').addEventListener('click',function(e){ if(e.target===this)closeModal(); });

function upCalcAge(dob){
    if(!dob)return;
    const today=new Date(),birth=new Date(dob);
    let age=today.getFullYear()-birth.getFullYear();
    if(today.getMonth()-birth.getMonth()<0||(today.getMonth()===birth.getMonth()&&today.getDate()<birth.getDate()))age--;
    const el=document.getElementById('up_age_display');
    if(el)el.value=age>=0?age+' yrs old':'';
}

function fmtDate(dt){
    if(!dt)return'—';
    return new Date(dt).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
}

function registerReturning(){
    const fields={first_name:document.getElementById('up_first_name').value,middle_name:document.getElementById('up_middle_name').value,last_name:document.getElementById('up_last_name').value,dob:document.getElementById('up_dob').value,sex:document.getElementById('up_sex').value,contact:document.getElementById('up_contact').value,email:document.getElementById('up_email').value,address:document.getElementById('up_address').value};
    closeModal();
    Object.entries(fields).forEach(([name,val])=>{ const el=document.querySelector(`[name="${name}"]`); if(el)el.value=val; });
    const pt=document.querySelector('select[name="patient_type"]'); if(pt)pt.value='Returning';
    calcAge(fields.dob);
    const fc=document.querySelector('.form-container');
    if(fc)fc.scrollIntoView({behavior:'smooth'});
}

// Show update success alert inside modal if redirected back
<?php if($up_success): ?>
(function(){
    const al=document.getElementById('modalAlert');
    if(al){ al.style.display='flex'; al.style.backgroud='#D1FAE5'; al.style.color='#065F46'; al.style.border='1px solid #6EE7B7'; al.innerHTML='<i class="fas fa-check-circle"></i> <?php echo addslashes($up_success); ?>'; }
})();
<?php endif; ?>
</script>
</body>
</html>