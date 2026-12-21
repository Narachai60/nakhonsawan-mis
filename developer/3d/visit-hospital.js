import * as THREE from 'three';
import {HospitalMap} from './hospital.js';
import {makeHuman,appearanceKey} from './human.js';

const colours={
    low:['#ddf2ea','#279b89'],
    medium:['#faf0d3','#b98b27'],
    high:['#f9e1ce','#cf773b'],
    critical:['#f7dde1','#ce6072']
};

const MAX_CONCURRENT_EXITS=8;
const BED_ZOOM_THRESHOLD=1.8;

// Fixed 3-building hospital campus floorplan:
// - Left Building (OPD / ER / Dental): slots 0..8
// - Middle Building (Wellness: ส่งเสริมฯ, กายภาพ, แผนไทย, จิตเวช): wellnessSlots 0..3
// - Right Building (IPD Wards): ipdSlots 0..1
const CLINICAL_FLOORPLAN={
    // Left Building — Main OPD Flow, ER & Dental
    registration:0, '006':0,
    screening:1,    '031':1,
    doctor:2,       '009':2,
    lab:3,          '001':3,
    xray:4,         '017':4,
    finance:5,      '007':5,
    pharmacy:6,     '010':6,
    er:7,           '030':7,
    dental:8,       '011':8,
    // Middle Building — ส่งเสริมฯ, กายภาพ, แผนไทย, จิตเวช
    anc_pp:10,      '012':10, '029':10, '002':10, '004':10, '019':10,
    rehab:11,       '016':11, '025':11,
    thai_med:12,    '005':12,
    psych:13,       '047':13,
    // Right Building — IPD Wards
    ipd:20,         'IPD':20, '045':20,
    ipd_extra:21,   'IPD_EXTRA':21,
};

const WELLNESS_ORDER={
    anc_pp:0, '012':0, '029':0, '002':0, '004':0, '019':0,
    rehab:1,  '016':1, '025':1,
    thai_med:2, '005':2,
    psych:3,  '047':3,
};

const CODE_TO_ZONE={
    '006':'registration',
    '031':'screening',
    '009':'doctor',
    '001':'lab',
    '017':'xray',
    '007':'finance',
    '010':'pharmacy',
    '030':'er',
    '011':'dental',
    '005':'thai_med',
    '016':'rehab',
    '025':'rehab',
    '012':'anc_pp',
    '029':'anc_pp',
    '002':'anc_pp',
    '004':'anc_pp',
    '019':'anc_pp',
    '047':'psych',
    'IPD':'ipd',
    '045':'ipd',
    'IPD_EXTRA':'ipd_extra',
};

const shortRoomNames={
    'เวชระเบียน':'เวชระเบียน',
    'งานเวชระเบียน':'เวชระเบียน',
    'ห้องบัตร':'เวชระเบียน',
    'ซักประวัติ':'ซักประวัติ',
    'จุดคัดกรอง':'ซักประวัติ',
    'คัดกรอง/ซักประวัติ':'ซักประวัติ',
    'ห้องตรวจแพทย์':'ห้องตรวจ',
    'ห้องตรวจโรค':'ห้องตรวจ',
    'อื่นๆ ห้องชันสูตร':'ห้องแล็บ',
    'ห้องชันสูตร':'ห้องแล็บ',
    'ห้องปฏิบัติการ':'ห้องแล็บ',
    'ห้องแล็บ':'ห้องแล็บ',
    'ห้องรังสี (X-Ray)':'X-Ray',
    'ห้องรังสีวิทยา':'X-Ray',
    'ห้องเอกซเรย์':'X-Ray',
    'รังสีวิทยา':'X-Ray',
    'ห้อง X-Ray':'X-Ray',
    'ห้องการเงิน':'การเงิน',
    'งานการเงิน':'การเงิน',
    'ห้องเภสัชกรรม':'ห้องยา',
    'ห้องจ่ายยา':'ห้องยา',
    'ห้องยา':'ห้องยา',
    'แผนกผู้ป่วยนอก':'ผู้ป่วยนอก',
    'ห้องอุบัติเหตุฉุกเฉิน':'ER ฉุกเฉิน',
    'ห้องฉุกเฉิน':'ER ฉุกเฉิน',
    'งานทันตกรรม':'ห้องฟัน',
    'คลินิกทันตกรรม':'ห้องฟัน',
    'ห้องฟัน':'ห้องฟัน',
    'แพทย์แผนไทย':'แผนไทย',
    'คลินิกแพทย์แผนไทย':'แผนไทย',
    'กายภาพบำบัดและฟื้นฟู':'กายภาพ',
    'กายภาพบำบัด':'กายภาพ',
    'ส่งเสริมฯ / ANC':'ส่งเสริมฯ',
    'ส่งเสริมสุขภาพและฝากครรภ์':'ส่งเสริมฯ',
    'คลินิกฝากครรภ์และส่งเสริมฯ':'ส่งเสริมฯ',
    'คลินิกฝากครรภ์':'ฝากครรภ์',
    'คลินิกจิตเวช':'จิตเวช',
    'คลินิกยาเสพติดและจิตเวช':'จิตเวช',
    'จิตเวช':'จิตเวช',
    'คลินิกให้การปรึกษา':'ให้คำปรึกษา',
    'คลินิกเบาหวาน':'เบาหวาน',
    'หอผู้ป่วยใน':'หอผู้ป่วยใน',
    'เตียงแทรกผู้ป่วยใน':'เตียงแทรก IPD',
};

const isExitCode=val=>{
    const s=String(val||'').toLowerCase();
    return s==='046'||s==='exit'||s==='home'||s==='returned_home';
};

const isHome=visit=>visit.status==='returned_home'||visit.status==='exiting'||isExitCode(visit.department_code)||isExitCode(visit.roomCode)||isExitCode(visit.zone);

const isAdmitRoom=room=>Boolean(
    room.isIpd||room.is_ipd||room.kind==='ward'||room.code==='045'||room.code==='IPD'||room.code==='IPD_EXTRA'||
    room.zone==='ipd'||room.zone==='ipd_extra'||
    /\badmit\b/i.test(room.name||'')||String(room.name||'').trim()==='หอผู้ป่วยใน'||String(room.name||'').trim()==='เตียงแทรกผู้ป่วยใน'
);

const isWellnessRoom=room=>!isAdmitRoom(room)&&(
    WELLNESS_ORDER[room.zone]!=null||WELLNESS_ORDER[room.code]!=null
);

function formatMin(value) {
    if(value==null||value==='')return null;
    const n=Number(value);
    if(!Number.isFinite(n))return null;
    const rounded=Math.round(n*10)/10;
    return Number.isInteger(rounded)?String(rounded):rounded.toFixed(1);
}

function makeArrowGeometry() {
    const shape=new THREE.Shape();
    shape.moveTo(0,.42);
    shape.lineTo(.36,-.32);
    shape.lineTo(0,-.12);
    shape.lineTo(-.36,-.32);
    shape.closePath();
    const geom=new THREE.ShapeGeometry(shape);
    geom.rotateX(-Math.PI/2);
    return geom;
}

function batch(group, meshes) {
    const buckets=new Map();
    meshes.forEach(({mesh,actor})=>{
        const key=mesh.geometry.uuid+'|'+mesh.material.uuid;
        if(!buckets.has(key))buckets.set(key,[]);
        buckets.get(key).push({mesh,actor});
    });
    return Array.from(buckets.values()).map(entries=>{
        const model=entries[0].mesh;
        const instance=new THREE.InstancedMesh(model.geometry,model.material,entries.length);
        instance.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
        instance.castShadow=true;instance.receiveShadow=true;
        instance.frustumCulled=false;instance.userData.entries=entries;
        group.add(instance);return instance;
    });
}

export class VisitHospitalMap extends HospitalMap {
    constructor(host,options={}) {
        super(host,options);
        if(this.disposed||!this.renderer)return;
        this.staticGroup=new THREE.Group();this.world.add(this.staticGroup);
        this.dynamicGroup=new THREE.Group();this.world.add(this.dynamicGroup);
        this.flowGroup=new THREE.Group();this.dynamicGroup.add(this.flowGroup);
        this.bedBlanketGroup=new THREE.Group();this.dynamicGroup.add(this.bedBlanketGroup);
        this.actors=new Map();this.batches=[];this.furniture=[];this.walkers=[];
        this.floorMeshes=[];this.roomLookup=new Map();this.zoneLookup=new Map();
        this.roomCatalog=new Map();this.roomSlots=new Map();this.bedCapacities=new Map();
        this.htmlSigns=[];this.roomMarkers=new Map();this.exitMarkers=[];
        this.flowMaterials=[];this.bedBlanketMeshes=[];this.latestFlows=[];
        this.hasInitialized=false;this.replaySpeed=1;this.returnedCount=0;
        this.labelMeasure=document.createElement('canvas').getContext('2d');
        this.overlay=document.createElement('div');this.overlay.className='mf-room-signs';host.append(this.overlay);
        this.raycaster=new THREE.Raycaster();this.pointer=new THREE.Vector2();
        // Selection indicator
        this.selection=new THREE.Group();this.scene.add(this.selection);this.selection.visible=false;
        this.selectionMaterial=new THREE.MeshBasicMaterial({color:'#05aeca',depthTest:false,transparent:true,opacity:.95,side:THREE.DoubleSide});
        this.selectionRingGeometry=new THREE.RingGeometry(.65,.83,48);
        this.selectionRing=new THREE.Mesh(this.selectionRingGeometry,this.selectionMaterial);this.selectionRing.rotation.x=-Math.PI/2;this.selectionRing.position.y=.16;this.selectionRing.renderOrder=20;this.selection.add(this.selectionRing);
        this.selectionPinGeometry=new THREE.ConeGeometry(.22,.55,16);
        this.selectionPin=new THREE.Mesh(this.selectionPinGeometry,this.selectionMaterial);this.selectionPin.rotation.z=Math.PI;this.selectionPin.position.y=2.8;this.selectionPin.renderOrder=20;this.selection.add(this.selectionPin);
        this.selectionLabel=document.createElement('div');this.selectionLabel.className='mf-selected-patient';this.selectionLabel.hidden=true;host.append(this.selectionLabel);
        // Active in-service floor ring geometry/material
        this.serviceRingGeometry=new THREE.RingGeometry(.42,.56,24);
        this.serviceRingGeometry.rotateX(-Math.PI/2);
        this.serviceRingMaterial=new THREE.MeshBasicMaterial({color:'#0ea5a4',transparent:true,opacity:.88,side:THREE.DoubleSide});
        this.serviceRingsMesh=null;
        // Directional flow arrowhead geometry
        this.flowArrowGeometry=makeArrowGeometry();
        this.flowRibbonGeometry=new THREE.PlaneGeometry(1,1);
        this.flowRibbonGeometry.rotateX(-Math.PI/2);
        this._ringMatrix=new THREE.Matrix4();
        this._ringPos=new THREE.Vector3();
        this._ringQuat=new THREE.Quaternion();
        this._ringScale=new THREE.Vector3(1,1,1);
    }

