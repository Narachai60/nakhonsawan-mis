import * as THREE from 'three';
import {HospitalMap} from './hospital.js';
import {makeHuman,appearanceKey} from './human.js';

const colours={low:['#ddf2ea','#279b89'],medium:['#faf0d3','#b98b27'],high:['#f9e1ce','#cf773b'],critical:['#f7dde1','#ce6072']};
const isHome=visit=>visit.status==='returned_home'||visit.department_code==='046';
// 045 is the inpatient department in the project's existing department definitions.
const isAdmitRoom=room=>room.kind==='ward'||room.code==='045'||/\badmit\b/i.test(room.name||'')||String(room.name).trim()==='หอผู้ป่วยใน';
const shortRoomNames={
    'อื่นๆ ห้องชันสูตร':'ห้องแล็บ',
    'ห้องชันสูตร':'ห้องแล็บ',
    'แผนกผู้ป่วยนอก':'ผู้ป่วยนอก',
    'ห้องอุบัติเหตุฉุกเฉิน':'ห้องฉุกเฉิน',
    'ห้องเภสัชกรรม':'ห้องยา',
    'กายภาพบำบัดและฟื้นฟู':'กายภาพบำบัด',
    'คลินิกให้การปรึกษา':'ให้คำปรึกษา',
    'คลินิกฝากครรภ์':'ฝากครรภ์',
    'คลินิกเบาหวาน':'เบาหวาน',
};

function batch(group, meshes) {
    const buckets=new Map();
    meshes.forEach(({mesh,actor})=>{
        const key=mesh.geometry.uuid+'|'+mesh.material.uuid;
        if(!buckets.has(key))buckets.set(key,[]);buckets.get(key).push({mesh,actor});
    });
    return Array.from(buckets.values()).map(entries=>{
        const model=entries[0].mesh;
        const instance=new THREE.InstancedMesh(model.geometry,model.material,entries.length);
        instance.instanceMatrix.setUsage(THREE.DynamicDrawUsage);instance.castShadow=true;instance.receiveShadow=true;
        instance.frustumCulled=false;instance.userData.entries=entries;
        group.add(instance);return instance;
    });
}

