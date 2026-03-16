<?php
if (!isset($conn)) {
    try {
        $conn = new PDO("mysql:host=localhost;dbname=opdsystem;charset=utf8mb4", "root", "");
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) { die("Connection failed: " . $e->getMessage()); }
}

$rpt_date_from = $_GET['rpt_from'] ?? date('Y-m-d');
$rpt_date_to   = $_GET['rpt_to']   ?? date('Y-m-d');

$rpt_stats = ['total'=>0,'completed'=>0,'no_show'=>0,'avg_wait_min'=>0,'avg_wait_label'=>'—'];
$rpt_table = [];
$hourly_chart = array_fill(0, 24, 0);
$rpt_comp_pct = 0;
$rpt_noshow_pct = 0;

try {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total, SUM(status='done') AS completed, SUM(status='cancelled') AS no_show,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at) BETWEEN :from AND :to
    ");
    $stmt->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $avg_min = (int)($row['avg_wait_minutes'] ?? 0);
    $rpt_stats = [
        'total'          => (int)($row['total']     ?? 0),
        'completed'      => (int)($row['completed'] ?? 0),
        'no_show'        => (int)($row['no_show']   ?? 0),
        'avg_wait_min'   => $avg_min,
        'avg_wait_label' => $avg_min > 0 ? ($avg_min >= 60 ? floor($avg_min/60).'h '.($avg_min%60).'m' : $avg_min.' min') : '—',
    ];
    $rpt_comp_pct   = $rpt_stats['total'] > 0 ? round(($rpt_stats['completed']/$rpt_stats['total'])*100) : 0;
    $rpt_noshow_pct = $rpt_stats['total'] > 0 ? round(($rpt_stats['no_show']/$rpt_stats['total'])*100)   : 0;

    $stmt2 = $conn->prepare("
        SELECT DATE(created_at) AS day, COUNT(*) AS total,
               SUM(status='done') AS completed, SUM(status='cancelled') AS no_show,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at) BETWEEN :from AND :to
        GROUP BY DATE(created_at) ORDER BY DATE(created_at) DESC
    ");
    $stmt2->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
    $rpt_table = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    $stmt3 = $conn->query("SELECT HOUR(created_at) AS hr, COUNT(*) AS cnt FROM queue WHERE DATE(created_at)=CURDATE() GROUP BY HOUR(created_at)");
    foreach ($stmt3->fetchAll(PDO::FETCH_ASSOC) as $h) $hourly_chart[(int)$h['hr']] = (int)$h['cnt'];
} catch (Exception $e) {}