    normalizeRoom(raw) {
        const code=String(raw.code??raw.zone??'').trim();
        const zone=String(raw.zone??raw.id??CODE_TO_ZONE[code]??'').trim();
        const name=String(raw.label??raw.name??code).trim();
        const bedInventory=Array.isArray(raw.bed_inventory)?raw.bed_inventory:(Array.isArray(raw.beds)?raw.beds:null);
        const isIpd=isAdmitRoom({...raw,code,zone,name});
        const kind=isIpd&&bedInventory?'ward':raw.kind;
        const waiting=raw.waiting!=null?Number(raw.waiting):null;
        const inService=raw.inService!=null?Number(raw.inService):(raw.in_service!=null?Number(raw.in_service):null);
        const completedToday=raw.completedToday!=null?Number(raw.completedToday):(raw.completed_today!=null?Number(raw.completed_today):null);
        const medianWaitMin=raw.medianWaitMin??raw.median_wait_min??raw.avg_wait_minutes??null;
        const rawCount=raw.count!=null?Number(raw.count):(raw.active!=null?Number(raw.active):((waiting||0)+(inService||0)));
        const count=Number.isFinite(rawCount)?rawCount:0;
        const densityLevel=raw.densityLevel??raw.density_level??raw.level??'low';
        const [defaultFloor,defaultAccent]=colours[densityLevel]||colours.low;
        const accent=raw.accentColor||raw.accent||defaultAccent;
        const floor=raw.floorColor||defaultFloor;
        const bedsNum=typeof raw.beds==='number'?raw.beds:null;
        const extraBedsNum=typeof raw.extraBeds==='number'?raw.extraBeds:null;
        const capacity=kind==='ward'?bedInventory.length:isIpd?Math.max(1,Number(raw.capacity||bedsNum||extraBedsNum||30)):Math.max(1,Number(raw.capacity||40));
        const occupied=raw.occupied!=null?Number(raw.occupied):(isIpd?count:null);
        return {
            ...raw,code,zone,name,kind,isIpd,isAdmit:isIpd,
            bed_inventory:bedInventory,waiting,inService,completedToday,medianWaitMin,
            count,densityLevel,accent,floor,capacity,occupied,
            wing:raw.wing||null,order:raw.order!=null?Number(raw.order):null
        };
    }

    normalizeVisit(raw) {
        const status=raw.status||'waiting';
        const department_code=String(raw.roomCode??raw.department_code??raw.ward_code??raw.zone??'').trim();
        const appearance=raw.appearance||{sex:raw.sex,age_group:raw.ageGroup??raw.age_group};
        return {...raw,status,department_code,appearance};
    }

    findRoom(key) {
        if(!key)return null;
        const k=String(key).trim();
        return this.roomLookup.get(k)||this.zoneLookup.get(k)||this.zoneLookup.get(k.toLowerCase())||null;
    }

    measureTextWidth(text, font) {
        this.labelMeasure.font=font;
        return Math.ceil(this.labelMeasure.measureText(text).width);
    }

    buildRoomMarkerContent(room) {
        const fullName=String(room.name||'จุดบริการ').trim();
        const stripped=fullName.startsWith(room.code+' ')?fullName.slice(room.code.length).trim():fullName;
        const markerName=room.kind==='ward'?(shortRoomNames[stripped]||stripped):room.isAdmit?(shortRoomNames[stripped]||'หอผู้ป่วยใน'):(shortRoomNames[stripped]||stripped);
        let mainText='', subText='', title=fullName;
        if(room.isAdmit) {
            const insideBeds=room.bed_inventory?room.bed_inventory.filter(b=>!b.outside).length:room.capacity;
            const occ=room.occupied??room.count??0;
            const free=Math.max(0,insideBeds-occ);
            mainText=`${markerName} · ${Number(occ).toLocaleString('th-TH')}/${Number(insideBeds).toLocaleString('th-TH')}`;
            subText=`ว่าง ${Number(free).toLocaleString('th-TH')} เตียง`;
            title=`${fullName} · ใช้อยู่ ${occ}/${insideBeds} เตียง (ว่าง ${free})`;
        } else {
            const countStr=Number(room.count||0).toLocaleString('th-TH');
            mainText=this.options.zoneMode!==false?`${markerName} · ${countStr}`:markerName;
            const minStr=formatMin(room.medianWaitMin);
            const wNum=Number(room.waiting??0);
            const sNum=Number(room.inService??0);
            const cNum=Number(room.completedToday??0);
            const parts=[];
            if(wNum>0)parts.push(`รอ ${wNum.toLocaleString('th-TH')}`);
            if(sNum>0)parts.push(`บริการ ${sNum.toLocaleString('th-TH')}`);
            if(cNum>0)parts.push(`เสร็จ ${cNum.toLocaleString('th-TH')}`);
            else if(minStr!=null&&wNum>0)parts.push(`~${minStr} น.`);
            subText=parts.join(' · ');
            const titleParts=[`${fullName} (${countStr} ราย)`];
            if(room.waiting!=null)titleParts.push(`รอ ${room.waiting}`);
            if(room.inService!=null)titleParts.push(`กำลังบริการ ${room.inService}`);
            if(room.completedToday!=null)titleParts.push(`เสร็จแล้ววันนี้ ${room.completedToday}`);
            if(minStr!=null)titleParts.push(`รอมัธยฐาน ${minStr} นาที`);
            title=titleParts.join(' · ');
        }
        return {mainText,subText,title};
    }

    applyRoomMarkerContent(sign, room) {
        const {mainText,subText,title}=this.buildRoomMarkerContent(room);
        const el=sign.element;
        const isActive=room.isAdmit?Number(room.occupied??room.count??0)>0:Number(room.count||0)>0;
        el.title=title;
        el.setAttribute('aria-label',title+' · คลิกเพื่อดูรายละเอียดและซูมเข้า');
        el.style.setProperty('--room-accent',room.accent);
        el.style.borderColor=isActive?room.accent:'#c7dad6';
        el.style.borderLeftColor=room.accent;
        el.classList.toggle('is-active-room',isActive);
        el.classList.toggle('is-idle-room',!isActive);
        if(!sign.mainEl) {
            sign.mainEl=document.createElement('span');
            sign.mainEl.className='mf-marker-main';
            sign.subEl=document.createElement('span');
            sign.subEl.className='mf-marker-sub';
            el.replaceChildren(sign.mainEl,sign.subEl);
        }
        sign.mainEl.textContent=mainText;
        sign.subEl.textContent=subText;
        sign.subEl.hidden=!subText;
        el.style.width='';
        el.style.height='';
    }

    sign(room) {
        const sign=this.marker(room.code,'',room.name,new THREE.Vector3(room.x,1.35,room.z+room.side*(room.depth/2+.35)),room.accent,room.side<0?'above':'below',1,room.zone);
        this.applyRoomMarkerContent(sign,room);
        this.roomMarkers.set(room.code,sign);
        return sign;
    }

    marker(code,text,title,position,accent,placement='above',priority=1,zoneKey='') {
        const element=document.createElement('button');
        element.type='button';element.className='mf-room-marker';
        element.dataset.code=code;
        if(zoneKey)element.dataset.zone=zoneKey;
        element.textContent=text;element.title=title;
        element.setAttribute('aria-label',title+' · ซูมเข้า');
        element.style.setProperty('--room-accent',accent);
        element.style.borderColor=accent;
        element.addEventListener('click',()=>{
            this.focus(code);
            if(code!=='046') {
                const room=this.roomLookup.get(code);
                if(room)this.options.onSelectZone?.(room.zone||room.code,room);
            }
        });
        this.overlay.append(element);
        const sign={element,position,width:0,height:30,placement,priority,code,zoneKey};
        this.htmlSigns.push(sign);
        return sign;
    }

    updateExitMarkers() {
        const n=Number(this.returnedCount||0);
        const text=n>0?`ออก → ${n.toLocaleString('th-TH')}`:'ออก →';
        const title=n>0?`ทางออก · กลับบ้านแล้ววันนี้ ${n.toLocaleString('th-TH')} ราย`:'ทางออก · กลับบ้าน';
        for(const sign of this.exitMarkers) {
            sign.element.textContent=text;
            sign.element.title=title;
            sign.element.setAttribute('aria-label',title+' · ซูมเข้า');
            sign.element.style.width='';
        }
    }

