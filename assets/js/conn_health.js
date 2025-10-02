async function loadConnectorHealth(uid, mountId){
  const el = document.getElementById(mountId);
  if(!el) return;
  el.innerHTML = 'Checking...';
  try{
    const res = await fetch('/admin/api/check_connectors.php?uid='+encodeURIComponent(uid), {credentials:'include'});
    const data = await res.json();
    if(!data.ok){ el.innerHTML = 'Failed: '+(data.error||''); return; }
    el.innerHTML = '';
    (data.connectors||[]).forEach(c=>{
      const wrap = document.createElement('div'); wrap.className='card'; wrap.style.margin='6px 0';
      const color = c.status==='connected' ? '#10b981' : (c.status==='missing' ? '#f59e0b' : '#ef4444');
      wrap.innerHTML = `<div style="display:flex;align-items:center;justify-content:space-between">
        <div><b>${c.name}</b></div>
        <span class="badge" style="background:${color};color:#fff">${c.status}</span>
      </div>`;
      el.appendChild(wrap);
    });
  }catch(e){ el.innerHTML = 'Error'; }
}
