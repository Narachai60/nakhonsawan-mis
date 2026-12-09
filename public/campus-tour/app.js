import * as THREE from 'three';
import {OrbitControls} from './vendor/OrbitControls.js';
import {boundary as referenceBoundary,siteBoundary as boundary,divider,destinations,buildings,roads,paving,trees} from './data.js';
import {createAdminFacade} from './admin-facade.js';

const referenceMapUrl = new URL('./assets/reference.png', import.meta.url).href;

const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
const SCALE=.16, C=Math.cos(Math.PI*25/180), S=Math.sin(Math.PI*25/180);
const world=(p,y=0)=>new THREE.Vector3(((p[0]-1100)*C-(p[1]-600)*S)*SCALE,y,((p[0]-1100)*S+(p[1]-600)*C)*SCALE);
const pixel=p=>[1100+(p.x*C+p.z*S)/SCALE,600+(-p.x*S+p.z*C)/SCALE];
const clamp=THREE.MathUtils.clamp;
let mode='orbit',selected=null,showLabels=true,photo=false,evening=false,touring=false,tourTime=0,filter='all',transition=null;
let yaw=0,pitch=0,pointerDrag=null,joy={x:0,z:0},walkPoint=world([660,752],1.68),toastTimer;
const keys=new Set(), colliders=[], selectable=[], labels=[], batched=new Map();
const scene=new THREE.Scene();scene.background=new THREE.Color('#dce7dc');scene.fog=new THREE.Fog('#dce7dc',650,1500);
const camera=new THREE.PerspectiveCamera(43,innerWidth/innerHeight,.15,1400);
let renderer;
try{renderer=new THREE.WebGLRenderer({antialias:true,alpha:false,powerPreference:'high-performance'});}catch(e){$('#loading').innerHTML='<h2>อุปกรณ์นี้ยังเปิดภาพ 3 มิติไม่ได้</h2><p>โปรดเปิดการเร่งกราฟิกในเบราว์เซอร์ หรือลอง Chrome / Edge รุ่นใหม่</p><a href="'+referenceMapUrl+'">เปิดภาพแผนที่ต้นฉบับ</a>';throw e;}
renderer.setPixelRatio(Math.min(devicePixelRatio,1.75));renderer.setSize(innerWidth,innerHeight);renderer.shadowMap.enabled=true;renderer.shadowMap.type=THREE.PCFSoftShadowMap;renderer.shadowMap.autoUpdate=false;renderer.shadowMap.needsUpdate=true;renderer.outputColorSpace=THREE.SRGBColorSpace;renderer.toneMapping=THREE.ACESFilmicToneMapping;renderer.toneMappingExposure=1.15;$('#scene').append(renderer.domElement);
const controls=new OrbitControls(camera,renderer.domElement);controls.enableDamping=true;controls.dampingFactor=.075;controls.maxPolarAngle=Math.PI/2-.045;controls.minDistance=15;controls.maxDistance=950;controls.zoomSpeed=.75;controls.panSpeed=.6;
function overviewOffset(){const narrow=innerWidth<900?Math.max(1.15,Math.min(2.7,1.2/(innerWidth/innerHeight))):1;return new THREE.Vector3(-100,165,208).multiplyScalar(narrow);}
const center=world([1210,598]);controls.target.copy(center);camera.position.copy(center).add(overviewOffset());controls.update();
const hemi=new THREE.HemisphereLight('#e8f6ff','#849476',2.2);scene.add(hemi);
const sun=new THREE.DirectionalLight('#fff5df',3.2);sun.position.set(-80,160,60);sun.castShadow=true;sun.shadow.mapSize.set(2048,2048);Object.assign(sun.shadow.camera,{left:-210,right:210,top:190,bottom:-190,near:1,far:450});sun.shadow.bias=-.0004;sun.shadow.normalBias=.2;scene.add(sun);
const modelGround=new THREE.Group(),structure=new THREE.Group(),details=new THREE.Group(),boundaryGroup=new THREE.Group();scene.add(modelGround,structure,details,boundaryGroup);
const mat=(color,opts={})=>new THREE.MeshStandardMaterial({color,roughness:.88,...opts});
const materials={wall:mat('#e7e6d8'),wall2:mat('#d6dbc8'),trim:mat('#f7f2e3'),glass:mat('#5f8986',{roughness:.27,metalness:.25}),frame:mat('#e7eadf'),trunk:mat('#846c4e'),leaf:mat('#618368'),leaf2:mat('#779275'),leaf3:mat('#4b745d'),road:mat('#b4b9ae'),parking:mat('#c5c7ba'),pavement:mat('#d4d6c8'),grass:mat('#b6c6a4'),ground:mat('#d0dcc5'),water:mat('#5e9394',{roughness:.23,metalness:.15}),white:mat('#efeee1'),dark:mat('#57615a')};
const roofColors={silver:'#afb8b3',stone:'#a5aca0',slate:'#6a7f7c',terracotta:'#aa6951',brown:'#977963',teal:'#70a4a2'};
const roofMaterials=Object.fromEntries(Object.entries(roofColors).map(([k,v])=>[k,mat(v,{roughness:.6,metalness:.1,side:THREE.DoubleSide})]));
const boxGeo=new THREE.BoxGeometry(1,1,1), dummy=new THREE.Object3D();
function instance(kind,material,position,scale,rotation=0){const key=kind; if(!batched.has(key))batched.set(key,{material,geometry:boxGeo,items:[]});batched.get(key).items.push({position:position.clone(),scale:new THREE.Vector3(...scale),rotation});}
function flat(poly,material,y=0,group=modelGround){const pts=poly.map(p=>world(p));const shape=new THREE.Shape(pts.map(p=>new THREE.Vector2(p.x,-p.z)));const mesh=new THREE.Mesh(new THREE.ShapeGeometry(shape),material);mesh.rotation.x=-Math.PI/2;mesh.position.y=y;mesh.receiveShadow=true;group.add(mesh);return mesh;}
function line(poly,color,y=.1,close=false,group=boundaryGroup){const pts=poly.map(p=>world(p,y));if(close)pts.push(pts[0]);const l=new THREE.Line(new THREE.BufferGeometry().setFromPoints(pts),new THREE.LineBasicMaterial({color}));group.add(l);return l;}
function stripe(a,b,width,material,y=.08,group=modelGround){const p=world(a),q=world(b),dir=q.clone().sub(p),m=p.clone().add(q).multiplyScalar(.5);m.y=y;const mesh=new THREE.Mesh(new THREE.BoxGeometry(dir.length(),.08,width),material);mesh.position.copy(m);mesh.rotation.y=-Math.atan2(dir.z,dir.x);mesh.receiveShadow=true;group.add(mesh);return mesh;}
const plane=new THREE.Mesh(new THREE.PlaneGeometry(1800,1800),materials.ground);plane.rotation.x=-Math.PI/2;plane.position.y=-.1;plane.receiveShadow=true;scene.add(plane);
flat(boundary,materials.grass,.015);
const photoGeo=new THREE.BufferGeometry(),corners=[[0,0],[2048,0],[2048,1152],[0,1152]].map(p=>world(p,.025));photoGeo.setAttribute('position',new THREE.Float32BufferAttribute(corners.flatMap(p=>p.toArray()),3));photoGeo.setAttribute('uv',new THREE.Float32BufferAttribute([0,1,1,1,1,0,0,0],2));photoGeo.setIndex([0,2,1,0,3,2]);photoGeo.computeVertexNormals();
const photoMat=new THREE.MeshBasicMaterial({color:0xffffff,side:THREE.DoubleSide});const photoPlane=new THREE.Mesh(photoGeo,photoMat);scene.add(photoPlane);photoPlane.visible=false;
new THREE.TextureLoader().load(referenceMapUrl,tex=>{tex.colorSpace=THREE.SRGBColorSpace;tex.anisotropy=Math.min(renderer.capabilities.getMaxAnisotropy(),8);photoMat.map=tex;photoMat.needsUpdate=true;},undefined,()=>toast('โหลดภาพอ้างอิงไม่สำเร็จ กรุณาโหลดหน้าเว็บใหม่'));
paving.forEach(p=>flat(p,materials.parking,.045));
materials.road.color.set('#81938d');
roads.forEach(r=>{for(let i=0;i<r.points.length-1;i++){
 const a=r.points[i],b=r.points[i+1],p=world(a),q=world(b),v=q.clone().sub(p),length=v.length(),n=new THREE.Vector3(v.z,0,-v.x).normalize();
 stripe(a,b,r.width,materials.road,.09);
 for(const side of [-1,1]){const off=n.clone().multiplyScalar(side*(r.width/2+.2));stripe(pixel(p.clone().add(off)),pixel(q.clone().add(off)),.35,materials.pavement,.16);}
 if(r.width>=5.5){for(let d=1;d<length-1;d+=4)stripe(pixel(p.clone().lerp(q,d/length)),pixel(p.clone().lerp(q,Math.min(d+1.8,length-1)/length)),.11,materials.white,.15);}
}});
// Road outside the campus, aligned with the visible highway.
stripe([243,282],[680,1300],11,mat('#6c7c78'),.02);stripe([243,282],[680,1300],.2,materials.white,.075);
const pond=[[1037,1048],[1197,982],[1251,990],[1290,1033],[1092,1122],[1065,1128]];flat(pond,materials.water,.07);colliders.push(pond.map(p=>world(p)));
const modelOutline=line(boundary,'#d77765',.18,true);const referenceOutline=line(referenceBoundary,'#d77765',.18,true);referenceOutline.visible=false;line(divider,'#56a4b7',.2);
// Subtle extruded perimeter follows the marked boundary, with the entrance left open.
for(let i=0;i<boundary.length;i++){const a=boundary[i],b=boundary[(i+1)%boundary.length];if(i===7)continue;stripe(a,b,.26,mat('#b1bfa3'),.16,structure);}