    buildRoom(room) {
        const g=this.staticGroup,{x,z,side}=room,w=14.2,d=room.depth;
        const floorMesh=this.boxAt(g,room.floor,x,.045,z,w-.1,.09,d-.08);
        floorMesh.userData.roomCode=room.code;
        floorMesh.userData.zoneKey=room.zone||room.code;
        room.floorMesh=floorMesh;
        this.floorMeshes.push(floorMesh);
        this.boxAt(g,'#dfe9ed',x-w/2,.55,z,.12,1.1,d);
        this.boxAt(g,'#dfe9ed',x+w/2,.55,z,.12,1.1,d);
        this.boxAt(g,'#f5fafb',x,.58,z+side*d/2,w,1.16,.12);
        for(const dir of [-1,1])this.boxAt(g,'#e5eef0',x+dir*4.18,.35,z-side*d/2,5.82,.7,.12);
        room.accentMesh=this.boxAt(g,room.accent,x,.11,z-side*d/2,2.8,.06,.28);
        const back=z+side*(d/2-1.15);
        this.boxAt(g,'#dac29d',x,.59,back,2.6,.12,.85);
        this.boxAt(g,'#e8d8bc',x,.3,back,2.3,.6,.6);
        this.boxAt(g,'#34566f',x,.92,back,.6,.5,.07);
        room.seats=[];room.beds=[];room.serviceSlots=[];
        if(room.isAdmit){this.sign(room);this.buildBeds(room);return;}
        // Dedicated in-service slots in front of the service desk (distinct from waiting chairs)
        const faceDesk=side===-1?Math.PI:0;
        for(let r=0;r<2;r++){
            const sz=back-side*(1.1+r*.95);
            for(const dx of [-2.25,-.75,.75,2.25]){
                room.serviceSlots.push({x:x+dx,z:sz,face:faceDesk});
            }
        }
        // Waiting chairs closer to the corridor side
        const maxSeats=this.options.zoneMode!==false?Math.min(50,room.capacity):50;
        for(let row=0;row<5;row++)for(let col=0;col<10;col++) {
            if(row*10+col>=maxSeats)continue;
            const sx=x+(col<5?-4.6+col*.78:1.48+(col-5)*.78);
            const sz=room.wingZ+side*(this.corridorHalf+1.25+row*1.25);
            room.seats.push({x:sx,z:sz,face:faceDesk});
            const chair=new THREE.Group();chair.position.set(sx,0,sz);chair.rotation.y=faceDesk;this.chairs.add(chair);
            this.boxAt(chair,'#6c9daf',0,.51,0,.6,.12,.57);
            this.boxAt(chair,'#387f9b',0,.84,-.23,.6,.62,.09);
            this.boxAt(chair,'#7b969f',0,.25,-.19,.5,.5,.05);
            this.boxAt(chair,'#7b969f',0,.25,.20,.5,.5,.05);
        }
        this.sign(room);
    }

    buildBeds(room) {
        const insideColumns=room.kind==='ward'?[-5.8,-4.3,-2.8,-1.3,1.3,2.8,4.3,5.8]:[-4.5,-2.35,2.35,4.5];
        const outsideColumns=[-4.5,-2.35,2.35,4.5],face=room.side<0?0:Math.PI;
        let insideIndex=0,outsideIndex=0;
        if(room.kind==='ward'&&room.bed_inventory?.some(b=>b.outside)){
            this.boxAt(this.staticGroup,'#fff1d5',room.x,.055,room.wingZ+room.side*(this.corridorHalf+1.3)/2,13.8,.06,this.corridorHalf-1.3);
            this.marker(room.code,'รอรับนอกห้อง · '+(room.waiting_patients||0)+' ราย','จุดรอรับนอก'+room.name,new THREE.Vector3(room.x,1.1,room.wingZ+room.side*(this.corridorHalf-.3)),'#b98b27',room.side<0?'below':'above',1,room.zone);
        }
        for(let slot=0;slot<room.capacity;slot++) {
            const record=room.bed_inventory?.[slot],outside=record?.outside===true,index=outside?outsideIndex++:insideIndex++;
            const columns=outside?outsideColumns:insideColumns;
            const x=room.x+columns[index%columns.length],z=room.wingZ+room.side*((outside?2.1:this.corridorHalf+1.8)+Math.floor(index/columns.length)*2.8);
            room.beds.push({x,z,face,id:record?.id,label:record?.label,outside,occupancy:record?.occupancy});
            const bed=new THREE.Group();bed.position.set(x,0,z);bed.rotation.y=face;bed.userData.furniture='bed';this.chairs.add(bed);
            this.boxAt(bed,'#8da6b1',0,.44,0,1.18,.12,2.48);
            this.boxAt(bed,'#f6fafc',0,.59,0,1.08,.20,2.30);
            this.boxAt(bed,'#ffffff',0,.75,-.88,.74,.14,.40);
            this.boxAt(bed,'#88acb8',0,.85,-1.23,1.22,.70,.10);
            this.boxAt(bed,'#adc6cd',0,.63,1.23,1.22,.32,.10);
            for(const side of [-1,1]) {
                this.boxAt(bed,'#c2d7dd',side*.61,.88,0,.045,.045,1.35);
                for(const end of [-1,1]) {
                    this.boxAt(bed,'#aac0c9',side*.61,.70,end*.62,.045,.36,.045);
                    this.boxAt(bed,'#8da6b1',side*.45,.23,end*.95,.08,.34,.08);
                    this.mesh(this.sphere,'#526977',bed,[side*.45,.07,end*.95],[.08,.08,.06]);
                }
            }
            if(record){
                const sign=this.marker(room.code,record.label,'เตียง '+record.label,new THREE.Vector3(x,.9,z),outside?'#b98b27':room.accent,'above',2,room.zone);
                sign.bed=true;sign.roomCode=room.code;sign.height=24;
                sign.element.classList.add('mf-bed-marker');sign.element.dataset.bed=record.id;
            }
        }
    }

    updateBedBlankets() {
        this.bedBlanketMeshes.forEach(m=>{this.bedBlanketGroup.remove(m);m.dispose();});
        this.bedBlanketMeshes=[];
        const tempGroup=new THREE.Group();
        const meshes=[];
        for(const room of this.rooms||[]){
            if(!room.isAdmit||!room.beds?.length)continue;
            room.beds.forEach((bed,idx)=>{
                const rec=room.bed_inventory?.[idx];
                const occ=rec?rec.occupancy:bed.occupancy;
                const color=rec?(occ==='occupied'?'#649fc9':occ==='vacant'?'#a4d6c0':'#c1c9ce'):'#83c4d2';
                const g=new THREE.Group();g.position.set(bed.x,0,bed.z);g.rotation.y=bed.face;
                const m=this.boxAt(g,color,0,.71,.43,1.09,.035,1.35);
                tempGroup.add(g);
                meshes.push({mesh:m});
            });
        }
        if(!meshes.length)return;
        tempGroup.updateMatrixWorld(true);
        this.bedBlanketMeshes=batch(this.bedBlanketGroup,meshes);
        this.bedBlanketMeshes.forEach(inst=>{
            inst.userData.entries.forEach(({mesh},i)=>inst.setMatrixAt(i,mesh.matrixWorld));
            inst.instanceMatrix.needsUpdate=true;
        });
    }

    clearFlows() {
        this.flowGroup.clear();
        this.flowMaterials.forEach(m=>m.dispose());
        this.flowMaterials=[];
    }

    updateFlows(flows=[]) {
        this.latestFlows=Array.isArray(flows)?flows:[];
        this.clearFlows();
        // Keep the overview hallway clean and uncluttered; illuminate directional flows when a room is focused!
        if(!this.focusCode||this.focusCode==='046')return;
        if(!this.latestFlows.length||!this.rooms?.length)return;
        const focusedRoom=this.findRoom(this.focusCode);
        if(!focusedRoom)return;
        const valid=[];
        let maxCount=1;
        for(const f of this.latestFlows){
            const count=Number(f?.count||0);
            if(count<=0)continue;
            const fromRoom=this.findRoom(f.from);
            if(!fromRoom)continue;
            const toExit=isExitCode(f.to);
            const toRoom=toExit?null:this.findRoom(f.to);
            if(!toExit&&(!toRoom||toRoom.code===fromRoom.code))continue;
            const isOut=fromRoom.code===focusedRoom.code;
            const isIn=!toExit&&toRoom.code===focusedRoom.code;
            if(!isOut&&!isIn)continue;
            if(count>maxCount)maxCount=count;
            valid.push({fromRoom,toRoom,toExit,count,isOut});
        }
        if(!valid.length)return;
        valid.sort((a,b)=>b.count-a.count);
        valid.slice(0,6).forEach((entry,idx)=>{
            const {fromRoom,toRoom,toExit,count,isOut}=entry;
            const ratio=THREE.MathUtils.clamp(count/maxCount,0,1);
            const width=.18+.28*ratio;
            const opacity=.45+.38*ratio;
            const color=toExit?'#10b981':(isOut?'#0e9aa7':'#3b82f6');
            const mat=new THREE.MeshBasicMaterial({color,transparent:true,opacity,depthWrite:false,side:THREE.DoubleSide});
            this.flowMaterials.push(mat);
            const targetX=toExit?this.buildingWidth/2-.8:toRoom.x;
            const targetWingZ=toExit?fromRoom.wingZ:toRoom.wingZ;
            const dirX=targetX>=fromRoom.x?1:-1;
            const laneShift=dirX>0?-.55:.55;
            const stagger=((idx%3)-1)*.26;
            const laneZ=fromRoom.wingZ+laneShift+stagger;
            const y=.085+(idx%4)*.003;
            const pts=[
                new THREE.Vector3(fromRoom.x,y,fromRoom.wingZ+fromRoom.side*(this.corridorHalf*.62)),
                new THREE.Vector3(fromRoom.x,y,laneZ)
            ];
            if(targetWingZ!==fromRoom.wingZ){
                pts.push(new THREE.Vector3(this.spineX,y,laneZ),new THREE.Vector3(this.spineX,y,targetWingZ+laneShift+stagger));
            }
            const endLaneZ=targetWingZ+laneShift+stagger;
            pts.push(new THREE.Vector3(targetX,y,endLaneZ));
            if(!toExit){
                pts.push(new THREE.Vector3(toRoom.x,y,toRoom.wingZ+toRoom.side*(this.corridorHalf*.62)));
            }
            for(let i=0;i<pts.length-1;i++){
                const a=pts[i],b=pts[i+1];
                const dx=b.x-a.x,dz=b.z-a.z,len=Math.hypot(dx,dz);
                if(len<.25)continue;
                const seg=new THREE.Mesh(this.flowRibbonGeometry,mat);
                seg.position.set((a.x+b.x)/2,y,(a.z+b.z)/2);
                seg.rotation.y=Math.atan2(dx,dz);
                seg.scale.set(width,1,len);
                seg.renderOrder=4;
                this.flowGroup.add(seg);
                if(len>=2.4){
                    const arrows=Math.max(1,Math.min(4,Math.floor(len/7)));
                    for(let k=1;k<=arrows;k++){
                        const t=k/(arrows+1);
                        const arrow=new THREE.Mesh(this.flowArrowGeometry,mat);
                        arrow.position.set(a.x+dx*t,y+.006,a.z+dz*t);
                        arrow.rotation.y=Math.atan2(dx,dz);
                        const s=.65+.5*ratio;
                        arrow.scale.set(s,1,s);
                        arrow.renderOrder=5;
                        this.flowGroup.add(arrow);
                    }
                }
            }
        });
    }

    clearServiceRings() {
        if(this.serviceRingsMesh){
            this.dynamicGroup.remove(this.serviceRingsMesh);
            this.serviceRingsMesh.dispose();
            this.serviceRingsMesh=null;
        }
    }

