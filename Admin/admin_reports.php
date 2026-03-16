<?php
require_once __DIR__ . '/auth_admin.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Reports';
$page_subtitle = 'Generate and view system-wide reports';
$current_page  = 'admin_reports';

$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to']   ?? date('Y-m-d');

// Patient stats
$patient_stats = ['total'=>0,'new_this_month'=>0,'returning'=>0,'male'=>0,'female'=>0];
try {
    $row = $conn->query("
        SELECT COUNT(*) AS total,
               SUM(DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')) AS new_month,
               SUM(is_returning=1) AS returning,
               SUM(sex='Male') AS male,
               SUM(sex='Female') AS female
        FROM patients
    ")->fetch();
    $patient_stats['total']          = (int)($row['total']??0);
    $patient_stats['new_this_month'] = (int)($row['new_month']??0);
    $patient_stats['returning']      = (int)($row['returning']??0);
    $patient_stats['male']           = (int)($row['male']??0);
    $patient_stats['female']         = (int)($row['female']??0);
} catch (Exception $e) {}

// Queue stats for date range
$queue_report = [];
try {
    $queue_report = $conn->query("
        SELECT DATE(created_at) AS date,
               COUNT(*) AS total,
               SUM(status='done') AS completed,
               SUM(status='cancelled') AS cancelled,
               SUM(priority='Emergency') AS emergency
        FROM queue
        WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'
        GROUP BY DATE(created_at)
        ORDER BY DATE(created_at) DESC
    ")->fetchAll();
} catch (Exception $e) {}

// Priority breakdown
$priority_stats = [];
try {
    $priority_stats = $conn->query("
        SELECT priority, COUNT(*) AS total
        FROM queue
        WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'
        GROUP BY priority
        ORDER BY FIELD(priority,'Emergency','Pregnant','PWD','Senior','Regular')
    ")->fetchAll();
} catch (Exception $e) {}

// Lab stats
$lab_stats = ['total'=>0,'completed'=>0,'abnormal'=>0,'pending'=>0];
try {
    $row = $conn->query("
        SELECT COUNT(*) AS total,
               SUM(status='completed') AS completed,
               SUM(result_status='abnormal') AS abnormal,
               SUM(status='pending') AS pending
        FROM lab_requests
        WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'
    ")->fetch();
    foreach ($lab_stats as $k=>$v) $lab_stats[$k] = (int)($row[$k]??0);
} catch (Exception $e) {}

// Top lab tests
$top_tests = [];
try {
    $top_tests = $conn->query("
        SELECT test_type, COUNT(*) AS total,
               SUM(result_status='abnormal') AS abnormal
        FROM lab_requests
        WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'
        GROUP BY test_type ORDER BY total DESC LIMIT 8
    ")->fetchAll();
} catch (Exception $e) {}

// Prescription stats
$rx_stats = ['total'=>0,'dispensed'=>0,'active'=>0,'cancelled'=>0];
try {
    $row = $conn->query("
        SELECT COUNT(*) AS total,
               SUM(status='dispensed') AS dispensed,
               SUM(status='active') AS active,
               SUM(status='cancelled') AS cancelled
        FROM prescriptions
        WHERE DATE(created_at) BETWEEN '$date_from' AND '$date_to'
    ")->fetch();
    foreach ($rx_stats as $k=>$v) $rx_stats[$k] = (int)($row[$k]??0);
} catch (Exception $e) {}

require_once __DIR__ . '/header.php';
?>

<!-- DATE FILTER -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center">
            <div style="display:flex;align-items:center;gap:.5rem;font-weight:600;font-size:.875rem;color:#475569"><i class="fas fa-calendar" style="color:#EF4444"></i> Date Range:</div>
            <input type="date" name="date_from" value="<?php echo $date_from; ?>" class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:160px">
            <span style="color:#94A3B8;font-weight:600">to</span>
            <input type="date" name="date_to" value="<?php echo $date_to; ?>" class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:160px">
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Generate</button>
            <a href="admin_reports.php" class="btn btn-secondary btn-sm"><i class="fas fa-calendar-day"></i> This Month</a>
        </form>
        <div style="margin-top:.75rem;font-size:.8rem;color:#94A3B8">Showing report from <strong><?php echo date('F d, Y',strtotime($date_from)); ?></strong> to <strong><?php echo date('F d, Y',strtotime($date_to)); ?></strong></div>
    </div>
</div>

<!-- SUMMARY CARDS -->
<div class="stats-grid animate-2">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-hospital-user"></i></div>
        <div class="stat-value"><?php echo $patient_stats['total']; ?></div>
        <div class="stat-label">Total Patients</div>
        <div class="stat-sub"><?php echo $patient_stats['new_this_month']; ?> new this month</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-icon"><i class="fas fa-list-ol"></i></div>
        <div class="stat-value"><?php echo array_sum(array_column($queue_report,'total')); ?></div>
        <div class="stat-label">Queue (Period)</div>
        <div class="stat-sub"><?php echo array_sum(array_column($queue_report,'completed')); ?> completed</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><i class="fas fa-flask"></i></div>
        <div class="stat-value"><?php echo $lab_stats['total']; ?></div>
        <div class="stat-label">Lab Requests</div>
        <div class="stat-sub"><?php echo $lab_stats['abnormal']; ?> abnormal results</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon"><i class="fas fa-prescription"></i></div>
        <div class="stat-value"><?php echo $rx_stats['total']; ?></div>
        <div class="stat-label">Prescriptions</div>
        <div class="stat-sub"><?php echo $rx_stats['dispensed']; ?> dispensed</div>
    </div>
</div>

<!-- TWO COLUMN -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem" class="animate-3">

    <!-- Patient Demographics -->
    <div class="panel">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-users"></i> Patient Demographics</div></div>
        <div class="panel-body">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.5rem">
                <?php foreach ([['Male','#0EA5E9',$patient_stats['male']],['Female','#EC4899',$patient_stats['female']],['New','#10B981',$patient_stats['new_this_month']],['Returning','#F59E0B',$patient_stats['returning']]] as [$label,$col,$val]): ?>
                <div style="background:<?php echo $col; ?>11;border:1.5px solid <?php echo $col; ?>33;border-radius:10px;padding:1rem;text-align:center">
                    <div style="font-size:1.5rem;font-weight:800;font-family:'Poppins',sans-serif;color:<?php echo $col; ?>"><?php echo $val; ?></div>
                    <div style="font-size:.8rem;font-weight:600;color:#475569"><?php echo $label; ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Priority Breakdown -->
            <div style="font-size:.8rem;font-weight:700;color:#64748B;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.75rem">Queue Priority (<?php echo date('M d',strtotime($date_from)); ?> – <?php echo date('M d',strtotime($date_to)); ?>)</div>
            <?php
            $pColors = ['Emergency'=>'#DC2626','Pregnant'=>'#DB2777','PWD'=>'#059669','Senior'=>'#D97706','Regular'=>'#0284C7'];
            $pTotal  = array_sum(array_column($priority_stats,'total'));
            foreach ($priority_stats as $ps):
                $col = $pColors[$ps['priority']] ?? '#64748B';
                $pct = $pTotal > 0 ? round(($ps['total']/$pTotal)*100) : 0;
            ?>
            <div style="margin-bottom:.75rem">
                <div style="display:flex;justify-content:space-between;font-size:.8rem;font-weight:600;margin-bottom:.3rem">
                    <span style="color:<?php echo $col; ?>"><?php echo $ps['priority']; ?></span>
                    <span style="color:#64748B"><?php echo $ps['total']; ?> (<?php echo $pct; ?>%)</span>
                </div>
                <div style="height:8px;background:#F1F5F9;border-radius:4px;overflow:hidden">
                    <div style="height:100%;width:<?php echo $pct; ?>%;background:<?php echo $col; ?>;border-radius:4px;transition:width .5s"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Top Lab Tests -->
    <div class="panel">
        <div class="panel-header"><div class="panel-title"><i class="fas fa-flask"></i> Most Requested Lab Tests</div></div>
        <div class="panel-body" style="padding:0">
            <?php if (empty($top_tests)): ?>
                <div class="empty-state"><i class="fas fa-flask"></i><p>No lab data for this period</p></div>
            <?php else: 
                $maxTest = max(array_column($top_tests,'total'));
                foreach ($top_tests as $t):
                $pct = $maxTest > 0 ? round(($t['total']/$maxTest)*100) : 0;
            ?>
            <div style="padding:.875rem 1.5rem;border-bottom:1px solid var(--border-color)">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
                    <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($t['test_type']); ?></div>
                    <div style="display:flex;gap:.5rem;align-items:center">
                        <?php if ($t['abnormal']>0): ?><span style="background:rgba(239,68,68,.1);color:#DC2626;padding:.15rem .5rem;border-radius:10px;font-size:.7rem;font-weight:700"><?php echo $t['abnormal']; ?> abnormal</span><?php endif; ?>
                        <span style="font-weight:800;font-size:.9rem;color:#0F172A"><?php echo $t['total']; ?></span>
                    </div>
                </div>
                <div style="height:5px;background:#F1F5F9;border-radius:3px;overflow:hidden">
                    <div style="height:100%;width:<?php echo $pct; ?>%;background:linear-gradient(90deg,#10B981,#059669);border-radius:3px"></div>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<!-- Daily Queue Table -->
<div class="panel animate-4">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-calendar-alt"></i> Daily Queue Report</div>
    </div>
    <?php if (empty($queue_report)): ?>
        <div class="empty-state"><i class="fas fa-chart-bar"></i><p>No queue data for selected period</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>Date</th><th>Total</th><th>Completed</th><th>Cancelled</th><th>Emergency</th><th>Completion Rate</th></tr></thead>
            <tbody>
            <?php foreach ($queue_report as $r):
                $rate = $r['total'] > 0 ? round(($r['completed']/$r['total'])*100) : 0;
                $rateColor = $rate>=80?'#059669':($rate>=50?'#D97706':'#DC2626');
            ?>
            <tr>
                <td style="font-weight:700"><?php echo date('D, M d Y', strtotime($r['date'])); ?></td>
                <td style="font-weight:800;font-size:1rem;font-family:'Poppins',sans-serif"><?php echo $r['total']; ?></td>
                <td style="color:#059669;font-weight:700"><?php echo $r['completed']; ?></td>
                <td style="color:#DC2626;font-weight:700"><?php echo $r['cancelled']; ?></td>
                <td><?php if ($r['emergency']>0): ?><span style="background:rgba(220,38,38,.15);color:#DC2626;padding:.2rem .6rem;border-radius:20px;font-size:.75rem;font-weight:700"><?php echo $r['emergency']; ?></span><?php else: ?>—<?php endif; ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:.75rem">
                        <div style="height:8px;width:80px;background:#F1F5F9;border-radius:4px;overflow:hidden">
                            <div style="height:100%;width:<?php echo $rate; ?>%;background:<?php echo $rateColor; ?>;border-radius:4px"></div>
                        </div>
                        <span style="font-weight:700;color:<?php echo $rateColor; ?>;font-size:.875rem"><?php echo $rate; ?>%</span>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>