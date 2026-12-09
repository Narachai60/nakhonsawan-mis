(() => {
    'use strict';
    const root=document.getElementById('referDiseaseReport');if(!root)return;
    const $=id=>document.getElementById(id),form=$('rdrForm'),n=v=>v==null?'—':Number(v).toLocaleString('th-TH',{maximumFractionDigits:1});
    const text=(id,value)=>$(id).textContent=value,el=(tag,cls,value)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(value!==undefined)e.textContent=value;return e;};
    const date=s=>new Date(s+'T12:00:00+07:00').toLocaleDateString('th-TH',{day:'numeric',month:'short',year:'numeric',timeZone:'Asia/Bangkok'});
    let payload=null,request=null,page=1,printing=false;const pageSize=25;
    function empty(host,message='ไม่มีข้อมูลในช่วงที่เลือก'){host.append(el('p','rdr-empty',message));}
    function kpi(label,value,note){const box=el('div','rdr-kpi');box.append(el('span','',label),el('strong','',n(value)),el('small','',note));return box;}
    function metric(label,value,note){const box=el('div');box.append(el('span','',label),el('strong','',value),el('small','',note));return box;}
    function bars(host,rows,key='visits'){
        host.replaceChildren();if(!rows.length){empty(host);return;}
        const max=Math.max(1,...rows.map(r=>r[key]));
        for(const row of rows){const box=el('div'),line=el('div','rdr-bar-label'),track=el('div','rdr-bar-track'),fill=el('i');line.append(el('span','',(row.code!==undefined?'กลุ่ม '+row.code+' · ':'')+row.name),el('strong','',n(row[key])));fill.style.width=100*row[key]/max+'%';track.append(fill);box.append(line,track);host.append(box);}
    }
    function trend(rows){
        const host=$('rdrTrend');host.replaceChildren();if(!rows.length){empty(host);return;}
        const monthly=rows.length>62,values=[];
        for(const row of rows){const key=monthly?row.date.slice(0,7):row.date;let v=values[values.length-1];if(!v||v.key!==key){v={key,matched:0,unmatched:0,first:row.date,last:row.date};values.push(v);}v.matched+=row.matched;v.unmatched+=row.unmatched;v.last=row.date;}
        const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 560 230');svg.setAttribute('role','presentation');
        function shape(tag,attrs,value){const s=document.createElementNS(ns,tag);for(const [key,val]of Object.entries(attrs))s.setAttribute(key,val);if(value!==undefined)s.textContent=value;svg.append(s);return s;}
        const max=Math.max(1,...values.map(v=>v.matched+v.unmatched)),unit=Math.max(1,Math.ceil(max/4)),ceiling=unit*4,step=500/values.length;
        for(let i=0;i<=4;i++){const y=190-i*40;shape('line',{x1:40,y1:y,x2:550,y2:y,stroke:'#e3edf4'});shape('text',{x:32,y:y+4,'text-anchor':'end','font-size':10,fill:'#718599'},n(unit*i));}
        values.forEach((v,i)=>{const x=40+i*step+step*.15,width=Math.max(.5,step*.7),a=v.matched/ceiling*160,b=v.unmatched/ceiling*160;
            const one=shape('rect',{x,y:190-a,width,height:a,rx:Math.min(3,width/4),fill:'#2b7eb0'}),two=shape('rect',{x,y:190-a-b,width,height:b,rx:Math.min(3,width/4),fill:'#ebaf4b'});
            const title=date(v.first)+(v.first!==v.last?' – '+date(v.last):'')+' · ส่งต่อ '+n(v.matched+v.unmatched)+' ครั้ง · เชื่อมได้ '+n(v.matched)+' ครั้ง';
            for(const bar of [one,two]){const t=document.createElementNS(ns,'title');t.textContent=title;bar.append(t);}
            if(i%Math.max(1,Math.ceil(values.length/7))===0){const label=monthly?new Date(v.first+'T12:00:00+07:00').toLocaleDateString('th-TH',{month:'short',year:'2-digit',timeZone:'Asia/Bangkok'}):v.first.slice(8)+'/'+v.first.slice(5,7);shape('text',{x:x+width/2,y:214,'text-anchor':'middle','font-size':10,fill:'#718599'},label);}
        });host.append(svg);text('rdrTrendNote',(monthly?'สรุปเป็นรายเดือน':'สรุปเป็นรายวัน')+' ตามวันที่ส่งต่อ · ไม่รวมรายการที่ระบุยกเลิก');host.setAttribute('aria-label','ส่งต่อรวม '+n(rows.reduce((s,r)=>s+r.referrals,0))+' ครั้ง '+(monthly?'แสดงรายเดือน':'แสดงรายวัน'));
    }
    function filtered(ignoreSearch=false){
        const needle=ignoreSearch?'':$('rdrSearch').value.trim().toLocaleLowerCase(),sort=$('rdrSort').value;
        return (payload?.data.ranking||[]).filter(r=>!needle||(r.code+' '+r.name+' '+r.icd_codes.join(' ')).toLocaleLowerCase().includes(needle)).slice().sort((a,b)=>sort==='group'?a.code-b.code:(b[sort]-a[sort])||a.code-b.code);
    }
    function table(all=false){
        const rows=filtered(all),pages=Math.max(1,Math.ceil(rows.length/pageSize));page=Math.min(page,pages);
        const host=$('rdrRankRows');host.replaceChildren();const offset=all?0:(page-1)*pageSize,show=all?rows:rows.slice(offset,offset+pageSize);
        for(const [i,row]of show.entries()){
            const tr=el('tr');tr.append(el('td','',n(offset+i+1)),el('td','',n(row.code)));
            const name=el('td');name.append(el('span','',row.name));if(row.icd_codes.length)name.append(el('p','rdr-note','ICD-10: '+row.icd_codes.join(', ')));tr.append(name);
            for(const key of ['visits','referrals','patients','opd','ipd','unknown_type','percent'])tr.append(el('td','',key==='percent'?n(row[key])+(row[key]===null?'':'%'):n(row[key])));host.append(tr);
        }
        if(!show.length){const tr=el('tr'),td=el('td','rdr-empty','ไม่พบกลุ่มโรคที่ตรงกับคำค้น');td.colSpan=10;tr.append(td);host.append(tr);}
        text('rdrRankCount','แสดง '+n(rows.length)+' / '+n(payload?.data.ranking.length||0)+' กลุ่ม · พบข้อมูล '+n(rows.filter(r=>r.visits>0).length)+' กลุ่ม');text('rdrPage','หน้า '+n(page)+' / '+n(pages));$('rdrPrev').disabled=page<=1;$('rdrNext').disabled=page>=pages;
    }
    function groupPanel(title,subtitle,rows,isEvent){
        const box=el('section','rdr-panel');box.append(el('h2','',title),el('p','rdr-note',subtitle));
        if(!rows?.length){empty(box);return box;}
        const wrap=el('div','rdr-mini-table-wrapper'),table=el('table','rdr-mini-table'),thead=el('thead'),tr=el('tr');
        for(const label of ['รายการ',isEvent?'ส่งต่อ':'Visit','ผู้ป่วยไม่ซ้ำ'])tr.append(el('th','',label));thead.append(tr);table.append(thead);
        const body=el('tbody');for(const row of rows){const r=el('tr');r.append(el('td','',row.label),el('td','',n(row.count)),el('td','',n(row.patients)));body.append(r);}table.append(body);wrap.append(table);box.append(wrap);return box;
    }
    function render(){
        const d=payload.data,s=d.summary,groups=d.groups;page=1;
        text('rdrPeriod',date(payload.start_date)+' – '+date(payload.end_date));
        $('rdrKpis').replaceChildren(
            kpi('ส่งต่อออกทั้งหมด',s.referrals,'ครั้ง · เลข Refer ไม่ซ้ำ ไม่รวมยกเลิก'),
            kpi('Visit ที่เชื่อม HOSxP ได้',s.visits,'VN ไม่ซ้ำ แม้มีหลายใบ Refer'),
            kpi('ผู้ป่วยไม่ซ้ำ',s.patients,'ราย · เฉพาะข้อมูลที่เชื่อมได้'),
            kpi('Visit ที่จัดกลุ่มโรคได้',s.classified_visits,'กลุ่มโรค 1–299 ตาม PDX'),
            kpi('กลุ่มโรคที่พบ',s.disease_count,'จากทั้งหมด '+n(s.group_count)+' กลุ่ม'),
            kpi('รายการยกเลิก',s.cancelled,'แยกออกจากยอดส่งต่อและอันดับโรค'),
            kpi('ยังจับคู่ข้อมูลไม่ได้',s.referrals-s.matched_referrals,'ครั้ง · ไม่นำไปจัดอันดับโรค'),
            kpi('ไม่มี PDX / จัดกลุ่มไม่ได้',s.missing_diagnosis+s.unmapped_diagnosis,'ไม่มี PDX '+n(s.missing_diagnosis)+' · นอกกลุ่ม '+n(s.unmapped_diagnosis))
        );
        text('rdrQualityText','อ่านข้อมูล '+n(s.source_rows)+' แถว รวมเป็น '+n(s.all_referrals)+' รายการ Refer ไม่ซ้ำ · Visit ที่มี PDX '+n(s.diagnosed_visits)+' / '+n(s.visits)+' · อายุเฉลี่ย '+n(s.average_age)+' ปี จาก '+n(s.age_samples)+' Visit');
        $('rdrQuality').replaceChildren(metric('อัตราเชื่อม HOSxP',n(s.match_rate)+(s.match_rate===null?'':'%'),'จาก Refer out ที่ไม่ยกเลิก'),metric('เชื่อมด้วย VN',n(s.vn_matches),'ครั้งส่งต่อ'),metric('เชื่อมผ่าน AN',n(s.an_matches),'ครั้งส่งต่อ'),metric('ไม่มีรหัสเชื่อม',n(s.blank_identifier),'ครั้งส่งต่อ'),metric('ไม่พบใน HOSxP',n(s.not_found),'ครั้งส่งต่อ'),metric('รหัส / ข้อมูลขัดแย้ง',n(s.ambiguous),'ครั้งส่งต่อ'));
        $('rdrWarnings').hidden=!d.warnings.length;text('rdrWarnings',d.warnings.join(' · '));
        bars($('rdrTopChart'),d.ranking.filter(r=>r.visits>0).slice(0,20));trend(d.daily);
        $('rdrVisitTypes').replaceChildren(metric('OPD',n(s.opd_visits),'Visit'),metric('มี Admit',n(s.ipd_visits),'Visit'),metric('ประเภทไม่ครบ',n(s.unknown_visit_type),'Visit'));
        table();$('rdrDemographics').replaceChildren(groupPanel('เพศ','ตาม Visit ที่เชื่อม HOSxP ได้',groups.sexes,false),groupPanel('ช่วงอายุ','ณ วันส่งต่อครั้งแรกของ Visit ในช่วงที่เลือก',groups.age_groups,false),groupPanel('สิทธิ์การรักษา','ตามสิทธิ์ใน Visit ของ HOSxP',groups.rights,false));
        $('rdrBreakdowns').replaceChildren(groupPanel('โรงพยาบาลปลายทาง','ตามรายการส่งต่อที่ไม่ยกเลิก',groups.destinations,true),groupPanel('เหตุผลส่งต่อ','ใช้ชื่อเหตุผลจากทะเบียน ไม่แสดงข้อความบันทึกรายบุคคล',groups.reasons,true),groupPanel('แผนกที่ส่งต่อ','ตามฐาน Refer',groups.refer_departments,true),groupPanel('แผนกลงทะเบียน HOSxP','ตาม Visit ไม่ซ้ำ',groups.hosxp_departments,false),groupPanel('ประเภทผู้ป่วยส่งต่อ','ค่าประเภทจากฐาน Refer โดยตรง',groups.refer_types,true),groupPanel('ระดับความเร่งด่วน','รหัสระดับจากฐาน Refer โดยตรง',groups.acuities,true));
        text('rdrGenerated','ข้อมูล ณ '+new Date(payload.generated_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'})+' · ข้อมูลสรุปอาจมีการปรับปรุงตามการบันทึกต้นทาง');$('rdrResults').hidden=false;
    }
    async function load(){
        if(!form.reportValidity())return;const start=form.elements.start_date.value,end=form.elements.end_date.value;
        if(start>end){text('rdrStatus','วันที่เริ่มต้นต้องไม่เกินวันที่สิ้นสุด');$('rdrStatus').classList.add('is-error');return;}
        request?.abort();const controller=new AbortController();request=controller;const timeout=setTimeout(()=>controller.abort(),90000);
        $('rdrLoad').disabled=true;$('rdrPrint').disabled=true;$('rdrCsv').disabled=true;$('rdrStatus').classList.remove('is-error');text('rdrStatus','กำลังอ่านข้อมูลส่งต่อและจัดกลุ่มโรค…'+(payload?' ข้อมูลด้านล่างยังเป็นช่วงวันที่เดิม':''));root.setAttribute('aria-busy','true');
        try{
            const url=new URL(root.dataset.url,location.href);url.searchParams.set('start_date',start);url.searchParams.set('end_date',end);
            const response=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'application/json'}});
            if(!response.ok||response.redirected)throw Error('load');const result=await response.json();if(request!==controller)return;
            if(!result.ok||!Array.isArray(result.data?.ranking))throw Error('payload');payload=result;render();
            text('rdrStatus','แสดงสถิติ Refer out · '+date(payload.start_date)+' – '+date(payload.end_date));$('rdrPrint').disabled=false;$('rdrCsv').disabled=false;
            const address=new URL(location.href);address.searchParams.set('start_date',start);address.searchParams.set('end_date',end);history.replaceState(null,'',address);
        }catch(error){if(request===controller){$('rdrStatus').classList.add('is-error');text('rdrStatus','ยังโหลดข้อมูลไม่สำเร็จ กรุณากดแสดงสถิติอีกครั้ง'+(payload?' · ข้อมูลที่คงแสดงด้านล่างเป็นผลเดิมตามวันที่บนรายงาน':''));}}
        finally{clearTimeout(timeout);if(request===controller){request=null;$('rdrLoad').disabled=false;root.setAttribute('aria-busy','false');}}
    }
    form.addEventListener('submit',e=>{e.preventDefault();load();});
    const iso=d=>d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
    root.querySelectorAll('[data-period]').forEach(button=>button.addEventListener('click',()=>{const today=new Date(root.dataset.today+'T12:00:00'),start=new Date(today),end=new Date(today),period=button.dataset.period;
        if(period==='month')start.setDate(1);if(period==='last-month'){start.setDate(1);start.setMonth(start.getMonth()-1);end.setDate(0);}if(period==='fiscal'){start.setFullYear(today.getMonth()>=9?today.getFullYear():today.getFullYear()-1,9,1);}
        for(const [name,value]of [['start_date',iso(start)],['end_date',iso(end)]]){const input=form.elements[name];input.value=value;input.dispatchEvent(new Event('change',{bubbles:true}));}load();
    }));
    $('rdrSearch').addEventListener('input',()=>{page=1;table();});$('rdrSort').addEventListener('change',()=>{page=1;table();});$('rdrPrev').onclick=()=>{page--;table();};$('rdrNext').onclick=()=>{page++;table();};
    function print(){if(!payload)return;printing=true;table(true);window.print();}
    $('rdrPrint').onclick=print;addEventListener('beforeprint',()=>{if(payload){printing=true;table(true);}});addEventListener('afterprint',()=>{if(printing){printing=false;table();}});
    function csvCell(value){let s=String(value??'');if(/^[=+\-@\t\r]/.test(s))s="'"+s;return '"'+s.replaceAll('"','""')+'"';}
    $('rdrCsv').onclick=()=>{
        if(!payload)return;const header=['ลำดับกลุ่มโรค','ชื่อกลุ่มโรค','จำนวนครั้ง (Visit ไม่ซ้ำ)','ครั้งส่งต่อ','จำนวนคนไม่ซ้ำ','OPD','มี Admit','ประเภทไม่ครบ','ร้อยละ Visit ที่จัดกลุ่มได้','ICD-10 ที่พบ'];
        const rows=filtered().map(r=>[r.code,r.name,r.visits,r.referrals,r.patients,r.opd,r.ipd,r.unknown_type,r.percent,r.icd_codes.join(', ')]);
        const blob=new Blob(['\ufeff'+[header,...rows].map(row=>row.map(csvCell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}),url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download='refer-out-disease-groups-'+payload.start_date+'_'+payload.end_date+'.csv';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    };
    const query=new URL(location.href).searchParams;for(const key of ['start_date','end_date']){const value=query.get(key);if(value&&/^\d{4}-\d{2}-\d{2}$/.test(value))form.elements[key].value=value;}load();
})();