    updateServiceRings() {
        this.clearServiceRings();
        const activeActors=this.walkers.filter(a=>!a.gone&&!a.exiting&&!a.room?.isAdmit&&a.visit?.status==='in_service');
        if(!activeActors.length)return;
        const inst=new THREE.InstancedMesh(this.serviceRingGeometry,this.serviceRingMaterial,activeActors.length);
        inst.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
        inst.frustumCulled=false;
        inst.renderOrder=6;
        inst.userData.actors=activeActors;
        this.dynamicGroup.add(inst);
        this.serviceRingsMesh=inst;
        this.syncServiceRings();
    }

    syncServiceRings() {
        if(!this.serviceRingsMesh)return;
        const actors=this.serviceRingsMesh.userData.actors||[];
        for(let i=0;i<actors.length;i++){
            const p=actors[i].root.position;
            this._ringPos.set(p.x,.12,p.z);
            this._ringMatrix.compose(this._ringPos,this._ringQuat,this._ringScale);
            this.serviceRingsMesh.setMatrixAt(i,this._ringMatrix);
        }
        this.serviceRingsMesh.instanceMatrix.needsUpdate=true;
    }

    clearActors() {
        if(this.disposed||!this.renderer)return;
        this.actors.clear();
        this.walkers=[];
        this.batches.forEach(mesh=>{this.dynamicGroup.remove(mesh);mesh.dispose();});
        this.batches=[];
        this.clearServiceRings();
        this.clearFlows();
        this.selectedVisitId=null;
        this.followSelected=false;
        this.hasInitialized=false;
        if(this.selection)this.selection.visible=false;
        if(this.selectionLabel)this.selectionLabel.hidden=true;
        this.stop();
        this.draw();
    }

    speedMultiplier() {
        const s=Number(this.replaySpeed||1);
        if(!Number.isFinite(s)||s<=1)return 1;
        return THREE.MathUtils.clamp(1+Math.log2(s)*.32,1,3.8);
    }

    hasActiveAnimation() {
        if(!this.walkers||!this.walkers.length)return false;
        return this.walkers.some(a=>a.gone||a.path!=null||(a.startDelay||0)>0);
    }

    assignRoomSlots(items, compactLayout=false) {
        const useClinical=Boolean(this.options.zoneMode)||items.some(r=>CLINICAL_FLOORPLAN[r.zone]!=null||CLINICAL_FLOORPLAN[r.code]!=null);
        const ipdItems=items.filter(r=>r.isAdmit);
        const wellnessItems=items.filter(r=>isWellnessRoom(r));
        const opdItems=items.filter(r=>!r.isAdmit&&!isWellnessRoom(r));
        const slots=new Map();

        // 1. Left Building — OPD / ER / Dental
        let opdCols=0;
        if(opdItems.length){
            if(compactLayout){
                const ordered=opdItems.slice().sort((a,b)=>{
                    const oa=CLINICAL_FLOORPLAN[a.zone]??CLINICAL_FLOORPLAN[a.code]??(a.order!=null?a.order:99);
                    const ob=CLINICAL_FLOORPLAN[b.zone]??CLINICAL_FLOORPLAN[b.code]??(b.order!=null?b.order:99);
                    return oa-ob;
                });
                const n=ordered.length;
                opdCols=n<=2?Math.max(1,n):Math.min(4,Math.ceil(Math.min(n,8)/2));
                ordered.forEach((room,idx)=>slots.set(room.code,idx));
            } else {
                opdCols=useClinical?4:Math.max(2,Math.min(4,Math.ceil(Math.min(opdItems.length,8)/2)));
                const used=new Set();
                const overflow=[];
                for(const room of opdItems){
                    let slot=null;
                    if(useClinical){
                        if(CLINICAL_FLOORPLAN[room.zone]!=null&&CLINICAL_FLOORPLAN[room.zone]<10)slot=CLINICAL_FLOORPLAN[room.zone];
                        else if(CLINICAL_FLOORPLAN[room.code]!=null&&CLINICAL_FLOORPLAN[room.code]<10)slot=CLINICAL_FLOORPLAN[room.code];
                    }
                    if(slot!=null&&!used.has(slot)){slots.set(room.code,slot);used.add(slot);}
                    else overflow.push(room);
                }
                for(const room of overflow){
                    let candidate=0;while(used.has(candidate))candidate++;
                    slots.set(room.code,candidate);used.add(candidate);
                }
            }
        }

        // 2. Middle Building — ส่งเสริมฯ, กายภาพ, แผนไทย, จิตเวช (2x2 dedicated building)
        const wellnessSlots=new Map();
        const wellnessOrdered=wellnessItems.slice().sort((a,b)=>{
            const oa=WELLNESS_ORDER[a.zone]??WELLNESS_ORDER[a.code]??9;
            const ob=WELLNESS_ORDER[b.zone]??WELLNESS_ORDER[b.code]??9;
            return oa-ob;
        });
        const wellnessCols=wellnessOrdered.length?(wellnessOrdered.length<=2?wellnessOrdered.length:2):0;
        wellnessOrdered.forEach((room,idx)=>{
            wellnessSlots.set(room.code,idx);
            slots.set(room.code,200+idx);
        });

        // 3. Right Building — IPD Wards
        const ipdSlots=new Map();
        const ipdOrdered=ipdItems.slice().sort((a,b)=>{
            const oa=a.code==='IPD'||a.zone==='ipd'||a.zone==='ward_IPD'?0:1;
            const ob=b.code==='IPD'||b.zone==='ipd'||b.zone==='ward_IPD'?0:1;
            return oa-ob;
        });
        const ipdCols=ipdOrdered.length?Math.max(1,Math.ceil(ipdOrdered.length/2)):0;
        ipdOrdered.forEach((room,idx)=>{
            ipdSlots.set(room.code,idx);
            slots.set(room.code,100+idx);
        });

        return {cols:opdCols,wellnessCols,ipdCols,slots,wellnessSlots,ipdSlots};
    }

