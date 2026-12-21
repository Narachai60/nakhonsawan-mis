(function(root,factory){const core=factory();if(typeof module==='object'&&module.exports)module.exports=core;else root.HospitalFlowCore=core;})(typeof window!=='undefined'?window:globalThis,function(){
 'use strict';
 const labels={registration:'ลงทะเบียน',screen_wait:'รอซักประวัติ',screening:'กำลังซักประวัติ',doctor_wait:'รอพบแพทย์',doctor:'พบแพทย์',pharmacy_wait:'รอรับยา',pharmacy:'กำลังรับยา',lab:'รอเจาะเลือด/ส่งตรวจ',er:'อยู่ห้องฉุกเฉิน',dental:'อยู่ห้องฟัน',home:'กลับบ้านแล้ว'};
 const known=(value,at)=>Number.isFinite(value)&&value<=at;
 const minute=(start,end)=>Number.isFinite(start)&&Number.isFinite(end)&&end>=start?(end-start)/60:null;
 function median(values){if(!values.length)return null;const a=[...values].sort((a,b)=>a-b),i=Math.floor(a.length/2);return a.length%2?a[i]:(a[i-1]+a[i])/2;}
 function stats(values){const a=values.filter(Number.isFinite).sort((a,b)=>a-b);if(!a.length)return {count:0,mean:null,median:null,p90:null};const p=(a.length-1)*.9,lo=Math.floor(p),hi=Math.ceil(p);return{count:a.length,mean:a.reduce((a,b)=>a+b,0)/a.length,median:median(a),p90:a[lo]+(a[hi]-a[lo])*(p-lo)};}
 function zoneFor(code,config){return Object.keys(config.zones).find(k=>config.zones[k].departments.includes(code))||null;}
 function observedEvents(v,at,config){
  const events=[];
  for(const e of v.service_events||[])if(known(e.at,at))events.push({...e,zone:zoneFor(e.department_code,config),kind:'recorded',label:'บันทึกจุดบริการ',source:'service_time.'+e.source,priority:0});
  for(const q of v.queues||[]){
   const base={zone:zoneFor(q.department_code,config),department_code:q.department_code,department_name:q.department_name,queue_no:q.queue_no,queue:q,source:'opd_dep_queue',priority:1};
   for(const [key,kind,label]of [['queued_at','queued','เข้าคิว'],['accepted_at','accepted','เริ่มบริการ'],['finished_at','finished','จบบริการ']])if(known(q[key],at))events.push({...base,at:q[key],kind,label});
  }
  return events.sort((a,b)=>a.at-b.at||a.priority-b.priority);
 }
 function state(v,at,snapshot,config,replay=false){
  if(!known(v.opened,at))return null;
  const t=Object.fromEntries(Object.entries(v.times||{}).map(([k,n])=>[k,known(n,at)?n:null]));
  const comp=v.completion||{};
  const dispensedAt=known(comp.dispensed_at,at)?comp.dispensed_at:(t.service16!==null?t.service16:null);
  const financeDoneAt=known(comp.finance_done_at,at)?comp.finance_done_at:null;
  const rxEntryAt=known(comp.rx_entry_at,at)?comp.rx_entry_at:null;
  const doctorDoneAt=known(comp.doctor_done_at,at)?comp.doctor_done_at:null;
  const screenAt=known(comp.screen_at,at)?comp.screen_at:null;
  const currentTime=known(v.cur_time,at)?v.cur_time:null;
  const curZone=(currentTime!==null||at>=snapshot)?zoneFor(v.cur_dep,config):null;
  const observed=observedEvents(v,at,config);
  const last=Math.max(v.opened,...['service4','service11','service5','service12','service6','service16','service7'].map(k=>t[k]??v.opened),dispensedAt??v.opened,financeDoneAt??v.opened,rxEntryAt??v.opened,doctorDoneAt??v.opened,screenAt??v.opened,currentTime??v.opened,...observed.map(e=>e.at));
  const done=(reason,confidence,time)=>({id:v.id,source:v,zone:'home',phase:'home',label:labels.home,queue_no:v.queue_no,wait:null,exit:{reason,confidence,time},last});
  if((v.cur_dep==='999'||v.cur_dep==='046')&&(currentTime!==null||at>=snapshot))return done('ส่งกลับบ้าน','confirmed',currentTime);
  if(v.rights_locked){
   const finalLast=Math.max(v.opened,...['service4','service11','service5','service12','service6','service16','service7'].map(k=>v.times?.[k]??v.opened),v.cur_time??v.opened,...observedEvents(v,snapshot,config).map(e=>e.at));
   const bulk=v.locked_at!==null&&v.locked_at-finalLast>3600;
   const exitTime=replay&&bulk?finalLast+600:v.locked_at;
   if((!replay&&at>=snapshot)||(exitTime!==null&&exitTime<=at)||(exitTime===null&&at>=snapshot))return done(replay&&bulk?'ปิดสิทธิเป็นชุด':'ปิดสิทธิครบทุกสิทธิ',replay&&bulk?'estimated':'confirmed',exitTime);
  }
  // Real-time HOSxP XE v4: Once medicine is dispensed (OPD-RX-DISPENSE / service7 / service16), patient is done.
  // Ignore late post-dispense UC/civil-servant batch finance clearing (> 5 min after dispense) so discharged patients never pile up at Finance.
  if(dispensedAt!==null){
   if(financeDoneAt!==null||curZone!=='finance'||at-dispensedAt>=300){
    return done('จ่ายยาเสร็จแล้ว','confirmed',dispensedAt);
   }
  }
  // Real-time HOSxP XE v4: Once Finance (OPD-FINANCE / service6(007) / rcpt_print) finishes clearing/collecting bill:
  // - If patient still has pending pharmacy (OPD-RX-ENTRY or cur_dep=010) and not yet dispensed -> move to Pharmacy wait.
  // - Otherwise (no pending medicine) -> mark done within 3 minutes instead of sticking in Finance for 60 minutes.
  const hasPendingRx=(rxEntryAt!==null||curZone==='pharmacy')&&dispensedAt===null;
  if(financeDoneAt!==null&&!hasPendingRx){
   if(at-financeDoneAt>=180)return done('ชำระเงิน/ปิดการเงินเสร็จ','confirmed',financeDoneAt);
  }
  const erEvents=v.er.filter(e=>known(e.at,at)),er=erEvents.at(-1);
  let phase='screen_wait',zone='screening',waitStart=v.opened,basis=null,customLabel=null;
  // Later recorded steps take precedence, so skipped steps do not trap a Visit.
  if(hasPendingRx){phase='pharmacy_wait';zone='pharmacy';waitStart=rxEntryAt??financeDoneAt??currentTime;basis='ovst_service_time';}
  else if(t.service6!==null&&financeDoneAt===null){phase='pharmacy';zone='pharmacy';waitStart=null;}
  else if(t.service12!==null||doctorDoneAt!==null){
   phase=curZone==='finance'?'finance':'pharmacy_wait';
   zone=curZone==='finance'?'finance':'pharmacy';
   waitStart=doctorDoneAt??t.service12;
  }
  else if(t.service5!==null&&rxEntryAt===null){phase='doctor';zone='doctor';waitStart=null;}
  else if(t.service11!==null||screenAt!==null){phase='doctor_wait';zone='doctor';waitStart=screenAt??t.service11;}
  else if(t.service4!==null){phase='screening';waitStart=null;}
  const special=curZone||zoneFor(v.main_dep,config);
  if(special==='dental'){phase='dental';zone='dental';waitStart=null;}
  if(special==='pharmacy'&&dispensedAt===null){phase='pharmacy_wait';zone='pharmacy';waitStart=rxEntryAt??currentTime??doctorDoneAt;}
  if(special==='finance'&&!hasPendingRx){
   if(financeDoneAt!==null){
    phase='finance';zone='finance';waitStart=null;customLabel='ปิดการเงินเสร็จ · กำลังออกจากจุดบริการ';
   }else{
    phase='finance';zone='finance';waitStart=currentTime??doctorDoneAt;customLabel='อยู่ห้องการเงิน · รอชำระเงิน/ตรวจสอบสิทธิ';
   }
  }
  if(at-v.opened<=300&&phase==='screen_wait'){phase='registration';zone='registration';waitStart=v.opened;}
  const latest=observed.filter(e=>e.zone).at(-1);
  const semanticAt=Math.max(v.opened,...['service4','service11','service5','service12','service6'].map(k=>t[k]??v.opened),screenAt??v.opened,doctorDoneAt??v.opened,rxEntryAt??v.opened,financeDoneAt??v.opened);
  if(latest&&(latest.at>semanticAt||(latest.priority>0&&latest.at===semanticAt))&&(zone!=='finance'||currentTime===null||latest.at>=currentTime)&&!(latest.zone==='finance'&&financeDoneAt!==null)){
   zone=latest.zone;phase='recorded';waitStart=null;basis=latest.source;customLabel='มีบันทึกที่'+config.zones[zone].name+' · ยังไม่ยืนยันสถานะย่อย';
   if(latest.kind==='queued'&&(latest.queue.status==='W'||known(latest.queue.accepted_at,snapshot)||known(latest.queue.finished_at,snapshot))){phase='queue_wait';waitStart=latest.at;customLabel='รอรับบริการตามคิว';}
   if(latest.kind==='accepted'){phase='queue_service';customLabel='กำลังรับบริการตามบันทึกคิว';}
   if(latest.kind==='finished'){customLabel='จบบริการจุดนี้ · ยังไม่มีบันทึกจุดถัดไป';}
  }
  const pendingLabs=v.labs.filter(l=>known(l.order,at)&&!known(l.receive,at)&&!known(l.report,at)&&at-l.order<=3600);
  if(pendingLabs.length&&doctorDoneAt===null&&rxEntryAt===null&&financeDoneAt===null){phase='lab';zone='lab';waitStart=Math.min(...pendingLabs.map(l=>l.order));customLabel=null;basis='lab_head';}
  if(er&&at-er.at<=(er.observe?180:20)*60){phase='er';zone='er';waitStart=null;customLabel=null;basis='er_regist';}
  // A department code alone does not provide a recorded ER entry time.
  if(special==='er'&&!er){phase='er';zone='er';waitStart=null;customLabel=null;}
  const erContext=!!er&&(special==='er'||phase==='er');
  const timeout=erContext?(er.observe?240:60):zone==='finance'?20:zone==='pharmacy'?30:90;
  if(at-last>timeout*60)return done('ไม่มีความเคลื่อนไหวเกินกำหนด','estimated',last+timeout*60);
  const isER=zone==='er';
  if(zone==='dental')waitStart=null;
  return {id:v.id,source:v,zone,phase,label:customLabel||labels[phase],basis,queue_no:isER?null:v.queue_no,wait:isER?null:minute(waitStart,at),wait_start:waitStart,exit:null,last};
 }
 function journey(v,at,config,current){
  const history=[{at:v.opened,zone:'registration',department_code:config.zones.registration.code,kind:'opened',label:'เปิดบัตร',source:'ovst',department_name:'ลงทะเบียน',complete:true}].filter(e=>known(e.at,at));
  history.push(...observedEvents(v,at,config).map(e=>({...e,complete:e.kind==='finished'})));
  for(const [field,zone,label,complete]of [['service4','screening','เริ่มซักประวัติ',false],['service11','screening','ซักประวัติเสร็จ',true],['service5','doctor','เริ่มพบแพทย์',false],['service12','doctor','พบแพทย์เสร็จ',true],['service6','pharmacy','ห้องยารับใบสั่ง',false],['service16','pharmacy','จ่ายยาเสร็จ',true]]){
   if(known(v.times[field],at))history.push({at:v.times[field],zone,label,complete,kind:'service',source:'service_time.'+field,department_code:config.zones[zone].code,department_name:config.zones[zone].name});
  }
  for(const lab of v.labs)for(const [field,label,complete]of [['order','สั่งแล็บ',false],['receive','รับสิ่งส่งตรวจ',false],['report','รายงานผลแล็บ',true]])if(known(lab[field],at))history.push({at:lab[field],zone:'lab',label,complete,kind:'lab',source:'lab_head',department_code:config.zones.lab.code,department_name:config.zones.lab.name});
  if(known(current?.exit?.time,at))history.push({at:current.exit.time,zone:'home',label:current.exit.confidence==='estimated'?'เวลาออกโดยประมาณ':'กลับบ้าน',complete:current.exit.confidence!=='estimated',kind:'home',source:current.exit.reason,department_name:'กลับบ้าน'});
  history.sort((a,b)=>a.at-b.at);
  const unique=history.filter((e,i,list)=>!(e.kind==='recorded'&&list.some(p=>p.kind==='service'&&p.at===e.at&&p.source===e.source))&&!list.slice(0,i).some(p=>p.at===e.at&&p.source===e.source&&p.department_code===e.department_code&&p.zone===e.zone&&p.kind===e.kind));
  const steps=[['registration','ลงทะเบียน'],['lab','แล็บ'],['screening','ซักประวัติ'],['doctor','พบแพทย์'],...(config.zones.finance?[['finance','การเงิน']]:[]),['pharmacy','รับยา'],['home','กลับบ้าน']].map(([zone,label])=>{
   const records=unique.filter(e=>e.zone===zone),first=records[0];
   return {zone,label,at:first?.at??null,note:first?.label||(zone==='lab'?'ไม่พบคำสั่ง/บันทึกแล็บ':'ยังไม่พบเวลาในช่วงนี้'),complete:records.some(e=>e.complete),current:current?.zone===zone};
  });
  const notes=[],required=['screening','doctor','pharmacy'],furthest=Math.max(-1,...required.map((z,i)=>steps.find(s=>s.zone===z).at!==null?i:-1));
  const gaps=required.slice(0,furthest).filter(z=>steps.find(s=>s.zone===z).at===null).map(z=>steps.find(s=>s.zone===z).label);
  if(gaps.length)notes.push('ยังไม่พบเวลา'+gaps.join(' / ')+' ในข้อมูลที่อ่านได้ จึงยังสรุปไม่ได้ว่าข้ามบริการ');
  const issues=Object.values(v.time_issues||{});
  if(issues.includes('department_mismatch'))notes.push('บางคอลัมน์ระบุห้องต่างจากขั้นตอนที่ตั้งไว้ จึงใช้เป็นประวัติจุดบริการและไม่ใช้ยืนยันเวลาเริ่ม/เสร็จ');
  if(issues.some(i=>['out_of_order','invalid_or_future','multiple_records'].includes(i)))notes.push('มีเวลาผิดรูปแบบ ย้อนลำดับ หรือซ้ำ ที่ไม่ได้ใช้คำนวณเวลารอ');
  const path=[];for(const e of unique){const key=e.department_code||e.zone||e.department_name;if(path.at(-1)?.key!==key)path.push({...e,key});}
  return {steps,history:unique,path,notes};
 }
 const density=ratio=>ratio<.45?{level:'low',label:'ว่าง'}:ratio<.8?{level:'medium',label:'ปานกลาง'}:{level:'critical',label:'แน่น'};
 function snapshot(data,at=data.snapshot_at,filter={},replay=false){
  at=Math.min(at,data.snapshot_at);
  const includes=v=>(!filter.department||v.main_dep===filter.department)&&(!filter.staff||v.staff?.[filter.role]?.includes(filter.staff));
  const states=data.visits.filter(includes).map(v=>state(v,at,data.snapshot_at,data.config,replay)).filter(Boolean),active=states.filter(s=>!s.exit);
  const zones=Object.entries(data.config.zones).map(([id,c])=>{const people=active.filter(s=>s.zone===id),waits=people.map(s=>s.wait).filter(Number.isFinite),ratio=people.length/c.capacity;return{id,...c,count:people.length,median_wait:median(waits),wait_sample_count:waits.length,ratio,...density(ratio),lab_pending:id==='lab'?states.reduce((n,s)=>n+s.source.labs.filter(l=>known(l.order,at)&&!known(l.report,at)).length,0):null};});
  const nonER=zones.filter(z=>z.id!=='er'),capacity=nonER.reduce((n,z)=>n+z.capacity,0),count=nonER.reduce((n,z)=>n+z.count,0);
  return {at,states,zones,active:active.length,returned:states.length-active.length,estimated:states.filter(s=>s.exit?.confidence==='estimated').length,median_wait:median(active.map(s=>s.wait).filter(Number.isFinite)),ratio:capacity?count/capacity:0,density:density(capacity?count/capacity:0),pcu:data.pcu.filter(v=>v.opened<=at&&(!filter.department||v.main_dep===filter.department)).length,satellite:data.satellite.filter(v=>v.opened<=at&&(!filter.department||v.main_dep===filter.department)).length};
 }
 function intervals(v){
  const t=v.times,result=[],missing=[];
  const add=(type,start,end)=>{if(Number.isFinite(start)&&Number.isFinite(end)&&end>=start)result.push({type,start,end,minutes:(end-start)/60});else if(Number.isFinite(start)&&!Number.isFinite(end))missing.push(type);};
  add('screening',v.opened,t.service4);
  add('doctor',t.service11,t.service5);
  add('handoff',t.service12,t.service6);
  add('pharmacy',t.service6,t.service16);
  v.labs.forEach(l=>add('lab',l.order,l.receive));
  return {result,missing};
 }
 function report(data,filter={}){
  const snapshotData=snapshot(data,data.snapshot_at,filter,true),rows=[];
  for(const s of snapshotData.states){
   const v=s.source;if(v.er.length||zoneFor(v.main_dep,data.config)==='er'||zoneFor(v.main_dep,data.config)==='dental'||zoneFor(v.cur_dep,data.config)==='dental')continue;
   const {result,missing}=intervals(v),summary={};
   for(const type of ['screening','doctor','pharmacy','handoff','lab']){const list=result.filter(r=>r.type===type);summary[type]=list.length?list.reduce((n,r)=>n+r.minutes,0):null;}
   // Sum completed waiting intervals, including pharmacy handoff and lab, per the report definition.
   // This is a sum of service waits, not elapsed hospital time; concurrent intervals may overlap.
   const total=result.length?result.reduce((n,r)=>n+r.minutes,0):null;
   rows.push({id:v.id,main_dep:v.main_dep,main_name:v.main_name,staff:v.staff||{},...summary,total,hospital:s.exit&&s.exit.confidence!=='estimated'?minute(v.opened,s.exit.time):null,incomplete:missing.length>0,missing,estimated_exit:s.exit?.confidence==='estimated'});
  }
  const summarize=list=>{const out={visits:list.length,incomplete:list.filter(r=>r.incomplete).length,estimated_exit:list.filter(r=>r.estimated_exit).length};for(const type of ['screening','doctor','pharmacy','handoff','lab','total','hospital']){const values=list.map(r=>r[type]).filter(Number.isFinite),target=data.config.targets[type];out[type]={...stats(values),target:target??null,over_percent:target!=null&&values.length?100*values.filter(n=>n>target).length/values.length:null};}return out;};
  const departments=[...new Set(rows.map(r=>r.main_dep))].map(code=>({code,name:rows.find(r=>r.main_dep===code).main_name,...summarize(rows.filter(r=>r.main_dep===code))}));
  const staff={};for(const role of ['doctor','nurse','pharmacist'])staff[role]=[...new Set(rows.flatMap(r=>r.staff[role]||[]))].sort().map(code=>({code,...summarize(rows.filter(r=>r.staff[role]?.includes(code)))}));
  return {summary:summarize(rows),departments,staff};
 }
 return {state,snapshot,report,intervals,stats,density,labels,journey};
});
