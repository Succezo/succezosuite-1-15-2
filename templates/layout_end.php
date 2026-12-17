<?php
if (empty($GLOBALS['bookme_layout_open'])) return;
$GLOBALS['bookme_layout_open'] = false;
?>
    </main>
  </div>
</div>
<script>
function updateTopbarClock(){document.getElementById('topbarClock').textContent=new Date().toLocaleString([],{hour:'2-digit',minute:'2-digit',month:'short',day:'numeric'})}
setInterval(updateTopbarClock,1000);updateTopbarClock();
function closeModal(id){document.getElementById(id).classList.add('hidden')}
</script>
<script src="/js/bookme-3d.js?v=3.0" defer></script>
<script src="/js/bookme-v4.js?v=4.0" defer></script>
<script src="/js/bookme-v5.js?v=5.0" defer></script>
</body></html>