    update(arg1,arg2,arg3) {
        if(this.disposed||!this.renderer||!this.overlay)return;
        // Accept both update({ rooms, visits, flows, returnedCount, replaySpeed, compactLayout }) and legacy update(items, visits, opts)
        let rawRooms=[],rawVisits=[],flows=[],explicitReturned=null,replaySpeed=1,compactLayout=false;
        if(arg1&&!Array.isArray(arg1)&&typeof arg1==='object'){
            rawRooms=Array.isArray(arg1.rooms)?arg1.rooms:(Array.isArray(arg1.items)?arg1.items:[]);
            rawVisits=Array.isArray(arg1.visits)?arg1.visits:[];
            flows=Array.isArray(arg1.flows)?arg1.flows:[];
            if(arg1.returnedCount!=null)explicitReturned=Number(arg1.returnedCount);
            if(arg1.replaySpeed!=null)replaySpeed=Number(arg1.replaySpeed);
            compactLayout=Boolean(arg1.compactLayout);
        } else {
            rawRooms=Array.isArray(arg1)?arg1:[];
            rawVisits=Array.isArray(arg2)?arg2:[];
            if(arg3&&typeof arg3==='object'){
                if(Array.isArray(arg3.flows))flows=arg3.flows;
                if(arg3.returnedCount!=null)explicitReturned=Number(arg3.returnedCount);
                if(arg3.replaySpeed!=null)replaySpeed=Number(arg3.replaySpeed);
                compactLayout=Boolean(arg3.compactLayout);
            }
        }
        this.replaySpeed=Number.isFinite(replaySpeed)&&replaySpeed>0?replaySpeed:1;
        const visits=rawVisits.map(v=>this.normalizeVisit(v));
        const wasFollowing=this.followSelected;
        const prior=this.actors;
        this.returnedCount=explicitReturned!=null&&Number.isFinite(explicitReturned)?explicitReturned:visits.filter(isHome).length;

        if(!rawRooms.length&&!visits.length){
            this.roomCatalog.clear();this.roomSlots.clear();this.bedCapacities.clear();this.layoutSignature=null;
        }
        const incoming=new Map();
        for(const r of rawRooms){
            if(!r)continue;
            const norm=this.normalizeRoom(r);
            if(!norm.code||isExitCode(norm.code))continue;
            incoming.set(norm.code,norm);
        }
        if(!this.options.zoneMode&&(incoming.size||this.roomCatalog.size)){
            for(const [code,name] of [['010','ห้องเภสัชกรรม'],['007','ห้องการเงิน']]){
                if(!incoming.has(code)){
                    incoming.set(code,this.normalizeRoom({code,name:this.roomCatalog.get(code)?.name||name,count:visits.filter(v=>!isHome(v)&&v.department_code===code).length,avg_wait_minutes:null,densityLevel:'low'}));
                }
            }
        }
        for(const [code,room] of this.roomCatalog){
            if(compactLayout||room.isAdmit){
                if(!incoming.has(code)){this.roomCatalog.delete(code);this.bedCapacities.delete(code);}
                else this.roomCatalog.set(code,incoming.get(code));
            } else {
                this.roomCatalog.set(code,incoming.get(code)||{...room,count:0,waiting:0,inService:0,medianWaitMin:null,densityLevel:'low',accent:colours.low[1],floor:colours.low[0]});
            }
        }
        for(const [code,room] of incoming)this.roomCatalog.set(code,room);
        const items=[...this.roomCatalog.values()];

        const {cols,wellnessCols,ipdCols,slots,wellnessSlots,ipdSlots}=this.assignRoomSlots(items,compactLayout);
        this.roomSlots=slots;
        this.wellnessSlots=wellnessSlots;
        this.ipdSlots=ipdSlots;
        items.forEach(room=>{
            if(room.isAdmit){
                const cap=room.kind==='ward'?room.bed_inventory.length:Math.max(this.bedCapacities.get(room.code)||room.capacity||12,Math.ceil(Number(room.count)/4)*4);
                this.bedCapacities.set(room.code,cap);
            }
        });

        const layoutSignature=items.map(r=>{
            const slot=this.roomSlots.get(r.code);
            const beds=(r.bed_inventory||[]).map(b=>b.id+':'+(b.outside?1:0)).join(',');
            const cap=r.isAdmit?this.bedCapacities.get(r.code):(this.options.zoneMode!==false?Math.min(50,Math.max(1,r.capacity)):50);
            return `${r.code}@${slot}:${r.isAdmit?1:0}:${cap}:${beds}`;
        }).sort().join('|')+`#c${cols}w${wellnessCols}i${ipdCols}:${compactLayout?1:0}`;

        const layoutChanged=layoutSignature!==this.layoutSignature;

        if(layoutChanged){
            this.layoutSignature=layoutSignature;
            this.rebuildStaticScene(items,cols,wellnessCols,ipdCols);
        } else {
            this.updateRoomsInPlace(items);
        }

        // Update dynamic IPD bed blanket occupancy colors
        this.updateBedBlankets();

        // Update patient actors
        const isFirstLoad=!this.hasInitialized;
        const canAnimateExits=this.visible&&!document.hidden&&!this.paused;
        this.actors=new Map();
        const occupiedSeats=new Map(this.rooms.map(r=>[r.code,new Set()]));
        const occupiedService=new Map(this.rooms.map(r=>[r.code,new Set()]));

        // Keep existing seats/service slots stable across refreshes
        visits.forEach(v=>{
            const old=prior.get(v.id);
            if(!old||old.exiting||old.gone||isHome(v))return;
            const room=this.findRoom(v.department_code)||this.findRoom(v.zone);
            if(!room||room.kind==='ward')return;
            if(old.room?.code!==room.code)return;
            const wantService=v.status==='in_service';
            if(wantService&&old.slotType==='service'&&old.slot<room.serviceSlots.length){
                occupiedService.get(room.code)?.add(old.slot);
            } else if(!wantService&&old.slotType==='seat'){
                occupiedSeats.get(room.code)?.add(old.slot);
            }
        });

        // Count exits already in progress (expire immediately if hidden/paused!)
        let activeExits=0;
        let newExitBatchIdx=0;
        for(const [,actor] of prior){
            if(actor.exiting&&!actor.gone){
                if(!canAnimateExits){actor.gone=true;}
                else activeExits++;
            }
        }

        const primitives={mesh:this.mesh.bind(this),box:this.box,sphere:this.sphere,capsule:this.capsule};

        visits.forEach((visit,index)=>{
            const old=prior.get(visit.id);
            if(isHome(visit)){
                if(!old||old.gone)return;
                old.visit=visit;
                if(!canAnimateExits){old.gone=true;return;}
                if(old.exiting){this.actors.set(visit.id,old);return;}
                if(activeExits>=MAX_CONCURRENT_EXITS){old.gone=true;return;}
                old.exiting=true;
                const laneOffset=((newExitBatchIdx%5)-2)*.3; // ±0.6m Z-lane spread
                old.startDelay=newExitBatchIdx*.35; // small stagger so avatars never clump at doorway
                this.startPath(old,this.routeOutside(old.root.position.clone(),laneOffset));
                activeExits++;newExitBatchIdx++;
                this.actors.set(visit.id,old);
                return;
            }

            if(visit.status==='admitted'){
                const ipdRoom=this.findRoom(visit.department_code)||this.findRoom('IPD')||this.findRoom('ward_IPD');
                if(!ipdRoom){
                    if(old&&!old.gone)old.gone=true;
                    return;
                }
            }
            const room=visit.status==='admitted'
                ?(this.findRoom(visit.department_code)||this.findRoom('IPD')||this.findRoom('ward_IPD'))
                :(this.findRoom(visit.department_code)||this.findRoom(visit.zone));
            if(!room)return;

            const wantService=!room.isAdmit&&visit.status==='in_service';
            const sameRoom=Boolean(old&&!old.exiting&&!old.gone&&old.room?.code===room.code);
            let slot=0, slotType=room.isAdmit?'bed':'seat', target=null;

            if(room.isAdmit){
                const reserved=occupiedSeats.get(room.code);
                if(room.kind==='ward'&&visit.bed_id){
                    slot=room.beds.findIndex(b=>b.id===visit.bed_id);
                    if(slot<0||reserved.has(slot))return;
                    reserved.add(slot);
                } else {
                    if(sameRoom&&old.slot>=0&&old.slot<room.beds.length&&!reserved.has(old.slot)){
                        slot=old.slot;
                    } else {
                        slot=0;while(slot<room.beds.length&&reserved.has(slot))slot++;
                        if(slot>=room.beds.length)return;
                    }
                    reserved.add(slot);
                }
                target=this.slotPosition(room,slot,'bed');
            } else if(wantService&&room.serviceSlots.length){
                const reservedSvc=occupiedService.get(room.code);
                if(sameRoom&&old.slotType==='service'&&old.slot<room.serviceSlots.length){
                    slot=old.slot;reservedSvc.add(slot);slotType='service';
                } else {
                    let freeSvc=0;while(freeSvc<room.serviceSlots.length&&reservedSvc.has(freeSvc))freeSvc++;
                    if(freeSvc<room.serviceSlots.length){
                        slot=freeSvc;reservedSvc.add(slot);slotType='service';
                    } else {
                        // Service desk full — fall back to a seat while still showing glowing service ring
                        const reservedSeat=occupiedSeats.get(room.code);
                        slot=sameRoom&&old.slotType==='seat'?old.slot:0;
                        if(!(sameRoom&&old.slotType==='seat')){while(reservedSeat.has(slot))slot++;}
                        reservedSeat.add(slot);slotType='seat';
                    }
                }
                target=this.slotPosition(room,slot,slotType);
            } else {
                const reservedSeat=occupiedSeats.get(room.code);
                const keepSeat=sameRoom&&old.slotType==='seat';
                slot=keepSeat?old.slot:0;
                if(!keepSeat){while(reservedSeat.has(slot))slot++;reservedSeat.add(slot);}
                // Offer vacant seats to standing overflow
                if(slot>=room.seats.length){
                    for(let s=0;s<room.seats.length;s++){
                        if(!reservedSeat.has(s)){reservedSeat.delete(slot);reservedSeat.add(s);slot=s;break;}
                    }
                }
                slotType='seat';
                target=this.slotPosition(room,slot,'seat');
            }

            const actor=old||{...makeHuman(visit.id,primitives,visit.appearance),phase:index};
            if(old&&actor.appearanceKey!==appearanceKey(visit.appearance)){
                const replacement=makeHuman(visit.id,primitives,visit.appearance);
                replacement.root.position.copy(actor.root.position);
                replacement.root.rotation.copy(actor.root.rotation);
                Object.assign(actor,replacement);
            }
            const oldSlot=old?.slot, oldSlotType=old?.slotType;
            const movedRoom=Boolean(old&&!sameRoom);
            const targetChanged=Boolean(old&&actor.target?.distanceTo(target)>.05);
            actor.visit=visit;actor.slot=slot;actor.slotType=slotType;actor.target=target;actor.room=room;
            actor.exiting=false;actor.gone=false;actor.startDelay=0;

            const placeDirectly=(!old&&(isFirstLoad||visit.isInitial===true||room.isAdmit))||this.paused;
            if(placeDirectly){
                actor.root.position.copy(target);
                actor.path=null;actor.segment=0;actor.progress=0;
                this.rest(actor);
            } else if(!old||movedRoom||oldSlot!==slot||oldSlotType!==slotType||targetChanged||(actor.root.position.distanceTo(target)>.05&&!actor.path)){
                const start=old?actor.root.position.clone():new THREE.Vector3(room.x,.1,room.wingZ+((index%3)-1)*.6);
                this.startPath(actor,this.routeToSlot(start,room,target));
            }
            actor.path?actor.pose(actor.phase,true):this.rest(actor);
            this.actors.set(visit.id,actor);
        });

        // Keep already-departing visible actors walking out even if omitted from next snapshot
        if(canAnimateExits){
            for(const [id,actor] of prior){
                if(actor.exiting&&!actor.gone&&!this.actors.has(id))this.actors.set(id,actor);
            }
        }

        if(items.length||visits.length)this.hasInitialized=true;
        this.rebuildPeople();
        this.updateServiceRings();
        this.updateFlows(flows);
        if(layoutChanged||!this.fitted){this.fit();this.fitted=true;}
        this.followSelected=wasFollowing;
        this.publishCounts();
        this.draw();
        this.wake();
    }

