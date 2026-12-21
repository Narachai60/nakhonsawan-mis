(() => {
 'use strict';
 const root = document.querySelector('#mainContent > .content, .app-main__inner');
 if (!root) return;
 const regions = new Map();
 let timer, scanPending=false;
 function updateHints() {
  for(const [region,hint] of regions) {
   if(!region.isConnected){hint.remove();regions.delete(region);continue;}
   const overflow=region.scrollWidth>region.clientWidth+2;
   hint.hidden=!overflow;region.tabIndex=overflow?0:-1;
  }
 }
 const sizeObserver = typeof ResizeObserver==='function' ? new ResizeObserver(()=>{clearTimeout(timer);timer=setTimeout(resizeWidgets,120);}) : null;
 function scan() {
  scanPending=false;
  root.querySelectorAll('table').forEach(table=>{
   // The single-sheet report and compact Dashboard tables own their layout.
   if(table.closest('.opr-app,.hf-table-scroll')||table.matches('.disease-table')||table.closest('.dataTables_scrollHead,.dataTables_scrollFoot'))return;
   if(!table.dataset.misWide) {
    const row=table.tHead?.rows[0]||table.rows[0];
    if(!row)return;
    table.dataset.misWide=String([...row.cells].reduce((n,c)=>n+c.colSpan,0)>4);
   }
   let region=table.closest('[class$="-table-wrap"],.table-responsive,.mis-table-scroll');
   if(!region){region=document.createElement('div');region.className='mis-table-scroll';table.before(region);region.append(table);}
   if(regions.has(region))return;
   region.classList.add('mis-table-scroll');region.setAttribute('role','region');
   region.setAttribute('aria-label',table.getAttribute('aria-label')||'ตารางข้อมูล เลื่อนซ้ายหรือขวาเพื่อดูคอลัมน์เพิ่มเติม');
   const hint=document.createElement('p');hint.className='mis-table-hint';hint.textContent='↔ เลื่อนตารางซ้าย–ขวาเพื่อดูข้อมูลครบ';hint.hidden=true;region.before(hint);regions.set(region,hint);sizeObserver?.observe(region);
  });
  updateHints();
 }
 function resizeWidgets() {
  if(window.matchMedia('print').matches)return;
  // Chart.js already observes its parent. DataTables and Highcharts need a nudge after sidebar changes.
  const $=window.jQuery;
  if($?.fn?.dataTable) {
   const tables=$.fn.dataTable.tables({visible:true,api:true});
   tables.columns.adjust();if(tables.responsive)tables.responsive.recalc();
  }
  window.Highcharts?.charts?.forEach(chart=>chart?.reflow());
  updateHints();
 }
 scan();sizeObserver?.observe(root);
 new MutationObserver(records=>{
  if(scanPending||!records.some(r=>r.addedNodes.length||r.removedNodes.length))return;
  scanPending=true;requestAnimationFrame(scan);
 }).observe(root,{childList:true,subtree:true});
 window.addEventListener('resize',()=>{clearTimeout(timer);timer=setTimeout(resizeWidgets,160);});
 document.addEventListener('shown.bs.tab',resizeWidgets);
 document.addEventListener('livewire:load',()=>{window.Livewire?.hook?.('message.processed',()=>{scan();resizeWidgets();});});

 // Legacy Architect pages retain their desktop navigation; small screens use an off-canvas menu.
 if(!document.body.classList.contains('mis-legacy'))return;
 const sidebar=document.querySelector('.app-sidebar'),toggle=document.querySelector('.mobile-toggle-nav');
 if(!sidebar||!toggle)return;
 const media=matchMedia('(max-width:991px)'),backdrop=document.createElement('button');
 backdrop.className='mis-legacy-backdrop';backdrop.type='button';backdrop.setAttribute('aria-label','ปิดเมนู');document.body.append(backdrop);
 sidebar.id ||= 'misLegacySidebar';toggle.setAttribute('aria-label','เปิดหรือปิดเมนู');toggle.setAttribute('aria-controls',sidebar.id);toggle.setAttribute('aria-expanded','false');
 function close(focus=false){document.body.classList.remove('mis-legacy-open');toggle.setAttribute('aria-expanded','false');if(focus)toggle.focus();}
 toggle.addEventListener('click',event=>{if(!media.matches)return;event.preventDefault();event.stopImmediatePropagation();const open=document.body.classList.toggle('mis-legacy-open');toggle.setAttribute('aria-expanded',String(open));},true);
 backdrop.addEventListener('click',()=>close(true));
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&document.body.classList.contains('mis-legacy-open'))close(true);});
 sidebar.addEventListener('click',event=>{const link=event.target.closest('a');if(link?.getAttribute('href')&&!link.getAttribute('href').startsWith('#'))close();});
 media.addEventListener('change',()=>close());
})();
