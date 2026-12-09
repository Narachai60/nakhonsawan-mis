(() => {
    'use strict';
    const app = document.getElementById('opdReportApp');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const form = $('oprFilters'), paper = $('oprPaper'), status = $('oprStatus');
    const colors = ['#087f8c', '#3164ae', '#d89035', '#c06869', '#8b79b5', '#769590'];
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const n = (v, decimals = 0) => v === null || v === undefined ? '—' : Number(v).toLocaleString('en-US', {minimumFractionDigits:decimals, maximumFractionDigits:decimals});
    const pct = (a,b) => a !== null && a !== undefined && b ? n(a * 100 / b,1)+'%' : '—';
    const date = v => new Date(v+'T12:00:00+07:00').toLocaleDateString('th-TH', {day:'numeric',month:'short',year:'numeric'});
    const stamp = v => new Date(v).toLocaleString('th-TH',{timeZone:'Asia/Bangkok',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
    const percentWidth = (a,b) => b > 0 ? Math.max(0,Math.min(100,a/b*100)) : 0;
    const empty = text => `<div class="opr-empty">${esc(text || 'ไม่มีข้อมูลในช่วงวันที่เลือก')}</div>`;
    let payload = null, request = null, sequence = 0;

    function lineChart(rows) {
        const w=336,h=58,max=Math.max(...rows.map(r=>r.visits),1),step=rows.length>1?w/(rows.length-1):0;
        const points=rows.map((r,i)=>`${rows.length===1?w/2:i*step},${h-6-r.visits/max*36}`).join(' ');
        const peak=rows.reduce((a,b)=>b.visits>a.visits?b:a,rows[0]);
        return `<svg viewBox="0 0 350 78" role="img" aria-label="กราฟจำนวนครั้งรายวัน สูงสุด ${esc(peak ? date(peak.day)+' '+n(peak.visits)+' ครั้ง':'ไม่มีข้อมูล')}">
          <line x1="4" y1="58" x2="340" y2="58" stroke="#dfE8ec"/><polyline points="${points}" transform="translate(4,0)" fill="none" stroke="#087f8c" stroke-width="2" stroke-linejoin="round"/>
          ${rows.length<=31?rows.map((r,i)=>`<circle cx="${4+(rows.length===1?w/2:i*step)}" cy="${h-6-r.visits/max*36}" r="${rows.length===1?4:2}" fill="#087f8c"><title>${esc(date(r.day))}: ${n(r.visits)} ครั้ง</title></circle>`).join(''):''}
          <text x="4" y="75" class="opr-chart-label">${esc(rows.length?date(rows[0].day):'')}</text><text x="340" y="75" text-anchor="end" class="opr-chart-label">${esc(rows.length>1?date(rows[rows.length-1].day):'')}</text>
          <text x="340" y="10" text-anchor="end" class="opr-chart-label">สูงสุด ${n(peak?.visits??0)} ครั้ง</text></svg>`;
    }
    function hourlyChart(rows) {
        const max=Math.max(...rows.map(r=>r.visits),1);
        return `<svg viewBox="0 0 350 78" role="img" aria-label="กราฟจำนวนครั้งตามชั่วโมงลงทะเบียน"><line x1="4" y1="58" x2="345" y2="58" stroke="#dfE8ec"/>
        ${rows.map((r,i)=>`<rect x="${4+i*14.2}" y="${57-r.visits/max*48}" width="10" height="${r.visits/max*48}" rx="2" fill="${r.visits===max?'#087f8c':'#8db6cc'}"><title>${String(r.hour).padStart(2,'0')}:00–${String(r.hour).padStart(2,'0')}:59 · ${n(r.visits)} ครั้ง</title></rect>${i%4===0?`<text x="${4+i*14.2}" y="75" class="opr-chart-label">${String(r.hour).padStart(2,'0')}:00</text>`:''}`).join('')}</svg>`;
    }
    function bars(rows,total,limit=5) {
        const list=rows.slice(0,limit);
        if(rows.length>limit) list.push({name:`สิทธิอื่น ๆ อีก ${n(rows.length-limit)} รายการ`,visits:rows.slice(limit).reduce((s,r)=>s+r.visits,0)});
        const max=Math.max(...list.map(r=>r.visits),1);
        return list.map((r,i)=>`<div class="opr-right-row"><div class="opr-right-label" title="${esc(r.name)}">${esc(r.name)}<div class="opr-track"><span class="opr-fill" style="width:${percentWidth(r.visits,max)}%;background:${colors[i%colors.length]}"></span></div></div><b>${n(r.visits)}</b><span>${pct(r.visits,total)}</span></div>`).join('') || empty();
    }
    function donut(rows,total) {
        let offset=0;
        const arcs=rows.map((r,i)=>{const len=total?r.count/total*100:0;const arc=`<circle cx="36" cy="36" r="28" fill="none" stroke="${colors[i]}" stroke-width="9" pathLength="100" stroke-dasharray="${len} ${100-len}" stroke-dashoffset="${-offset}" transform="rotate(-90 36 36)"/>`;offset+=len;return arc;}).join('');
        return `<div class="opr-sex"><svg viewBox="0 0 72 72" role="img" aria-label="สัดส่วนเพศ"><circle cx="36" cy="36" r="28" stroke="#edf2f4" stroke-width="9" fill="none"/>${arcs}<text x="36" y="36" text-anchor="middle" style="font:700 13px sans-serif;fill:#173143">${n(total)}</text><text x="36" y="48" text-anchor="middle" class="opr-chart-label">คน</text></svg><div class="opr-sex-list">${rows.map((r,i)=>`<div><span><i class="opr-dot" style="background:${colors[i]}"></i>${esc(r.name)}</span><b>${n(r.count)} <small>(${pct(r.count,total)})</small></b></div>`).join('') || 'ไม่มีข้อมูลผู้รับบริการ'}</div></div>`;
    }
    function render(p) {
        const d=p.data,s=d.summary,q=d.queue,total=s.visits,patients=s.patients;
        const appointments=d.appointments||{},service=d.service_status||{},available=p.metrics_available||{};
        const serviceCount=(label,key,tone,unit='ครั้ง (Visit)')=>`<div class="opr-service-number ${tone}"><span>${label}</span><b>${n(service[key+'_patients'])}<small>คน</small></b><small>${n(service[key])} ${unit}</small></div>`;
        const cancellationNote = !available.cancellations
            ? 'ยังอ่านตารางยกเลิกไม่ได้'
            : !available.cancellation_first_department
                ? 'ยังอ่านแผนกแรกจาก ovst_service_time ไม่ได้'
                : 'ยกเลิกที่ระบุแผนกแรกไม่ได้ ' + n(service.cancelled_unmapped) + ' รายการ';
        const days=Math.round((new Date(p.end_date)-new Date(p.start_date))/86400000)+1;
        const peak=(d.hourly||[]).reduce((a,b)=>b.visits>a.visits?b:a,{hour:0,visits:0});
        const busiest=d.departments.reduce((a,b)=>b.visits>a.visits?b:a,d.departments[0]);
        const delta=s.previous_visits ? (total-s.previous_visits)/s.previous_visits*100 : null;
        const change=delta===null ? 'ช่วงก่อนหน้า '+n(s.previous_visits)+' ครั้ง' : `${delta>0?'เพิ่มขึ้น':delta<0?'ลดลง':'เท่าเดิม'} ${n(Math.abs(delta),1)}% จากช่วงก่อนหน้า`;
        const kpis=[['รับบริการ',total,'ครั้ง (Visit ไม่ซ้ำ)'],['ผู้รับบริการ',patients,'คน (ไม่ซ้ำในช่วง)'],['ผู้ป่วยใหม่',s.new_patients,'คน · '+pct(s.new_patients,patients)],['มีนัดตรงวัน',s.appointments,'ครั้ง · '+pct(s.appointments,total)],['รับเข้า IPD',s.admits,'ครั้ง · '+pct(s.admits,total)],['เฉลี่ยต่อวัน',total/days,'ครั้ง / '+n(days)+' วันปฏิทิน']];
        const ages=['0–4 ปี','5–14 ปี','15–24 ปี','25–44 ปี','45–59 ปี','60 ปีขึ้นไป','ไม่ระบุ'];
        const ageRows=ages.map((name,i)=>({name,count:d.ages.find(r=>r.sort===i+1)?.count||0}));
        const maxAge=Math.max(...ageRows.map(r=>r.count),1);
        const waitBins=[q.within15,q.within30,q.within60,q.over60];
        paper.innerHTML=`
        <header class="opr-head"><div class="opr-logo" aria-hidden="true">+</div><div class="opr-heading"><div class="opr-eyebrow">MAEWONG HOSPITAL / OUTPATIENT REPORT</div><h2>สรุปบริการผู้ป่วยนอก</h2><p>โรงพยาบาลแม่วงก์ · 7 แผนกบริการ</p></div><div class="opr-period">ช่วงวันที่รายงาน<b>${esc(date(p.start_date))}${p.start_date!==p.end_date?'<br>– '+esc(date(p.end_date)):''}</b><small>${n(days)} วันปฏิทิน · มีบริการ ${n(s.active_days)} วัน</small></div></header>
        <div class="opr-scope">${Object.entries(p.departments).map(([code,name])=>`<span>${esc(code)} ${esc(name)}</span>`).join('')}</div>
        <section class="opr-kpis" aria-label="ตัวชี้วัดหลัก">${kpis.map(([label,value,unit],i)=>`<div class="opr-kpi"><div class="opr-label">${label}</div><div class="opr-value">${n(value,i===5?1:0)}</div><small>${unit}</small></div>`).join('')}</section>
        <div class="opr-meta"><span><strong>${change}</strong> (${n(days)} วันเท่ากัน)</span><span>ครั้ง / คน ${n(patients?total/patients:null,2)} · ผู้ป่วยเดิม ${n(s.existing_patients)} คน · ไม่ทราบประเภท ${n(s.unknown_patient_type)} คน</span></div>
        <section class="opr-service-grid" aria-label="นัดหมายและสถานะบริการ">
          <div class="opr-service-card" data-metric="appointments"><div class="opr-panel-head"><h3>นัดหมาย</h3><span>ยอดนัด <b>${n(appointments.scheduled)}</b> คน/วันนัด</span></div>
            <div class="opr-service-pair"><div class="opr-service-number is-teal"><span>มาแล้ว</span><b>${n(appointments.attended)}</b></div><div class="opr-service-number is-amber"><span>${p.end_date===app.dataset.today?'ยังไม่มา':'ไม่มา'}</span><b>${n(appointments.not_attended)}</b></div></div>
            <p class="opr-note">${available.appointments?'คน/วันนัด · มา = พบ Visit ตรงวันและแผนกนัด':'ยังตรวจแผนกปลายทางของรายการนัดไม่ได้'}</p></div>
          <div class="opr-service-card" data-metric="exceptions"><div class="opr-panel-head"><h3>ยกเลิก / เรียกไม่พบ</h3></div>
            <div class="opr-service-pair">${serviceCount('ยกเลิก · แผนกแรกอยู่ในขอบเขต','cancelled','is-amber','รายการ')}${serviceCount('เรียกไม่พบ · Z532','not_found','is-rose')}</div>
            <p class="opr-note">${cancellationNote}</p></div>
          <div class="opr-service-card" data-metric="flow"><div class="opr-panel-head"><h3>สถานะการรับบริการ</h3></div>
            <div class="opr-service-pair">${serviceCount('รอตรวจ','waiting_doctor','is-blue')}${serviceCount('กลับบ้านแล้ว','home','is-teal')}</div>
            <p class="opr-note">ตามหลักฐานล่าสุด · ไม่รวมยกเลิก/เรียกไม่พบ/Admit</p></div>
        </section>
        <div class="opr-row opr-trends"><section class="opr-panel"><div class="opr-panel-head"><h3>แนวโน้มการรับบริการ</h3><span>จำนวนครั้ง / วัน</span></div>${lineChart(d.daily||[])}</section><section class="opr-panel"><div class="opr-panel-head"><h3>ช่วงเวลาที่มารับบริการ</h3><span>${peak.visits?'สูงสุด '+String(peak.hour).padStart(2,'0')+':00 น. · '+n(peak.visits)+' ครั้ง':'ไม่มีข้อมูลเวลา'}</span></div>${hourlyChart(d.hourly||[])}</section></div>
        <section class="opr-panel opr-depts"><div class="opr-panel-head"><h3>ภาพรวมแยกแผนก</h3><span>แผนกหลักของ Visit · เวลารอเป็นนาที</span></div>
        <table class="opr-table"><thead><tr><th class="opr-dept-name">แผนก</th><th class="opr-barcell opr-num">ครั้ง / สัดส่วน</th><th class="opr-num">คน</th><th class="opr-num">Admit</th><th class="opr-num">รอเฉลี่ย</th><th class="opr-num">P90</th><th class="opr-num">คิวที่ใช้</th></tr></thead><tbody>${d.departments.map(r=>`<tr><td class="opr-dept-name"><span class="opr-code">${esc(r.code)}</span>${esc(p.departments[r.code])}</td><td><div class="opr-mini-bar"><span class="opr-track"><span class="opr-fill" style="width:${percentWidth(r.visits,total)}%"></span></span><b>${n(r.visits)}</b></div></td><td class="opr-num">${n(r.patients)}</td><td class="opr-num">${n(r.admits)}</td><td class="opr-num">${n(r.avg_wait,1)}</td><td class="opr-num">${n(r.p90_wait,1)}</td><td class="opr-num">${n(r.wait_samples)}</td></tr>`).join('')}</tbody></table>
        <p class="opr-note">คนในแต่ละแผนกอาจซ้ำกันข้ามแผนก · เวลารอจัดตามจุดบริการของคิวใน 7 แผนก จึงอาจต่างจากแผนกหลักของ Visit</p></section>
        <div class="opr-row"><section class="opr-panel"><div class="opr-panel-head"><h3>ระยะเวลารอคอย</h3><span>นาที / รายการคิวที่รับแล้ว</span></div>
        <div class="opr-wait-kpis">${[['เฉลี่ย',q.avg_wait],['มัธยฐาน',q.median_wait],['P90',q.p90_wait],['สูงสุด',q.max_wait]].map(([label,v])=>`<div><b>${n(v,1)}</b><span>${label}</span></div>`).join('')}</div>
        <div class="opr-distribution" role="img" aria-label="สัดส่วนรายการคิวแบ่งตามเวลารอ">${waitBins.map((v,i)=>`<span title="${n(v)} รายการ" style="width:${percentWidth(v,q.samples)}%;background:${colors[i]}"></span>`).join('')}</div>
        <div class="opr-legend">${['≤15','>15–30','>30–60','>60'].map((label,i)=>`<span><i class="opr-dot" style="background:${colors[i]}"></i>${label} นาที: <b>${n(waitBins[i])}</b></span>`).join('')}</div>
        <div class="opr-small-stats"><div><span>เวลาบริการเฉลี่ย</span><b>${n(q.avg_service,1)} นาที</b></div><div><span>รอ + บริการเฉลี่ย</span><b>${n(q.avg_total,1)} นาที</b></div><div><span>คิวที่คำนวณรอได้</span><b>${n(q.samples)} / ${n(q.entries)}</b></div><div><span>Visit ที่มีคิว</span><b>${pct(q.visits,total)}</b></div></div>
        <p class="opr-note">${p.queue_available?'เวลาส่งคิว → รับคิว; บริการ = รับคิว → จบคิว ('+n(q.service_samples)+' รายการ) · P90 = 90% ของคิวที่วัดได้รอไม่เกินค่านี้':'ไม่พบตารางคิว จึงยังคำนวณเวลารอไม่ได้'} · — = ไม่มีข้อมูล</p></section>
        <section class="opr-panel"><div class="opr-panel-head"><h3>สิทธิการรักษา</h3><span>${n(d.rights.length)} สิทธิ · ครั้ง / %</span></div><p class="opr-caption">5 อันดับแรก + สิทธิอื่น ๆ รวมครบทุก Visit</p>${bars(d.rights,total)}<p class="opr-note">สัดส่วนตามจำนวนครั้งรับบริการ · ไม่ระบุรหัสสิทธิ ${n(s.missing_pttype)} ครั้ง</p></section></div>
        <div class="opr-row opr-bottom"><section class="opr-panel"><div class="opr-panel-head"><h3>ผู้รับบริการ & ช่วงวัย</h3><span>คนไม่ซ้ำ</span></div>${donut(d.sexes,patients)}${ageRows.map(r=>`<div class="opr-age-row"><span>${r.name}</span><div class="opr-track"><span class="opr-fill" style="width:${percentWidth(r.count,maxAge)}%"></span></div><b>${n(r.count)}</b></div>`).join('')}<p class="opr-note">อายุเฉลี่ย ${n(s.avg_age,1)} ปี · อายุ ณ Visit ล่าสุดในช่วง<br>มีนัด ${n(s.appointments)} ครั้ง / ไม่พบรายการนัดตรงวัน ${n(total-s.appointments)} ครั้ง</p></section>
        <section class="opr-panel"><div class="opr-panel-head"><h3>การวินิจฉัยที่พบบ่อย</h3><span>5 อันดับแรก · ครั้ง</span></div><p class="opr-caption">ทุกการวินิจฉัย · Visit เดียวมีได้หลายโรค</p>${d.diagnoses.slice(0,5).map(r=>`<div class="opr-dx-row"><code>${esc(r.code)}</code><span class="opr-dx-name" title="${esc(r.name)}">${esc(r.name)}</span><b>${n(r.visits)}</b></div>`).join('')||empty('ยังไม่มีรายการวินิจฉัย')}<p class="opr-note">พบวินิจฉัย ${n(d.diagnosed_visits)} / ${n(total)} Visit · ${n(d.diagnoses.length)} รหัสโรค</p>
        <div class="opr-subhead">แพทย์ผู้รับผิดชอบ Visit · 3 อันดับแรก</div>${d.doctors.slice(0,3).map(r=>`<div class="opr-doctor-row"><span title="${esc(r.name)}">${esc(r.name)}</span><b>${n(r.visits)}</b></div>`).join('')||empty()}<p class="opr-note">${d.doctors.length>3?'แพทย์/รายการอื่น '+n(d.doctors.slice(3).reduce((a,r)=>a+r.visits,0))+' ครั้ง · ':''}ตามแพทย์หลักที่บันทึกใน Visit</p></section></div>
        <div class="opr-quality"><strong>ความครบถ้วน</strong><span>มีวินิจฉัย ${pct(d.diagnosed_visits,total)}</span><span>อายุ ${pct(patients-s.missing_age,patients)}</span><span>เพศ ${pct(patients-s.missing_sex,patients)}</span><span>รหัสสิทธิ ${pct(total-s.missing_pttype,total)}</span><span>คิวไม่มีเวลารับ ${n(q.missing_accept)}</span><span>เวลาคิวผิดลำดับ/อนาคต ${n(q.invalid_order)}</span></div>
        <footer class="opr-footer"><p>ขอบเขต: แผนกหลัก 031, 024, 026, 027, 038, 041, 042 รวมวันหยุดและ Visit ต่อ Admit · นัดนับคนไม่ซ้ำต่อวันนัด; ไม่มาในวันนี้ยังเปลี่ยนได้ · “มีนัดตรงวัน” ด้านบนเป็นจำนวน Visit ตามนิยามเดิม</p><p>ยกเลิกใช้วันยกเลิกและแผนกแรกของ VN จาก ovst_service_time · รอตรวจใช้คิวรอหรือซักประวัติเสร็จที่ยังไม่มีขั้นถัดไป; คิวไม่ปิดอาจยังเป็นรอ</p><p>กลับบ้านใช้ส่งกลับ/ปิดทุกสิทธิ/จ่ายยาเสร็จ ไม่เดาจากเวลาค้าง · คนแต่ละสถานะอาจซ้ำข้าม Visit · เวลารอใช้คิว 7 จุดที่เวลาครบ · ไม่มีรหัสบุคคล ${n(s.missing_hn)} ครั้ง / ไม่มีเวลา Visit ${n(s.missing_time)} ครั้ง</p><div class="opr-footer-bottom"><span>ข้อมูล ณ ${esc(stamp(p.generated_at))} · MIS โรงพยาบาลแม่วงก์</span><span>OPD SUMMARY / 01</span></div></footer>`;
        paper.dataset.ready='true';
    }

    function renderDetails() {
        if(!payload) return;
        const type=$('oprDetailType').value,d=payload.data;
        let headers,rows;
        if(type==='status') {
            const a=d.appointments||{},s=d.service_status||{};
            headers=['รายการ','จำนวน','หน่วย / หลักการนับ'];
            rows=[['ยอดนัด',n(a.scheduled),'คนไม่ซ้ำต่อวันนัด ใน 7 แผนก'],['มาแล้วตามนัด',n(a.attended),'คน/วันนัด · มี Visit ตรงวันและอย่างน้อยหนึ่งแผนกที่นัด'],['ไม่มา / ยังไม่มา',n(a.not_attended),'คน/วันนัด · ยังไม่พบ Visit ที่ตรงนัด ณ ดึงข้อมูล'],
                ['รายการยกเลิกใน 7 แผนก',n(s.cancelled),'วันยกเลิกจาก ovst_cancel · ใช้แผนกแรกจาก ovst_service_time'],['ยกเลิกที่ระบุแผนกแรกไม่ได้',n(s.cancelled_unmapped),'จำนวนรายการที่ไม่มีรหัสแผนกแรก'],['เรียกไม่พบ Z532',n(s.not_found),'Visit ที่มี ICD10 Z532 หรือ Z53.2 · ไม่ซ้ำต่อ Visit'],['รอตรวจ',n(s.waiting_doctor),'Visit ที่มีคิว W ห้องตรวจ ยังไม่รับ/จบ หรือซักประวัติเสร็จและไม่มีขั้นถัดไป'],['กลับบ้านแล้ว',n(s.home),'Visit ส่งกลับบ้าน / ปิดครบทุกสิทธิ / จ่ายยาเสร็จตามรหัสห้อง'],['ทั้งยกเลิกและ Z532',n(s.cancellation_not_found_overlap),'Visit ในยอดยกเลิก 7 แผนกที่มีรหัส Z532 ด้วย'],['สถานะอื่น / หลักฐานไม่พอ',n(s.other),'Visit ที่ยังไม่เข้าเกณฑ์ข้างต้น']];
        }
        else if(type==='daily') {headers=['วันที่','ครั้ง','คน','มีนัด','Admit'];rows=d.daily.map(r=>[date(r.day),n(r.visits),n(r.patients),n(r.appointments),n(r.admits)]);}
        else if(type==='departments') {headers=['แผนก','ครั้ง','คน','คิว','รอเฉลี่ย','มัธยฐาน','P90','บริการเฉลี่ย','คิวที่วัดบริการ'];rows=d.departments.map(r=>[payload.departments[r.code],n(r.visits),n(r.patients),n(r.queue_entries),n(r.avg_wait,1),n(r.median_wait,1),n(r.p90_wait,1),n(r.avg_service,1),n(r.service_samples)]);}
        else {headers=['รหัส','รายการ','ครั้ง','คน',type==='diagnoses'?'% ของ Visit':'Admit'];rows=d[type].map(r=>[r.code??'—',r.name,n(r.visits),n(r.patients),type==='diagnoses'?pct(r.visits,d.summary.visits):n(r.admits)]);}
        $('oprDetailTable').innerHTML=`<table><thead><tr>${headers.map(h=>`<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(v=>`<td>${esc(v)}</td>`).join('')}</tr>`).join('')||`<tr><td colspan="${headers.length}">ไม่มีข้อมูล</td></tr>`}</tbody></table>`;
    }
    function setButtons(ready) { $('oprPrint').disabled=!ready; $('oprDetails').disabled=!ready; }
    async function load() {
        if(!form.reportValidity()) return;
        const values=new FormData(form), start=values.get('start_date'),end=values.get('end_date');
        if(start>end || (new Date(end)-new Date(start))/86400000>365 || end>app.dataset.today) {
            status.textContent='กรุณาเลือกวันที่ตามลำดับ ไม่เกินวันนี้ และไม่เกิน 366 วัน';status.className='opr-status is-error';setButtons(false);return;
        }
        if(request) request.abort();request=new AbortController();const id=++sequence;
        app.dataset.loading='true';setButtons(false);status.className='opr-status';status.textContent='กำลังโหลดข้อมูลจริงและจัดรายงาน…';
        const timer=setTimeout(()=>request?.abort(),60000);
        try {
            const res=await fetch(app.dataset.endpoint+'?'+new URLSearchParams({start_date:start,end_date:end}), {headers:{Accept:'application/json'},signal:request.signal,cache:'no-store'});
            const p=await res.json();
            if(!res.ok||!p.ok) throw new Error(p.message||'ยังโหลดรายงานไม่ได้');
            if(id!==sequence) return;
            payload=p;render(p);setButtons(true);
            status.textContent=`ข้อมูล ณ ${stamp(p.generated_at)} · ${n(p.data.summary.visits)} ครั้ง · พร้อมพิมพ์ A4 1 แผ่น${!p.queue_available?' · ไม่พบตารางคิว เวลารอแสดง —':''}`;
            const url=new URL(location.href);url.searchParams.set('start_date',start);url.searchParams.set('end_date',end);history.replaceState(null,'',url);
        } catch(e) {
            if(id!==sequence) return;
            payload=null;delete paper.dataset.ready;
            paper.innerHTML='<div class="opr-error-paper"><strong>ยังไม่มีข้อมูลรายงานที่พร้อมพิมพ์</strong>ตรวจการเชื่อมต่อ แล้วกดแสดงรายงานอีกครั้ง</div>';
            status.className='opr-status is-error';status.textContent=e.name==='AbortError'?'โหลดข้อมูลนานเกินไป กรุณาลดช่วงวันที่หรือลองใหม่':e.message;
        } finally { clearTimeout(timer);if(id===sequence) {app.dataset.loading='false';request=null;} }
    }
    form.addEventListener('submit',e=>{e.preventDefault();load();});
    form.addEventListener('change',()=>{if(request)request.abort();++sequence;app.dataset.loading='false';request=null;payload=null;setButtons(false);delete paper.dataset.ready;paper.innerHTML=empty('เลือกช่วงวันที่ใหม่แล้ว กรุณากดแสดงรายงาน');status.textContent='ช่วงวันที่เปลี่ยนแล้ว กรุณากดแสดงรายงาน';});
    app.querySelectorAll('[data-period]').forEach(button=>button.addEventListener('click',()=>{
        const today=app.dataset.today,dt=new Date(today+'T12:00:00Z');let start=today,end=today;
        if(button.dataset.period==='yesterday'){dt.setUTCDate(dt.getUTCDate()-1);start=end=dt.toISOString().slice(0,10);}
        if(button.dataset.period==='month')start=today.slice(0,8)+'01';
        if(button.dataset.period==='fiscal')start=String(dt.getUTCFullYear()-(dt.getUTCMonth()<9?1:0))+'-10-01';
        form.elements.start_date.value=start;form.elements.end_date.value=end;load();
    }));
    $('oprPrint').addEventListener('click',async()=>{if(!payload)return;await document.fonts.ready;window.print();});
    $('oprDetails').addEventListener('click',()=>{renderDetails();$('oprDialog').showModal();});
    $('oprClose').addEventListener('click',()=>$('oprDialog').close());
    $('oprDetailType').addEventListener('change',renderDetails);
    const params=new URLSearchParams(location.search);
    for(const key of ['start_date','end_date'])if(/^\d{4}-\d{2}-\d{2}$/.test(params.get(key)||'')) {
        form.elements[key].value=params.get(key);
        if(!form.elements[key].value)form.elements[key].value=app.dataset.today;
    }
    load();
})();