function roofMesh(verts,indices,material,id){const g=new THREE.BufferGeometry();g.setAttribute('position',new THREE.Float32BufferAttribute(verts.flatMap(p=>p.toArray()),3));g.setIndex(indices);g.computeVertexNormals();const m=new THREE.Mesh(g,material);m.castShadow=true;m.receiveShadow=true;m.userData.id=id;structure.add(m);selectable.push(m);return m;}
function building([id,poly,h,roof]){
 if(id==='admin'&&poly[0][0]===712)return;
 let ps=poly.map(p=>world(p));if(ps[0].distanceTo(ps[1])<ps[1].distanceTo(ps[2]))ps.push(ps.shift());
 const shape=new THREE.Shape(ps.map(p=>new THREE.Vector2(p.x,-p.z)));
 const body=new THREE.Mesh(new THREE.ExtrudeGeometry(shape,{depth:h,bevelEnabled:false}),id==='housing'?materials.wall2:materials.wall);body.rotation.x=-Math.PI/2;body.position.y=.12;body.castShadow=true;body.receiveShadow=true;body.userData.id=id;structure.add(body);selectable.push(body);
 const open=id==='corridor'||id==='parking-south'||id==='entrance-shelter'||id==='parking-shelter';if(open){body.visible=false;}else{colliders.push(ps);}
 const [a,b,c,d]=ps.map(p=>p.clone()),w=a.distanceTo(d),length=a.distanceTo(b),rise=clamp(w*.19,.65,2.2);
 [a,b,c,d].forEach(p=>p.y=h+.18);const ra=a.clone().add(d).multiplyScalar(.5);ra.y+=rise;const rb=b.clone().add(c).multiplyScalar(.5);rb.y+=rise;
 roofMesh([a,b,c,d,ra,rb],[0,4,1,1,4,5,4,3,5,5,3,2],roofMaterials[roof],id);
 roofMesh([a,d,ra,b,c,rb],[0,1,2,3,5,4],id==='housing'?materials.wall2:materials.wall,id);
 const ridge=new THREE.Line(new THREE.BufferGeometry().setFromPoints([ra,rb]),new THREE.LineBasicMaterial({color:roof==='terracotta'?'#905a47':'#70817a'}));structure.add(ridge);
 // Roof seams provide readable volume at pedestrian height without raster textures.
 const seams=[];for(let t=.05;t<1;t+=Math.max(.035,1.1/length)){const e1=a.clone().lerp(b,t),r=ra.clone().lerp(rb,t),e2=d.clone().lerp(c,t);[e1,r,e2].forEach(p=>p.y+=.025);seams.push(e1,r,r,e2);}
 if(seams.length){const l=new THREE.LineSegments(new THREE.BufferGeometry().setFromPoints(seams),new THREE.LineBasicMaterial({color:roof==='terracotta'?'#bd8268':'#cad0c5',transparent:true,opacity:.32}));structure.add(l);}
 if(open){for(let t=0;t<=1;t+=1/Math.max(1,Math.round(length/4))){for(const pair of [[a,b],[d,c]]){const p=pair[0].clone().lerp(pair[1],t);p.y=h/2;instance('columns',materials.trim,p,[.22,h,.22]);}}return;}
 const levels=h>5?2:1;
 for(let e=0;e<ps.length;e++){const p=ps[e],q=ps[(e+1)%ps.length],dir=q.clone().sub(p),len=dir.length(),theta=-Math.atan2(dir.z,dir.x),n=new THREE.Vector3(dir.z,0,-dir.x).normalize();const count=Math.max(1,Math.floor(len/3.3));
  for(let j=0;j<count;j++){for(let level=0;level<levels;level++){const wp=p.clone().lerp(q,(j+.5)/count).addScaledVector(n,.06);wp.y=1.65+level*2.7;instance('window-frames',materials.frame,wp,[1.55,1.4,.10],theta);const gp=wp.clone().addScaledVector(n,.07);instance('windows',materials.glass,gp,[1.35,1.18,.06],theta);instance('window-bars',materials.frame,gp.clone().addScaledVector(n,.04),[.045,1.18,.04],theta);}}
  const trim=p.clone().add(q).multiplyScalar(.5);trim.y=.45;instance('base-trim',materials.trim,trim,[len,.38,.18],theta);
 }
 // Representative exterior door (entrance locations are not verified in the source).
 const mid=a.clone().lerp(b,.5);mid.y=1.35;const dv=b.clone().sub(a),n=new THREE.Vector3(dv.z,0,-dv.x).normalize();mid.addScaledVector(n,.09);instance('doors',materials.glass,mid,[1.65,2.5,.15],-Math.atan2(dv.z,dv.x));
}
buildings.forEach(building);
createAdminFacade({scene,world,selectable,colliders});

