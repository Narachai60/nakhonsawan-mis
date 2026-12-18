(() => {
 'use strict';
 const stages=[['registration','ลงทะเบียน'],['lab','แล็บ'],['screening','ซักประวัติ'],['doctor','พบแพทย์'],['pharmacy','รับยา'],['home','กลับบ้าน']];
 const defaults={registration:['006'],lab:['003'],screening:['031'],doctor:['009'],pharmacy:['010'],home:['046']};
 const names={registration:/เวชระเบียน|ลงทะเบียน/,lab:/แล็บ|แลบ|ห้องปฏิบัติการ|เจาะเลือด|^lab$/i,screening:/ซักประวัติ|คัดกรอง/,doctor:/^ห้องตรวจ$/,pharmacy:/เภสัช|ห้องยา|รับยา/,home:/กลับบ้าน/};
 let selected=null,request=null,lastLoad=0,patient=null;
 const el=id=>document.getElementById(id),text=(id,s)=>{const e=el(id);if(e)e.textContent=s;};
 const clock=value=>{const d=new Date(value);return value&&Number.isFinite(+d)?d.toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Bangkok'}):'—';};
 const minutes=value=>value!=null&&Number.isFinite(Number(value))?Number(value).toLocaleString('th-TH',{maximumFractionDigits:1})+' นาที':'ไม่มีข้อมูล';
 function stageOf(code,name,config){return stages.find(([key])=>(config[key]||defaults[key]).includes(code)||names[key].test(name||''))?.[0]||null;}
 function renderJourney(visit,snapshot){
  const config=snapshot?.stage_departments||{},current=stageOf(visit.department_code,visit.department_name,config);
  const status={waiting:'รอเรียกคิว',in_service:'กำลังรับบริการ',completed:'จบบริการที่ห้องนี้',returned_home:'กลับบ้าน',at_department:'อยู่ที่จุดบริการ · ยังไม่มีรายการคิวตรงห้อง',unknown:'ยังยืนยันสถานะคิวไม่ได้'};
  if(current==='lab'&&visit.status==='waiting')status.waiting='รอเจาะเลือด/ส่งตรวจ';
  if(current==='lab')text('visitCurrentRoom','ห้องแล็บ · '+visit.department_name);
  text('visitStatus',status[visit.status]||status.unknown);
  const list=el('visitJourney');if(!list)return;list.replaceChildren();
  for(const [key,label]of stages){
   const queues=(visit.queue_entries||[]).filter(q=>stageOf(q.department_code,q.department_name,config)===key);
   const latest=queues[queues.length-1];
   const events=(visit.events||[]).filter(e=>stageOf(e.department_code,e.department_name,config)===key);
   const entry=document.createElement('li'),title=document.createElement('strong'),detail=document.createElement('span');
   title.textContent=label;
   if(key===current){entry.className='is-current';entry.setAttribute('aria-current','step');}
   if(latest){
    if(latest.finished_at&&key!==current)entry.className='is-done';
    detail.textContent=`เข้าคิว ${clock(latest.queued_at)} · เริ่ม ${clock(latest.accepted_at)} · เสร็จ ${clock(latest.finished_at)}`;
   }else if(key==='registration'&&visit.opened_at){detail.textContent='เปิด Visit '+clock(visit.opened_at);if(key!==current)entry.className='is-recorded';}
   else if(events.length){detail.textContent='บันทึกเวลา '+events.map(e=>clock(e.recorded_at)).join(', ')+' · ยังไม่ยืนยันเวลาเริ่ม/จบ';entry.classList.add('is-recorded');}
   else detail.textContent=key===current?'อยู่จุดนี้ · ไม่มีเวลาคิว':'ไม่มีบันทึก';
   if(key===current)title.textContent+=' · ตอนนี้';
   entry.append(title,detail);list.append(entry);
  }
  text('visitJourneyNote','แถบแสดงหมวดบริการ ไม่ใช่ลำดับที่ทุก Visit ต้องผ่าน · ประวัติด้านล่างเรียงตามเวลาจริง');
  let end=snapshot?.snapshot_at;
  if(visit.status==='returned_home'){
   const homes=(visit.queue_entries||[]).filter(q=>stageOf(q.department_code,q.department_name,config)==='home');
   end=homes[homes.length-1]?.queued_at||null;
  }
  const elapsed=visit.opened_at&&end?(Date.parse(end)-Date.parse(visit.opened_at))/60000:null;
  text('visitHospitalMinutes',minutes(elapsed!==null&&elapsed>=0?elapsed:null));
  text('visitPointMinutes',minutes(visit.status==='waiting'?visit.waiting_minutes:visit.wait_minutes));
 }
 function renderPatient(data){
  patient=data;
  if(data&&data.vital_status==='redacted'){
   text('visitDemographics',`เพศ ${data.sex||'ไม่ระบุ'} · กลุ่มอายุ ${data.age_group||'ไม่ระบุ'}`);
   ['visitWeight','visitHeight','visitBMI','visitBMILevel','visitBP','visitPulse','visitTemperature','visitRespiratoryRate'].forEach(id=>text(id,'สงวนตาม PDPA'));
   text('visitBMINote',data.bmi_note||'สงวนข้อมูลสัญญาณชีพรายบุคคลตามนโยบาย PDPA');
   text('visitClinicalStatus','สงวนข้อมูลสัญญาณชีพรายบุคคลตามนโยบาย PDPA');
   return;
  }
  text('visitDemographics',data?`เพศ ${data.sex||'ไม่ระบุ'} · อายุ ${data.age_years==null?'ไม่ทราบ':data.age_years+' ปี'}`:'กำลังโหลดเพศและอายุ…');
  const v=data?.vitals||{};
  const value=(n,unit)=>n==null?'ไม่มีข้อมูล':Number(n).toLocaleString('th-TH',{maximumFractionDigits:2})+' '+unit;
  text('visitWeight',value(v.weight,'กก.'));text('visitHeight',value(v.height,'ซม.'));text('visitBMI',value(v.bmi,'กก./ม²'));
  text('visitBMILevel',data?.bmi_level||'ยังไม่แปลระดับ');
  text('visitBMINote',data?(data.bmi_note||'')+(data.bmi_source==='calculated'?' · คำนวณจากน้ำหนักและส่วนสูง':''):'');
  text('visitBP',v.systolic==null&&v.diastolic==null?'ไม่มีข้อมูล':`${v.systolic??'—'}/${v.diastolic??'—'} mmHg`);
  text('visitPulse',value(v.pulse,'ครั้ง/นาที'));text('visitTemperature',value(v.temperature,'°C'));text('visitRespiratoryRate',value(v.respiratory_rate,'ครั้ง/นาที'));
  const messages={available:'ข้อมูลคัดกรองของ Visit นี้ · ค่าที่ไม่ได้บันทึกแสดงว่าไม่มีข้อมูล',not_recorded:'ยังไม่มีบันทึกการคัดกรองของ Visit นี้',unavailable:'ยังอ่านข้อมูลคัดกรองไม่ได้ หรือไม่มีตาราง/คอลัมน์ที่กำหนด',multiple_records:'พบหลายบันทึกคัดกรอง ยังไม่เลือกชุดค่าจนกว่าจะยืนยันลำดับบันทึก'};
  text('visitClinicalStatus',data?(messages[data.vital_status]||messages.unavailable)+(data.screen_updated_at?' · บันทึกปรับปรุงล่าสุด '+data.screen_updated_at:''):'กำลังโหลดข้อมูลคัดกรอง…');
 }
 async function loadPatient(visit,force=false){
  if(!force&&selected===visit.id&&(request||Date.now()-lastLoad<30000))return;
  request?.abort();const controller=new AbortController();request=controller;
  const timeout=setTimeout(()=>controller.abort(),20000);const id=visit.id;lastLoad=Date.now();
  el('visitClinicalRetry').hidden=true;
  try{
   const url=el('visitDetail').dataset.detailsUrl.replace('__VISIT__',encodeURIComponent(id));
   const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
   if(!response.ok||response.redirected)throw Error('details');const payload=await response.json();
   if(!payload.ok||payload.id!==id||!payload.patient)throw Error('details');
   if(selected===id&&request===controller)renderPatient(payload.patient);
  }catch(error){if(selected===id&&request===controller){text('visitClinicalStatus','โหลดข้อมูลคัดกรองไม่สำเร็จ');if(!patient)text('visitDemographics','ยังโหลดเพศและอายุไม่ได้');el('visitClinicalRetry').hidden=false;}}
  finally{clearTimeout(timeout);if(request===controller)request=null;}
 }
 window.MisVisitDetails={
  show(visit,snapshot){
   const changed=selected!==visit.id;
   if(changed){request?.abort();request=null;selected=visit.id;lastLoad=0;renderPatient(null);}
   renderJourney(visit,snapshot);loadPatient(visit);
   el('visitClinicalRetry').onclick=()=>loadPatient(visit,true);
  },
  close(){selected=null;request?.abort();request=null;lastLoad=0;patient=null;},
 };
})();
