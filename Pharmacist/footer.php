</main>
</body>
<script>
function updateClock(){const n=new Date();let h=n.getHours(),m=n.getMinutes(),s=n.getSeconds();const a=h>=12?'PM':'AM';h=h%12||12;document.getElementById('currentTime').textContent=String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0')+' '+a;}
setInterval(updateClock,1000);
function toggleSidebar(){document.getElementById('sidebar').classList.toggle('active');document.getElementById('sidebarOverlay').classList.toggle('active');}
document.querySelectorAll('.alert').forEach(a=>{setTimeout(()=>{a.style.opacity='0';a.style.transition='opacity .5s';setTimeout(()=>a.remove(),500);},5000);});
</script>
</html>