// Instanced low-poly trees: each tree is placed at a visible cluster in the source.
const treeGeo=new THREE.IcosahedronGeometry(1,1),trunkGeo=new THREE.CylinderGeometry(.22,.36,1,6);
batched.set('trunks',{material:materials.trunk,geometry:trunkGeo,items:[]});for(const key of ['crowns','crowns2','crowns3'])batched.set(key,{material:materials[key==='crowns'?'leaf':key==='crowns2'?'leaf2':'leaf3'],geometry:treeGeo,items:[]});
trees.filter(([x,y])=>!(x<790&&y>740)).forEach(([x,y,r],i)=>{const p=world([x,y]),size=r*SCALE*.72,h=3.3+(i%5)*.6;batched.get('trunks').items.push({position:p.clone().setY(h/2),scale:new THREE.Vector3(1,h,1),rotation:i});for(let k=0;k<3;k++){const a=i*2.37+k*2.1;const q=p.clone().add(new THREE.Vector3(Math.cos(a)*size*.32,h+size*.35+k*.22,Math.sin(a)*size*.32));batched.get(['crowns','crowns2','crowns3'][k]).items.push({position:q,scale:new THREE.Vector3(size*(k===0?1:.76),size*.85,size*(k===0?1:.78)),rotation:a});}});