    rebuildStaticScene(items,cols,wellnessCols=0,ipdCols=0) {
        this.furniture.forEach(m=>m.dispose());
        this.furniture=[];
        this.floorMeshes=[];
        this.staticGroup.clear();
        this.overlay.replaceChildren();
        this.htmlSigns=[];
        this.roomMarkers.clear();
        this.exitMarkers=[];
        this.lastSelection=undefined;

        const ipdItems=items.filter(r=>r.isAdmit);
        const wellnessItems=items.filter(r=>isWellnessRoom(r));
        const opdItems=items.filter(r=>!r.isAdmit&&!isWellnessRoom(r));

        const bedRows=Math.max(0,...ipdItems.map(r=>Math.ceil((r.kind==='ward'?r.bed_inventory.filter(b=>!b.outside).length:this.bedCapacities.get(r.code))/(r.kind==='ward'?8:4))));
        const outsideRows=Math.max(0,...ipdItems.map(r=>Math.ceil((r.bed_inventory||[]).filter(b=>b.outside).length/4)));
        this.corridorHalf=Math.max(4,outsideRows?outsideRows*2.8+2.4:4);
        const maxOverflow=Math.max(0,...items.filter(r=>!r.isAdmit).map(r=>Number(r.count)-(this.options.zoneMode!==false?Math.min(50,Math.max(1,Number(r.capacity)||50)):50)));
        this.roomDepth=Math.max(12.4,Math.ceil(maxOverflow/3)*.78+2.3,bedRows*2.8+3);
        const wingStep=this.roomDepth*2+this.corridorHalf*2+6.2;
        const depthFor=item=>item.kind==='ward'?Math.max(12.4,Math.ceil(item.bed_inventory.filter(b=>!b.outside).length/8)*2.8+3):item.isAdmit?this.roomDepth:Math.max(12.4,Math.ceil(Math.max(0,Number(item.count)-(Number(item.capacity)||50))/3)*.78+2.3);

        const g=this.staticGroup;
        this.exitWings=[];
        const builtRooms=[];
        let allMinZ=Infinity, allMaxZ=-Infinity;
        let worldMinX=Infinity, worldMaxX=-Infinity;
        let cursorRightX=0;
        let prevHasBuilding=false;
        let prevMinZ=-this.corridorHalf-1, prevMaxZ=this.corridorHalf+1, prevCenterZ=0;
        const courtyardGap=9.4;

        const addCourtyard=(leftX, minZ, maxZ, walkwayZ1, walkwayZ2)=>{
            const cx=leftX+courtyardGap/2;
            this.boxAt(g,'#d5e8d9',cx,-.04,(minZ+maxZ)/2,courtyardGap,.08,maxZ-minZ);
            this.boxAt(g,'#f6faf7',cx,.035,walkwayZ1,courtyardGap-.4,.035,3.2);
            if(walkwayZ2!=null&&Math.abs(walkwayZ2-walkwayZ1)>.5){
                this.boxAt(g,'#f6faf7',cx,.035,walkwayZ2,courtyardGap-.4,.035,2.6);
            }
            this.makePlant(leftX+2.8,walkwayZ1+3.4,g);
            this.makePlant(leftX+2.8,walkwayZ1-3.4,g);
            this.makePlant(leftX+courtyardGap-2.6,(walkwayZ2??walkwayZ1)+3.4,g);
            this.makePlant(leftX+courtyardGap-2.6,(walkwayZ2??walkwayZ1)-3.4,g);
        };

        // --- BUILDING 1 (LEFT): OPD / ER / Dental ---
        const opdMaxSlot=opdItems.length?Math.max(...opdItems.map(r=>this.roomSlots.get(r.code))):0;
        const opdBanks=opdItems.length?Math.max(1,Math.ceil((opdMaxSlot+1)/(cols*2))):0;
        this.buildingWidth=opdItems.length?cols*14.2+4:0;
        this.spineX=opdItems.length?-cols*7.1-1.15:0;
        this.exitX=this.buildingWidth/2+5.4;

        if(opdItems.length){
            const opdExtents=opdItems.map(item=>{
                const slot=this.roomSlots.get(item.code),bank=Math.floor(slot/(cols*2)),side=slot%(cols*2)<cols?-1:1;
                return {wing:bank*wingStep,side,depth:depthFor(item)};
            });
            const opdMinZ=Math.min(-this.corridorHalf,...opdExtents.map(r=>r.wing+(r.side<0?-this.corridorHalf-r.depth:this.corridorHalf)))-1;
            const opdMaxZ=Math.max((opdBanks-1)*wingStep+this.corridorHalf,...opdExtents.map(r=>r.wing+(r.side>0?this.corridorHalf+r.depth:-this.corridorHalf)))+1;
            const opdCenterZ=(opdMinZ+opdMaxZ)/2;
            const opdDepth=opdMaxZ-opdMinZ;
            allMinZ=Math.min(allMinZ,opdMinZ);allMaxZ=Math.max(allMaxZ,opdMaxZ);
            worldMinX=Math.min(worldMinX,-this.buildingWidth/2);
            worldMaxX=Math.max(worldMaxX,this.buildingWidth/2);

            this.boxAt(g,'#c5d9e1',0,-.23,opdCenterZ,this.buildingWidth,.45,opdDepth);
            this.boxAt(g,'#ecf3f4',0,0,opdCenterZ,this.buildingWidth-.12,.04,opdDepth-.12);
            this.boxAt(g,'#fbfdfd',this.spineX,.035,opdCenterZ,1.9,.035,opdDepth-.2);

            for(let b=0;b<opdBanks;b++){
                const cz=b*wingStep;this.exitWings.push(cz);
                this.boxAt(g,'#fbfdfd',0,.035,cz,this.buildingWidth-.2,.035,this.corridorHalf*2);
                this.boxAt(g,'#b9d5d3',0,.06,cz,this.buildingWidth-.2,.012,.07);
                for(const offset of [-1.65,1.65])this.boxAt(g,'#289789',this.buildingWidth/2-.4,1.15,cz+offset,.16,2.3,.16);
                this.boxAt(g,'#289789',this.buildingWidth/2-.4,2.3,cz,.18,.22,3.46);
                if(b===0){
                    const exitSign=this.marker('046','ออก →','ทางออก · กลับบ้าน',new THREE.Vector3(this.buildingWidth/2+.6,2.2,cz),'#289789','above',3,'exit');
                    exitSign.isExit=true;
                    exitSign.element.classList.add('mf-exit-marker');
                    this.exitMarkers.push(exitSign);
                }
            }

            opdItems.forEach(item=>{
                const i=this.roomSlots.get(item.code);
                const bank=Math.floor(i/(cols*2)),local=i%(cols*2),side=local<cols?-1:1;
                const wingZ=bank*wingStep;
                const depth=depthFor(item);
                const capacity=this.options.zoneMode!==false?Math.min(50,Math.max(1,item.capacity)):50;
                builtRooms.push({...item,depth,capacity,x:(local%cols-(cols-1)/2)*14.2,z:wingZ+side*(this.corridorHalf+depth/2),side,wingZ});
            });

            cursorRightX=this.buildingWidth/2;
            prevHasBuilding=true;
            prevMinZ=opdMinZ;prevMaxZ=opdMaxZ;prevCenterZ=opdCenterZ;
        }

        // --- BUILDING 2 (MIDDLE): ส่งเสริมฯ, กายภาพ, แผนไทย, จิตเวช ---
        if(wellnessItems.length){
            const wCols=Math.max(1,wellnessCols);
            const wWidth=wCols*14.2+4;
            const wCenterX=prevHasBuilding?cursorRightX+courtyardGap+wWidth/2:0;
            const wWingZ=prevHasBuilding?prevCenterZ:0;
            if(!this.exitWings.length)this.exitWings.push(wWingZ);

            const wExtents=wellnessItems.map(item=>{
                const idx=this.wellnessSlots?.get(item.code)??0;
                const side=idx<wCols?-1:1;
                return {wing:wWingZ,side,depth:depthFor(item)};
            });
            const wMinZ=Math.min(wWingZ-this.corridorHalf,...wExtents.map(r=>r.wing+(r.side<0?-this.corridorHalf-r.depth:this.corridorHalf)))-1;
            const wMaxZ=Math.max(wWingZ+this.corridorHalf,...wExtents.map(r=>r.wing+(r.side>0?this.corridorHalf+r.depth:-this.corridorHalf)))+1;
            const wCenterZ=(wMinZ+wMaxZ)/2;
            const wDepth=wMaxZ-wMinZ;
            allMinZ=Math.min(allMinZ,wMinZ);allMaxZ=Math.max(allMaxZ,wMaxZ);
            worldMinX=Math.min(worldMinX,wCenterX-wWidth/2);
            worldMaxX=Math.max(worldMaxX,wCenterX+wWidth/2);

            if(prevHasBuilding){
                addCourtyard(cursorRightX,Math.min(prevMinZ,wMinZ),Math.max(prevMaxZ,wMaxZ),0,wWingZ);
            }

            // Distinct warm sage-green architectural styling for Wellness Building (ส่งเสริม/กายภาพ/แผนไทย/จิตเวช)
            this.boxAt(g,'#bdd7be',wCenterX,-.23,wCenterZ,wWidth,.45,wDepth);
            this.boxAt(g,'#edf6ec',wCenterX,0,wCenterZ,wWidth-.12,.04,wDepth-.12);
            this.boxAt(g,'#fbfefb',wCenterX,.035,wWingZ,wWidth-.2,.035,this.corridorHalf*2);
            this.boxAt(g,'#9cc49f',wCenterX,.06,wWingZ,wWidth-.2,.012,.07);
            // Entrance frame on left wall + east doorway
            for(const offset of [-1.5,1.5])this.boxAt(g,'#4b8f62',wCenterX-wWidth/2+.35,1.15,wWingZ+offset,.16,2.3,.16);
            this.boxAt(g,'#4b8f62',wCenterX-wWidth/2+.35,2.3,wWingZ,.18,.22,3.16);
            for(const offset of [-1.5,1.5])this.boxAt(g,'#4b8f62',wCenterX+wWidth/2-.35,1.15,wWingZ+offset,.16,2.3,.16);
            this.boxAt(g,'#4b8f62',wCenterX+wWidth/2-.35,2.3,wWingZ,.18,.22,3.16);
            if(!opdItems.length){
                this.buildingWidth=wWidth;
                this.exitX=wCenterX+wWidth/2+5.4;
                const exitSign=this.marker('046','ออก →','ทางออก · กลับบ้าน',new THREE.Vector3(wCenterX+wWidth/2+.6,2.2,wWingZ),'#4b8f62','above',3,'exit');
                exitSign.isExit=true;
                exitSign.element.classList.add('mf-exit-marker');
                this.exitMarkers.push(exitSign);
            }

            wellnessItems.forEach(item=>{
                const idx=this.wellnessSlots?.get(item.code)??0;
                const side=idx<wCols?-1:1;
                const col=idx%wCols;
                const depth=depthFor(item);
                const capacity=this.options.zoneMode!==false?Math.min(50,Math.max(1,item.capacity)):50;
                const x=wCenterX+(col-(wCols-1)/2)*14.2;
                builtRooms.push({...item,depth,capacity,x,z:wWingZ+side*(this.corridorHalf+depth/2),side,wingZ:wWingZ});
            });

            cursorRightX=wCenterX+wWidth/2;
            prevHasBuilding=true;
            prevMinZ=wMinZ;prevMaxZ=wMaxZ;prevCenterZ=wCenterZ;
        }

        // --- BUILDING 3 (RIGHT): IPD WARDS ---
        if(ipdItems.length){
            const iCols=Math.max(1,ipdCols);
            const ipdBuildingWidth=iCols*14.2+4;
            const ipdCenterX=prevHasBuilding?cursorRightX+courtyardGap+ipdBuildingWidth/2:0;
            const ipdWingZ=prevHasBuilding?prevCenterZ:0;
            if(!this.exitWings.length)this.exitWings.push(ipdWingZ);

            const ipdExtents=ipdItems.map(item=>{
                const idx=this.ipdSlots?.get(item.code)??0;
                const side=idx<iCols?-1:1;
                return {wing:ipdWingZ,side,depth:depthFor(item)};
            });
            const ipdMinZ=Math.min(ipdWingZ-this.corridorHalf,...ipdExtents.map(r=>r.wing+(r.side<0?-this.corridorHalf-r.depth:this.corridorHalf)))-1;
            const ipdMaxZ=Math.max(ipdWingZ+this.corridorHalf,...ipdExtents.map(r=>r.wing+(r.side>0?this.corridorHalf+r.depth:-this.corridorHalf)))+1;
            const ipdCenterZ=(ipdMinZ+ipdMaxZ)/2;
            const ipdDepth=ipdMaxZ-ipdMinZ;
            allMinZ=Math.min(allMinZ,ipdMinZ);allMaxZ=Math.max(allMaxZ,ipdMaxZ);
            worldMinX=Math.min(worldMinX,ipdCenterX-ipdBuildingWidth/2);
            worldMaxX=Math.max(worldMaxX,ipdCenterX+ipdBuildingWidth/2);

            if(prevHasBuilding){
                addCourtyard(cursorRightX,Math.min(prevMinZ,ipdMinZ),Math.max(prevMaxZ,ipdMaxZ),prevCenterZ,ipdWingZ);
            }

            // Distinct cool blue-slate architectural styling for IPD Building
            this.boxAt(g,'#b7cfe0',ipdCenterX,-.23,ipdCenterZ,ipdBuildingWidth,.45,ipdDepth);
            this.boxAt(g,'#e9f2f7',ipdCenterX,0,ipdCenterZ,ipdBuildingWidth-.12,.04,ipdDepth-.12);
            this.boxAt(g,'#fbfdff',ipdCenterX,.035,ipdWingZ,ipdBuildingWidth-.2,.035,this.corridorHalf*2);
            this.boxAt(g,'#9fc2db',ipdCenterX,.06,ipdWingZ,ipdBuildingWidth-.2,.012,.07);
            for(const offset of [-1.5,1.5])this.boxAt(g,'#4b84ad',ipdCenterX-ipdBuildingWidth/2+.35,1.15,ipdWingZ+offset,.16,2.3,.16);
            this.boxAt(g,'#4b84ad',ipdCenterX-ipdBuildingWidth/2+.35,2.3,ipdWingZ,.18,.22,3.16);

            ipdItems.forEach(item=>{
                const idx=this.ipdSlots?.get(item.code)??0;
                const side=idx<iCols?-1:1;
                const col=idx%iCols;
                const depth=depthFor(item);
                const capacity=this.bedCapacities.get(item.code);
                const x=ipdCenterX+(col-(iCols-1)/2)*14.2;
                builtRooms.push({...item,depth,capacity,x,z:ipdWingZ+side*(this.corridorHalf+depth/2),side,wingZ:ipdWingZ});
            });
        } else if(prevHasBuilding){
            // No IPD building: add green lawn on the east side of the rightmost building
            this.boxAt(g,'#d5e8d9',cursorRightX+3.8,-.04,prevCenterZ,7.6,.08,prevMaxZ-prevMinZ);
            this.boxAt(g,'#f6faf7',cursorRightX+3.3,.035,prevCenterZ,6.8,.035,3.2);
            this.makePlant(cursorRightX+3,prevCenterZ+3,g);
            worldMaxX=Math.max(worldMaxX,cursorRightX+7.6);
        }

        if(!Number.isFinite(allMinZ)){allMinZ=-10;allMaxZ=10;}
        if(!Number.isFinite(worldMinX)){worldMinX=-15;worldMaxX=15;}
        this.centerX=(worldMinX+worldMaxX)/2;
        this.width=(worldMaxX-worldMinX)+6;
        this.centerZ=(allMinZ+allMaxZ)/2;
        this.depth=allMaxZ-allMinZ;

        this.rooms=builtRooms;

        this.roomLookup.clear();this.zoneLookup.clear();
        for(const room of this.rooms){
            this.roomLookup.set(room.code,room);
            if(room.code==='IPD'&&!this.roomLookup.has('045'))this.roomLookup.set('045',room);
            if(room.zone){this.zoneLookup.set(room.zone,room);this.zoneLookup.set(room.zone.toLowerCase(),room);}
        }

        this.chairs=new THREE.Group();
        this.rooms.forEach(room=>this.buildRoom(room));
        this.chairs.updateMatrixWorld(true);
        const chairMeshes=[];
        this.chairs.traverse(mesh=>{if(mesh.isMesh)chairMeshes.push({mesh});});
        this.furniture=batch(this.staticGroup,chairMeshes);
        this.furniture.forEach(inst=>{
            inst.userData.entries.forEach(({mesh},i)=>inst.setMatrixAt(i,mesh.matrixWorld));
            inst.instanceMatrix.needsUpdate=true;
        });
        this.updateExitMarkers();
    }