export class VisitHospitalMap extends HospitalMap {
    constructor(host,options) {
        super(host,options);
        this.actors=new Map();this.batches=[];this.furniture=[];this.walkers=[];this.roomCatalog=new Map();this.roomSlots=new Map();this.bedCapacities=new Map();
        this.labelMeasure=document.createElement('canvas').getContext('2d');this.labelMeasure.font='700 13px Tahoma, sans-serif';
        this.overlay=document.createElement('div');this.overlay.className='mf-room-signs';host.append(this.overlay);
        this.directory=document.createElement('section');this.directory.className='mf-room-directory';this.directory.setAttribute('aria-label','เลือกห้องบริการ');
        const heading=document.createElement('p');heading.textContent='เลือกห้องเพื่อดูใกล้ ๆ · เลื่อนแถบเพื่อดูจุดบริการทั้งหมด';
        this.roomCards=document.createElement('div');this.roomCards.className='mf-room-cards';
        this.directory.append(heading,this.roomCards);host.parentElement.after(this.directory);
        this.raycaster=new THREE.Raycaster();this.pointer=new THREE.Vector2();
        this.selection=new THREE.Group();this.scene.add(this.selection);this.selection.visible=false;
        this.selectionMaterial=new THREE.MeshBasicMaterial({color:'#05aeca',depthTest:false,transparent:true,opacity:.95,side:THREE.DoubleSide});
        this.selectionRingGeometry=new THREE.RingGeometry(.65,.83,48);
        this.selectionRing=new THREE.Mesh(this.selectionRingGeometry,this.selectionMaterial);this.selectionRing.rotation.x=-Math.PI/2;this.selectionRing.position.y=.16;this.selectionRing.renderOrder=20;this.selection.add(this.selectionRing);
        this.selectionPinGeometry=new THREE.ConeGeometry(.22,.55,16);
        this.selectionPin=new THREE.Mesh(this.selectionPinGeometry,this.selectionMaterial);this.selectionPin.rotation.z=Math.PI;this.selectionPin.position.y=2.8;this.selectionPin.renderOrder=20;this.selection.add(this.selectionPin);
        this.selectionLabel=document.createElement('div');this.selectionLabel.className='mf-selected-patient';this.selectionLabel.hidden=true;host.append(this.selectionLabel);
    }
    sign(room) {
        const label=document.createElement('button');label.type='button';label.className='mf-room-sign';
        label.dataset.code=room.code;
        label.style.setProperty('--room-accent',room.accent);
        label.innerHTML='<span class="mf-sign-code"></span><strong class="mf-sign-name"></strong><span class="mf-sign-count"></span><span class="mf-sign-wait"></span>';
        label.querySelector('.mf-sign-code').textContent=room.code;
        label.querySelector('.mf-sign-name').textContent=room.name;
        label.querySelector('.mf-sign-count').textContent=Number(room.count).toLocaleString('th-TH')+' คน';
        label.querySelector('.mf-sign-wait').textContent=room.kind==='ward'?room.bed_inventory.filter(b=>!b.outside).length+' เตียง · ใช้อยู่ '+(room.occupied??room.count)+' เตียง':room.avg_wait_minutes==null?'รอเฉลี่ย — นาที':'รอเฉลี่ย '+room.avg_wait_minutes+' นาที';
        label.setAttribute('aria-label',room.name+' '+room.count+' คน ซูมเข้าห้อง');
        label.title=room.name;label.addEventListener('click',()=>this.focus(room.code));
        this.roomCards.append(label);
        const fullName=String(room.name||'จุดบริการ').trim();
        const name=fullName.startsWith(room.code+' ')?fullName.slice(room.code.length).trim():fullName;
        const markerName=room.kind==='ward'?name:room.isAdmit?'ห้อง Admit':shortRoomNames[name]||name;
        const summary=room.kind==='ward'?markerName+' · '+room.bed_inventory.filter(b=>!b.outside).length+' เตียง':this.options.zoneMode?markerName+' · '+room.count:markerName;
        this.marker(room.code,summary,fullName,new THREE.Vector3(room.x,1.35,room.z+room.side*room.depth/2),room.accent,room.side<0?'below':'above');
    }
    marker(code,text,title,position,accent,placement='above') {
        const element=document.createElement('button');element.type='button';element.className='mf-room-marker';element.dataset.code=code;
        element.textContent=text;element.title=title;element.setAttribute('aria-label',title+' · ซูมเข้า');element.style.setProperty('--room-accent',accent);
        const width=Math.min(220,Math.max(44,Math.ceil(this.labelMeasure.measureText(text).width)+18));element.style.width=width+'px';
        element.addEventListener('click',()=>this.focus(code));this.overlay.append(element);const sign={element,position,width,placement};this.htmlSigns.push(sign);return sign;
    }
    revealCard(code) {
        const card=Array.from(this.roomCards.children).find(el=>el.dataset.code===code);
        if(card)this.roomCards.scrollTo({left:Math.max(0,card.offsetLeft-this.roomCards.offsetLeft-(this.roomCards.clientWidth-card.offsetWidth)/2),behavior:'auto'});
    }
    buildRoom(room) {
        const g=this.world,{x,z,side}=room,w=14.2,d=room.depth;
        this.boxAt(g,room.floor,x,.045,z,w-.1,.09,d-.08);
        this.boxAt(g,'#dfe9ed',x-w/2,.55,z,.12,1.1,d);
        this.boxAt(g,'#f5fafb',x,.58,z+side*d/2,w,1.16,.12);
        for(const dir of [-1,1])this.boxAt(g,'#e5eef0',x+dir*4.18,.35,z-side*d/2,5.82,.7,.12);
        this.boxAt(g,room.accent,x,.11,z-side*d/2,2.4,.05,.25);
        const back=z+side*(d/2-1.15);
        this.boxAt(g,'#dac29d',x,.59,back,2.3,.12,.85);
        this.boxAt(g,'#e8d8bc',x,.3,back,2.0,.6,.6);
        this.boxAt(g,'#34566f',x,.92,back,.6,.5,.07);
        room.seats=[];room.beds=[];
        if(room.isAdmit){this.sign(room);this.buildBeds(room);return;}
        for(let row=0;row<5;row++)for(let col=0;col<10;col++) {
            if(this.options.zoneMode&&row*10+col>=room.capacity)continue;
            const sx=x+(col<5?-4.6+col*.78:1.48+(col-5)*.78);
            const sz=room.wingZ+side*(this.corridorHalf+1.3+row*1.35);
            const face=side===-1?Math.PI:0;
            room.seats.push({x:sx,z:sz,face});
            const chair=new THREE.Group();chair.position.set(sx,0,sz);chair.rotation.y=face;this.chairs.add(chair);
            this.boxAt(chair,'#6c9daf',0,.51,0,.6,.12,.57);
            this.boxAt(chair,'#387f9b',0,.84,-.23,.6,.62,.09);
            this.boxAt(chair,'#7b969f',0,.25,-.19,.5,.5,.05);
            this.boxAt(chair,'#7b969f',0,.25,.20,.5,.5,.05);
        }
        this.sign(room);
    }
    buildBeds(room) {
        const insideColumns=room.kind==='ward'?[-5.8,-4.3,-2.8,-1.3,1.3,2.8,4.3,5.8]:[-4.5,-2.35,2.35,4.5],outsideColumns=[-4.5,-2.35,2.35,4.5],face=room.side<0?0:Math.PI;
        let insideIndex=0,outsideIndex=0;
        if(room.kind==='ward'&&room.bed_inventory.some(b=>b.outside)){
            this.boxAt(this.world,'#fff1d5',room.x,.055,room.wingZ+room.side*(this.corridorHalf+1.3)/2,13.8,.06,this.corridorHalf-1.3);
            this.marker(room.code,'รอรับนอกห้อง · '+(room.waiting_patients||0)+' ราย','จุดรอรับนอก'+room.name,new THREE.Vector3(room.x,1.1,room.wingZ+room.side*(this.corridorHalf-.3)),'#b98b27',room.side<0?'below':'above');
        }
        for(let slot=0;slot<room.capacity;slot++) {
            const record=room.bed_inventory?.[slot],outside=record?.outside===true,index=outside?outsideIndex++:insideIndex++;
            const columns=outside?outsideColumns:insideColumns;
            const x=room.x+columns[index%columns.length],z=room.wingZ+room.side*((outside?2.1:this.corridorHalf+1.8)+Math.floor(index/columns.length)*2.8);
            room.beds.push({x,z,face,id:record?.id,label:record?.label,outside});
            const bed=new THREE.Group();bed.position.set(x,0,z);bed.rotation.y=face;bed.userData.furniture='bed';this.chairs.add(bed);
            this.boxAt(bed,'#8da6b1',0,.44,0,1.18,.12,2.48);
            this.boxAt(bed,'#f6fafc',0,.59,0,1.08,.20,2.30);
            const blanket=record?(record.occupancy==='occupied'?'#649fc9':record.occupancy==='vacant'?'#a4d6c0':'#c1c9ce'):'#83c4d2';
            this.boxAt(bed,blanket,0,.71,.43,1.09,.035,1.35);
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
            if(record){const sign=this.marker(room.code,record.label,'เตียง '+record.label,new THREE.Vector3(x,.9,z),outside?'#b98b27':room.accent);sign.bed=true;sign.roomCode=room.code;sign.element.classList.add('mf-bed-marker');sign.element.dataset.bed=record.id;}
        }
    }
    update(items,visits=[]) {
        if(!this.overlay)return;
        const wasFollowing=this.followSelected;
        const prior=this.actors;
        this.returnedCount=visits.filter(isHome).length;
        // A room becoming empty must not shift the remaining rooms during a transfer.
        if(!items.length&&!visits.length){this.roomCatalog.clear();this.roomSlots.clear();this.bedCapacities.clear();this.columnCount=null;}
        const incoming=new Map(items.filter(r=>r.code!=='046').map(r=>[r.code,r]));
        // These are real departments from DashboardController. A complete successful Visit
        // snapshot without occupants means zero, not a missing room or a simulated patient.
        if(!this.options.zoneMode&&(incoming.size||this.roomCatalog.size))for(const [code,name] of [['010','ห้องเภสัชกรรม'],['007','ห้องการเงิน']]){
            if(!incoming.has(code))incoming.set(code,{code,name:this.roomCatalog.get(code)?.name||name,count:visits.filter(v=>!isHome(v)&&v.department_code===code).length,avg_wait_minutes:null,densityLevel:'low'});
        }
        for(const [code,room] of this.roomCatalog){
            if(room.kind==='ward'&&!incoming.has(code)){this.roomCatalog.delete(code);this.roomSlots.delete(code);this.bedCapacities.delete(code);}
            else this.roomCatalog.set(code,incoming.get(code)||{...room,count:0,avg_wait_minutes:null,densityLevel:'low'});
        }
        for(const [code,room] of incoming)this.roomCatalog.set(code,room);
        items=[...this.roomCatalog.values()];
        const signature=items.map(r=>r.code+':'+(r.bed_inventory||[]).map(b=>b.id+':'+b.outside).join(',')).join('|');
        const changed=signature!==this.signature;this.signature=signature;
        this.batches.forEach(m=>m.dispose());this.furniture.forEach(m=>m.dispose());
        this.batches=[];this.furniture=[];this.world.clear();this.overlay.replaceChildren();this.roomCards.replaceChildren();this.htmlSigns=[];this.lastSelection=undefined;
        this.directory.hidden=!items.length&&!visits.length;
        const n=items.length;
        if(n&&!this.columnCount)this.columnCount=Math.max(2,Math.min(6,Math.ceil(Math.min(n,12)/2)));
        const cols=this.columnCount||2;
        // Pack the initial plan without holes; keep pharmacy/payment on the same row.
        if(!this.roomSlots.size&&n){
            const hasPair=items.some(r=>r.code==='010')&&items.some(r=>r.code==='007');
            const order=items.filter(r=>!hasPair||(r.code!=='010'&&r.code!=='007')).map(r=>r.code);
            if(hasPair){let at=Math.min(order.length,Math.max(0,items.findIndex(r=>r.code==='010')));if(at%cols===cols-1)at--;order.splice(at,0,'010','007');}
            order.forEach((code,slot)=>this.roomSlots.set(code,slot));
        }
        const usedSlots=new Set(this.roomSlots.values());
        items.forEach(room=>{if(!this.roomSlots.has(room.code)){let slot=0;while(usedSlots.has(slot))slot++;this.roomSlots.set(room.code,slot);usedSlots.add(slot);}});
        const banks=Math.max(1,Math.ceil((Math.max(-1,...this.roomSlots.values())+1)/(cols*2)));
        items.forEach(room=>{if(isAdmitRoom(room))this.bedCapacities.set(room.code,room.kind==='ward'?room.bed_inventory.length:Math.max(this.bedCapacities.get(room.code)||12,Math.ceil(Number(room.count)/4)*4));});
        const bedRows=Math.max(0,...items.filter(isAdmitRoom).map(r=>Math.ceil((r.kind==='ward'?r.bed_inventory.filter(b=>!b.outside).length:this.bedCapacities.get(r.code))/(r.kind==='ward'?8:4))));
        const outsideRows=Math.max(0,...items.map(r=>Math.ceil((r.bed_inventory||[]).filter(b=>b.outside).length/4)));
        this.corridorHalf=Math.max(this.corridorHalf||4,outsideRows?outsideRows*2.8+2.4:4);
        const maxOverflow=Math.max(0,...items.filter(r=>!isAdmitRoom(r)).map(r=>Number(r.count)-(this.options.zoneMode?Math.min(50,Math.max(1,Number(r.capacity)||50)):50)));
        this.roomDepth=Math.max(this.roomDepth||12.4,Math.ceil(maxOverflow/3)*.78+2.3,bedRows*2.8+3);
        const wingStep=this.roomDepth*2+this.corridorHalf*2+1;
        const depthFor=item=>item.kind==='ward'?Math.max(12.4,Math.ceil(item.bed_inventory.filter(b=>!b.outside).length/8)*2.8+3):isAdmitRoom(item)?this.roomDepth:Math.max(12.4,Math.ceil(Math.max(0,Number(item.count)-(Number(item.capacity)||50))/3)*.78+2.3);
        const extents=items.map(item=>{const slot=this.roomSlots.get(item.code),bank=Math.floor(slot/(cols*2)),side=slot%(cols*2)<cols?-1:1;return {wing:bank*wingStep,side,depth:depthFor(item)};});
        const minZ=Math.min(-this.corridorHalf,...extents.map(r=>r.wing+(r.side<0?-this.corridorHalf-r.depth:this.corridorHalf)))-1;
        const maxZ=Math.max((banks-1)*wingStep+this.corridorHalf,...extents.map(r=>r.wing+(r.side>0?this.corridorHalf+r.depth:-this.corridorHalf)))+1;
        this.buildingWidth=cols*14.2+4;this.width=this.buildingWidth+14;this.depth=maxZ-minZ;this.spineX=-cols*7.1-1.15;
        this.centerZ=(minZ+maxZ)/2;this.exitX=this.buildingWidth/2+6;this.exitWings=[];
        this.boxAt(this.world,'#c5d9e1',0,-.23,this.centerZ,this.buildingWidth,.45,this.depth);
        this.boxAt(this.world,'#ecf3f4',0,0,this.centerZ,this.buildingWidth-.12,.04,this.depth-.12);
        this.boxAt(this.world,'#fbfdfd',this.spineX,.035,this.centerZ,1.9,.035,this.depth-.2);
        this.boxAt(this.world,'#d5e8d9',this.buildingWidth/2+3.8,-.04,this.centerZ,7.6,.08,this.depth);
        for(let b=0;b<banks;b++) {
            const cz=b*wingStep;this.exitWings.push(cz);
            this.boxAt(this.world,'#fbfdfd',0,.035,cz,this.buildingWidth-.2,.035,this.corridorHalf*2);
            this.boxAt(this.world,'#b9d5d3',0,.06,cz,this.buildingWidth-.2,.012,.07);
            this.boxAt(this.world,'#f6faf7',this.buildingWidth/2+3.3,.035,cz,6.8,.035,3.2);
            for(const offset of [-1.65,1.65])this.boxAt(this.world,'#289789',this.buildingWidth/2-.4,1.15,cz+offset,.16,2.3,.16);
            this.boxAt(this.world,'#289789',this.buildingWidth/2-.4,2.3,cz,.18,.22,3.46);
            this.makePlant(this.buildingWidth/2+3,cz+3);
            if(b===0){
                const label=document.createElement('button');label.type='button';label.className='mf-room-sign mf-exit-sign';label.dataset.code='046';
                label.style.setProperty('--room-accent','#289789');label.textContent='ทางออก · กลับบ้าน →';label.addEventListener('click',()=>this.focus('046'));this.roomCards.append(label);
            }
            this.marker('046','ออก →','ทางออก · กลับบ้าน',new THREE.Vector3(this.buildingWidth/2-.4,2.6,cz),'#289789');
        }
        this.rooms=items.map(item=>{
            const i=this.roomSlots.get(item.code);
            const bank=Math.floor(i/(cols*2)),local=i%(cols*2),side=local<cols?-1:1;
            const wingZ=bank*wingStep;
            const [floor,accent]=colours[item.densityLevel]||colours.low;
            const isAdmit=isAdmitRoom(item);
            const depth=depthFor(item);
            return {...item,isAdmit,depth,capacity:isAdmit?this.bedCapacities.get(item.code):(this.options.zoneMode?Math.min(50,Math.max(1,Number(item.capacity)||50)):50),x:(local%cols-(cols-1)/2)*14.2,z:wingZ+side*(this.corridorHalf+depth/2),side,wingZ,floor,accent};
        });
        this.chairs=new THREE.Group();this.rooms.forEach(room=>this.buildRoom(room));
        this.roomCards.append(this.roomCards.querySelector('.mf-exit-sign'));
        this.chairs.updateMatrixWorld(true);const chairMeshes=[];
        this.chairs.traverse(mesh=>{if(mesh.isMesh)chairMeshes.push({mesh});});
        this.furniture=batch(this.world,chairMeshes);
        this.furniture.forEach(inst=>{inst.userData.entries.forEach(({mesh},i)=>inst.setMatrixAt(i,mesh.matrixWorld));inst.instanceMatrix.needsUpdate=true;});
        const roomLookup=new Map(this.rooms.map(room=>[room.code,room]));
        this.actors=new Map();const occupied=new Map(this.rooms.map(r=>[r.code,new Set()]));
        // Keep a Visit's seat/standing slot stable across successful refreshes.
        visits.forEach(v=>{const old=prior.get(v.id);if(roomLookup.get(v.department_code)?.kind!=='ward'&&!isHome(v)&&old&&!old.exiting&&old.visit.department_code===v.department_code)occupied.get(v.department_code)?.add(old.slot);});
        visits.forEach((visit,index)=>{
            const old=prior.get(visit.id);
            if(isHome(visit)) {
                // Already-home Visits on first load stay outside; only observed departures walk out.
                if(!old||old.gone)return;
                old.visit=visit;
                if(!old.exiting){old.exiting=true;this.startPath(old,this.routeOutside(old.root.position.clone()));}
                this.actors.set(visit.id,old);return;
            }
            const room=roomLookup.get(visit.department_code);if(!room)return;
            const same=old&&!old.exiting&&old.visit.department_code===visit.department_code,oldSlot=old?.slot;
            let slot=same?old.slot:0;
            const reserved=occupied.get(visit.department_code);
            if(room.kind==='ward'){
                slot=room.beds.findIndex(b=>b.id===visit.bed_id);
                // Never allocate an inpatient to a different empty bed merely for the animation.
                if(slot<0||reserved.has(slot))return;reserved.add(slot);
            }else if(!same){while(reserved.has(slot))slot++;reserved.add(slot);}
            // Vacant seats are offered to standing avatars; this is a visual seat assignment only.
            if(slot>=room.capacity){for(let seat=0;seat<room.capacity;seat++)if(!reserved.has(seat)){reserved.delete(slot);reserved.add(seat);slot=seat;break;}}
            const target=this.slotPosition(room,slot);
            const primitives={mesh:this.mesh.bind(this),box:this.box,sphere:this.sphere,capsule:this.capsule};
            const actor=old||{...makeHuman(visit.id,primitives,visit.appearance),phase:index};
            if(old&&actor.appearanceKey!==appearanceKey(visit.appearance)){
                // A corrected record updates the model in place, keeping its path, selection and seat.
                const replacement=makeHuman(visit.id,primitives,visit.appearance);
                replacement.root.position.copy(actor.root.position);replacement.root.rotation.copy(actor.root.rotation);
                Object.assign(actor,replacement);
            }
            const movedRoom=old&&!same,targetChanged=old&&actor.target?.distanceTo(target)>.05;
            actor.visit=visit;actor.slot=slot;actor.target=target;actor.room=room;actor.exiting=false;actor.gone=false;
            if(!old||movedRoom||oldSlot!==slot||targetChanged||actor.root.position.distanceTo(target)>0.05&&!actor.path) {
                const start=old?actor.root.position.clone():new THREE.Vector3(room.x,0.1,room.wingZ+(index%3-1)*.8);
                this.startPath(actor,this.routeToSlot(start,room,target));
            }
            actor.path?actor.pose(actor.phase,true):this.rest(actor);
            this.actors.set(visit.id,actor);
        });
        // A departure already in motion finishes even if the next snapshot omits the Visit.
        for(const [id,actor] of prior)if(actor.exiting&&!actor.gone&&!this.actors.has(id))this.actors.set(id,actor);
        this.rebuildPeople();
        if(changed||!this.fitted){this.fit();this.fitted=true;if(this.host.clientWidth<700&&this.rooms[0])this.focus(this.rooms[0].code);}
        this.followSelected=wasFollowing;
        this.publishCounts();
        this.draw();this.wake();
    }
    rebuildPeople() {
        this.batches.forEach(mesh=>{this.world.remove(mesh);mesh.dispose();});
        this.walkers=[...this.actors.values()];const meshes=[];
        this.walkers.forEach(actor=>{actor.root.updateMatrixWorld(true);actor.root.traverse(mesh=>{if(mesh.isMesh)meshes.push({mesh,actor});});});
        this.batches=batch(this.world,meshes);
    }
    publishCounts() {
        this.options.onCounts?.({visits:this.walkers.filter(w=>!w.exiting).length,seats:this.rooms.reduce((n,r)=>n+r.seats.length,0),hasAdmit:this.rooms.some(r=>r.isAdmit),standing:this.walkers.filter(w=>!w.exiting&&!w.room.isAdmit&&w.slot>=w.room.capacity).length,leaving:this.walkers.filter(w=>w.exiting).length,returned:this.returnedCount||0});
    }
    slotPosition(room,slot) {
        if(room.isAdmit){const bed=room.beds[slot];return new THREE.Vector3(bed.x,.1,bed.z);}
        if(slot<room.capacity){const seat=room.seats[slot];return new THREE.Vector3(seat.x,.1,seat.z);}
        const standing=slot-room.capacity,col=standing%3,row=Math.floor(standing/3);
        return new THREE.Vector3(room.x+5.25+col*.64,.1,room.wingZ+room.side*(this.corridorHalf+1.2+row*.78));
    }
    toCorridor(start) {
        const points=[start];
        const room=this.rooms.find(r=>Math.abs(start.x-r.x)<7.1&&(start.z-r.wingZ)*r.side>(r.kind==='ward'?1:this.corridorHalf)&&(start.z-r.wingZ)*r.side<this.corridorHalf+r.depth);
        if(room) {
            if(Math.abs(start.x-room.x)>.8){const aisleZ=start.z+room.side*(room.isAdmit?-1.45:.65);points.push(new THREE.Vector3(start.x,.1,aisleZ),new THREE.Vector3(room.x,.1,aisleZ));}
            points.push(new THREE.Vector3(room.x,.1,room.wingZ));
        }else{
            const wing=this.exitWings.reduce((best,z)=>Math.abs(z-start.z)<Math.abs(best-start.z)?z:best,this.exitWings[0]||0);
            // The spine connects wings; use it instead of cutting through rooms.
            if(Math.abs(start.x-this.spineX)<1.1)points.push(new THREE.Vector3(this.spineX,.1,wing));
            else points.push(new THREE.Vector3(start.x,.1,wing));
        }
        return points;
    }
    routeToSlot(start,room,target) {
        const points=this.toCorridor(start),corridor=points[points.length-1];
        if(corridor.z!==room.wingZ)points.push(new THREE.Vector3(this.spineX,.1,corridor.z),new THREE.Vector3(this.spineX,.1,room.wingZ));
        const approachZ=target.z+room.side*(room.isAdmit?-1.45:.65);
        points.push(new THREE.Vector3(room.x,.1,room.wingZ),new THREE.Vector3(room.x,.1,approachZ),new THREE.Vector3(target.x,.1,approachZ),target.clone());
        return points.filter((p,i)=>i===0||p.distanceTo(points[i-1])>.01);
    }
    routeOutside(start) {
        const points=this.toCorridor(start),wing=points[points.length-1].z;
        points.push(new THREE.Vector3(this.buildingWidth/2,.1,wing),new THREE.Vector3(this.exitX,.1,wing));
        return points.filter((p,i)=>i===0||p.distanceTo(points[i-1])>.01);
    }
    startPath(actor,points) {actor.root.position.copy(points[0]);actor.path=points;actor.segment=0;actor.progress=0;actor.pose(actor.phase,false);}
    rest(actor) {
        if(actor.room.isAdmit){actor.root.rotation.y=actor.room.beds[actor.slot].face;actor.lie();return;}
        actor.root.rotation.y=actor.room.side<0?Math.PI:0;
        actor.slot<actor.room.capacity?actor.sit():actor.pose(actor.phase,false);
    }
    move(actor,dt) {
        if(actor.gone)return;
        if(!actor.path){this.rest(actor);return;}
        let distance=dt*(actor.walkSpeed??2.2);actor.phase+=distance*(actor.phasePerMetre??5.5);
        while(distance>0&&actor.path) {
            const a=actor.path[actor.segment],b=actor.path[actor.segment+1];
            if(!b){actor.path=null;break;}
            const length=a.distanceTo(b),remain=length-actor.progress;
            if(distance>=remain){actor.root.position.copy(b);distance-=remain;actor.segment++;actor.progress=0;if(actor.segment>=actor.path.length-1){actor.path=null;actor.root.rotation.y=actor.room.side<0?Math.PI:0;}}
            else {actor.progress+=distance;distance=0;actor.root.position.lerpVectors(a,b,actor.progress/length);const angle=Math.atan2(b.x-a.x,b.z-a.z);actor.root.rotation.y=angle;}
        }
        if(!actor.path&&actor.exiting){actor.gone=true;return;}
        actor.path?actor.pose(actor.phase,true):this.rest(actor);
    }
    fit() {this.followSelected=false;this.viewMode='overview';this.focusCode=null;this.camera.zoom=1;this.target.set(3,0,this.centerZ||0);this.resize();}
    resize() {
        if(this.viewMode==='overview'){
            const w=Math.max(1,this.host.clientWidth),h=Math.max(1,this.host.clientHeight),aspect=w/h;
            const vertical=(this.depth||15)*this.offset.y/this.offset.length()+4;
            this.span=Math.max(vertical/(2*Math.max(.35,1-100/h)),((this.width||36)+4)/(2*aspect*Math.max(.35,1-70/w)));
        }else if(this.viewMode==='room'){
            const room=this.rooms?.find(r=>r.code===this.focusCode);
            const aspect=Math.max(.4,this.host.clientWidth/Math.max(1,this.host.clientHeight)),base=this.focusCode==='046'?10:room?.kind==='ward'?Math.max(9,(room.depth+this.corridorHalf-1)*.37+3):9;
            this.camera.zoom=Math.max(1,this.span/Math.max(base,base/aspect));
        }
        super.resize();
    }
    zoom(factor) {this.viewMode='custom';super.zoom(factor);}
    pan(dx,dy) {this.followSelected=false;this.viewMode='custom';super.pan(dx,dy);}
    focus(code) {
        this.followSelected=false;
        if(code==='046'){this.viewMode='room';this.focusCode=code;this.target.set(this.buildingWidth/2,.5,this.exitWings[0]||0);this.resize();this.revealCard(code);this.options.onFocus?.(code);return;}
        const room=this.rooms?.find(r=>r.code===code);if(!room)return;
        this.viewMode='room';this.focusCode=code;this.target.set(room.x,.5,room.z-room.side*(room.kind==='ward'?(this.corridorHalf-1)/2:1.2));
        this.resize();this.draw();this.revealCard(code);this.options.onFocus?.(code);
    }
    draw() {
        if(this.walkers?.some(actor=>actor.gone)){for(const actor of this.walkers)if(actor.gone)this.actors.delete(actor.visit.id);this.rebuildPeople();this.publishCounts();}
        if(this.batches){this.walkers.forEach(actor=>actor.root.updateMatrixWorld(true));this.batches.forEach(inst=>{inst.userData.entries.forEach(({mesh},i)=>inst.setMatrixAt(i,mesh.matrixWorld));inst.instanceMatrix.needsUpdate=true;inst.computeBoundingSphere();});}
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
        this.htmlSigns?.forEach(sign=>{
            if(sign.bed&&this.focusCode!==sign.roomCode){sign.element.hidden=true;return;}
            const p=sign.position.clone().project(this.camera),x=(p.x+1)*w/2,y=(1-p.y)*h/2;
            const half=sign.width/2+3;
            // Keep labels inside their own room's back wall. Back-to-back rows no longer
            // compete for the same label position when a third or fourth row is added.
            const top=sign.placement==='below'?y+4:y-34;
            const rect={left:x-half,right:x+half,top,bottom:top+32};
            const hidden=p.z< -1||p.z>1||rect.left<0||rect.right>w||rect.top<0||rect.bottom>h||occupied.some(r=>rect.left<r.right&&rect.right>r.left&&rect.top<r.bottom&&rect.bottom>r.top);
            sign.element.hidden=hidden;
            if(!hidden){occupied.push(rect);sign.element.style.transform=`translate(${x}px,${top}px) translate(-50%,0)`;}
        });
        if(this.lastSelection!==this.focusCode){
            this.lastSelection=this.focusCode;
            [...this.roomCards.children,...this.overlay.children].forEach(el=>{const selected=el.dataset.code===this.focusCode;el.classList.toggle('is-selected',selected);el.setAttribute('aria-pressed',String(selected));});
        }
    }
    setupInput() {
        super.setupInput();const canvas=this.renderer.domElement;let press=null;
        canvas.addEventListener('pointerdown',e=>{press={x:e.clientX,y:e.clientY};});
        canvas.addEventListener('pointerup',e=>{
            if(!press||Math.hypot(e.clientX-press.x,e.clientY-press.y)>6)return;
            const r=canvas.getBoundingClientRect();this.pointer.set((e.clientX-r.left)/r.width*2-1,-(e.clientY-r.top)/r.height*2+1);
            this.raycaster.setFromCamera(this.pointer,this.camera);
            const hit=this.raycaster.intersectObjects(this.batches,false)[0];
            if(hit){const actor=hit.object.userData.entries[hit.instanceId].actor;if(!actor.gone)this.options.onSelect?.(actor.visit);}
        });
    }
    selectVisit(id) {const actor=this.actors.get(id);if(actor){this.focus(actor.visit.department_code);this.options.onSelect?.(actor.visit);}}
    highlightVisit(id,follow=null) {this.selectedVisitId=id;if(follow!==null)this.followSelected=follow;this.draw();}
    replayEntry() {this.walkers.forEach((actor,i)=>{if(actor.exiting)return;const start=new THREE.Vector3(actor.room.x,.1,actor.room.wingZ+(i%3-1)*.8);actor.root.position.copy(start);this.startPath(actor,this.routeToSlot(start,actor.room,actor.target));});this.setPaused(false);}
    destroy() {this.selectionLabel?.remove();this.selectionRingGeometry?.dispose();this.selectionPinGeometry?.dispose();this.selectionMaterial?.dispose();this.batches?.forEach(m=>m.dispose());this.furniture?.forEach(m=>m.dispose());this.overlay?.remove();this.directory?.remove();super.destroy();}
}
window.MisDepartment3D={create:(host,options)=>new VisitHospitalMap(host,options)};