function car(p,color,angle=0){const q=world(p),bodymat=mat(color);q.y=.57;instance('car-'+color,bodymat,q,[1.75,.78,3.7],angle);instance('car-glass',materials.glass,q.clone().setY(1.14),[1.55,.58,1.86],angle);for(const x of [-.86,.86])for(const z of [-1.12,1.12]){const off=new THREE.Vector3(x,0,z).applyAxisAngle(new THREE.Vector3(0,1,0),angle);instance('wheels',materials.dark,q.clone().add(off).setY(.38),[.18,.54,.6],angle);}}
[[776,1004],[789,1035],[956,567],[981,556],[1006,545],[976,616],[1001,605],[1026,594],[1001,689],[1030,677]].forEach((p,i)=>car(p,['#eaeade','#d3d7cb','#6b8993','#948775'][i%4],0));
// Parking bay markings are illustrative within the traced parking areas.
for(let i=0;i<9;i++){let p=[531+i*10,796+i*22];stripe([p[0]-8,p[1]+4],[p[0]+27,p[1]-10],.1,materials.white,.13);}
for(let i=0;i<8;i++){let p=[979+i*18,700-i*7.5];stripe(p,[p[0]+14,p[1]+31],.10,materials.white,.13);}

// Small outdoor lights along the main internal lane.
[[518,810],[567,937],[833,1065],[1195,442],[1293,641],[1378,831]].forEach((p,i)=>{const q=world(p);instance('lamp-posts',materials.dark,q.clone().setY(2.4),[.1,4.8,.1]);instance('lamp-tops',materials.white,q.clone().setY(4.8),[.8,.14,.4]);});
for(const {geometry,material,items} of batched.values()){const mesh=new THREE.InstancedMesh(geometry,material,items.length);items.forEach((it,i)=>{dummy.position.copy(it.position);dummy.scale.copy(it.scale);dummy.rotation.set(0,it.rotation,0);dummy.updateMatrix();mesh.setMatrixAt(i,dummy.matrix);});mesh.castShadow=true;mesh.receiveShadow=true;details.add(mesh);}

const highlight=new THREE.Group();scene.add(highlight);
const marker=new THREE.Mesh(new THREE.RingGeometry(1.6,2,48),new THREE.MeshBasicMaterial({color:'#c69846',side:THREE.DoubleSide,transparent:true,opacity:.8}));marker.rotation.x=-Math.PI/2;marker.visible=false;scene.add(marker);
destinations.forEach(d=>{const el=document.createElement('button');el.className='label '+d.type;el.textContent=d.name;el.setAttribute('aria-label','ไปยัง '+d.name);el.addEventListener('click',()=>selectDestination(d.id));$('#labels').append(el);const h=d.type==='area'?1.2:d.id==='admin'||d.id==='inpatient'||d.id==='anniversary'?10:7;labels.push({d,el,pos:world(d.point,h)});});

function renderList(){const query=$('#search').value.trim().toLowerCase(),visible=destinations.filter(d=>(filter==='all'||d.type===filter)&&d.name.toLowerCase().includes(query));$('#result-count').textContent=visible.length+' จุดหมาย';$('#destinations').replaceChildren();visible.forEach((d)=>{const button=document.createElement('button');button.className='destination'+(selected?.id===d.id?' selected':'');button.innerHTML='<span class="number">'+String(destinations.indexOf(d)+1).padStart(2,'0')+'</span><span><span class="name">'+d.name+'</span><span class="category">'+d.category+'</span></span><span class="arrow">↗</span>';button.onclick=()=>selectDestination(d.id);$('#destinations').append(button);});if(!visible.length)$('#destinations').innerHTML='<p class="empty">ไม่พบสถานที่ ลองใช้คำค้นอื่น</p>';}
renderList();$('#search').addEventListener('input',renderList);$$('[data-filter]').forEach(b=>b.onclick=()=>{filter=b.dataset.filter;$$('[data-filter]').forEach(n=>n.classList.toggle('active',n===b));renderList();});