    updateRoomsInPlace(items) {
        const byCode=new Map(items.map(r=>[r.code,r]));
        for(const room of this.rooms){
            const next=byCode.get(room.code);
            if(!next)continue;
            room.name=next.name;
            room.count=next.count;
            room.waiting=next.waiting;
            room.inService=next.inService;
            room.completedToday=next.completedToday;
            room.medianWaitMin=next.medianWaitMin;
            room.densityLevel=next.densityLevel;
            room.accent=next.accent;
            room.floor=next.floor;
            room.occupied=next.occupied;
            room.bed_inventory=next.bed_inventory;
            if(room.floorMesh)room.floorMesh.material=this.material(room.floor);
            if(room.accentMesh)room.accentMesh.material=this.material(room.accent);
            const markerSign=this.roomMarkers.get(room.code);
            if(markerSign)this.applyRoomMarkerContent(markerSign,room);
        }
        this.updateExitMarkers();
    }

    rebuildPeople() {
        this.batches.forEach(mesh=>{this.dynamicGroup.remove(mesh);mesh.dispose();});
        this.walkers=[...this.actors.values()];
        const meshes=[];
        this.walkers.forEach(actor=>{
            actor.root.updateMatrixWorld(true);
            actor.root.traverse(mesh=>{if(mesh.isMesh)meshes.push({mesh,actor});});
        });
        this.batches=batch(this.dynamicGroup,meshes);
    }

    publishCounts() {
        this.options.onCounts?.({
            visits:this.walkers.filter(w=>!w.exiting&&!w.gone).length,
            seats:(this.rooms||[]).reduce((n,r)=>n+(r.seats?.length||0),0),
            hasAdmit:(this.rooms||[]).some(r=>r.isAdmit),
            standing:this.walkers.filter(w=>!w.exiting&&!w.gone&&!w.room.isAdmit&&w.slotType==='seat'&&w.slot>=w.room.seats.length).length,
            leaving:this.walkers.filter(w=>w.exiting&&!w.gone).length,
            returned:this.returnedCount||0
        });
    }

    slotPosition(room,slot,slotType='seat') {
        if(room.isAdmit||slotType==='bed'){const bed=room.beds[slot];return new THREE.Vector3(bed.x,.1,bed.z);}
        if(slotType==='service'&&room.serviceSlots[slot]){const s=room.serviceSlots[slot];return new THREE.Vector3(s.x,.1,s.z);}
        if(slot<room.seats.length){const seat=room.seats[slot];return new THREE.Vector3(seat.x,.1,seat.z);}
        const standing=slot-room.seats.length,col=standing%3,row=Math.floor(standing/3);
        return new THREE.Vector3(room.x+5.25+col*.64,.1,room.wingZ+room.side*(this.corridorHalf+1.2+row*.78));
    }

    toCorridor(start, laneOffset=0) {
        const points=[start];
        const room=(this.rooms||[]).find(r=>Math.abs(start.x-r.x)<7.1&&(start.z-r.wingZ)*r.side>(r.kind==='ward'?1:this.corridorHalf)&&(start.z-r.wingZ)*r.side<this.corridorHalf+r.depth);
        if(room){
            if(Math.abs(start.x-room.x)>.8){
                const nearDesk=!room.isAdmit&&Math.abs(start.z-room.wingZ)>this.corridorHalf+room.depth-3.5;
                const aisleZ=start.z+room.side*(room.isAdmit?-1.45:nearDesk?-.55:.65);
                points.push(new THREE.Vector3(start.x,.1,aisleZ),new THREE.Vector3(room.x,.1,aisleZ));
            }
            points.push(new THREE.Vector3(room.x,.1,room.wingZ+laneOffset));
        } else {
            const wing=(this.exitWings||[0]).reduce((best,z)=>Math.abs(z-start.z)<Math.abs(best-start.z)?z:best,(this.exitWings||[0])[0]||0);
            if(Math.abs(start.x-this.spineX)<1.1)points.push(new THREE.Vector3(this.spineX,.1,wing+laneOffset));
            else points.push(new THREE.Vector3(start.x,.1,wing+laneOffset));
        }
        return points;
    }

    routeToSlot(start,room,target) {
        const points=this.toCorridor(start),corridor=points[points.length-1];
        if(Math.abs(corridor.z-room.wingZ)>.8)points.push(new THREE.Vector3(this.spineX,.1,corridor.z),new THREE.Vector3(this.spineX,.1,room.wingZ));
        const nearDesk=!room.isAdmit&&Math.abs(target.z-room.wingZ)>this.corridorHalf+room.depth-3.5;
        const approachZ=target.z+room.side*(room.isAdmit?-1.45:nearDesk?-.55:.65);
        points.push(new THREE.Vector3(room.x,.1,room.wingZ),new THREE.Vector3(room.x,.1,approachZ),new THREE.Vector3(target.x,.1,approachZ),target.clone());
        return points.filter((p,i)=>i===0||p.distanceTo(points[i-1])>.01);
    }

    routeOutside(start, laneOffset=0) {
        const clampedLane=THREE.MathUtils.clamp(laneOffset,-.6,.6);
        const points=this.toCorridor(start,clampedLane),wingZ=points[points.length-1].z;
        points.push(new THREE.Vector3(this.buildingWidth/2,.1,wingZ),new THREE.Vector3(this.exitX,.1,wingZ));
        return points.filter((p,i)=>i===0||p.distanceTo(points[i-1])>.01);
    }

    startPath(actor,points) {
        actor.root.position.copy(points[0]);
        actor.path=points;actor.segment=0;actor.progress=0;
        actor.pose(actor.phase,false);
    }

    rest(actor) {
        if(actor.room.isAdmit){actor.root.rotation.y=actor.room.beds[actor.slot]?.face??0;actor.lie();return;}
        actor.root.rotation.y=actor.room.side<0?Math.PI:0;
        if(actor.slotType==='service'){actor.serve();return;}
        actor.slot<actor.room.seats.length?actor.sit():actor.pose(actor.phase,false);
    }

