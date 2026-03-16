<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Queue Display — RHU Inabanga</title>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@700;800&family=Poppins:wght@800;900&family=Inter:wght@600;700;800&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',sans-serif;background:#0A0F1E;color:#fff;height:100vh;display:flex;flex-direction:column;overflow:hidden}

/* TOP BAR */
.topbar{background:#0F172A;border-bottom:2px solid #1E293B;padding:.625rem 1.5rem;display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.t-logo{display:flex;align-items:center;gap:.75rem}
.t-icon{width:36px;height:36px;border-radius:8px;background:linear-gradient(135deg,#0EA5E9,#6366F1);display:flex;align-items:center;justify-content:center;font-size:1rem;color:#fff}
.t-name{font-size:.9rem;font-weight:800;color:#F8FAFC}
.t-sub{font-size:.65rem;color:#475569}
.t-clock{font-family:'JetBrains Mono',monospace;font-size:1.25rem;font-weight:800;color:#38BDF8;text-align:right}
.t-date{font-size:.65rem;color:#475569;text-align:right}
.t-live{display:flex;align-items:center;gap:.3rem;background:rgba(52,211,153,.1);color:#34D399;padding:.2rem .625rem;border-radius:20px;font-size:.65rem;font-weight:700;border:1px solid rgba(52,211,153,.2)}
.ldot{width:6px;height:6px;border-radius:50%;background:#34D399;animation:blink 1.2s infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.2}}

/* BOARD */
.board{flex:1;display:grid;grid-template-columns:1fr 1fr;overflow:hidden}
.col{display:flex;flex-direction:column;overflow:hidden}
.col:first-child{border-right:3px solid #1E293B}

/* COLUMN HEADER */
.col-head{padding:1rem 1.5rem;text-align:center;font-family:'Poppins',sans-serif;font-size:1.5rem;font-weight:900;letter-spacing:2px;text-transform:uppercase;flex-shrink:0}
.col-head.blue{background:linear-gradient(135deg,#1D4ED8,#2563EB);color:#fff}
.col-head.green{background:linear-gradient(135deg,#15803D,#16A34A);color:#fff}

/* NUMBER GRID */
.num-grid{flex:1;padding:1rem 1.25rem;display:grid;grid-template-columns:1fr 1fr;gap:.625rem;align-content:start;overflow:hidden}

/* NUMBER CARD */
.ncard{background:#0F172A;border:2px solid #1E293B;border-radius:12px;padding:1rem .5rem;text-align:center;position:relative;overflow:hidden;transition:all .3s}
.ncard::after{content:'';position:absolute;top:0;left:0;right:0;height:4px}

/* Emergency */
.ncard.E{border-color:rgba(239,68,68,.3);background:rgba(239,68,68,.06)}
.ncard.E::after{background:#EF4444;animation:flash .7s infinite}
@keyframes flash{0%,100%{opacity:1}50%{opacity:.2}}

/* Priority (Senior/PWD/Pregnant) */
.ncard.P{border-color:rgba(245,158,11,.25);background:rgba(245,158,11,.05)}
.ncard.P::after{background:#F59E0B}

/* Regular */
.ncard.R{border-color:rgba(59,130,246,.2)}
.ncard.R::after{background:#3B82F6}

/* Number text */
.nnum{font-family:'JetBrains Mono',monospace;font-size:2.25rem;font-weight:800;line-height:1;letter-spacing:1px}
.ncard.E .nnum{color:#FCA5A5}
.ncard.P .nnum{color:#FCD34D}
.ncard.R .nnum{color:#93C5FD}

/* Status/label */
.nlabel{font-size:.6rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-top:.35rem;color:#334155}
.ncard.E .nlabel{color:#7F1D1D}
.ncard.P .nlabel{color:#78350F}
.ncard.R .nlabel{color:#1E3A5F}

/* animate new */
.ncard.popin{animation:popin .45s ease}
@keyframes popin{0%{transform:scale(.75);opacity:0}60%{transform:scale(1.1)}100%{transform:scale(1);opacity:1}}

/* EMPTY */
.empty-col{flex:1;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:.5rem;color:#1E293B}
.empty-col div:first-child{font-size:3.5rem;opacity:.15}

/* LEGEND BAR */
.legend{flex-shrink:0;background:#0F172A;border-top:1px solid #1E293B;padding:.4rem 1.5rem;display:flex;align-items:center;justify-content:center;gap:2.5rem}
.li{display:flex;align-items:center;gap:.375rem;font-size:.7rem;font-weight:700}
.ld{width:12px;height:5px;border-radius:3px}

/* TICKER */
.ticker{flex-shrink:0;background:#0F172A;border-top:1px solid #1E293B;padding:.375rem 0;overflow:hidden;white-space:nowrap}
.ticker-inner{display:inline-block;animation:scroll 28s linear infinite;font-size:.75rem;font-weight:600;color:#475569;padding-left:100vw}
@keyframes scroll{0%{transform:translateX(0)}100%{transform:translateX(-100%)}}
.ticker-inner b{color:#38BDF8}
</style>
</head>
<body>

<?php
require_once __DIR__ . '/database.php';
try {
    $db = isset($pdo) ? $pdo : new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
    );
} catch(Exception $e){ $db = null; }

function getPrefix($priority){
    if($priority==='Emergency') return 'E';
    if(in_array($priority,['Senior','PWD','Pregnant'])) return 'P';
    return 'R';
}

$now_serving = [];
$waiting     = [];

if($db){
    try{
        // Now serving = active at any station
        $now_serving = $db->query("
            SELECT q.queue_number, q.priority, q.status
            FROM queue q
            WHERE DATE(q.created_at)=CURDATE()
            AND q.status NOT IN ('waiting','done','cancelled')
            ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'),
                     q.updated_at DESC
            LIMIT 16
        ")->fetchAll();

        // Waiting = registered, not yet called
        $waiting = $db->query("
            SELECT q.queue_number, q.priority
            FROM queue q
            WHERE DATE(q.created_at)=CURDATE()
            AND q.status='waiting'
            ORDER BY FIELD(q.priority,'Emergency','Pregnant','PWD','Senior','Regular'),
                     q.created_at ASC
            LIMIT 16
        ")->fetchAll();
    }catch(Exception $e){}
}

$statusLabel = [
    'vitals'     =>'Vital Signs',
    'doctor'     =>'Doctor',
    'laboratory' =>'Laboratory',
    'treatment'  =>'Treatment',
    'pharmacy'   =>'Pharmacy',
];
?>

<!-- TOP BAR -->
<div class="topbar">
    <div class="t-logo">
        <div class="t-icon">🏥</div>
        <div>
            <div class="t-name">RHU Inabanga</div>
            <div class="t-sub">Out-Patient Department — Queue Monitor</div>
        </div>
    </div>
    <div class="t-live"><div class="ldot"></div> LIVE</div>
    <div>
        <div class="t-clock" id="clock">--:-- --</div>
        <div class="t-date" id="ddate"></div>
    </div>
</div>

<!-- BOARD -->
<div class="board">

    <!-- LEFT: Now Serving -->
    <div class="col">
        <div class="col-head blue">⚡ Now Serving</div>
        <?php if(empty($now_serving)): ?>
        <div class="empty-col"><div>📋</div><div style="font-size:.875rem;color:#334155;font-weight:700">No patients being served</div></div>
        <?php else: ?>
        <div class="num-grid" id="serving-grid">
            <?php foreach($now_serving as $q):
                $pfx = getPrefix($q['priority']);
                $lbl = $statusLabel[$q['status']] ?? ucfirst($q['status']);
            ?>
            <div class="ncard <?php echo $pfx; ?> popin" data-num="<?php echo htmlspecialchars($q['queue_number']); ?>">
                <div class="nnum"><?php echo htmlspecialchars($q['queue_number']); ?></div>
                <div class="nlabel"><?php echo $lbl; ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT: Waiting -->
    <div class="col">
        <div class="col-head green">🕐 Please Wait</div>
        <?php if(empty($waiting)): ?>
        <div class="empty-col"><div>✅</div><div style="font-size:.875rem;color:#334155;font-weight:700">No patients waiting</div></div>
        <?php else: ?>
        <div class="num-grid" id="waiting-grid">
            <?php foreach($waiting as $q):
                $pfx = getPrefix($q['priority']);
            ?>
            <div class="ncard <?php echo $pfx; ?> popin" data-num="<?php echo htmlspecialchars($q['queue_number']); ?>">
                <div class="nnum"><?php echo htmlspecialchars($q['queue_number']); ?></div>
                <div class="nlabel"><?php echo htmlspecialchars($q['priority']); ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- LEGEND -->
<div class="legend">
    <div class="li"><div class="ld" style="background:#EF4444"></div><span style="color:#FCA5A5">E__ = Emergency</span></div>
    <div class="li"><div class="ld" style="background:#F59E0B"></div><span style="color:#FCD34D">__ = Priority (Senior / PWD / Pregnant)</span></div>
    <div class="li"><div class="ld" style="background:#3B82F6"></div><span style="color:#93C5FD">__ = Regular</span></div>
    <div style="color:#1E293B;font-size:.65rem;font-weight:600">Queue numbers issued by Information Desk</div>
</div>

<!-- TICKER -->
<div class="ticker">
    <span class="ticker-inner">
        🏥 &nbsp; Welcome to RHU Inabanga OPD &nbsp; | &nbsp;
        Please keep your queue slip and listen for your number &nbsp; | &nbsp;
        Priority: <b>Emergency (E)</b> · <b>Senior / PWD / Pregnant (P)</b> · <b>Regular (R)</b> &nbsp; | &nbsp;
        For assistance, approach the Information Desk &nbsp; | &nbsp;
        Maayong pag-abot sa RHU Inabanga &nbsp; | &nbsp;
        Palihug huwat sa imong queue number &nbsp; | &nbsp;
    </span>
</div>

<script>
// Clock
function tick(){
    const now=new Date();
    let h=now.getHours(),m=now.getMinutes(),s=now.getSeconds();
    const ap=h>=12?'PM':'AM'; h=h%12||12;
    document.getElementById('clock').textContent=
        String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0')+' '+ap;
    const D=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    const M=['January','February','March','April','May','June','July','August','September','October','November','December'];
    document.getElementById('ddate').textContent=D[now.getDay()]+', '+M[now.getMonth()]+' '+now.getDate()+', '+now.getFullYear();
}
setInterval(tick,1000); tick();

// Beep
function beep(){
    try{
        const ctx=new(window.AudioContext||window.webkitAudioContext)();
        [660,880].forEach((f,i)=>{
            const o=ctx.createOscillator(),g=ctx.createGain();
            o.connect(g);g.connect(ctx.destination);
            o.frequency.value=f;o.type='sine';
            g.gain.setValueAtTime(.25,ctx.currentTime+i*.18);
            g.gain.exponentialRampToValueAtTime(.001,ctx.currentTime+i*.18+.3);
            o.start(ctx.currentTime+i*.18);
            o.stop(ctx.currentTime+i*.18+.3);
        });
    }catch(e){}
}

// Auto-refresh
let knownNums=new Set([...document.querySelectorAll('.ncard')].map(c=>c.dataset.num));
setInterval(()=>{
    fetch(location.href)
        .then(r=>r.text())
        .then(html=>{
            const doc=new DOMParser().parseFromString(html,'text/html');
            const newBoard=doc.querySelector('.board');
            const board=document.querySelector('.board');
            if(!newBoard||!board) return;
            const newNums=new Set([...newBoard.querySelectorAll('.ncard')].map(c=>c.dataset.num));
            let hasNew=false;
            newNums.forEach(n=>{if(!knownNums.has(n))hasNew=true;});
            if(hasNew) beep();
            knownNums=newNums;
            board.innerHTML=newBoard.innerHTML;
        }).catch(()=>{});
}, 8000);

// Full reload every 2 minutes
setTimeout(()=>location.reload(),120000);
</script>
</body>
</html>