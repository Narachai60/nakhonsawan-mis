(() => {
 'use strict';
 const host=document.getElementById('dashboardHost');
 if(!host)return;
 const status=document.getElementById('dashboardLoadStatus');
 const retry=document.getElementById('dashboardLoadRetry');
 let running=false;
 function loadStylesheet(original){
  const href=original.getAttribute('href');
  if(!href)return Promise.resolve();
  const abs=new URL(href,location.href).href;
  const existing=[...document.querySelectorAll('link[rel="stylesheet"]')].find(l=>l.href===abs);
  if(existing&&existing.sheet)return Promise.resolve();
  return new Promise(resolve=>{
   const link=existing||document.createElement('link');
   const done=()=>{clearTimeout(timer);resolve();};
   const timer=setTimeout(done,6000);
   link.addEventListener('load',done,{once:true});
   link.addEventListener('error',done,{once:true});
   if(!existing){
    for(const attr of original.attributes)link.setAttribute(attr.name,attr.value);
    document.head.appendChild(link);
   }
  });
 }
 async function runScript(original){
  const script=document.createElement('script');
  for(const attr of original.attributes)script.setAttribute(attr.name,attr.value);
  script.textContent=original.textContent;
  if(!script.src){host.appendChild(script);return;}
  script.async=false;
  await new Promise((resolve,reject)=>{
   const timeout=setTimeout(()=>reject(new Error('asset-timeout')),30000);
   script.onload=()=>{clearTimeout(timeout);resolve();};
   script.onerror=()=>{clearTimeout(timeout);reject(new Error('asset-load'));};
   host.appendChild(script);
  });
 }
 async function load(){
  if(running)return;
  running=true;retry.hidden=true;host.setAttribute('aria-busy','true');
  status.textContent='กำลังโหลดข้อมูลล่าสุด…';
  const controller=new AbortController();
  const slow=setTimeout(()=>{status.textContent='ระบบกำลังรวบรวมข้อมูล ใช้เวลานานกว่าปกติ คุณยังเปิดเมนูอื่นได้';},8000);
  const timeout=setTimeout(()=>controller.abort(),120000);
  let mounted=false;
  try{
   const response=await fetch(host.dataset.dashboardUrl,{
    headers:{'X-Dashboard-Content':'1','Accept':'text/html'},
    credentials:'same-origin',cache:'no-store',signal:controller.signal
   });
   if(!response.ok||response.redirected)throw new Error('request-failed');
   const html=await response.text();
   const template=document.createElement('template');template.innerHTML=html;
   const fragment=template.content.querySelector('[data-dashboard-fragment]');
   if(!fragment)throw new Error('invalid-response');
   clearTimeout(timeout);clearTimeout(slow);
   // Preload external stylesheets before mounting fragment to avoid CSS FOUC and 3D stage height jump
   const stylesheets=[...fragment.querySelectorAll('link[rel="stylesheet"]')];
   stylesheets.forEach(link=>link.remove());
   if(stylesheets.length)await Promise.all(stylesheets.map(loadStylesheet));
   const scripts=[...fragment.querySelectorAll('script')];scripts.forEach(s=>s.remove());
   host.replaceChildren(fragment);mounted=true;
   for(const script of scripts)await runScript(script);
   window.dispatchEvent(new Event('resize'));
  }catch(error){
   if(mounted){
    const notice=document.createElement('div');notice.className='dashboard-load-notice';notice.setAttribute('role','alert');
    notice.append('โหลดส่วนประกอบกราฟหรือผังไม่สำเร็จ ข้อมูลที่โหลดแล้วแสดงด้านล่าง ');
    const link=document.createElement('a');link.href=location.href;link.textContent='โหลดหน้าใหม่';notice.append(link);host.prepend(notice);
   }else{
    status.textContent=error.name==='AbortError'?'โหลดข้อมูลนานเกินไป กรุณาลองอีกครั้ง':'โหลดข้อมูลไม่สำเร็จ กรุณาตรวจสอบการเชื่อมต่อแล้วลองอีกครั้ง';
    retry.hidden=false;
   }
  }finally{clearTimeout(slow);clearTimeout(timeout);running=false;host.setAttribute('aria-busy','false');}
 }
 retry.addEventListener('click',load);
 // Allow the skeleton to paint before requesting expensive dashboard data.
 requestAnimationFrame(()=>setTimeout(load,0));
})();