    move(actor,dt) {
        if(actor.gone)return;
        if(actor.startDelay>0){
            actor.startDelay-=dt;
            this.rest(actor);
            return;
        }
        if(!actor.path){this.rest(actor);return;}
        const mult=this.speedMultiplier();
        let distance=dt*(actor.walkSpeed??2.2)*mult;
        actor.phase+=distance*(actor.phasePerMetre??5.5);
        while(distance>0&&actor.path){
            const a=actor.path[actor.segment],b=actor.path[actor.segment+1];
            if(!b){actor.path=null;break;}
            const length=a.distanceTo(b),remain=length-actor.progress;
            if(distance>=remain){
                actor.root.position.copy(b);distance-=remain;actor.segment++;actor.progress=0;
                if(actor.segment>=actor.path.length-1){actor.path=null;actor.root.rotation.y=actor.room.side<0?Math.PI:0;}
            } else {
                actor.progress+=distance;distance=0;
                actor.root.position.lerpVectors(a,b,actor.progress/length);
                actor.root.rotation.y=Math.atan2(b.x-a.x,b.z-a.z);
            }
        }
        if(!actor.path&&actor.exiting){actor.gone=true;return;}
        actor.path?actor.pose(actor.phase,true):this.rest(actor);
    }

    fit() {
        if(this.disposed||!this.renderer)return;
        this.followSelected=false;this.viewMode='overview';this.focusCode=null;this.camera.zoom=1;
        this.target.set(this.centerX??2.5,0,this.centerZ||0);
        this.updateFlows(this.latestFlows);
        this.resize();
    }

    resize() {
        if(this.disposed||!this.renderer)return;
        if(this.viewMode==='overview'){
            const w=Math.max(1,this.host.clientWidth),h=Math.max(1,this.host.clientHeight),aspect=w/h;
            const vertical=(this.depth||15)*this.offset.y/this.offset.length()+8;
            this.span=Math.max(vertical/(2*Math.max(.35,1-130/h)),((this.width||36)+6)/(2*aspect*Math.max(.35,1-90/w)));
        } else if(this.viewMode==='room'){
            const room=this.rooms?.find(r=>r.code===this.focusCode);
            const aspect=Math.max(.4,this.host.clientWidth/Math.max(1,this.host.clientHeight));
            const base=this.focusCode==='046'?10:room?.kind==='ward'?Math.max(9,(room.depth+this.corridorHalf-1)*.37+3):9;
            const minZoom=room?.isAdmit?BED_ZOOM_THRESHOLD+.05:1;
            this.camera.zoom=THREE.MathUtils.clamp(Math.max(minZoom,this.span/Math.max(base,base/aspect)),.65,5);
        }
        super.resize();
    }

    zoom(factor) {this.viewMode='custom';super.zoom(factor);}
    pan(dx,dy) {this.followSelected=false;this.viewMode='custom';super.pan(dx,dy);}

    focus(codeOrZone) {
        if(this.disposed||!this.renderer)return;
        this.followSelected=false;
        if(isExitCode(codeOrZone)){
            this.viewMode='room';this.focusCode='046';
            this.target.set(this.buildingWidth/2,.5,(this.exitWings||[0])[0]||0);
            this.resize();this.options.onFocus?.('046');return;
        }
        const room=this.findRoom(codeOrZone);if(!room)return;
        this.viewMode='room';this.focusCode=room.code;
        this.updateFlows(this.latestFlows);
        this.target.set(room.x,.5,room.z-room.side*(room.kind==='ward'?(this.corridorHalf-1)/2:1.2));
        this.resize();this.draw();this.options.onFocus?.(room.code);
    }

    draw() {
        if(this.disposed||!this.renderer)return;
        if(this.walkers?.some(actor=>actor.gone)){
            for(const actor of this.walkers)if(actor.gone)this.actors.delete(actor.visit.id);
            this.rebuildPeople();this.updateServiceRings();this.publishCounts();
        }
        if(this.batches?.length){
            this.walkers.forEach(actor=>actor.root.updateMatrixWorld(true));
            this.batches.forEach(inst=>{
                inst.userData.entries.forEach(({mesh},i)=>inst.setMatrixAt(i,mesh.matrixWorld));
                inst.instanceMatrix.needsUpdate=true;
            });
        }
        if(this.serviceRingsMesh)this.syncServiceRings();
        const selected=this.actors?.get(this.selectedVisitId);
        if(this.selection){
            this.selection.visible=!!selected&&!selected.gone;
            this.selectionLabel.hidden=!this.selection.visible;
            if(this.selection.visible){
                this.selection.position.copy(selected.root.position);
                this.selectionPin.position.y=(selected.avatarHeight??1.95)+.55;
                if(this.followSelected){this.target.x=selected.root.position.x;this.target.z=selected.root.position.z;}
                this.selectionLabel.textContent=selected.visit.bed_label?'เตียง '+selected.visit.bed_label:selected.visit.queue_no!=null?'คิว '+selected.visit.queue_no:'Visit ที่เลือก';
            }
        }
        super.draw();
        if(this.selection?.visible){
            const point=this.selection.position.clone().add(new THREE.Vector3(0,(selected.avatarHeight??1.95)+1.1,0)).project(this.camera);
            this.selectionLabel.hidden=Math.abs(point.x)>1||Math.abs(point.y)>1||Math.abs(point.z)>1;
            this.selectionLabel.style.left=((point.x+1)*this.host.clientWidth/2)+'px';
            this.selectionLabel.style.top=((1-point.y)*this.host.clientHeight/2)+'px';
        }
        if(!this.overlay)return;
        const w=this.host.clientWidth,h=this.host.clientHeight;
        const occupied=[];
        // Prioritize room markers (1) over IPD bed markers (2) over exit portal marker (3)
        const orderedSigns=(this.htmlSigns||[]).slice().sort((a,b)=>(a.priority||1)-(b.priority||1));
        for(const sign of orderedSigns){
            if(sign.bed&&this.camera.zoom<BED_ZOOM_THRESHOLD){sign.element.hidden=true;continue;}
            const p=sign.position.clone().project(this.camera),x=(p.x+1)*w/2,y=(1-p.y)*h/2;
            const offScreen=p.z<-1||p.z>1||x<-40||x>w+40||y<-30||y>h+30;
            if(offScreen){sign.element.hidden=true;continue;}
            sign.element.hidden=false;
            const elW=sign.element.offsetWidth||sign.width||84;
            const elH=sign.element.offsetHeight||sign.height||30;
            const top=sign.placement==='below'?y+3:y-elH-3;
            const clampedX=Math.max(elW/2+4,Math.min(w-elW/2-4,x));
            const clampedTop=Math.max(4,Math.min(h-elH-4,top));
            const rect={left:clampedX-elW/2-2,right:clampedX+elW/2+2,top:clampedTop-1,bottom:clampedTop+elH+1};
            // NEVER hide primary room labels or the exit portal; only suppress overlapping bed numbers
            if(sign.bed&&occupied.some(r=>rect.left<r.right&&rect.right>r.left&&rect.top<r.bottom&&rect.bottom>r.top)){
                sign.element.hidden=true;
                continue;
            }
            occupied.push(rect);
            sign.element.style.transform=`translate(${clampedX}px,${clampedTop}px) translate(-50%,0)`;
        }
        if(this.lastSelection!==this.focusCode){
            this.lastSelection=this.focusCode;
            [...this.overlay.children].forEach(el=>{
                const isSel=el.dataset.code===this.focusCode;
                el.classList.toggle('is-selected',isSel);
                el.setAttribute('aria-pressed',String(isSel));
            });
        }
    }

    setupInput() {
        super.setupInput();
        const canvas=this.renderer.domElement;let press=null;
        canvas.addEventListener('pointerdown',e=>{press={x:e.clientX,y:e.clientY};});
        canvas.addEventListener('pointerup',e=>{
            if(!press||Math.hypot(e.clientX-press.x,e.clientY-press.y)>6)return;
            const r=canvas.getBoundingClientRect();
            this.pointer.set((e.clientX-r.left)/r.width*2-1,-(e.clientY-r.top)/r.height*2+1);
            this.raycaster.setFromCamera(this.pointer,this.camera);
            // Compute bounding spheres lazily on click only (never per-frame)
            for(const inst of this.batches||[])inst.computeBoundingSphere();
            const hit=this.raycaster.intersectObjects(this.batches||[],false)[0];
            if(hit){
                const actor=hit.object.userData.entries[hit.instanceId]?.actor;
                if(actor&&!actor.gone){this.options.onSelect?.(actor.visit);return;}
            }
            const floorHit=this.raycaster.intersectObjects(this.floorMeshes||[],false)[0];
            if(floorHit){
                const room=this.roomLookup.get(floorHit.object.userData.roomCode);
                if(room){
                    this.focus(room.code);
                    this.options.onSelectZone?.(room.zone||room.code,room);
                }
            }
        });
    }

    selectVisit(id) {
        if(this.disposed||!this.renderer)return;
        const actor=this.actors.get(id);
        if(actor){this.focus(actor.room?.code||actor.visit.department_code);this.options.onSelect?.(actor.visit);}
    }

    highlightVisit(id,follow=null) {
        if(this.disposed||!this.renderer)return;
        this.selectedVisitId=id;if(follow!==null)this.followSelected=follow;this.draw();
    }

    replayEntry() {
        if(this.disposed||!this.renderer)return;
        this.walkers.forEach((actor,i)=>{
            if(actor.exiting||actor.gone)return;
            const start=new THREE.Vector3(actor.room.x,.1,actor.room.wingZ+((i%3)-1)*.6);
            actor.root.position.copy(start);
            this.startPath(actor,this.routeToSlot(start,actor.room,actor.target));
        });
        this.setPaused(false);
    }

    destroy() {
        this.selectionLabel?.remove();
        this.selectionRingGeometry?.dispose();
        this.selectionPinGeometry?.dispose();
        this.selectionMaterial?.dispose();
        this.serviceRingGeometry?.dispose();
        this.serviceRingMaterial?.dispose();
        this.serviceRingsMesh?.dispose();
        this.flowArrowGeometry?.dispose();
        this.flowRibbonGeometry?.dispose();
        this.flowMaterials?.forEach(m=>m.dispose());
        this.bedBlanketMeshes?.forEach(m=>m.dispose());
        this.batches?.forEach(m=>m.dispose());
        this.furniture?.forEach(m=>m.dispose());
        this.overlay?.remove();
        super.destroy();
    }
}

const api={create:(host,options)=>new VisitHospitalMap(host,options),VisitHospitalMap};
window.MisDepartment3D=api;
window.MISDepartments3D=api;
window.VisitHospitalMap=VisitHospitalMap;
