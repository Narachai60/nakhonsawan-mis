(() => {
 'use strict';
 const root=document.getElementById('hospitalFlow');if(!root||root.dataset.ready)return;root.dataset.ready='1';
 const core=window.HospitalFlowCore,$=id=>document.getElementById(id),set=(id,value)=>$(id).textContent=value;
 const number=value=>value==null?'—':Number(value).toLocaleString('th-TH',{maximumFractionDigits:1});
 const time=value=>value==null?'—':new Date(value*1000).toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Bangkok'});
 const avatarLabel=profile=>({male:'ชาย',female:'หญิง'}[profile?.sex]||'ไม่ระบุเพศ')+' · '+({child:'เด็ก',adult:'วัยทำงาน',senior:'ผู้สูงอายุ'}[profile?.age_group]||'ไม่ระบุช่วงวัย');
 let data=null,current=null,map=null,selected=null,mode='live',request=null,poll=null,play=null,paused=false,lastAt=null,clinicalRequest=null,clinicalId=null;
 function filters(){return{department:$('hfDepartment').value,role:$('hfRole').value,staff:mode==='replay'?$('hfStaff').value:''};}
 function stopPlay(){clearInterval(play);play=null;set('hfPlay','▶ เล่น Replay');}
 function stopPoll(){clearTimeout(poll);poll=null;}
 function createMap(){
  try{map=window.MisDepartment3D.create($('hfStage'),{zoneMode:true,onSelect:visit=>select(visit.id),onError:()=>{$('hfMapError').hidden=false;}});map.setPaused(paused);}
  catch(error){$('hfMapError').hidden=false;map=null;}
 }
 function resetMap(){map?.destroy();map=null;createMap();}
 function options(){
  const prev=$('hfDepartment').value;const entries=Object.entries(data.departments).filter(([code])=>data.visits.some(v=>v.main_dep===code));
  $('hfDepartment').replaceChildren(new Option('ทุกแผนกที่นับเข้า',''));for(const [code,name]of entries)$('hfDepartment').add(new Option(name,code));$('hfDepartment').value=entries.some(([c])=>c===prev)?prev:'';
  staffOptions();
 }
 function staffOptions(){const select=$('hfStaff'),prev=select.value,role=$('hfRole').value;select.replaceChildren(new Option('ทุกรหัส',''));const codes=[...new Set((data?.visits||[]).flatMap(v=>v.staff?.[role]||[]))].sort();codes.forEach(code=>select.add(new Option(code,code)));select.value=codes.includes(prev)?prev:'';}
 async function load(){
  request?.abort();const controller=new AbortController();request=controller;stopPoll();$('hfRetry').hidden=true;
  set('hfStatus',data?'กำลังปรับข้อมูลล่าสุด…':'กำลังอ่านข้อมูลจาก HOSxP…');const timeout=setTimeout(()=>controller.abort(),60000);
  try{
   const url=new URL(root.dataset.url,location.href);url.searchParams.set('mode',mode);
   const response=await fetch(url,{cache:'no-store',credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});
   if(!response.ok||response.redirected)throw Error('load');const payload=await response.json();
   if(!payload.ok||!Array.isArray(payload.visits)||!payload.config?.zones)throw Error('payload');if(request!==controller)return;
   const newDay=data&&data.date!==payload.date;data=payload;if(newDay){selected=null;resetMap();}
   options();$('hfConfig').textContent='OPD · หอผู้ป่วยใน · HOME WARD · '+(data.config.reviewed?'ผังโซนตรวจสอบแล้ว':'ผังโซนตั้งค่าอัตโนมัติ รอตรวจสอบ');
   const bands=data.config.avatar_age_bands;
   set('hfAvatarLegend','ตัวละครหญิง/ชาย · '+(bands?'เด็ก ≤'+bands.child_max_age+' ปี · วัยทำงาน '+(bands.child_max_age+1)+'–'+(bands.senior_min_age-1)+' ปี · ผู้สูงอายุ '+bands.senior_min_age+' ปีขึ้นไป':'แยกตามช่วงวัย')+' · ข้อมูลไม่ครบแสดงไม่ระบุ · ลักษณะเป็นภาพแทน ไม่ใช่รูปลักษณ์จริง');
   $('hfTimeline').min=Math.min(data.snapshot_at,...data.visits.map(v=>v.opened));$('hfTimeline').max=data.snapshot_at;
   if(mode==='live'||!$('hfTimeline').value||Number($('hfTimeline').value)<Number($('hfTimeline').min))$('hfTimeline').value=data.snapshot_at;
   render(mode==='live'?data.snapshot_at:Number($('hfTimeline').value));
   if(mode==='live'&&selected&&$('hfClinical').open&&!clinicalRequest)loadClinical();
   $('hfStatus').parentElement.classList.remove('is-error');
   set('hfStatus','ข้อมูล ณ '+time(data.snapshot_at)+' · '+(mode==='live'?'อัปเดตทุก 30 วินาที':'Replay จากเวลาที่บันทึกวันนี้')+(data.warnings.length?' · '+data.warnings.join(' · '):'')+(data.invalid_visit_count?' · ไม่มีเวลาเปิด Visit '+data.invalid_visit_count+' ราย':''));
  }catch(error){if(request===controller){$('hfStatus').parentElement.classList.add('is-error');set('hfStatus',data?'อัปเดตไม่สำเร็จ · กำลังแสดงข้อมูลเดิม ณ '+time(data.snapshot_at):'ยังอ่านข้อมูลไม่ได้ กรุณาลองใหม่');$('hfRetry').hidden=false;}}
  finally{clearTimeout(timeout);if(request===controller){request=null;if(mode==='live'&&!document.hidden)poll=setTimeout(load,30000);}}
 }
 function render(at){
  if(!data)return;current=core.snapshot(data,at,filters(),mode==='replay');
  set('hfActive',number(current.active));set('hfWait',number(current.median_wait));set('hfDensity',number(current.ratio*100)+'%');set('hfDensityLabel',current.density.label);set('hfReturned',number(current.returned));set('hfPCU',number(current.pcu));set('hfSatellite',number(current.satellite));set('hfEstimated','ออกโดยประมาณ '+number(current.estimated)+' Visit');
  set('hfClock',time(at)+' น.');set('hfReplayClock',time(at));set('hfDate',new Date(at*1000).toLocaleDateString('th-TH',{day:'numeric',month:'short',year:'numeric',timeZone:'Asia/Bangkok'}));
  const items=current.zones.map(z=>({code:z.code,name:z.name,count:z.count,capacity:z.capacity,avg_wait_minutes:z.median_wait,densityLevel:z.level}));
  const visits=current.states.map(s=>({id:s.id,queue_no:s.queue_no,appearance:s.source.appearance,department_code:s.exit?'046':data.config.zones[s.zone].code,department_name:s.exit?'กลับบ้าน':data.config.zones[s.zone].name,status:s.exit?'returned_home':s.wait!==null?'waiting':'in_service'}));
  const inpatient=data.inpatient;
  set('hfInpatients',mode==='live'&&inpatient?.available?number(inpatient.summary.patients):'—');
  set('hfHomeWard',mode==='live'&&inpatient?.available?number(inpatient.home_ward?.patients):'—');
  $('hfWardZones').replaceChildren();
  if(mode==='live'&&inpatient?.available){
   const summary=inpatient.summary;
   set('hfWardStatus','ผู้ป่วยใน รพ. '+number(summary.patients)+' ราย · เตียงหลัก '+number(summary.beds)+' เตียง (ใช้อยู่ '+number(summary.occupied)+') · เตียงแทรก T '+number(summary.supplemental_beds)+' เตียง (ใช้อยู่ '+number(summary.supplemental_occupied)+') · HOME WARD '+number(inpatient.home_ward?.patients)+' ราย'+(summary.unassigned?' · ยังระบุตำแหน่งเตียงตามเกณฑ์ไม่ได้ '+number(summary.unassigned)+' ราย':'')+(inpatient.warnings.length?' · '+inpatient.warnings.join(' · '):''));
   for(const ward of inpatient.wards){
    items.push({code:ward.code,name:ward.name,kind:'ward',count:ward.patients,capacity:ward.beds.length,bed_inventory:ward.beds,occupied:ward.occupied,waiting_patients:0,avg_wait_minutes:null,densityLevel:'low'});
    const button=document.createElement('button');button.type='button';button.className='hf-zone hf-ward-zone';const name=document.createElement('strong'),counts=document.createElement('small');name.textContent=ward.name;counts.textContent='ในห้อง '+ward.beds.filter(b=>!b.outside).length+' เตียง · มีผู้ป่วย '+number(ward.occupied)+' เตียง'+(ward.waiting_points?' · รอรับนอกห้อง '+number(ward.waiting_patients)+' ราย':'');button.append(name,counts);button.onclick=()=>map?.focus(ward.code);$('hfWardZones').append(button);
   }
   for(const patient of inpatient.patients){if(patient.bed_id)visits.push({...patient,queue_no:null,status:'inpatient',department_code:patient.ward_code});}
   // A verified admission keeps its existing OPD avatar while it walks into the assigned ward bed.
   const inpatientIds=new Set(inpatient.patients.map(p=>p.id));for(let i=visits.length-1;i>=0;i--)if(visits[i].status!=='inpatient'&&inpatientIds.has(visits[i].id))visits.splice(i,1);
  }else set('hfWardStatus',mode==='replay'?'หอผู้ป่วยในแสดงเฉพาะข้อมูลปัจจุบัน ไม่ใช้เตียงปัจจุบันแทนประวัติ Replay':inpatient?.message||'ยังไม่มีข้อมูลเตียงจากต้นทาง');
  if(lastAt!==null&&at<lastAt)resetMap();lastAt=at;
  if(!map&&$('hfStage').childElementCount===0)createMap();map?.update(items,visits);
  $('hfZones').replaceChildren();for(const zone of current.zones){
   const button=document.createElement('button');button.type='button';button.className='hf-zone';const line=document.createElement('span'),name=document.createElement('strong'),meta=document.createElement('small');name.textContent=zone.name;meta.textContent=zone.count+'/'+zone.capacity+(zone.id==='er'?'': ' · รอ '+number(zone.median_wait)+' น.');line.append(name,meta);
   const meter=document.createElement('span');meter.className='hf-meter';const bar=document.createElement('i');meter.style.setProperty('--zone-color',zone.level==='low'?'#39a365':zone.level==='medium'?'#c58a06':'#dc5b56');meter.style.setProperty('--zone-pct',Math.min(100,zone.ratio*100)+'%');meter.append(bar);button.append(line,meter);
   if(zone.id==='lab'){const extra=document.createElement('em');const pending=current.states.flatMap(s=>s.source.labs).filter(l=>l.order<=at&&(l.report==null||l.report>at));const allCounts=pending.every(l=>l.items!==null);extra.textContent=allCounts?'รอผล '+pending.reduce((n,l)=>n+l.items,0)+' รายการ ('+pending.length+' ใบสั่ง)':'รอผล '+pending.length+' ใบสั่ง · จำนวนรายการไม่ครบ';button.append(extra);}
   button.addEventListener('click',()=>map?.focus(zone.code));$('hfZones').append(button);
  }
  $('hfPicker').replaceChildren(new Option('คลิกคนในผัง หรือเลือกเลขคิว',''));for(const s of current.states.filter(s=>!s.exit))$('hfPicker').add(new Option((s.queue_no!==null?'คิว '+s.queue_no:'ไม่แสดง/ไม่มีเลขคิว')+' · '+data.config.zones[s.zone].name,s.id));
  if(mode==='live'&&inpatient?.available)for(const patient of inpatient.patients.filter(p=>p.bed_id))$('hfPicker').add(new Option('เตียง '+patient.bed_label+' · '+patient.ward_name,patient.id));
  if(selected&&(inpatientPatient(selected)||current.states.some(s=>s.id===selected))){showPatient();$('hfPicker').value=selected;}else if(selected)closePatient();
  if(!$('hfReport').hidden)renderReport();
 }
 function select(id){selected=id;showPatient(true);$('hfPicker').value=id;map?.highlightVisit(id,true);}
 function inpatientPatient(id){return mode==='live'?data?.inpatient?.patients?.find(p=>p.id===id&&p.bed_id):null;}
 function closePatient(){selected=null;clinicalId=null;clinicalRequest?.abort();clinicalRequest=null;$('hfPatient').hidden=true;$('hfWardPatient').hidden=true;map?.highlightVisit(null,false);$('hfPicker').value='';}
 function showPatient(focus=false){
  const inpatient=inpatientPatient(selected);$('hfWardPatient').hidden=!inpatient;
  if(inpatient){$('hfPatient').hidden=true;clinicalRequest?.abort();clinicalRequest=null;clinicalId=null;
   set('hfWardPatientTitle',inpatient.ward_name);set('hfWardPatientBed','เตียง '+inpatient.bed_label+(inpatient.room_number?' · ห้อง '+inpatient.room_number:''));set('hfWardPatientAppearance',avatarLabel(inpatient.appearance));set('hfWardPatientState',inpatient.outside?'อยู่จุดรอรับนอกห้อง':'อยู่เตียงในหอผู้ป่วย');set('hfWardPatientTime',inpatient.admitted_at?'รับไว้เมื่อ '+new Date(inpatient.admitted_at*1000).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'ไม่มีเวลารับไว้ที่ยืนยันได้');map?.highlightVisit(selected);
   if(focus){$('hfWardPatientTitle').focus({preventScroll:true});$('hfWardPatient').scrollIntoView({block:'nearest',behavior:'smooth'});}return;
  }
  const s=current?.states.find(v=>v.id===selected);if(!s)return;const v=s.source;$('hfPatient').hidden=false;
  set('hfQueueBadge',s.queue_no!==null?s.queue_no:'—');set('hfPatientTitle',s.exit?'กลับบ้าน':data.config.zones[s.zone].name);set('hfPatientStatus',s.label);
  set('hfPatientAppearance',avatarLabel(v.appearance));
  const elapsed=(s.exit?s.exit.time:current.at);set('hfPatientTime','อยู่ใน รพ. '+number(elapsed!==null?(elapsed-v.opened)/60:null)+' นาที · เปิดบัตร '+time(v.opened));set('hfPatientWait',s.zone==='er'||s.zone==='dental'?'ไม่แยกเวลารอของโซนนี้':s.wait!==null?'รอจากบันทึก '+number(s.wait)+' นาที':'ไม่มีช่วงรอที่กำลังนับ');set('hfExitReason',s.exit?s.exit.reason+' · '+(s.exit.confidence==='estimated'?'เวลาประมาณ ไม่นับเป็นเวลาจบในรายงาน':'มีหลักฐานในระบบ'):'');
  const journey=core.journey(v,current.at,data.config,s);
  $('hfFlowNote').hidden=!journey.notes.length;set('hfFlowNote',journey.notes.join(' · '));
  $('hfJourneyPath').replaceChildren();for(const event of journey.path){const chip=document.createElement('span'),name=document.createElement('strong'),clock=document.createElement('small');name.textContent=event.department_name;clock.textContent=time(event.at);chip.append(name,clock);$('hfJourneyPath').append(chip);}
  $('hfSteps').replaceChildren();for(const step of journey.steps){const item=document.createElement('li');item.textContent=step.label;const clock=document.createElement('span'),note=document.createElement('small');clock.textContent=time(step.at);note.textContent=step.note;if(step.current){item.className='is-current';item.setAttribute('aria-current','step');}else if(step.complete)item.className='is-done';else if(step.at!==null)item.className='is-recorded';item.append(clock,note);$('hfSteps').append(item);}
  $('hfHistoryRows').replaceChildren();for(const event of journey.history){const item=document.createElement('li'),clock=document.createElement('strong'),description=document.createElement('span'),source=document.createElement('small');clock.textContent=time(event.at);description.textContent=event.department_name+' · '+event.label;source.textContent=event.source;item.append(clock,description,source);$('hfHistoryRows').append(item);}
  map?.highlightVisit(selected);if(focus){$('hfPatientTitle').focus({preventScroll:true});$('hfPatient').scrollIntoView({block:'nearest',behavior:'smooth'});}
  $('hfClinical').hidden=mode==='replay';if(clinicalId!==selected){clinicalRequest?.abort();clinicalRequest=null;clinicalId=null;$('hfVitals').replaceChildren();set('hfClinicalText','เปิดส่วนนี้เพื่ออ่านค่าคัดกรองล่าสุดของ Visit');if($('hfClinical').open&&mode==='live')loadClinical();}
 }
 async function loadClinical(){
  if(!selected||mode!=='live'||inpatientPatient(selected))return;clinicalRequest?.abort();const id=selected,controller=new AbortController();clinicalRequest=controller;clinicalId=id;set('hfClinicalText','กำลังอ่านค่าคัดกรอง…');$('hfClinicalRetry').hidden=true;const timeout=setTimeout(()=>controller.abort(),20000);
  try{const r=await fetch(root.dataset.detailsUrl.replace('__VISIT__',encodeURIComponent(id)),{credentials:'same-origin',cache:'no-store',signal:controller.signal});if(!r.ok)throw Error('details');const p=await r.json();if(!p.ok||p.id!==id)throw Error('details');if(selected!==id||clinicalRequest!==controller)return;const d=p.patient;$('hfVitals').replaceChildren();if(d.vital_status==='redacted'){set('hfClinicalText','เพศ '+(d.sex||'ไม่ระบุ')+' · กลุ่มอายุ '+(d.age_group||'ไม่ระบุ')+' · '+(d.bmi_note||'สงวนข้อมูลสัญญาณชีพรายบุคคลตามนโยบาย PDPA'));return;}set('hfClinicalText','เพศ '+d.sex+' · อายุ '+(d.age_years??'—')+' ปี · '+(d.vital_status==='available'?'ค่าคัดกรองล่าสุดตามบันทึก':'ข้อมูลคัดกรองไม่ครบ')+' · '+d.bmi_note);for(const [key,label,unit]of [['weight','น้ำหนัก','กก.'],['height','ส่วนสูง','ซม.'],['bmi','BMI','กก./ม²'],['systolic','ความดันตัวบน','mmHg'],['diastolic','ความดันตัวล่าง','mmHg'],['pulse','ชีพจร','ครั้ง/นาที'],['temperature','อุณหภูมิ','°C'],['respiratory_rate','หายใจ','ครั้ง/นาที']]){const cell=document.createElement('div'),dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=label;dd.textContent=number(d.vitals[key])+' '+unit+(key==='bmi'?' · '+(d.bmi_level||'ไม่แปลระดับ'):'');cell.append(dt,dd);$('hfVitals').append(cell);}}
  catch(error){if(selected===id&&clinicalRequest===controller){set('hfClinicalText','ยังอ่านค่าคัดกรองไม่ได้');$('hfClinicalRetry').hidden=false;}}finally{clearTimeout(timeout);if(clinicalRequest===controller)clinicalRequest=null;}
 }
 function renderReport(){
  if(!data)return;const report=core.report(data,filters()),summary=report.summary;set('hfReportScope','วันที่ '+data.date+' · '+($('hfDepartment').selectedOptions[0]?.textContent||'ทุกแผนก')+' · ข้อมูลถึง '+time(data.snapshot_at)+' · รายงานทั้งวันที่มีข้อมูล ไม่ใช่เฉพาะตำแหน่งแถบ Replay');set('hfReportMissing','ตัวอย่าง OPD '+summary.visits+' Visit · ไม่มีเวลาจบการรอ '+summary.incomplete+' Visit · เวลาออกเป็นการประมาณ '+summary.estimated_exit+' Visit (ไม่ใช้คำนวณระยะเวลาอยู่ รพ.)');
  $('hfReportStats').replaceChildren();for(const [key,label]of [['screening','รอซักประวัติ'],['doctor','รอพบแพทย์'],['pharmacy','รอรับยา'],['hospital','อยู่ รพ.']]){const stat=summary[key],box=document.createElement('div'),heading=document.createElement('span'),value=document.createElement('strong'),note=document.createElement('small');heading.textContent=label;value.textContent=number(stat.mean)+' นาที';note.textContent='n='+stat.count+' · เกิน '+stat.target+' น. '+number(stat.over_percent)+'%';box.append(heading,value,note);$('hfReportStats').append(box);}
  $('hfReportRows').replaceChildren();const append=(label,row)=>{const tr=document.createElement('tr');[label,row.visits,number(row.screening.mean),number(row.doctor.mean),number(row.pharmacy.mean),number(row.total.mean),number(row.total.median),number(row.total.p90),row.incomplete].forEach(value=>{const td=document.createElement('td');td.textContent=value;tr.append(td);});$('hfReportRows').append(tr);};append('รวมตามตัวกรอง',summary);report.departments.forEach(row=>append(row.name,row));const role=$('hfRole').value;report.staff[role].forEach(row=>append($('hfRole').selectedOptions[0].textContent+' · '+row.code,row));
 }
 $('hfRetry').onclick=load;$('hfDepartment').onchange=()=>{if(!data)return;selected=null;closePatient();resetMap();render(mode==='live'?data.snapshot_at:Number($('hfTimeline').value));};
 $('hfMode').onclick=async()=>{stopPlay();stopPoll();request?.abort();mode=mode==='live'?'replay':'live';set('hfMode',mode==='live'?'◀ ย้อนดูวันนี้ (Replay)':'● กลับหน้าสด');$('hfReplay').hidden=mode==='live';$('hfReport').hidden=true;set('hfReportToggle','รายงานเวลารอ');$('hfReportToggle').setAttribute('aria-expanded','false');closePatient();resetMap();lastAt=null;data=null;current=null;for(const id of ['hfActive','hfWait','hfDensity','hfReturned','hfPCU','hfSatellite','hfInpatients','hfHomeWard'])set(id,'—');$('hfZones').replaceChildren();$('hfWardZones').replaceChildren();set('hfWardStatus','กำลังอ่านข้อมูล…');$('hfPicker').replaceChildren(new Option('กำลังอ่าน Visit',''));await load();};
 $('hfTimeline').oninput=()=>{stopPlay();render(Number($('hfTimeline').value));};$('hfPlay').onclick=()=>{if(play){stopPlay();return;}if(!data)return;if(Number($('hfTimeline').value)>=data.snapshot_at)$('hfTimeline').value=$('hfTimeline').min;set('hfPlay','Ⅱ หยุด Replay');play=setInterval(()=>{const next=Math.min(data.snapshot_at,Number($('hfTimeline').value)+Number($('hfSpeed').value));$('hfTimeline').value=next;render(next);if(next>=data.snapshot_at)stopPlay();},1000);};
 $('hfRole').onchange=()=>{staffOptions();if(data)render(Number($('hfTimeline').value));};$('hfStaff').onchange=()=>{closePatient();resetMap();if(data)render(Number($('hfTimeline').value));};
 $('hfReportToggle').onclick=()=>{if(!data)return;$('hfReport').hidden=!$('hfReport').hidden;$('hfReportToggle').setAttribute('aria-expanded',String(!$('hfReport').hidden));if(!$('hfReport').hidden)renderReport();};
 $('hfMethodToggle').onclick=()=>{$('hfMethod').open=!$('hfMethod').open;$('hfMethodToggle').setAttribute('aria-expanded',String($('hfMethod').open));if($('hfMethod').open)$('hfMethod').scrollIntoView({block:'nearest'});};
 $('hfPrint').onclick=()=>{document.getElementById('hfPrintRoot')?.remove();const copy=$('hfReport').cloneNode(true);copy.id='hfPrintRoot';copy.hidden=false;copy.querySelector('button')?.remove();document.body.append(copy);document.body.classList.add('hf-print');window.print();};window.addEventListener('afterprint',()=>{document.body.classList.remove('hf-print');document.getElementById('hfPrintRoot')?.remove();});
 $('hfZoomIn').onclick=()=>map?.zoom(1.25);$('hfZoomOut').onclick=()=>map?.zoom(.8);$('hfFit').onclick=()=>map?.fit();$('hfMotion').onclick=()=>{paused=!paused;map?.setPaused(paused);$('hfMotion').setAttribute('aria-pressed',String(paused));set('hfMotion',paused?'▶':'Ⅱ');};
 $('hfPicker').onchange=()=>{$('hfPicker').value?select($('hfPicker').value):closePatient();};$('hfClose').onclick=closePatient;$('hfFollow').onclick=()=>map?.highlightVisit(selected,true);$('hfClinical').ontoggle=()=>{if($('hfClinical').open&&clinicalId!==selected)loadClinical();};$('hfClinicalRetry').onclick=loadClinical;
 $('hfWardClose').onclick=closePatient;$('hfWardFollow').onclick=()=>map?.highlightVisit(selected,true);
 document.addEventListener('visibilitychange',()=>{if(document.hidden){stopPoll();stopPlay();}else if(mode==='live')load();});window.addEventListener('pagehide',()=>{stopPoll();stopPlay();request?.abort();clinicalRequest?.abort();});window.addEventListener('pageshow',e=>{if(e.persisted&&mode==='live')load();});
 createMap();load();
})();