function clearHighlight(){while(highlight.children.length){const o=highlight.children[0];o.geometry?.dispose();o.material?.dispose();highlight.remove(o);}}
function selectDestination(id,fromTour=false){const d=destinations.find(d=>d.id===id);if(!d)return;selected=d;if(!fromTour)stopTour();$('#selection').hidden=false;$('#selected-name').textContent=d.name;$('#selected-category').textContent=d.category+' / '+String(destinations.indexOf(d)+1).padStart(2,'0');$('#selected-detail').textContent=d.detail;renderList();clearHighlight();buildings.filter(b=>b[0]===id).forEach(b=>line(b[1],'#c09644',b[2]+.25,true,highlight));marker.position.copy(world(d.entry,.16));marker.visible=true;
 $('#view-admin-photo').hidden=d.id!=='admin';
 if(mode==='walk'){teleport(d.entry,d.look||d.point);}else{const target=world(d.point,1);animateCamera(target.clone().add(new THREE.Vector3(-31,42,48)),target);}
 $('#sidebar').classList.remove('open');$('#view-title').textContent=d.name;$('#view-description').textContent=mode==='walk'?'เดินสำรวจพื้นที่ภายนอกอาคาร':'เลือก “เดินสำรวจบริเวณนี้” เพื่อชมในระดับสายตา';}
function animateCamera(pos,target){transition={from:camera.position.clone(),to:pos,fromTarget:controls.target.clone(),toTarget:target,elapsed:0,duration:matchMedia('(prefers-reduced-motion: reduce)').matches?.01:1.2};}
function toast(s){$('#toast').textContent=s;$('#toast').classList.add('show');clearTimeout(toastTimer);toastTimer=setTimeout(()=>$('#toast').classList.remove('show'),3300);}

function pointIn(p,poly){let inside=false;for(let i=0,j=poly.length-1;i<poly.length;j=i++){const a=poly[i],b=poly[j];if((a.z>p.z)!==(b.z>p.z)&&p.x<(b.x-a.x)*(p.z-a.z)/(b.z-a.z)+a.x)inside=!inside;}return inside;}
const domain=boundary.map(p=>world(p));
function segmentDistance(p,a,b){const dx=b.x-a.x,dz=b.z-a.z,t=clamp(((p.x-a.x)*dx+(p.z-a.z)*dz)/(dx*dx+dz*dz),0,1);return Math.hypot(p.x-a.x-t*dx,p.z-a.z-t*dz);}
function canStand(p,clearance=.42){if(!pointIn(p,domain))return false;return !colliders.some(poly=>pointIn(p,poly)||poly.some((a,i)=>segmentDistance(p,a,poly[(i+1)%poly.length])<clearance));}
function safePoint(p,clearance=4){if(canStand(p,clearance))return p;for(let r=.7;r<30;r+=.7)for(let a=0;a<Math.PI*2;a+=Math.PI/12){const v=p.clone().add(new THREE.Vector3(Math.cos(a)*r,0,Math.sin(a)*r));if(canStand(v,clearance))return v;}return world([680,760],1.68);}
function teleport(p,look){walkPoint=safePoint(world(p,1.68));camera.position.copy(walkPoint);const target=world(look,1.7),v=target.sub(walkPoint);yaw=Math.atan2(-v.x,-v.z);pitch=0;setWalkRotation();}
function setWalkRotation(){camera.rotation.order='YXZ';camera.rotation.set(pitch,yaw,0);}
function setMode(next){if(next===mode)return;stopTour();transition=null;keys.clear();joy={x:0,z:0};mode=next;camera.fov=next==='walk'?72:43;controls.enabled=next==='orbit';document.body.classList.toggle('walking',next==='walk');$('#orbit-mode').classList.toggle('active',next==='orbit');$('#walk-mode').classList.toggle('active',next==='walk');$('#crosshair').hidden=next!=='walk';$('#walk-hint').hidden=next!=='walk';$('#joystick').hidden=next!=='walk'||!matchMedia('(pointer:coarse)').matches;$('#keyboard-hint').textContent=next==='walk'?'W A S D เดิน · ลากเพื่อมอง':'ลากเมาส์ หมุนมุมมอง';resize();
 if(next==='walk'){const d=selected;teleport(d?d.entry:[676,765],d?(d.look||d.point):[744,859]);$('#view-title').textContent=d?d.name:'เริ่มต้นที่ทางเข้าโรงพยาบาล';$('#view-description').textContent='เดินสำรวจพื้นที่ภายนอกอาคาร';toast('ใช้ W A S D เพื่อเดิน และลากภาพเพื่อมองรอบตัว');}
 else{if(document.pointerLockElement)document.exitPointerLock();const target=world(selected?selected.point:[1210,598]);camera.up.set(0,1,0);camera.position.copy(target).add(overviewOffset());controls.target.copy(target);controls.update();$('#view-title').textContent=selected?selected.name:'มองภาพรวม ก่อนออกเดิน';$('#view-description').textContent='ลากเพื่อหมุน · เลื่อนเพื่อซูม · คลิกอาคารเพื่อสำรวจ';}}
