import * as THREE from 'three';
import {HospitalMap} from './hospital.js';
import {makeHuman,appearanceKey} from './human.js';
import {buildCampusEnvironment,createCampusMarkerHelper} from './campus-environment.js';

const colours={
    low:['#ddf2ea','#279b89'],
    medium:['#faf0d3','#b98b27'],
    high:['#f9e1ce','#cf773b'],
    critical:['#f7dde1','#ce6072']
};

const MAX_CONCURRENT_EXITS=8;
const BED_ZOOM_THRESHOLD=1.8;

// Real Maewong Hospital 5-Building Campus Floorplan (aligned with /dashboard/campus-tour reference map):
// - Top-Left:    ตึกแผนไทย ('thai')       -> 005 แพทย์แผนไทย
// - Top-Middle:  ตึกกายภาพ ('rehab')      -> 016, 025 กายภาพบำบัด
// - Middle-Left: ตึกอำนวยการ ('admin')    -> OPD หลัก, ER, ANC, LAB, X-Ray, การเงิน, เภสัช, ทันตกรรม, TB
// - Middle-Right:ตึกผู้ป่วยใน ('ipd')      -> หอผู้ป่วยใน(1-24), ห้องพิเศษ(P), ห้องควบคุมโรค(C), เตียงแทรก(T), HOME WARD(001-010)
// - Bottom-Left: ตึกแอมพาส 40ปี ('anniversary') -> ส่งเสริมสุขภาพ(012,002), จิตเวช(047)
const CLINICAL_FLOORPLAN={
    // ตึกอำนวยการ (admin)
    registration:0, '006':0,
    screening:1,    '031':1,
    doctor:2,       '009':2,
    lab:3,          '001':3,
    xray:4,         '017':4,
    anc:5,          '029':5, '004':5, '019':5,
    finance:6,      '007':6,
    pharmacy:7,     '010':7,
    er:8,           '030':8,
    dental:9,       '011':9,
    tb:10,          '028':10,
    // ตึกแผนไทย (thai) & ตึกกายภาพ (rehab)
    thai_med:20,    '005':20,
    rehab:21,       '016':21, '025':21,
    // ตึกแอมพาส 40ปี (anniversary)
    pp:30,          '012':30, '002':30,
    psych:31,       '047':31,
    // ตึกผู้ป่วยใน (ipd)
    ipd:40,           'IPD':40, '045':40, 'ward_IPD':40,
    ipd_special:41,   'IPD_SPECIAL':41, 'ward_IPD_SPECIAL':41,
    ipd_isolation:42, 'IPD_ISOLATION':42, 'ward_IPD_ISOLATION':42,
    ipd_extra:43,     'IPD_EXTRA':43, 'ward_IPD_EXTRA':43,
    home_ward:44,     'HOME_WARD':44, 'ward_HOME_WARD':44,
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
    '029':'anc', '004':'anc', '019':'anc',
    '011':'dental',
    '028':'tb',
    '005':'thai_med',
    '016':'rehab', '025':'rehab',
    '012':'pp', '002':'pp',
    '047':'psych',
    'IPD':'ipd', '045':'ipd',
    'IPD_SPECIAL':'ipd_special',
    'IPD_ISOLATION':'ipd_isolation',
    'IPD_EXTRA':'ipd_extra',
    'HOME_WARD':'home_ward',
};

const IPD_CODES=new Set(['IPD','IPD_SPECIAL','IPD_ISOLATION','IPD_EXTRA','HOME_WARD','045']);
const IPD_ZONES=new Set(['ipd','ipd_special','ipd_isolation','ipd_extra','home_ward','ward_IPD','ward_IPD_SPECIAL','ward_IPD_ISOLATION','ward_IPD_EXTRA','ward_HOME_WARD']);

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
    'ส่งเสริมสุขภาพ':'ส่งเสริมฯ',
    'ส่งเสริม-ป้องกัน':'ส่งเสริมฯ',
    'ส่งเสริมฯ / ANC':'ส่งเสริมฯ',
    'ส่งเสริมสุขภาพและฝากครรภ์':'ส่งเสริมฯ',
    'คลินิกฝากครรภ์และส่งเสริมฯ':'ส่งเสริมฯ',
    'คลินิกฝากครรภ์ (ANC)':'ANC',
    'คลินิกฝากครรภ์':'ANC',
    'คลินิกวัณโรค (TB)':'คลินิก TB',
    'คลินิกวัณโรค':'คลินิก TB',
    'คลินิกจิตเวช':'จิตเวช',
    'คลินิกยาเสพติดและจิตเวช':'จิตเวช',
    'จิตเวช':'จิตเวช',
    'คลินิกให้การปรึกษา':'ให้คำปรึกษา',
    'คลินิกเบาหวาน':'เบาหวาน',
    'หอผู้ป่วยใน (1-24)':'หอผู้ป่วยใน (1-24)',
    'หอผู้ป่วยใน':'หอผู้ป่วยใน',
    'ห้องพิเศษ (P)':'ห้องพิเศษ (P)',
    'ห้องควบคุมโรค (C)':'ควบคุมโรค (C)',
    'เตียงแทรก (T)':'เตียงแทรก (T)',
    'เตียงแทรกผู้ป่วยใน':'เตียงแทรก (T)',
    'HOME WARD (001-010)':'HOME WARD',
};

const isExitCode=val=>{
    const s=String(val||'').toLowerCase();
    return s==='046'||s==='exit'||s==='home'||s==='returned_home';
};

const isHome=visit=>visit.status==='returned_home'||visit.status==='exiting'||isExitCode(visit.department_code)||isExitCode(visit.roomCode)||isExitCode(visit.zone);

const isAdmitRoom=room=>Boolean(
    room.isIpd||room.is_ipd||room.kind==='ward'||IPD_CODES.has(room.code)||IPD_ZONES.has(room.zone)||
    /\badmit\b/i.test(room.name||'')||/^หอผู้ป่วยใน|^เตียงแทรก|^ห้องพิเศษ|^ห้องควบคุมโรค|^HOME WARD/i.test(String(room.name||'').trim())
);