$yesterday_stats = ['total'=>0,'completed'=>0,'avg_wait_minutes'=>0];
try {
    $sy = $conn->query("
        SELECT COUNT(*) AS total, SUM(status='done') AS completed,
               ROUND(AVG(CASE WHEN status IN ('vitals','doctor','done') AND updated_at > created_at
                               THEN TIMESTAMPDIFF(MINUTE,created_at,updated_at) ELSE NULL END)) AS avg_wait_minutes
        FROM queue WHERE DATE(created_at)=CURDATE()-INTERVAL 1 DAY
    ")->fetch(PDO::FETCH_ASSOC);
    $yesterday_stats = ['total'=>(int)($sy['total']??0),'completed'=>(int)($sy['completed']??0),'avg_wait_minutes'=>(int)($sy['avg_wait_minutes']??0)];
} catch(Exception $e) {}

$wt_buckets = ['Under 15 min'=>0,'15 – 30 min'=>0,'30 – 60 min'=>0,'Over 60 min'=>0];
try {
    $wt = $conn->prepare("
        SELECT SUM(CASE WHEN diff<15 THEN 1 ELSE 0 END) AS lt15,
               SUM(CASE WHEN diff BETWEEN 15 AND 30 THEN 1 ELSE 0 END) AS bt1530,
               SUM(CASE WHEN diff BETWEEN 31 AND 60 THEN 1 ELSE 0 END) AS bt3060,
               SUM(CASE WHEN diff>60 THEN 1 ELSE 0 END) AS gt60
        FROM (SELECT TIMESTAMPDIFF(MINUTE,created_at,updated_at) AS diff FROM queue
              WHERE DATE(created_at) BETWEEN :from AND :to AND status IN ('vitals','doctor','done') AND updated_at>created_at) t
    ");
    $wt->execute([':from'=>$rpt_date_from,':to'=>$rpt_date_to]);
    $wr = $wt->fetch(PDO::FETCH_ASSOC);
    $wt_buckets = ['Under 15 min'=>(int)($wr['lt15']??0),'15 – 30 min'=>(int)($wr['bt1530']??0),'30 – 60 min'=>(int)($wr['bt3060']??0),'Over 60 min'=>(int)($wr['gt60']??0)];
} catch(Exception $e) {}

function trendPill($today, $yesterday, $invert = false) {
    if ($yesterday == 0) return '<span style="font-size:.68rem;font-weight:700;color:#94A3B8;background:#F1F5F9;padding:.2rem .55rem;border-radius:20px;display:inline-flex;align-items:center;gap:.25rem"><i class="fas fa-minus"></i>No prior data</span>';
    $diff = $today - $yesterday;
    $pct  = round(abs($diff / $yesterday) * 100, 1);
    $up   = $invert ? ($diff <= 0) : ($diff >= 0);
    $col  = $up ? '#059669' : '#DC2626';
    $bg   = $up ? 'rgba(5,150,105,.1)' : 'rgba(220,38,38,.1)';
    $icon = $diff >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
    $sign = $diff >= 0 ? '+' : '';
    return "<span style='background:{$bg};color:{$col};font-size:.68rem;font-weight:800;padding:.2rem .55rem;border-radius:20px;display:inline-flex;align-items:center;gap:.25rem'><i class='fas {$icon}'></i>{$sign}{$pct}% vs yesterday</span>";
}
?>

<style>
/* Filter */
.rpt-bar{background:#fff;border:1.5px solid #E8EFF6;border-radius:16px;padding:1.25rem 1.75rem;margin-bottom:2rem;display:flex;align-items:flex-end;gap:1rem;flex-wrap:wrap;box-shadow:0 2px 10px rgba(14,165,233,.07)}
.rpt-fg{display:flex;flex-direction:column;gap:.3rem}
.rpt-fg label{font-size:.68rem;font-weight:800;color:#94A3B8;text-transform:uppercase;letter-spacing:.6px}
.rpt-inp{padding:.65rem 1rem;border:1.5px solid #E2E8F0;border-radius:10px;font-size:.875rem;font-family:'Inter',sans-serif;background:#F8FAFC;color:#0F172A;transition:all .2s;min-width:155px}
.rpt-inp:focus{outline:none;border-color:#0EA5E9;background:#fff;box-shadow:0 0 0 3px rgba(14,165,233,.1)}

/* Top 3 KPI summary cards */
.rpt-kpi-row{display:grid;grid-template-columns:repeat(3,1fr);gap:1.25rem;margin-bottom:1.5rem}
.rpt-kpi{background:#fff;border-radius:20px;padding:1.75rem;border:1.5px solid #F1F5F9;box-shadow:0 4px 20px rgba(0,0,0,.06);position:relative;overflow:hidden;display:flex;gap:1.25rem;align-items:center;transition:transform .25s,box-shadow .25s}
.rpt-kpi:hover{transform:translateY(-4px);box-shadow:0 12px 35px rgba(0,0,0,.1)}
.rpt-kpi-stripe{position:absolute;left:0;top:0;bottom:0;width:6px;border-radius:20px 0 0 20px}
.rpt-kpi-ico{width:54px;height:54px;border-radius:15px;display:flex;align-items:center;justify-content:center;font-size:1.35rem;color:#fff;flex-shrink:0}
.rpt-kpi-val{font-size:2.25rem;font-weight:900;font-family:'Poppins',sans-serif;line-height:1;color:#0F172A}
.rpt-kpi-lbl{font-size:.8rem;font-weight:700;color:#64748B;margin:.3rem 0 .4rem}
.rpt-kpi-badge{font-size:.7rem;font-weight:700;padding:.22rem .65rem;border-radius:20px;display:inline-flex;align-items:center;gap:.3rem}

/* 4-card stat grid: Total, Completed, Avg Wait, No Show ONLY */
.rpt-stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:1.25rem;margin-bottom:1.75rem}
.rpt-stat-card{background:#fff;border-radius:18px;padding:1.5rem 1.25rem 1.25rem;border:1.5px solid #F1F5F9;box-shadow:0 4px 18px rgba(0,0,0,.06);position:relative;overflow:hidden;display:flex;flex-direction:column;align-items:flex-start;transition:transform .25s,box-shadow .25s}
.rpt-stat-card:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,.1)}
.rpt-stat-stripe{position:absolute;top:0;left:0;right:0;height:5px;border-radius:18px 18px 0 0}
.rpt-stat-ico{width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;color:#fff;margin-bottom:.85rem;flex-shrink:0}
.rpt-stat-val{font-size:2rem;font-weight:900;font-family:'Poppins',sans-serif;line-height:1;color:#0F172A;margin-bottom:.25rem}
.rpt-stat-lbl{font-size:.78rem;font-weight:700;color:#64748B;margin-bottom:.4rem}
.rpt-stat-sub{font-size:.68rem;color:#94A3B8;font-weight:600}

/* Yesterday comparison */
.rpt-yst-row{display:grid;grid-template-columns:repeat(3,1fr);gap:1.25rem;margin-bottom:1.75rem}
.rpt-yst{background:#fff;border:1.5px solid #F1F5F9;border-radius:14px;padding:1.1rem 1.4rem;display:flex;align-items:center;gap:1rem;box-shadow:0 2px 8px rgba(0,0,0,.04)}
.rpt-yst-ico{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1rem;color:#fff;flex-shrink:0}
.rpt-yst-lbl{font-size:.67rem;font-weight:800;color:#94A3B8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:.25rem}
.rpt-yst-val{font-size:1.6rem;font-weight:900;font-family:'Poppins',sans-serif;color:#0F172A;line-height:1;margin-bottom:.3rem}
.rpt-yst-prev{font-size:.73rem;color:#94A3B8;font-weight:600;margin-bottom:.3rem}

/* Panels */
.rpt-panels{display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.75rem}
.rpt-panel{background:#fff;border:1.5px solid #F1F5F9;border-radius:16px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.05)}
.rpt-ph{padding:1rem 1.5rem;border-bottom:1.5px solid #F1F5F9;display:flex;align-items:center;gap:.6rem;background:#FAFBFC}
.rpt-ptitle{font-weight:700;font-size:.875rem;color:#0F172A}
.rpt-pb{padding:1.4rem 1.5rem}

/* Bars */
.rpt-brow{display:flex;flex-direction:column;gap:.32rem;margin-bottom:.9rem}
.rpt-brow:last-child{margin-bottom:0}
.rpt-bmeta{display:flex;justify-content:space-between;align-items:center;font-size:.8rem;font-weight:600;color:#334155}
.rpt-track{height:9px;background:#F1F5F9;border-radius:5px;overflow:hidden}
.rpt-fill{height:100%;border-radius:5px;transition:width 1s cubic-bezier(.4,0,.2,1)}

/* Hourly */
.rpt-hbars{display:flex;align-items:flex-end;gap:5px;height:110px}
.rpt-hcol{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}
.rpt-hbar{width:100%;border-radius:4px 4px 0 0;min-height:3px;transition:height .7s ease}
.rpt-hlbl{font-size:.5rem;color:#CBD5E1;font-weight:700;text-align:center;white-space:nowrap}
.rpt-hval{font-size:.58rem;color:#64748B;font-weight:700;min-height:.9rem;text-align:center}

/* Wait time */
.rpt-wt-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem 1.5rem}
.rpt-wt-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:.35rem}
.rpt-wt-lbl{display:flex;align-items:center;gap:.4rem;font-size:.8rem;font-weight:700;color:#334155}
.rpt-wt-ico{width:24px;height:24px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.6rem;flex-shrink:0}
.rpt-wt-remark{font-size:.64rem;color:#94A3B8;margin-top:.22rem}

/* Table */
.rpt-tbl{width:100%;border-collapse:collapse}
.rpt-tbl th{padding:.75rem 1.25rem;text-align:left;font-size:.7rem;font-weight:800;color:#94A3B8;text-transform:uppercase;letter-spacing:.5px;background:#FAFBFC;border-bottom:1.5px solid #F1F5F9;white-space:nowrap}
.rpt-tbl td{padding:.9rem 1.25rem;border-bottom:1px solid #F8FAFC;font-size:.85rem;color:#334155;vertical-align:middle}
.rpt-tbl tbody tr:hover td{background:#F8FAFC}
.rpt-tbl tbody tr:last-child td{border-bottom:none}
.rpt-prog{display:flex;align-items:center;gap:.6rem}
.rpt-prog-track{flex:1;height:7px;background:#F1F5F9;border-radius:4px;overflow:hidden;min-width:50px}
.rpt-prog-fill{height:100%;border-radius:4px}

/* Footer */
.rpt-footer{background:#fff;border:1.5px solid #F1F5F9;border-radius:14px;padding:1rem 1.75rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;box-shadow:0 2px 8px rgba(0,0,0,.04)}

@media(max-width:1100px){.rpt-kpi-row,.rpt-yst-row{grid-template-columns:1fr 1fr}.rpt-stat-grid{grid-template-columns:1fr 1fr}.rpt-panels{grid-template-columns:1fr}}
@media(max-width:700px){.rpt-kpi-row,.rpt-yst-row,.rpt-stat-grid{grid-template-columns:1fr}.rpt-wt-grid{grid-template-columns:1fr}}
</style>

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">Reports</h1>
    <p class="page-subtitle">Daily patient flow statistics and consultation summary</p>
</div>

<!-- FILTER BAR -->
<form method="GET" action="">
    <input type="hidden" name="page" value="reports">
    <div class="rpt-bar">
        <div class="rpt-fg">
            <label><i class="fas fa-calendar" style="margin-right:.3rem"></i>Date From</label>
            <input type="date" name="rpt_from" class="rpt-inp" value="<?php echo htmlspecialchars($rpt_date_from); ?>">
        </div>
        <div class="rpt-fg">
            <label><i class="fas fa-calendar" style="margin-right:.3rem"></i>Date To</label>
            <input type="date" name="rpt_to" class="rpt-inp" value="<?php echo htmlspecialchars($rpt_date_to); ?>">
        </div>
        <button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:.65rem 1.5rem">
            <i class="fas fa-search"></i> Generate Report
        </button>
        <a href="?page=reports" class="btn btn-secondary" style="align-self:flex-end;padding:.65rem 1.25rem">
            <i class="fas fa-redo"></i> Reset
        </a>
        <div style="margin-left:auto;align-self:center;text-align:right">
            <div style="font-size:.67rem;color:#94A3B8;font-weight:800;text-transform:uppercase;letter-spacing:.5px">Showing Period</div>
            <div style="font-size:.9rem;font-weight:700;color:#334155">
                <?php echo date('M d, Y', strtotime($rpt_date_from));
                if ($rpt_date_from !== $rpt_date_to) echo ' &mdash; '.date('M d, Y', strtotime($rpt_date_to)); ?>
            </div>
        </div>
    </div>
</form>

<!-- ── TOP 3 KPI SUMMARY CARDS ── -->
<div class="rpt-kpi-row">

    <div class="rpt-kpi">
        <div class="rpt-kpi-stripe" style="background:linear-gradient(180deg,#3B82F6,#0EA5E9)"></div>
        <div class="rpt-kpi-ico" style="background:linear-gradient(135deg,#3B82F6,#0EA5E9)"><i class="fas fa-users"></i></div>
        <div>
            <div class="rpt-kpi-val"><?php echo $rpt_stats['total']; ?></div>
            <div class="rpt-kpi-lbl">Total Patients</div>
            <div class="rpt-kpi-badge" style="background:rgba(59,130,246,.1);color:#2563EB">
                <i class="fas fa-calendar-day"></i>
                <?php echo date('M d', strtotime($rpt_date_from));
                if ($rpt_date_from !== $rpt_date_to) echo ' – '.date('M d', strtotime($rpt_date_to)); ?>
            </div>
        </div>
    </div>

    <div class="rpt-kpi">
        <div class="rpt-kpi-stripe" style="background:linear-gradient(180deg,#10B981,#059669)"></div>
        <div class="rpt-kpi-ico" style="background:linear-gradient(135deg,#10B981,#059669)"><i class="fas fa-stethoscope"></i></div>
        <div>
            <div class="rpt-kpi-val" style="color:#059669"><?php echo $rpt_stats['completed']; ?></div>
            <div class="rpt-kpi-lbl">Completed Consultations</div>
            <div class="rpt-kpi-badge" style="background:rgba(5,150,105,.1);color:#059669">
                <i class="fas fa-check-circle"></i> <?php echo $rpt_comp_pct; ?>% completion rate
            </div>
        </div>
    </div>

    <div class="rpt-kpi">
        <div class="rpt-kpi-stripe" style="background:linear-gradient(180deg,#14B8A6,#0D9488)"></div>
        <div class="rpt-kpi-ico" style="background:linear-gradient(135deg,#14B8A6,#0D9488)"><i class="fas fa-hourglass-half"></i></div>
        <div>
            <div class="rpt-kpi-val" style="color:#0D9488;font-size:<?php echo strlen($rpt_stats['avg_wait_label'])>4?'1.6rem':'2.25rem'; ?>">
                <?php echo $rpt_stats['avg_wait_label']; ?>
            </div>
            <div class="rpt-kpi-lbl">Avg. Waiting Time</div>
            <div class="rpt-kpi-badge" style="background:rgba(20,184,166,.1);color:#0D9488">
                <i class="fas fa-arrow-right"></i> Registration → First Service
            </div>
        </div>
    </div>

</div>

<!-- ── 4 STAT CARDS: Total Patients | Completed | Avg Wait | No Show ── -->
<div class="rpt-stat-grid">

    <!-- Total Patients -->
    <div class="rpt-stat-card">
        <div class="rpt-stat-stripe" style="background:linear-gradient(90deg,#3B82F6,#0EA5E9)"></div>
        <div class="rpt-stat-ico" style="background:linear-gradient(135deg,#3B82F6,#0EA5E9)">
            <i class="fas fa-user-friends"></i>
        </div>
        <div class="rpt-stat-val"><?php echo $rpt_stats['total']; ?></div>
        <div class="rpt-stat-lbl">Total Patients</div>
        <div class="rpt-stat-sub">All registered for this period</div>
    </div>

    <!-- Completed Consultations -->
    <div class="rpt-stat-card">
        <div class="rpt-stat-stripe" style="background:linear-gradient(90deg,#10B981,#059669)"></div>
        <div class="rpt-stat-ico" style="background:linear-gradient(135deg,#10B981,#059669)">
            <i class="fas fa-stethoscope"></i>
        </div>
        <div class="rpt-stat-val" style="color:#059669"><?php echo $rpt_stats['completed']; ?></div>
        <div class="rpt-stat-lbl">Completed Consultations</div>
        <div class="rpt-stat-sub">
            <span style="background:rgba(5,150,105,.12);color:#059669;padding:.18rem .55rem;border-radius:8px;font-weight:800">
                <?php echo $rpt_comp_pct; ?>% rate
            </span>
        </div>
    </div>

    <!-- Avg Wait Time -->
    <div class="rpt-stat-card">
        <div class="rpt-stat-stripe" style="background:linear-gradient(90deg,#14B8A6,#0D9488)"></div>
        <div class="rpt-stat-ico" style="background:linear-gradient(135deg,#14B8A6,#0D9488)">
            <i class="fas fa-hourglass-half"></i>
        </div>
        <div class="rpt-stat-val" style="color:#0D9488;font-size:<?php echo strlen($rpt_stats['avg_wait_label'])>4?'1.4rem':'2rem'; ?>">
            <?php echo $rpt_stats['avg_wait_label']; ?>
        </div>
        <div class="rpt-stat-lbl">Avg. Wait Time</div>
        <div class="rpt-stat-sub">Registration → First Service</div>
    </div>

    <!-- No Show -->
    <div class="rpt-stat-card">
        <div class="rpt-stat-stripe" style="background:linear-gradient(90deg,#EF4444,#DC2626)"></div>
        <div class="rpt-stat-ico" style="background:linear-gradient(135deg,#EF4444,#DC2626)">
            <i class="fas fa-user-slash"></i>
        </div>
        <div class="rpt-stat-val" style="color:#DC2626"><?php echo $rpt_stats['no_show']; ?></div>
        <div class="rpt-stat-lbl">No Show</div>
        <div class="rpt-stat-sub">
            <span style="background:rgba(239,68,68,.12);color:#DC2626;padding:.18rem .55rem;border-radius:8px;font-weight:800">
                <?php echo $rpt_noshow_pct; ?>% rate
            </span>
        </div>
    </div>

</div>

<!-- ── YESTERDAY COMPARISON ── -->
<?php
$yst_awl = $yesterday_stats['avg_wait_minutes'] > 0
    ? ($yesterday_stats['avg_wait_minutes'] >= 60 ? floor($yesterday_stats['avg_wait_minutes']/60).'h '.($yesterday_stats['avg_wait_minutes']%60).'m' : $yesterday_stats['avg_wait_minutes'].' min')
    : '—';
$yst_data = [
    ['Total Patients',          $rpt_stats['total'],         $yesterday_stats['total'],            'linear-gradient(135deg,#3B82F6,#0EA5E9)', 'fa-users',          false, $rpt_stats['total'],        $yesterday_stats['total']],
    ['Completed Consultations', $rpt_stats['completed'],     $yesterday_stats['completed'],         'linear-gradient(135deg,#10B981,#059669)', 'fa-stethoscope',    false, $rpt_stats['completed'],    $yesterday_stats['completed']],
    ['Avg. Wait Time',          $rpt_stats['avg_wait_label'], $yst_awl,                            'linear-gradient(135deg,#14B8A6,#0D9488)', 'fa-hourglass-half', true,  $rpt_stats['avg_wait_min'], $yesterday_stats['avg_wait_minutes']],
];
?>
<div class="rpt-yst-row">
<?php foreach ($yst_data as [$lbl,$val,$ystval,$bg,$ico,$invert,$tr,$ty]): ?>
    <div class="rpt-yst">
        <div class="rpt-yst-ico" style="background:<?php echo $bg; ?>"><i class="fas <?php echo $ico; ?>"></i></div>
        <div style="flex:1">
            <div class="rpt-yst-lbl"><?php echo $lbl; ?></div>
            <div class="rpt-yst-val"><?php echo $val; ?></div>
            <div class="rpt-yst-prev">Yesterday: <strong><?php echo $ystval; ?></strong></div>
            <?php echo trendPill($tr, $ty, $invert); ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<!-- ── COMPLETION BREAKDOWN + HOURLY DISTRIBUTION ── -->
<div class="rpt-panels">

    <div class="rpt-panel">
        <div class="rpt-ph">
            <i class="fas fa-chart-bar" style="color:#0EA5E9;font-size:.95rem"></i>
            <span class="rpt-ptitle">Completion Breakdown</span>
        </div>
        <div class="rpt-pb">
            <?php
            $breakdown = [
                ['Completed', $rpt_stats['completed'], '#10B981', 'fa-check-circle'],
                ['No Show',   $rpt_stats['no_show'],   '#EF4444', 'fa-user-slash'],
            ];
            $max = max(1, $rpt_stats['total']);
            foreach ($breakdown as [$lbl,$val,$col,$ico]):
                $pct = round(($val/$max)*100);
            ?>
            <div class="rpt-brow">
                <div class="rpt-bmeta">
                    <span style="display:flex;align-items:center;gap:.4rem">
                        <i class="fas <?php echo $ico; ?>" style="color:<?php echo $col; ?>;font-size:.8rem"></i>
                        <?php echo $lbl; ?>
                    </span>
                    <span style="color:<?php echo $col; ?>;font-weight:800">
                        <?php echo $val; ?> <small style="color:#CBD5E1;font-weight:500">(<?php echo $pct; ?>%)</small>
                    </span>
                </div>
                <div class="rpt-track"><div class="rpt-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $col; ?>"></div></div>
            </div>
            <?php endforeach; ?>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:1.5rem">
                <div style="background:rgba(16,185,129,.07);border:1.5px solid rgba(16,185,129,.2);border-radius:14px;padding:1rem;text-align:center">
                    <div style="font-size:2rem;font-weight:900;font-family:'Poppins',sans-serif;color:#059669;line-height:1"><?php echo $rpt_comp_pct; ?>%</div>
                    <div style="font-size:.72rem;color:#64748B;font-weight:700;margin-top:.3rem;display:flex;align-items:center;justify-content:center;gap:.3rem">
                        <i class="fas fa-check-circle" style="color:#10B981"></i> Completion Rate
                    </div>
                </div>
                <div style="background:rgba(239,68,68,.07);border:1.5px solid rgba(239,68,68,.2);border-radius:14px;padding:1rem;text-align:center">
                    <div style="font-size:2rem;font-weight:900;font-family:'Poppins',sans-serif;color:#DC2626;line-height:1"><?php echo $rpt_noshow_pct; ?>%</div>
                    <div style="font-size:.72rem;color:#64748B;font-weight:700;margin-top:.3rem;display:flex;align-items:center;justify-content:center;gap:.3rem">
                        <i class="fas fa-user-slash" style="color:#EF4444"></i> No-Show Rate
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="rpt-panel">
        <div class="rpt-ph">
            <i class="fas fa-clock" style="color:#8B5CF6;font-size:.95rem"></i>
            <span class="rpt-ptitle">Hourly Distribution <span style="color:#94A3B8;font-weight:500">(Today)</span></span>
        </div>
        <div class="rpt-pb">
            <?php
            $maxH      = max(1, max($hourly_chart));
            $workHours = range(7, 17);
            $peakHr    = array_search(max($hourly_chart), $hourly_chart);
            ?>
            <div class="rpt-hbars">
                <?php foreach ($workHours as $hr):
                    $cnt    = $hourly_chart[$hr];
                    $barH   = max(3, round(($cnt/$maxH)*100));
                    $lbl    = $hr>12?($hr-12).'PM':($hr==12?'12PM':$hr.'AM');
                    $isPeak = ($hr===$peakHr && $cnt>0);
                ?>
                <div class="rpt-hcol">
                    <div class="rpt-hval"><?php echo $cnt>0?$cnt:''; ?></div>
                    <div class="rpt-hbar"
                         style="height:<?php echo $barH; ?>px;background:<?php echo $isPeak?'linear-gradient(180deg,#8B5CF6,#6D28D9)':'linear-gradient(180deg,#0EA5E9,#3B82F6)'; ?>;opacity:<?php echo $cnt>0?'1':'.1'; ?>"
                         title="<?php echo "$lbl: $cnt patient".($cnt!=1?'s':''); ?>">
                    </div>
                    <div class="rpt-hlbl"><?php echo $lbl; ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div style="margin-top:1.25rem;padding:.875rem 1rem;background:#F8FAFC;border-radius:12px;border:1.5px solid #F1F5F9;display:flex;align-items:center;justify-content:space-between">
                <span style="font-size:.8rem;font-weight:600;color:#334155;display:flex;align-items:center;gap:.5rem">
                    <span style="width:10px;height:10px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#6D28D9);display:inline-block"></span>
                    Peak Hour
                </span>
                <span style="font-size:.875rem;font-weight:800;color:#6D28D9">
                    <?php
                    if (max($hourly_chart) > 0) {
                        $pk = $peakHr>12?($peakHr-12).':00 PM':($peakHr==12?'12:00 PM':$peakHr.':00 AM');
                        echo $pk.' &nbsp;·&nbsp; '.max($hourly_chart).' patients';
                    } else { echo 'No data yet'; }
                    ?>
                </span>
            </div>
        </div>
    </div>

</div>

<!-- ── WAIT TIME BREAKDOWN ── -->
<div class="rpt-panel" style="margin-bottom:1.75rem">
    <div class="rpt-ph">
        <i class="fas fa-hourglass-half" style="color:#14B8A6;font-size:.95rem"></i>
        <span class="rpt-ptitle">Wait Time Breakdown</span>
        <span style="margin-left:auto;font-size:.72rem;color:#94A3B8;font-weight:600">How long patients waited before being served</span>
    </div>
    <div class="rpt-pb">
        <?php
        $wt_meta = [
            ['Under 15 min','#10B981','fa-bolt',       'Excellent — very fast service'],
            ['15 – 30 min', '#0EA5E9','fa-check',      'Good — acceptable wait time'],
            ['30 – 60 min', '#F59E0B','fa-exclamation','Fair — slightly long wait'],
            ['Over 60 min', '#EF4444','fa-times',      'Poor — needs improvement'],
        ];
        $wt_max = max(1, array_sum($wt_buckets));
        ?>
        <div class="rpt-wt-grid">
            <?php foreach ($wt_meta as [$bucket,$col,$ico,$remark]):
                $v   = $wt_buckets[$bucket];
                $pct = round(($v/$wt_max)*100);
            ?>
            <div>
                <div class="rpt-wt-head">
                    <span class="rpt-wt-lbl">
                        <span class="rpt-wt-ico" style="background:<?php echo $col; ?>20">
                            <i class="fas <?php echo $ico; ?>" style="color:<?php echo $col; ?>"></i>
                        </span>
                        <?php echo $bucket; ?>
                    </span>
                    <span style="font-weight:800;color:<?php echo $col; ?>;font-size:.9rem">
                        <?php echo $v; ?> <small style="color:#CBD5E1;font-size:.7rem">(<?php echo $pct; ?>%)</small>
                    </span>
                </div>
                <div class="rpt-track"><div class="rpt-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $col; ?>"></div></div>
                <div class="rpt-wt-remark"><?php echo $remark; ?></div>
            </div>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:1.5rem;padding:1rem 1.25rem;border-radius:13px;background:linear-gradient(135deg,rgba(20,184,166,.08),rgba(13,148,136,.04));border:1.5px solid rgba(20,184,166,.2);display:flex;align-items:center;gap:1rem">
            <div style="width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,#14B8A6,#0D9488);display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <i class="fas fa-hourglass-half" style="color:#fff;font-size:1.2rem"></i>
            </div>
            <div>
                <div style="font-size:.67rem;color:#0D9488;font-weight:800;text-transform:uppercase;letter-spacing:.5px">Overall Average Wait Time</div>
                <div style="font-size:1.9rem;font-weight:900;font-family:'Poppins',sans-serif;color:#0D9488;line-height:1.1"><?php echo $rpt_stats['avg_wait_label']; ?></div>
                <div style="font-size:.7rem;color:#94A3B8;margin-top:.15rem">From registration to first service call</div>
            </div>
        </div>
    </div>
</div>

<!-- ── DAILY BREAKDOWN TABLE ── -->
<div class="rpt-panel" style="margin-bottom:1.75rem">
    <div class="rpt-ph">
        <i class="fas fa-table-list" style="color:#0EA5E9;font-size:.95rem"></i>
        <span class="rpt-ptitle">Daily Breakdown</span>
        <span style="margin-left:auto;font-size:.72rem;color:#94A3B8;font-weight:600"><?php echo count($rpt_table); ?> day(s)</span>
    </div>
    <div style="overflow-x:auto">
        <table class="rpt-tbl">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Total Patients</th>
                    <th>Completed</th>
                    <th>No Show</th>
                    <th>Avg Wait</th>
                    <th>Completion Rate</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rpt_table)): ?>
                <tr>
                    <td colspan="6" style="text-align:center;padding:3rem;color:#CBD5E1">
                        <i class="fas fa-inbox" style="font-size:2.5rem;display:block;margin-bottom:.75rem;opacity:.35"></i>
                        No data found for the selected date range
                    </td>
                </tr>
            <?php else: foreach ($rpt_table as $row):
                $cp       = $row['total'] > 0 ? round(($row['completed']/$row['total'])*100) : 0;
                $awm      = (int)($row['avg_wait_minutes'] ?? 0);
                $awl      = $awm > 0 ? ($awm >= 60 ? floor($awm/60).'h '.($awm%60).'m' : $awm.' min') : '—';
                $cp_color = $cp >= 80 ? '#10B981' : ($cp >= 50 ? '#F59E0B' : '#EF4444');
                $cp_bg    = $cp >= 80 ? 'rgba(16,185,129,.1)' : ($cp >= 50 ? 'rgba(245,158,11,.1)' : 'rgba(239,68,68,.1)');
            ?>
            <tr>
                <td>
                    <div style="font-weight:700;color:#0F172A"><?php echo date('l', strtotime($row['day'])); ?></div>
                    <div style="font-size:.72rem;color:#94A3B8;margin-top:.1rem"><?php echo date('M d, Y', strtotime($row['day'])); ?></div>
                </td>
                <td>
                    <span style="font-size:1.15rem;font-weight:900;color:#0F172A"><?php echo $row['total']; ?></span>
                    <span style="font-size:.72rem;color:#94A3B8;margin-left:.2rem">patients</span>
                </td>
                <td>
                    <span style="background:rgba(16,185,129,.12);color:#059669;padding:.3rem .8rem;border-radius:8px;font-weight:800;font-size:.82rem">
                        <i class="fas fa-check" style="font-size:.65rem;margin-right:.25rem"></i><?php echo $row['completed']; ?>
                    </span>
                </td>
                <td>
                    <span style="background:rgba(239,68,68,.12);color:#DC2626;padding:.3rem .8rem;border-radius:8px;font-weight:800;font-size:.82rem">
                        <i class="fas fa-times" style="font-size:.65rem;margin-right:.25rem"></i><?php echo $row['no_show']; ?>
                    </span>
                </td>
                <td>
                    <span style="font-family:'JetBrains Mono',monospace;font-weight:700;color:#0D9488;font-size:.875rem">
                        <i class="fas fa-hourglass-half" style="font-size:.65rem;margin-right:.3rem;color:#14B8A6"></i><?php echo $awl; ?>
                    </span>
                </td>
                <td>
                    <div class="rpt-prog">
                        <div class="rpt-prog-track">
                            <div class="rpt-prog-fill" style="width:<?php echo $cp; ?>%;background:<?php echo $cp_color; ?>"></div>
                        </div>
                        <span style="background:<?php echo $cp_bg; ?>;color:<?php echo $cp_color; ?>;font-weight:800;font-size:.78rem;padding:.22rem .65rem;border-radius:8px;min-width:40px;text-align:center;flex-shrink:0">
                            <?php echo $cp; ?>%
                        </span>
                    </div>
                </td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── EXPORT FOOTER ── -->
<div class="rpt-footer">
    <div style="display:flex;align-items:center;gap:.875rem">
        <div style="width:42px;height:42px;border-radius:12px;background:linear-gradient(135deg,#0EA5E9,#3B82F6);display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <i class="fas fa-download" style="color:#fff;font-size:.9rem"></i>
        </div>
        <div>
            <div style="font-weight:700;font-size:.875rem;color:#0F172A">Export Report</div>
            <div style="font-size:.72rem;color:#94A3B8">Download or print this summary</div>
        </div>
    </div>
    <div style="display:flex;gap:.75rem;flex-wrap:wrap">
        <button onclick="window.print()" class="btn btn-secondary" style="font-size:.82rem;padding:.6rem 1.25rem">
            <i class="fas fa-print"></i> Print
        </button>
        <button onclick="exportCSV()" class="btn btn-primary" style="font-size:.82rem;padding:.6rem 1.25rem">
            <i class="fas fa-file-csv"></i> Export CSV
        </button>
    </div>
</div>

<script>
function exportCSV() {
    const rows = [['Date','Total Patients','Completed','No Show','Avg Wait (min)','Completion%']];
    <?php foreach($rpt_table as $row):
        $cp2 = $row['total']>0 ? round(($row['completed']/$row['total'])*100) : 0;
    ?>
    rows.push(['<?php echo $row['day'];?>',<?php echo $row['total'];?>,<?php echo $row['completed'];?>,<?php echo $row['no_show'];?>,<?php echo (int)($row['avg_wait_minutes']??0);?>,'<?php echo $cp2;?>%']);
    <?php endforeach; ?>
    const csv = rows.map(r=>r.join(',')).join('\n');
    const a = document.createElement('a');
    a.href = 'data:text/csv;charset=utf-8,'+encodeURIComponent(csv);
    a.download = 'opd_report_<?php echo $rpt_date_from;?>_to_<?php echo $rpt_date_to;?>.csv';
    a.click();
}
</script>