$('#orbit-mode').onclick=()=>setMode('orbit');$('#walk-mode').onclick=()=>setMode('walk');$('#walk-here').onclick=()=>{if(mode==='walk'){teleport(selected.entry,selected.look||selected.point);$('#selection').hidden=true;}else{setMode('walk');$('#selection').hidden=true;}};
function home(){stopTour();if(mode==='walk')setMode('orbit');selected=null;clearHighlight();marker.visible=false;$('#selection').hidden=true;renderList();animateCamera(center.clone().add(overviewOffset()),center.clone());$('#view-title').textContent='มองภาพรวม ก่อนออกเดิน';$('#view-description').textContent='ลากเพื่อหมุน · เลื่อนเพื่อซูม · คลิกอาคารเพื่อสำรวจ';}
$('#home').onclick=home;$('#brand').onclick=e=>{e.preventDefault();home();};$('#close-selection').onclick=()=>$('#selection').hidden=true;
$('#zoom-in').onclick=()=>zoom(.8);$('#zoom-out').onclick=()=>zoom(1.25);function zoom(s){if(mode==='walk')return;stopTour();transition=null;const v=camera.position.clone().sub(controls.target);v.setLength(clamp(v.length()*s,controls.minDistance,controls.maxDistance));camera.position.copy(controls.target).add(v);controls.update();}
$('#top-view').onclick=()=>{if(mode==='walk')setMode('orbit');stopTour();animateCamera(center.clone().add(new THREE.Vector3(0,245*Math.max(1,1.15/(innerWidth/innerHeight)),.1)),center.clone());};
$('#toggle-labels').onclick=()=>{showLabels=!showLabels;$('#toggle-labels').classList.toggle('active',showLabels);$('#toggle-labels').setAttribute('aria-pressed',showLabels);};
function setGround(value){photo=value;photoPlane.visible=photo;modelGround.visible=!photo;modelOutline.visible=!photo;referenceOutline.visible=photo;$('#model-ground').classList.toggle('active',!photo);$('#photo-ground').classList.toggle('active',photo);toast(photo?'โมเดลอาคารซ้อนบนภาพต้นฉบับ · ลานหน้าปรับตามข้อมูลเพิ่มเติม':'แสดงพื้นจำลอง 3 มิติ');}
$('#model-ground').onclick=()=>setGround(false);$('#photo-ground').onclick=()=>setGround(true);
$('#daylight').onclick=()=>{evening=!evening;sun.color.set(evening?'#ffce9c':'#fff5df');sun.intensity=evening?2.2:3.2;renderer.shadowMap.needsUpdate=true;sun.position.set(evening?-140:-80,evening?65:160,60);hemi.intensity=evening?1.6:2.2;scene.background.set(evening?'#d6d7c5':'#dce7dc');scene.fog.color.copy(scene.background);$('#daylight').textContent=evening?'◔':'☀';toast(evening?'แสงยามเย็น':'แสงกลางวัน');};
$('#fullscreen').onclick=async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else await document.documentElement.requestFullscreen();}catch{toast('เบราว์เซอร์นี้ไม่รองรับโหมดเต็มหน้าจอ');}};
$('#help').onclick=$('#about').onclick=()=>{$('#help-dialog').showModal();pauseInput();};$('#compare').onclick=()=>{$('#reference-dialog').showModal();pauseInput();};$$('.dialog-close').forEach(b=>b.onclick=()=>b.closest('dialog').close());$$('dialog').forEach(d=>d.addEventListener('click',e=>{if(e.target===d){const r=d.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)d.close();}}));
$('#open-sidebar').onclick=()=>$('#sidebar').classList.add('open');$('#close-sidebar').onclick=()=>$('#sidebar').classList.remove('open');
function pauseInput(){keys.clear();joy={x:0,z:0};if(document.pointerLockElement)document.exitPointerLock();stopTour();}
const tourRoute=['guard','admin','physical','pharmacy','central','kitchen','inpatient','anniversary','workshop','housing'];let tourIndex=0;
function stopTour(){touring=false;$('#tour').textContent='▷ พาชมพื้นที่';}
$('#tour').onclick=()=>{if(touring){stopTour();toast('หยุดพาชมแล้ว');return;}if(mode==='walk')setMode('orbit');touring=true;tourIndex=0;tourTime=0;$('#tour').textContent='Ⅱ หยุดพาชม';selectDestination(tourRoute[0],true);toast('พาชมทีละจุด · กดอีกครั้งเพื่อหยุด');};
controls.addEventListener('start',()=>{transition=null;if(touring)stopTour();});
window.addEventListener('keydown',e=>{if(e.target instanceof HTMLInputElement||$('dialog[open]'))return;if(e.key==='/'){e.preventDefault();$('#sidebar').classList.add('open');$('#search').focus();return;}if(e.code==='Escape'){if(mode==='walk')setMode('orbit');stopTour();return;}if(['KeyW','KeyA','KeyS','KeyD','ArrowUp','ArrowDown','ArrowLeft','ArrowRight','ShiftLeft','ShiftRight'].includes(e.code)){if(mode==='walk')e.preventDefault();keys.add(e.code);}});
window.addEventListener('keyup',e=>keys.delete(e.code));window.addEventListener('blur',()=>{keys.clear();joy={x:0,z:0};pointerDrag=null;});document.addEventListener('visibilitychange',()=>{if(document.hidden){keys.clear();joy={x:0,z:0};}});
const raycaster=new THREE.Raycaster();let downXY=null;
renderer.domElement.addEventListener('pointerdown',e=>{downXY={x:e.clientX,y:e.clientY};if(mode==='walk'&&!document.pointerLockElement){pointerDrag={id:e.pointerId,x:e.clientX,y:e.clientY};renderer.domElement.setPointerCapture(e.pointerId);}});
renderer.domElement.addEventListener('pointermove',e=>{if(mode!=='walk')return;let dx=0,dy=0;if(document.pointerLockElement){dx=e.movementX;dy=e.movementY;}else if(pointerDrag&&pointerDrag.id===e.pointerId){dx=e.clientX-pointerDrag.x;dy=e.clientY-pointerDrag.y;pointerDrag.x=e.clientX;pointerDrag.y=e.clientY;}else return;yaw-=dx*.003;pitch=clamp(pitch-dy*.003,-1.25,1.25);setWalkRotation();});
renderer.domElement.addEventListener('pointerup',e=>{pointerDrag=null;if(mode==='orbit'&&downXY&&Math.hypot(e.clientX-downXY.x,e.clientY-downXY.y)<5){const v=new THREE.Vector2(e.clientX/innerWidth*2-1,-e.clientY/innerHeight*2+1);raycaster.setFromCamera(v,camera);const hit=raycaster.intersectObjects(selectable,false).find(h=>h.object.visible);if(hit)selectDestination(hit.object.userData.id);}downXY=null;});renderer.domElement.addEventListener('pointercancel',()=>pointerDrag=null);
$('#lock-pointer').onclick=async()=>{try{await renderer.domElement.requestPointerLock();toast('กด Esc เพื่อปล่อยเมาส์');}catch{toast('ใช้การลากภาพเพื่อมองรอบตัวได้');}};
const joystick=$('#joystick');let joyPointer=null;function updateJoy(e){const r=joystick.getBoundingClientRect(),x=clamp((e.clientX-r.left-r.width/2)/40,-1,1),z=clamp((e.clientY-r.top-r.height/2)/40,-1,1);joy={x,z};joystick.firstElementChild.style.transform=`translate(${x*30}px,${z*30}px)`;}
joystick.onpointerdown=e=>{joyPointer=e.pointerId;joystick.setPointerCapture(e.pointerId);updateJoy(e);};joystick.onpointermove=e=>{if(joyPointer===e.pointerId)updateJoy(e);};joystick.onpointerup=joystick.onpointercancel=()=>{joyPointer=null;joy={x:0,z:0};joystick.firstElementChild.style.transform='';};