const buildingOf=room=>{
    if(isAdmitRoom(room))return 'ipd';
    const b=String(room.building||'').trim().toLowerCase();
    if(['thai','rehab','admin','anniversary','ipd'].includes(b))return b;
    const z=String(room.zone||'').toLowerCase(), c=String(room.code||'');
    if(z==='thai_med'||c==='005')return 'thai';
    if(z==='rehab'||c==='016'||c==='025')return 'rehab';
    if(z==='pp'||z==='psych'||c==='012'||c==='002'||c==='047')return 'anniversary';
    return 'admin';
};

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
        this.campusEnv=null;this.campusEnvGroup=null;this.walkwayGraph=null;this.buildingRects={};
        this.campusMarkerHelper=createCampusMarkerHelper();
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
        const text=n>0?`← ทางออก · ${n.toLocaleString('th-TH')}`:'← ทางออก';
        const title=n>0?`ประตูทางออกหลัก (ถนน 3504) · กลับบ้านแล้ววันนี้ ${n.toLocaleString('th-TH')} ราย`:'ประตูทางออกหลัก (ถนน 3504) · กลับบ้าน';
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
        const doorZ=z-side*d/2;
        for(const dir of [-1,1]){
            this.boxAt(g,'#e5eef0',x+dir*4.18,.35,doorZ,5.82,.7,.12);
            // Crisp doorway jamb pillars framing the 2.54m room entrance
            this.boxAt(g,'#d4e3e6',x+dir*1.32,.62,doorZ,.16,1.24,.22);
        }
        // Overhead slim lintel accent bar + interior doorway threshold strip (above floor slab)
        room.lintelMesh=this.boxAt(g,room.accent,x,1.22,doorZ,2.82,.1,.18);
        room.accentMesh=this.boxAt(g,room.accent,x,.098,doorZ+side*.34,2.52,.016,.58);
        // Interior central aisle runner connecting doorway straight to chairs & desk/beds
        const back=z+side*(d/2-1.15);
        const aisleLen=Math.max(1.8,d-2.1);
        const aisleWidth=room.isAdmit?1.08:1.42;
        this.boxAt(g,'#f4f9f8',x,.094,z-side*.42,aisleWidth,.012,aisleLen);
        // Service desk (wider for OPD to match 4-across service slots; nurse station for wards)
        const deskW=room.isAdmit?2.8:5.1;
        this.boxAt(g,'#dac29d',x,.59,back,deskW,.12,.88);
        this.boxAt(g,'#e8d8bc',x,.3,back,deskW-.3,.6,.62);
        if(room.isAdmit){
            this.boxAt(g,'#34566f',x,.92,back,.6,.5,.07);
        } else {
            for(const mx of [-1.25,1.25]){
                this.boxAt(g,'#34566f',x+mx,.92,back,.62,.48,.07);
            }
        }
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
        // Waiting chairs closer to the corridor side (ER uses 5 MOPH/ESI Triage colors)
        const isErRoom=room.zone==='er'||room.code==='030';
        const TRIAGE_COLORS=[
            {seat:'#ef4444',back:'#b91c1c'}, // ESI 1 Red (วิกฤต)
            {seat:'#f472b6',back:'#be185d'}, // ESI 2 Pink (ฉุกเฉินเร่งด่วน)
            {seat:'#facc15',back:'#a16207'}, // ESI 3 Yellow (เร่งด่วน)
            {seat:'#22c55e',back:'#15803d'}, // ESI 4 Green (ไม่รุนแรง)
            {seat:'#f8fafc',back:'#cbd5e1'}, // ESI 5 White (ไม่ฉุกเฉิน)
        ];
        const maxSeats=this.options.zoneMode!==false?Math.min(50,room.capacity):50;
        let seatIdx=0;
        for(let row=0;row<5;row++)for(let col=0;col<10;col++) {
            if(row*10+col>=maxSeats)continue;
            const sx=x+(col<5?-4.6+col*.78:1.48+(col-5)*.78);
            const sz=room.wingZ+side*(this.corridorHalf+1.25+row*1.25);
            const triagePalette=isErRoom?TRIAGE_COLORS[Math.min(4,Math.floor((seatIdx*5)/Math.max(1,maxSeats)))]:null;
            const seatColor=triagePalette?triagePalette.seat:'#6c9daf';
            const backColor=triagePalette?triagePalette.back:'#387f9b';
            room.seats.push({x:sx,z:sz,face:faceDesk,triage:isErRoom?Math.min(5,Math.floor((seatIdx*5)/Math.max(1,maxSeats))+1):null});
            const chair=new THREE.Group();chair.position.set(sx,0,sz);chair.rotation.y=faceDesk;this.chairs.add(chair);
            this.boxAt(chair,seatColor,0,.51,0,.6,.12,.57);
            this.boxAt(chair,backColor,0,.84,-.23,.6,.62,.09);
            this.boxAt(chair,'#7b969f',0,.25,-.19,.5,.5,.05);
            this.boxAt(chair,'#7b969f',0,.25,.20,.5,.5,.05);
            seatIdx++;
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
            const laneShift=(isOut?-.48:.48)+((idx%3)-1)*.24;
            const y=.085+(idx%4)*.003;
            const startPt=new THREE.Vector3(fromRoom.x,y,fromRoom.wingZ+fromRoom.side*(this.corridorHalf*.62));
            const routePts=toExit
                ?this.routeOutside(startPt,laneShift)
                :this.routeToSlot(startPt,toRoom,new THREE.Vector3(toRoom.x,y,toRoom.wingZ+toRoom.side*(this.corridorHalf*.62)),laneShift);
            const pts=routePts.map(p=>new THREE.Vector3(p.x,y,p.z));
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
        if(this.campusEnv?.hasTraffic)return true;
        if(!this.walkers||!this.walkers.length)return false;
        return this.walkers.some(a=>a.gone||a.path!=null||(a.startDelay||0)>0);
    }

    onFrameTick(dt) {
        this.campusEnv?.updateTraffic?.(dt);
    }

    assignRoomSlots(items, compactLayout=false) {
        const groups={thai:[],rehab:[],admin:[],anniversary:[],ipd:[]};
        for(const r of items)groups[buildingOf(r)].push(r);
        const sortByPlan=arr=>arr.slice().sort((a,b)=>{
            const oa=CLINICAL_FLOORPLAN[a.zone]??CLINICAL_FLOORPLAN[a.code]??(a.order!=null?a.order:99);
            const ob=CLINICAL_FLOORPLAN[b.zone]??CLINICAL_FLOORPLAN[b.code]??(b.order!=null?b.order:99);
            return oa-ob;
        });
        for(const k of Object.keys(groups))groups[k]=sortByPlan(groups[k]);

        const slots=new Map();
        const buildingSlots={thai:new Map(),rehab:new Map(),admin:new Map(),anniversary:new Map(),ipd:new Map()};

        // Admin building (ตึกอำนวยการ): 1 clean bank up to 6 cols (keeps campus compact & faithful to reference.png)
        const adminN=groups.admin.length;
        const adminCols=adminN===0?0:adminN<=2?adminN:Math.min(6,Math.ceil(adminN/2));
        groups.admin.forEach((r,idx)=>{buildingSlots.admin.set(r.code,idx);slots.set(r.code,idx);});

        // Thai Med (ตึกแผนไทย) & Rehab (ตึกกายภาพ): single-row north buildings
        const thaiCols=groups.thai.length;
        groups.thai.forEach((r,idx)=>{buildingSlots.thai.set(r.code,idx);slots.set(r.code,100+idx);});
        const rehabCols=groups.rehab.length;
        groups.rehab.forEach((r,idx)=>{buildingSlots.rehab.set(r.code,idx);slots.set(r.code,200+idx);});

        // Anniversary 40y (ตึกแอมพาส 40ปี): single-row south building (ส่งเสริม + จิตเวช)
        const annivCols=groups.anniversary.length;
        groups.anniversary.forEach((r,idx)=>{buildingSlots.anniversary.set(r.code,idx);slots.set(r.code,300+idx);});

        // IPD building (ตึกผู้ป่วยใน): 1..3 cols x 2 rows (1-24, P, C on top; T, HOME WARD on bottom)
        const ipdN=groups.ipd.length;
        const ipdCols=ipdN===0?0:ipdN<=2?1:Math.min(3,Math.ceil(ipdN/2));
        groups.ipd.forEach((r,idx)=>{buildingSlots.ipd.set(r.code,idx);slots.set(r.code,400+idx);});

        return {cols:adminCols,thaiCols,rehabCols,annivCols,ipdCols,slots,buildingSlots,groups};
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

        const plan=this.assignRoomSlots(items,compactLayout);
        this.roomSlots=plan.slots;
        this.campusPlan=plan;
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
        }).sort().join('|')+`#a${plan.cols}t${plan.thaiCols}r${plan.rehabCols}n${plan.annivCols}i${plan.ipdCols}:${compactLayout?1:0}`;

        const layoutChanged=layoutSignature!==this.layoutSignature;

        if(layoutChanged){
            this.layoutSignature=layoutSignature;
            this.rebuildStaticScene(items,plan);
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

        // Keep existing seats/service slots/beds stable across refreshes & layout shifts
        visits.forEach(v=>{
            const old=prior.get(v.id);
            if(!old||old.exiting||old.gone||isHome(v))return;
            const room=v.status==='admitted'
                ?(this.findRoom(v.department_code)||this.findRoom('IPD')||this.findRoom('ward_IPD'))
                :(this.findRoom(v.department_code)||this.findRoom(v.zone));
            if(!room||room.kind==='ward')return;
            if(old.room?.code!==room.code)return;
            const wantService=!room.isAdmit&&v.status==='in_service';
            if(room.isAdmit){
                if(old.slot>=0&&old.slot<room.beds.length)occupiedSeats.get(room.code)?.add(old.slot);
            } else if(wantService&&old.slotType==='service'&&old.slot<room.serviceSlots.length){
                occupiedService.get(room.code)?.add(old.slot);
            } else if(old.slotType==='seat'&&old.slot>=0){
                occupiedSeats.get(room.code)?.add(old.slot);
            }
        });

        // Count exits already in progress (expire immediately if hidden/paused/layout rebuilt!)
        let activeExits=0;
        let newExitBatchIdx=0;
        for(const [,actor] of prior){
            if(actor.exiting&&!actor.gone){
                if(!canAnimateExits||layoutChanged){actor.gone=true;}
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
                if(old.exiting){
                    if(layoutChanged){old.gone=true;return;}
                    this.actors.set(visit.id,old);return;
                }
                if(activeExits>=MAX_CONCURRENT_EXITS){old.gone=true;return;}
                const curRoom=layoutChanged&&old.room?this.findRoom(old.room.code):null;
                if(layoutChanged&&(!curRoom||(old.slotType==='bed'&&old.slot>=curRoom.beds.length))){old.gone=true;return;}
                old.exiting=true;
                if(curRoom)old.room=curRoom;
                const laneOffset=((newExitBatchIdx%5)-2)*.3; // ±0.6m Z-lane spread
                old.startDelay=newExitBatchIdx*.35; // small stagger so avatars never clump at doorway
                const exitStart=curRoom?this.slotPosition(curRoom,old.slot,old.slotType):old.root.position.clone();
                this.startPath(old,this.routeOutside(exitStart,laneOffset));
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
                const keepSeat=sameRoom&&old.slotType==='seat'&&old.slot>=0;
                slot=keepSeat?old.slot:0;
                if(!keepSeat){while(reservedSeat.has(slot))slot++;reservedSeat.add(slot);}
                else reservedSeat.add(slot);
                // Offer vacant seats to standing overflow (skip during layout rebuild to prevent churn)
                if(!layoutChanged&&slot>=room.seats.length){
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

            const placeDirectly=(!old&&(isFirstLoad||visit.isInitial===true||room.isAdmit))
                ||(sameRoom&&(layoutChanged||visit.isInitial===true||(room.isAdmit&&targetChanged)))
                ||(movedRoom&&layoutChanged&&visit.isInitial===true)
                ||this.paused;
            if(placeDirectly){
                actor.root.position.copy(target);
                actor.path=null;actor.segment=0;actor.progress=0;
                this.rest(actor);
            } else if(!old||movedRoom||oldSlot!==slot||oldSlotType!==slotType||targetChanged||(actor.root.position.distanceTo(target)>.05&&!actor.path)){
                const start=(old&&!layoutChanged)?actor.root.position.clone():new THREE.Vector3(room.x,.1,room.wingZ+((index%3)-1)*.6);
                this.startPath(actor,this.routeToSlot(start,room,target));
            }
            actor.path?actor.pose(actor.phase,true):this.rest(actor);
            this.actors.set(visit.id,actor);
        });

        // Keep already-departing visible actors walking out even if omitted from next snapshot (skip stale coords on rebuild)
        if(canAnimateExits&&!layoutChanged){
            for(const [id,actor] of prior){
                if(actor.exiting&&!actor.gone&&!this.actors.has(id))this.actors.set(id,actor);
            }
        }

        if(items.length||visits.length)this.hasInitialized=true;
        this.rebuildPeople();
        this.updateServiceRings();
        this.updateFlows(flows);
        if(!this.fitted||this.viewMode==='overview'){
            if(layoutChanged||!this.fitted){this.fit();this.fitted=true;}
        } else if(layoutChanged&&this.viewMode==='room'&&this.focusCode){
            if(isExitCode(this.focusCode)){
                const gOut=this.walkwayGraph?.gateOut;
                this.target.set(gOut?gOut.x+1.5:this.buildingWidth/2,.5,gOut?gOut.z:(this.exitWings||[0])[0]||0);
            } else {
                const fRoom=this.findRoom(this.focusCode);
                if(fRoom)this.target.set(fRoom.x,.5,fRoom.z-fRoom.side*(fRoom.kind==='ward'?(this.corridorHalf-1)/2:1.2));
                else this.fit();
            }
            this.resize();
        }
        this.followSelected=wasFollowing;
        this.publishCounts();
        this.draw();
        this.wake();
    }

    addBuildingTag(text, x, z, accent) {
        const el=document.createElement('div');
        el.className='mf-building-tag';
        el.textContent=text;
        el.style.borderColor=accent;
        el.style.color=accent;
        this.overlay.append(el);
        this.htmlSigns.push({
            element:el,
            position:new THREE.Vector3(x,2.35,z),
            width:0,height:22,placement:'above',priority:3,
            isBuildingTag:true,code:'bldg:'+text,zoneKey:''
        });
    }

    addTag(text, x, y, z, cssClass='mf-landmark-tag', accent='#5d767c', title='') {
        const cls=String(cssClass||'mf-landmark-tag');
        // Turn the Highway 3504 main exit gate pill into the single interactive '046' exit marker
        if(cls.includes('mf-gate-tag')&&cls.includes('is-exit')){
            const exitSign=this.marker('046',text,title||text,new THREE.Vector3(x,y+1.4,z),accent,'above',0,'exit');
            exitSign.isExit=true;
            exitSign.isGateTag=true;
            exitSign.element.className=`mf-room-marker ${cls} mf-exit-marker`;
            this.exitMarkers.push(exitSign);
            return exitSign;
        }
        const el=document.createElement('div');
        el.className=cls;
        el.textContent=text;
        if(title)el.title=title;
        if(accent){
            el.style.borderColor=accent;
            if(!cls.includes('is-entry')&&!cls.includes('is-exit'))el.style.color=accent;
        }
        this.overlay.append(el);
        const isGateTag=cls.includes('mf-gate-tag');
        const isBuildingTag=cls.includes('mf-building-tag');
        const isLandmarkTag=!isGateTag&&!isBuildingTag;
        const tagY=isGateTag&&cls.includes('is-entry')?Math.min(y,.9):y;
        const sign={
            element:el,
            position:new THREE.Vector3(x,tagY,z),
            width:0,height:20,placement:isGateTag&&cls.includes('is-entry')?'below':'above',
            priority:isBuildingTag?3:isGateTag?4:5,
            isGateTag,isBuildingTag,isLandmarkTag,
            code:(isGateTag?'gate:':isBuildingTag?'bldg:':'lm:')+text,
            zoneKey:''
        };
        this.htmlSigns.push(sign);
        return sign;
    }

    rebuildStaticScene(items,plan) {
        this.campusEnv?.dispose();
        this.campusEnv=null;
        this.campusEnvGroup=null;
        this.walkwayGraph=null;
        this.buildingRects={};
        this.furniture.forEach(m=>m.dispose());
        this.furniture=[];
        this.floorMeshes=[];
        this.staticGroup.clear();
        this.overlay.replaceChildren();
        this.htmlSigns=[];
        this.roomMarkers.clear();
        this.exitMarkers=[];
        this.lastSelection=undefined;

        const {groups,cols:adminCols,thaiCols,rehabCols,annivCols,ipdCols,buildingSlots}=plan;
        const ipdItems=groups.ipd;

        const bedRows=Math.max(0,...ipdItems.map(r=>Math.ceil((r.kind==='ward'?r.bed_inventory.filter(b=>!b.outside).length:this.bedCapacities.get(r.code))/(r.kind==='ward'?8:4))));
        const outsideRows=Math.max(0,...ipdItems.map(r=>Math.ceil((r.bed_inventory||[]).filter(b=>b.outside).length/4)));
        this.corridorHalf=Math.max(3.8,outsideRows?outsideRows*2.8+2.4:3.8);
        const maxOverflow=Math.max(0,...items.filter(r=>!r.isAdmit).map(r=>Number(r.count)-(this.options.zoneMode!==false?Math.min(50,Math.max(1,Number(r.capacity)||50)):50)));
        this.roomDepth=Math.max(12.4,Math.ceil(maxOverflow/3)*.78+2.3,bedRows*2.8+3);
        const depthFor=item=>item.kind==='ward'?Math.max(11.6,Math.ceil(item.bed_inventory.filter(b=>!b.outside).length/8)*2.8+3.2):item.isAdmit?this.roomDepth:Math.max(12.4,Math.ceil(Math.max(0,Number(item.count)-(Number(item.capacity)||50))/3)*.78+2.3);

        const g=this.staticGroup;
        this.exitWings=[];
        const builtRooms=[];
        let allMinZ=Infinity, allMaxZ=-Infinity;
        let worldMinX=Infinity, worldMaxX=-Infinity;
        const registerBounds=(minX,maxX,minZ,maxZ)=>{
            worldMinX=Math.min(worldMinX,minX);
            worldMaxX=Math.max(worldMaxX,maxX);
            allMinZ=Math.min(allMinZ,minZ);
            allMaxZ=Math.max(allMaxZ,maxZ);
        };

        const addCorridorDoorFrame=(x,z,side,doorColor)=>{
            const horiz=side==='west'||side==='east';
            const sign=side==='west'||side==='north'?-1:1;
            const fx=horiz?x-sign*.35:x;
            const fz=horiz?z:z-sign*.35;
            for(const offset of [-1.55,1.55]){
                if(horiz)this.boxAt(g,doorColor,fx,1.15,fz+offset,.16,2.3,.16);
                else this.boxAt(g,doorColor,fx+offset,1.15,fz,.16,2.3,.16);
            }
            if(horiz)this.boxAt(g,doorColor,fx,2.3,fz,.18,.22,3.26);
            else this.boxAt(g,doorColor,fx,2.3,fz,3.26,.22,.18);
            // Interior welcome threshold strip on corridor slab
            this.boxAt(g,doorColor,x-(horiz?sign*.72:0),.062,z-(horiz?0:sign*.72),horiz?.85:2.7, .016, horiz?2.7:.85);
        };

        // Helper to build a single-bank or double-bank building at (cx, wingZ)
        const buildBlock=({name,bKey,bItems,bCols,bSlots,cx,wingZ,plinth,slab,corridorLine,doorColor,singleSide=null,withRightDoor=false,withLeftDoor=false})=>{
            if(!bItems.length)return null;
            const bw=Math.max(1,bCols)*14.2+4;
            const extents=bItems.map(item=>{
                const idx=bSlots.get(item.code)??0;
                const side=singleSide!==null?singleSide:(idx<bCols?-1:1);
                return {side,depth:depthFor(item)};
            });
            const hasTop=extents.some(e=>e.side<0);
            const hasBot=extents.some(e=>e.side>0);
            const topDepth=hasTop?Math.max(...extents.filter(e=>e.side<0).map(e=>e.depth)):0;
            const botDepth=hasBot?Math.max(...extents.filter(e=>e.side>0).map(e=>e.depth)):0;
            const minZ=wingZ-(hasTop?this.corridorHalf+topDepth:this.corridorHalf)-1;
            const maxZ=wingZ+(hasBot?this.corridorHalf+botDepth:this.corridorHalf)+1;
            const cz=(minZ+maxZ)/2, bd=maxZ-minZ;
            registerBounds(cx-bw/2,cx+bw/2,minZ,maxZ);

            // Foundation plinth, floor slab, central corridor + crisp lane edges
            this.boxAt(g,plinth,cx,-.23,cz,bw,.45,bd);
            this.boxAt(g,slab,cx,0,cz,bw-.12,.04,bd-.12);
            this.boxAt(g,'#fbfdfd',cx,.035,wingZ,bw-.2,.035,this.corridorHalf*2);
            this.boxAt(g,corridorLine,cx,.058,wingZ,bw-.2,.012,.08);
            this.boxAt(g,'#e1eceb',cx,.054,wingZ-this.corridorHalf+.18,bw-.4,.01,.16);
            this.boxAt(g,'#e1eceb',cx,.054,wingZ+this.corridorHalf-.18,bw-.4,.01,.16);

            // Building-level doorway frames
            if(withLeftDoor)addCorridorDoorFrame(cx-bw/2,wingZ,'west',doorColor);
            if(withRightDoor)addCorridorDoorFrame(cx+bw/2,wingZ,'east',doorColor);

            // Building nameplate positioned cleanly on the left corridor entrance
            this.addBuildingTag(name,cx-bw/2+2.0,wingZ,doorColor);

            bItems.forEach(item=>{
                const idx=bSlots.get(item.code)??0;
                const side=singleSide!==null?singleSide:(idx<bCols?-1:1);
                const col=singleSide!==null?idx:(idx%bCols);
                const depth=depthFor(item);
                const capacity=item.isAdmit?this.bedCapacities.get(item.code):(this.options.zoneMode!==false?Math.min(50,Math.max(1,item.capacity)):50);
                const x=cx+(col-(bCols-1)/2)*14.2;
                builtRooms.push({...item,buildingKey:bKey,depth,capacity,x,z:wingZ+side*(this.corridorHalf+depth/2),side,wingZ});
            });

            return {cx,bw,minX:cx-bw/2,maxX:cx+bw/2,minZ,maxZ,cz,wingZ,bd};
        };

        // --- 1. MIDDLE-LEFT: ตึกอำนวยการ (OPD / ER / ANC / LAB / X-Ray / การเงิน / เภสัช / ทันตกรรม / TB) ---
        const hasAdmin=groups.admin.length>0;
        const adminW=hasAdmin?Math.max(1,adminCols)*14.2+4:0;
        const adminRect=hasAdmin?buildBlock({
            name:'ตึกอำนวยการ',
            bKey:'admin',
            bItems:groups.admin,
            bCols:adminCols,
            bSlots:buildingSlots.admin,
            cx:0,
            wingZ:0,
            plinth:'#c5d9e1',
            slab:'#ecf3f4',
            corridorLine:'#b9d5d3',
            doorColor:'#289789',
            withRightDoor:true,
            withLeftDoor:true,
        }):null;
        this.buildingWidth=adminW||20;
        this.spineX=hasAdmin?-adminW/2+1.1:0;
        if(hasAdmin)this.exitWings.push(0);

        // --- 2. MIDDLE-RIGHT: ตึกผู้ป่วยใน (IPD: 1-24, ห้องพิเศษ P, ควบคุมโรค C, เตียงแทรก T, HOME WARD 001-010) ---
        const courtyardGap=10.2;
        const ipdW=groups.ipd.length?Math.max(1,ipdCols)*14.2+4:0;
        const ipdCx=groups.ipd.length?(adminRect?adminRect.maxX+courtyardGap+ipdW/2:0):0;
        const ipdRect=groups.ipd.length?buildBlock({
            name:'ตึกผู้ป่วยใน',
            bKey:'ipd',
            bItems:groups.ipd,
            bCols:ipdCols,
            bSlots:buildingSlots.ipd,
            cx:ipdCx,
            wingZ:0,
            plinth:'#b7cfe0',
            slab:'#e9f2f7',
            corridorLine:'#9fc2db',
            doorColor:'#4b84ad',
            withLeftDoor:true,
            withRightDoor:true,
        }):null;
        if(!this.exitWings.length&&ipdRect)this.exitWings.push(0);

        // --- 3. TOP ROW (NORTH of main road): ตึกแผนไทย (top-left) & ตึกกายภาพ (top-middle, right of แผนไทย) ---
        const midMinZ=Math.min(adminRect?adminRect.minZ:0,ipdRect?ipdRect.minZ:0);
        const roadGapNorth=11.5;
        const northWingZ=(adminRect||ipdRect)?(midMinZ-roadGapNorth-this.corridorHalf-1):0;
        const northStartX=adminRect?adminRect.minX:(ipdRect?ipdRect.minX:-20);
        let thaiRect=null, rehabRect=null;

        if(groups.thai.length){
            const tw=Math.max(1,thaiCols)*14.2+4;
            thaiRect=buildBlock({
                name:'ตึกแผนไทย',
                bKey:'thai',
                bItems:groups.thai,
                bCols:thaiCols,
                bSlots:buildingSlots.thai,
                cx:northStartX+tw/2,
                wingZ:northWingZ,
                plinth:'#d8b6a2',
                slab:'#f7efe9',
                corridorLine:'#cfa186',
                doorColor:'#b56845',
                singleSide:-1,
                withRightDoor:groups.rehab.length>0,
            });
            if(thaiRect)addCorridorDoorFrame(thaiRect.cx,thaiRect.maxZ,'south','#b56845');
            if(!this.exitWings.length)this.exitWings.push(northWingZ);
        }
        if(groups.rehab.length){
            const rw=Math.max(1,rehabCols)*14.2+4;
            const rCx=thaiRect?(thaiRect.maxX+6.5+rw/2):(northStartX+rw/2);
            rehabRect=buildBlock({
                name:'ตึกกายภาพ',
                bKey:'rehab',
                bItems:groups.rehab,
                bCols:rehabCols,
                bSlots:buildingSlots.rehab,
                cx:rCx,
                wingZ:northWingZ,
                plinth:'#dec1a7',
                slab:'#f9f2eb',
                corridorLine:'#d6ac86',
                doorColor:'#c07b42',
                singleSide:-1,
                withLeftDoor:Boolean(thaiRect),
            });
            if(rehabRect)addCorridorDoorFrame(rehabRect.cx,rehabRect.maxZ,'south','#c07b42');
            if(!this.exitWings.length)this.exitWings.push(northWingZ);
        }

        // --- 4. BOTTOM ROW (SOUTH of ตึกอำนวยการ): ตึกแอมพาส 40ปี (ส่งเสริม + จิตเวช) ---
        const midMaxZ=Math.max(adminRect?adminRect.maxZ:0,ipdRect?ipdRect.maxZ:0);
        const southGap=11.5;
        const southWingZ=(adminRect||ipdRect)?(midMaxZ+southGap+this.corridorHalf+1):0;
        let annivRect=null;

        if(groups.anniversary.length){
            const aw=Math.max(1,annivCols)*14.2+4;
            const aCx=adminRect?(adminRect.minX+aw/2):(ipdRect?ipdRect.minX+aw/2:0);
            annivRect=buildBlock({
                name:'ตึกแอมพาส 40ปี',
                bKey:'anniversary',
                bItems:groups.anniversary,
                bCols:annivCols,
                bSlots:buildingSlots.anniversary,
                cx:aCx,
                wingZ:southWingZ,
                plinth:'#bdd7be',
                slab:'#edf6ec',
                corridorLine:'#9cc49f',
                doorColor:'#4b8f62',
                singleSide:1,
                withLeftDoor:true,
            });
            if(annivRect){
                const linkX=adminRect?Math.max(adminRect.minX+3,Math.min(adminRect.maxX-3,annivRect.cx)):annivRect.cx;
                addCorridorDoorFrame(linkX,annivRect.minZ,'north','#4b8f62');
            }
            if(!this.exitWings.length)this.exitWings.push(southWingZ);
        }

        if(!Number.isFinite(allMinZ)){allMinZ=-10;allMaxZ=10;}
        if(!Number.isFinite(worldMinX)){worldMinX=-15;worldMaxX=15;}

        this.rooms=builtRooms;
        this.buildingRects={admin:adminRect,thai:thaiRect,rehab:rehabRect,anniversary:annivRect,ipd:ipdRect};

        // --- 5. Full Maewong Hospital Campus Environment (Highway 3504, Gate, Guardhouse, Parking, Walkways, Pond, Support Buildings) ---
        this.campusEnvGroup=new THREE.Group();
        this.staticGroup.add(this.campusEnvGroup);
        const env=buildCampusEnvironment({
            group:this.campusEnvGroup,
            boxAt:this.boxAt.bind(this),
            mesh:this.mesh.bind(this),
            box:this.box,
            sphere:this.sphere,
            capsule:this.capsule,
            makePlant:this.makePlant.bind(this),
            addTag:this.addTag.bind(this),
            rects:this.buildingRects,
            rooms:builtRooms,
            bounds:{
                minX:worldMinX,maxX:worldMaxX,
                minZ:allMinZ,maxZ:allMaxZ,
                centerX:(worldMinX+worldMaxX)/2,
                centerZ:(allMinZ+allMaxZ)/2,
            },
            corridorHalf:this.corridorHalf,
            campusPad:6,
        });
        this.campusEnv=env;
        this.walkwayGraph=env.walkwayGraph;
        this.exitX=env.walkwayGraph?.gateOut?.x!=null?env.walkwayGraph.gateOut.x-1.6:(adminRect?adminRect.maxX+5.4:20);
        // Ensure a clickable '046' exit portal always exists even in sparse layouts
        if(!this.exitMarkers.length){
            const gOut=env.walkwayGraph?.gateOut||{x:this.exitX,z:0};
            const exitSign=this.marker('046','← ทางออก','ประตูทางออกหลัก (ถนน 3504) · กลับบ้าน',new THREE.Vector3(gOut.x,1.9,gOut.z),'#b06b2e','above',0,'exit');
            exitSign.isExit=true;exitSign.isGateTag=true;
            exitSign.element.className='mf-room-marker mf-gate-tag is-exit mf-exit-marker';
            this.exitMarkers.push(exitSign);
        }

        // Tight shadow frustum around fenced campus + front road
        this.updateShadowBounds?.({
            minX:env.fenceMinX-12,
            maxX:env.fenceMaxX+8,
            minZ:env.fenceMinZ-8,
            maxZ:env.fenceMaxZ+8,
        });

        // Frame overview around the 5 clinical buildings + left gate glimpse so buildings stay large & readable
        const pondMaxZ=env.walkwayGraph?.pondBounds?.maxZ??env.campusMaxZ;
        const frameMinX=Math.min(env.campusMinX-14,env.fenceMinX-2);
        const frameMaxX=env.campusMaxX+6;
        const frameMinZ=Math.min(allMinZ,env.campusMinZ)-2;
        const frameMaxZ=Math.max(allMaxZ,env.campusMaxZ,pondMaxZ+3)+2;
        this.centerX=(frameMinX+frameMaxX)/2;
        this.width=(frameMaxX-frameMinX)+4;
        this.centerZ=(frameMinZ+frameMaxZ)/2;
        this.depth=frameMaxZ-frameMinZ;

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
            if(room.lintelMesh)room.lintelMesh.material=this.material(room.accent);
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

    buildingKeyAt(point) {
        const room=(this.rooms||[]).find(r=>Math.abs(point.x-r.x)<7.1&&(point.z-r.wingZ)*r.side>(r.kind==='ward'?1:this.corridorHalf)&&(point.z-r.wingZ)*r.side<this.corridorHalf+r.depth);
        if(room)return room.buildingKey||buildingOf(room);
        const rects=this.buildingRects||{};
        for(const key of ['admin','ipd','thai','rehab','anniversary']){
            const rc=rects[key];
            if(rc&&point.x>=rc.minX-1.5&&point.x<=rc.maxX+1.5&&point.z>=rc.minZ-1.5&&point.z<=rc.maxZ+1.5)return key;
        }
        return null;
    }

    toCorridor(start, laneOffset=0) {
        const points=[start.clone()];
        const room=(this.rooms||[]).find(r=>Math.abs(start.x-r.x)<7.1&&(start.z-r.wingZ)*r.side>(r.kind==='ward'?1:this.corridorHalf)&&(start.z-r.wingZ)*r.side<this.corridorHalf+r.depth);
        if(room){
            if(Math.abs(start.x-room.x)>.8){
                const nearDesk=!room.isAdmit&&Math.abs(start.z-room.wingZ)>this.corridorHalf+room.depth-3.5;
                const aisleZ=start.z+room.side*(room.isAdmit?-1.45:nearDesk?-.55:.65);
                points.push(new THREE.Vector3(start.x,.1,aisleZ),new THREE.Vector3(room.x,.1,aisleZ));
            }
            points.push(new THREE.Vector3(room.x,.1,room.wingZ+laneOffset));
        } else {
            const bKey=this.buildingKeyAt(start);
            const rc=bKey?this.buildingRects?.[bKey]:null;
            if(rc){
                points.push(new THREE.Vector3(start.x,.1,rc.wingZ+laneOffset));
            } else {
                const wing=(this.exitWings||[0]).reduce((best,z)=>Math.abs(z-start.z)<Math.abs(best-start.z)?z:best,(this.exitWings||[0])[0]||0);
                points.push(new THREE.Vector3(start.x,.1,wing+laneOffset));
            }
        }
        return points;
    }

    routeBetweenBuildings(fromKey, toKey, laneOffset=0) {
        const clamped=THREE.MathUtils.clamp(laneOffset,-.65,.65);
        const r=this.buildingRects||{};
        const wg=this.walkwayGraph;
        if(!fromKey||!toKey||fromKey===toKey||!wg)return [];
        const frontX=(wg.frontLaneX??(r.admin?r.admin.minX-8.2:0))+clamped*.6;
        const northZ=(wg.northRoadZ??-22)+clamped*.6;
        const eastX=(wg.eastLaneX??(r.ipd?r.ipd.maxX+5.2:60))+clamped*.6;
        const pt=(x,z)=>new THREE.Vector3(x,.1,z);
        const pts=[];
        const viaFrontToNorth=(src)=>{
            if(src==='admin'&&r.admin){pts.push(pt(r.admin.minX,r.admin.wingZ+clamped),pt(frontX,r.admin.wingZ+clamped),pt(frontX,northZ));}
            else if(src==='ipd'&&r.ipd&&r.admin){pts.push(pt(r.ipd.minX,r.ipd.wingZ+clamped),pt(r.admin.minX,r.admin.wingZ+clamped),pt(frontX,r.admin.wingZ+clamped),pt(frontX,northZ));}
            else if(src==='ipd'&&r.ipd){pts.push(pt(r.ipd.maxX,r.ipd.wingZ+clamped),pt(eastX,r.ipd.wingZ+clamped),pt(eastX,northZ));}
            else if(src==='thai'&&r.thai){pts.push(pt(r.thai.cx+clamped*.5,r.thai.wingZ+clamped),pt(r.thai.cx+clamped*.5,northZ));}
            else if(src==='rehab'&&r.rehab){pts.push(pt(r.rehab.cx+clamped*.5,r.rehab.wingZ+clamped),pt(r.rehab.cx+clamped*.5,northZ));}
            else if(src==='anniversary'&&r.anniversary){pts.push(pt(r.anniversary.minX,r.anniversary.wingZ+clamped),pt(frontX,r.anniversary.wingZ+clamped),pt(frontX,northZ));}
        };
        const northToDest=(dst)=>{
            if(dst==='thai'&&r.thai){pts.push(pt(r.thai.cx+clamped*.5,northZ),pt(r.thai.cx+clamped*.5,r.thai.wingZ+clamped));}
            else if(dst==='rehab'&&r.rehab){pts.push(pt(r.rehab.cx+clamped*.5,northZ),pt(r.rehab.cx+clamped*.5,r.rehab.wingZ+clamped));}
            else if(dst==='admin'&&r.admin){pts.push(pt(frontX,northZ),pt(frontX,r.admin.wingZ+clamped),pt(r.admin.minX,r.admin.wingZ+clamped));}
            else if(dst==='ipd'&&r.ipd){pts.push(pt(eastX,northZ),pt(eastX,r.ipd.wingZ+clamped),pt(r.ipd.maxX,r.ipd.wingZ+clamped));}
            else if(dst==='anniversary'&&r.anniversary){pts.push(pt(frontX,northZ),pt(frontX,r.anniversary.wingZ+clamped),pt(r.anniversary.minX,r.anniversary.wingZ+clamped));}
        };
        // Fast direct covered bridges for adjacent building pairs
        if((fromKey==='admin'&&toKey==='ipd')||(fromKey==='ipd'&&toKey==='admin')){
            if(r.admin&&r.ipd)pts.push(pt(fromKey==='admin'?r.admin.maxX:r.ipd.minX,r.admin.wingZ+clamped),pt(toKey==='ipd'?r.ipd.minX:r.admin.maxX,r.ipd.wingZ+clamped));
            return pts;
        }
        if((fromKey==='thai'&&toKey==='rehab')||(fromKey==='rehab'&&toKey==='thai')){
            if(r.thai&&r.rehab)pts.push(pt(fromKey==='thai'?r.thai.maxX:r.rehab.minX,r.thai.wingZ+clamped),pt(toKey==='rehab'?r.rehab.minX:r.thai.maxX,r.rehab.wingZ+clamped));
            return pts;
        }
        if((fromKey==='admin'&&toKey==='anniversary')||(fromKey==='anniversary'&&toKey==='admin')){
            if(r.admin&&r.anniversary){
                const a=fromKey==='admin'?r.admin:r.anniversary;
                const b=toKey==='anniversary'?r.anniversary:r.admin;
                pts.push(pt(a.minX,a.wingZ+clamped),pt(frontX,a.wingZ+clamped),pt(frontX,b.wingZ+clamped),pt(b.minX,b.wingZ+clamped));
                return pts;
            }
        }
        if((fromKey==='ipd'&&toKey==='anniversary')||(fromKey==='anniversary'&&toKey==='ipd')){
            if(r.ipd&&r.admin&&r.anniversary){
                if(fromKey==='ipd')pts.push(pt(r.ipd.minX,r.ipd.wingZ+clamped),pt(r.admin.minX,r.admin.wingZ+clamped),pt(frontX,r.admin.wingZ+clamped),pt(frontX,r.anniversary.wingZ+clamped),pt(r.anniversary.minX,r.anniversary.wingZ+clamped));
                else pts.push(pt(r.anniversary.minX,r.anniversary.wingZ+clamped),pt(frontX,r.anniversary.wingZ+clamped),pt(frontX,r.admin.wingZ+clamped),pt(r.admin.minX,r.admin.wingZ+clamped),pt(r.ipd.minX,r.ipd.wingZ+clamped));
                return pts;
            }
        }
        // General route via north internal road & crosswalks (zero diagonal cuts across walls/pond!)
        viaFrontToNorth(fromKey);
        northToDest(toKey);
        return pts;
    }

    routeToSlot(start,room,target,laneOffset=0) {
        const clamped=THREE.MathUtils.clamp(laneOffset,-.65,.65);
        const startKey=this.buildingKeyAt(start);
        const targetKey=room.buildingKey||buildingOf(room);
        const points=this.toCorridor(start,clamped);
        if(startKey&&targetKey&&startKey!==targetKey){
            points.push(...this.routeBetweenBuildings(startKey,targetKey,clamped));
        } else if(Math.abs(points[points.length-1].z-room.wingZ)>.8){
            const frontX=(this.walkwayGraph?.frontLaneX??this.spineX)+clamped*.6;
            points.push(new THREE.Vector3(frontX,.1,points[points.length-1].z),new THREE.Vector3(frontX,.1,room.wingZ+clamped));
        }
        const nearDesk=!room.isAdmit&&Math.abs(target.z-room.wingZ)>this.corridorHalf+room.depth-3.5;
        const approachZ=target.z+room.side*(room.isAdmit?-1.45:nearDesk?-.55:.65);
        points.push(new THREE.Vector3(room.x,.1,room.wingZ+clamped),new THREE.Vector3(room.x,.1,approachZ),new THREE.Vector3(target.x,.1,approachZ),target.clone());
        return points.filter((p,i)=>i===0||p.distanceTo(points[i-1])>.01);
    }

    routeOutside(start, laneOffset=0) {
        const clampedLane=THREE.MathUtils.clamp(laneOffset,-.6,.6);
        const bKey=this.buildingKeyAt(start);
        const r=this.buildingRects||{};
        const wg=this.walkwayGraph;
        const points=this.toCorridor(start,clampedLane);
        if(wg?.gateOut){
            const frontX=(wg.frontLaneX??(r.admin?r.admin.minX-8.2:start.x))+clampedLane*.45;
            const northZ=(wg.northRoadZ??wg.gateOut.z+1.8)+clampedLane*.35;
            const outZ=wg.gateOut.z+clampedLane*.32;
            const outX=wg.gateOut.x-1.6;
            if(bKey==='ipd'&&r.ipd&&r.admin){
                points.push(new THREE.Vector3(r.ipd.minX,.1,r.ipd.wingZ+clampedLane),new THREE.Vector3(r.admin.minX,.1,r.admin.wingZ+clampedLane),new THREE.Vector3(frontX,.1,r.admin.wingZ+clampedLane),new THREE.Vector3(frontX,.1,northZ));
            } else if(bKey==='admin'&&r.admin){
                points.push(new THREE.Vector3(r.admin.minX,.1,r.admin.wingZ+clampedLane),new THREE.Vector3(frontX,.1,r.admin.wingZ+clampedLane),new THREE.Vector3(frontX,.1,northZ));
            } else if(bKey==='thai'&&r.thai){
                points.push(new THREE.Vector3(r.thai.cx+clampedLane*.4,.1,r.thai.wingZ+clampedLane),new THREE.Vector3(r.thai.cx+clampedLane*.4,.1,northZ));
            } else if(bKey==='rehab'&&r.rehab){
                points.push(new THREE.Vector3(r.rehab.cx+clampedLane*.4,.1,r.rehab.wingZ+clampedLane),new THREE.Vector3(r.rehab.cx+clampedLane*.4,.1,northZ));
            } else if(bKey==='anniversary'&&r.anniversary){
                points.push(new THREE.Vector3(r.anniversary.minX,.1,r.anniversary.wingZ+clampedLane),new THREE.Vector3(frontX,.1,r.anniversary.wingZ+clampedLane),new THREE.Vector3(frontX,.1,northZ));
            } else {
                points.push(new THREE.Vector3(frontX,.1,points[points.length-1].z),new THREE.Vector3(frontX,.1,northZ));
            }
            points.push(new THREE.Vector3(frontX,.1,northZ),new THREE.Vector3(frontX,.1,outZ),new THREE.Vector3(outX,.1,outZ));
        } else {
            const wingZ=points[points.length-1].z;
            points.push(new THREE.Vector3(this.buildingWidth/2,.1,wingZ),new THREE.Vector3(this.exitX,.1,wingZ));
        }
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
            const gOut=this.walkwayGraph?.gateOut;
            this.target.set(gOut?gOut.x+2.0:this.buildingWidth/2,.5,gOut?gOut.z:(this.exitWings||[0])[0]||0);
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
        const mh=this.campusMarkerHelper;
        const zoom=this.camera.zoom||1;
        // Priority: exit (0) -> clinical rooms (1) -> beds (2) -> building tags (3) -> gate tags (4) -> landmarks (5)
        const orderedSigns=(this.htmlSigns||[]).slice().sort((a,b)=>(mh?mh.classify(a).priority:(a.priority||1))-(mh?mh.classify(b).priority:(b.priority||1)));
        for(const sign of orderedSigns){
            if(mh?!mh.shouldShow(sign,zoom):(sign.bed&&zoom<BED_ZOOM_THRESHOLD)){sign.element.hidden=true;continue;}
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
            // NEVER hide primary clinical room markers, exit portal, building tags, or gate tags; suppress colliding beds/landmarks
            const canHide=mh?mh.canHideOnCollision(sign):Boolean(sign.bed||sign.isLandmarkTag);
            if(canHide&&occupied.some(r=>rect.left<r.right&&rect.right>r.left&&rect.top<r.bottom&&rect.bottom>r.top)){
                sign.element.hidden=true;
                continue;
            }
            occupied.push(rect);
            sign.element.style.transform=`translate(${clampedX}px,${clampedTop}px) translate(-50%,0)`;
        }
        if(this.lastSelection!==this.focusCode){
            this.lastSelection=this.focusCode;
            [...this.overlay.children].forEach(el=>{
                if(el.tagName!=='BUTTON')return;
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
        this.campusEnv?.dispose();
        this.campusEnv=null;
        this.campusEnvGroup=null;
        this.walkwayGraph=null;
        this.buildingRects={};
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
