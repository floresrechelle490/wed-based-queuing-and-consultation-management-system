</main>

<script>
// ── Live Clock ──────────────────────────────────────────────────────────
function updateClock() {
    const now = new Date();
    let h = now.getHours(), m = now.getMinutes(), am = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12; m = m.toString().padStart(2, '0');
    const el = document.getElementById('currentTime');
    if (el) el.textContent = h + ':' + m + ' ' + am;
}
setInterval(updateClock, 1000);

// ── Sidebar Toggle ──────────────────────────────────────────────────────
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

// ── Patient selector (queue pages) ─────────────────────────────────────
function selectQueuePatient(el, queueId) {
    document.querySelectorAll('.queue-patient-item').forEach(i => i.classList.remove('selected'));
    el.classList.add('selected');
    const hid = document.getElementById('selected_queue_id');
    if (hid) hid.value = queueId;
}

// ── Auto-dismiss alerts ─────────────────────────────────────────────────
document.querySelectorAll('.alert').forEach(a => {
    setTimeout(() => { a.style.transition = 'opacity .5s'; a.style.opacity = '0'; setTimeout(() => a.remove(), 500); }, 5000);
});

// ── Confirm dangerous actions ───────────────────────────────────────────
function confirmAction(msg) { return confirm(msg || 'Are you sure?'); }
</script>
</body>
</html>