const mapCanvas=$('#map-overlay'),ctx=mapCanvas.getContext('2d');function drawMiniMap(){const w=mapCanvas.width,h=mapCanvas.height;ctx.clearRect(0,0,w,h);const point=mode==='walk'?walkPoint:controls.target,p=pixel(point),x=p[0]/2048*w,y=p[1]/1152*h;ctx.fillStyle='#f8eed855';ctx.strokeStyle='#fff';ctx.lineWidth=1.5;if(mode==='walk'){const forward=new THREE.Vector3(-Math.sin(yaw),0,-Math.cos(yaw));const fp=pixel(walkPoint.clone().add(forward)),angle=Math.atan2(fp[1]-p[1],fp[0]-p[0]);ctx.beginPath();ctx.moveTo(x,y);ctx.arc(x,y,23,angle-.5,angle+.5);ctx.closePath();ctx.fill();}ctx.beginPath();ctx.arc(x,y,6,0,Math.PI*2);ctx.fillStyle='#d5a451';ctx.fill();ctx.stroke();if(selected){const s=selected.point;ctx.beginPath();ctx.arc(s[0]/2048*w,s[1]/1152*h,9,0,Math.PI*2);ctx.strokeStyle='#f3c765';ctx.stroke();}}
function updateLabels(){const width=innerWidth,height=innerHeight,occupied=[];labels.sort((a,b)=>(b.d.id===selected?.id)-(a.d.id===selected?.id));for(const {d,el,pos} of labels){const distance=camera.position.distanceTo(pos),v=pos.clone().project(camera),x=(v.x*.5+.5)*width,y=(-v.y*.5+.5)*height;let visible=showLabels&&v.z>-1&&v.z<1&&x>25&&x<width-20&&y>140&&y<height-70;if(width>900&&x<335)visible=false;if(mode==='walk'&&distance>70)visible=false;if(visible&&mode==='walk'){raycaster.set(camera.position,pos.clone().sub(camera.position).normalize());raycaster.far=distance-1;const obstruction=raycaster.intersectObjects(selectable,false).some(h=>h.object.visible);if(obstruction)visible=false;raycaster.far=Infinity;}if(mode==='orbit'&&distance>190&&['driver','guard','parking-front','parking-south','central'].includes(d.id))visible=false;const rect={x:x-el.offsetWidth/2,y:y-24,w:el.offsetWidth||80,h:27};if(visible&&d.id!==selected?.id&&occupied.some(o=>Math.abs((rect.x+rect.w/2)-(o.x+o.w/2))<(rect.w+o.w)/2+4&&Math.abs(rect.y-o.y)<27))visible=false;if(visible)occupied.push(rect);el.hidden=!visible;el.classList.toggle('selected',d.id===selected?.id);if(visible){el.style.left=x+'px';el.style.top=y+'px';}}}
function resize(){const w=innerWidth,h=innerHeight;camera.aspect=w/h;camera.clearViewOffset();if(w>900&&mode==='orbit')camera.setViewOffset(w,h,-135,0,w,h);camera.updateProjectionMatrix();renderer.setSize(w,h);}
addEventListener('resize',resize);resize();
let previous=performance.now(),frame=0;
function tick(now){requestAnimationFrame(tick);const dt=Math.min((now-previous)/1000,.045);previous=now;if(mode==='orbit'){
 if(transition){transition.elapsed+=dt;const t=clamp(transition.elapsed/transition.duration,0,1),e=1-Math.pow(1-t,3);camera.position.lerpVectors(transition.from,transition.to,e);controls.target.lerpVectors(transition.fromTarget,transition.toTarget,e);if(t===1)transition=null;}controls.update();
 if(touring){tourTime+=dt;if(!transition){const offset=camera.position.clone().sub(controls.target);offset.applyAxisAngle(new THREE.Vector3(0,1,0),dt*.04);camera.position.copy(controls.target).add(offset);}if(tourTime>6.5){tourTime=0;tourIndex++;if(tourIndex>=tourRoute.length){stopTour();toast('พาชมครบทุกจุดแล้ว');}else selectDestination(tourRoute[tourIndex],true);}}
 }else if(!$('dialog[open]')){
 let f=(keys.has('KeyW')||keys.has('ArrowUp')?1:0)-(keys.has('KeyS')||keys.has('ArrowDown')?1:0)-joy.z;
 let r=(keys.has('KeyD')||keys.has('ArrowRight')?1:0)-(keys.has('KeyA')||keys.has('ArrowLeft')?1:0)+joy.x;
 const magnitude=Math.hypot(f,r);if(magnitude>1){f/=magnitude;r/=magnitude;}const speed=(keys.has('ShiftLeft')||keys.has('ShiftRight')?10:4.8)*dt;
 const dx=(-Math.sin(yaw)*f+Math.cos(yaw)*r)*speed,dz=(-Math.cos(yaw)*f-Math.sin(yaw)*r)*speed;
 let p=walkPoint.clone();p.x+=dx;if(canStand(p))walkPoint.x=p.x;p=walkPoint.clone();p.z+=dz;if(canStand(p))walkPoint.z=p.z;camera.position.copy(walkPoint);setWalkRotation();
 }
 if(marker.visible)marker.material.opacity=.55+.2*Math.sin(now*.002);renderer.render(scene,camera);if(frame++%2===0){updateLabels();drawMiniMap();}
}
requestAnimationFrame(tick);setTimeout(()=>{$('#loading').style.opacity='0';setTimeout(()=>$('#loading').hidden=true,500);},500);
// Read-only diagnostics for manual verification; no external data collection.
window.campusTour={get state(){return {mode,selected:selected?.id,photo,evening,touring,buildingBlocks:buildings.length,destinations:destinations.length,position:pixel(camera.position),collisionFree:canStand(walkPoint),webgl:renderer.capabilities.isWebGL2};}};




$('#view-admin-photo').onclick=()=>{$('#admin-photo-dialog').showModal();pauseInput();};

