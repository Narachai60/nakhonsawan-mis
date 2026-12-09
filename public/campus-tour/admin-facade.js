import * as THREE from './vendor/three.module.js';

// This facade is reconstructed as geometry from the user's front elevation photo.
// Dimensions remain proportional estimates; the source is not a measured elevation.
export function createAdminFacade({scene,world,selectable,colliders}){
 const group=new THREE.Group();group.name='Administration facade — photo reference';
 const a=world([712,787]),b=world([776,931]),side=b.clone().sub(a).normalize();
 group.position.copy(a.clone().add(b).multiplyScalar(.5));group.rotation.y=Math.atan2(-side.z,side.x);scene.add(group);
 const material=(color,extra={})=>new THREE.MeshStandardMaterial({color,roughness:.85,...extra});
 const white=material('#f4f1e7'),peach=material('#dfa384'),wood=material('#e8a164'),tile=material('#c77d4d'),tileEdge=material('#b36b44'),silver=material('#afbcbf',{metalness:.38,roughness:.5}),shade=material('#334340'),glass=material('#476a68',{metalness:.2,roughness:.2}),leaf=material('#728d45'),metal=material('#a5b4ad'),floor=material('#c8beb0');
 const meshes=[];
 function box(x,y,z,w,h,d,mat){const mesh=new THREE.Mesh(new THREE.BoxGeometry(w,h,d),mat);mesh.position.set(x,y,z);mesh.castShadow=true;mesh.receiveShadow=true;mesh.userData.id='admin';group.add(mesh);meshes.push(mesh);return mesh;}
 function polygon(vertices,indices,mat){const geometry=new THREE.BufferGeometry();geometry.setAttribute('position',new THREE.Float32BufferAttribute(vertices.flat(),3));geometry.setIndex(indices);geometry.computeVertexNormals();const mesh=new THREE.Mesh(geometry,mat);mesh.material.side=THREE.DoubleSide;mesh.castShadow=true;mesh.receiveShadow=true;mesh.userData.id='admin';group.add(mesh);meshes.push(mesh);return mesh;}
 // Low building wings and a shaded front veranda, with a recessed back wall.
 box(0,.16,-2.8,25.3,.25,7.6,floor);box(0,1.95,-5.7,25.3,3.6,.28,white);
 box(0,2,-3.7,23.8,3.45,.12,shade);
 for(const x of [-12.45,-9.8,-5.5,5.5,9.8,12.45])box(x,2.2,-.45,.34,4.3,.38,white);
 for(const x of [-9.4,9.4]){box(x,4.25,-2.7,6.2,.22,6.1,silver);box(x,4.1,.3,6.3,.62,.38,white);box(x,3.6,-.5,6.2,.12,.16,metal);}
 for(const x of [-7.7,7.7]){box(x,1.95,-3.55,3.6,3.3,.1,glass);box(x,2,-3.43,.09,3.5,.11,white);}
 box(0,1.6,-3.5,4.6,3.0,.12,glass);box(0,1.6,-3.38,.1,3.1,.15,white);
 for(const x of [-2.35,2.35])box(x,1.65,-3.35,.13,3.15,.14,white);
 // Peach entrance beam, white columns, orange timber gable and tiled roof.
 const half=6.45,eave=4.65,peak=6.45,zFront=1.25,zBack=-4.45;
 box(0,3.62,.22,11.25,.93,.40,peach);box(0,4.49,-1.7,12.8,.18,6.0,peach);
 for(const x of [-5.57,5.57])box(x,2.31,.28,.37,4.48,.44,white);
 polygon([[-half,eave,zFront],[half,eave,zFront],[0,peak,zFront]],[0,1,2],wood);
 polygon([[-half,eave,zBack],[half,eave,zBack],[0,peak,zBack]],[0,2,1],wood);
 polygon([[-half,eave,zFront],[0,peak,zFront],[0,peak,zBack],[-half,eave,zBack]],[0,1,2,0,2,3],tile);
 polygon([[0,peak,zFront],[half,eave,zFront],[half,eave,zBack],[0,peak,zBack]],[0,1,2,0,2,3],tile);
 box(0,eave-.09,zFront+.06,13.25,.23,.22,wood);
 for(let y=eave+.22;y<peak-.1;y+=.22){const width=half*2*(1-(y-eave)/(peak-eave));box(0,y,zFront+.014,width,.018,.018,tileEdge);}
 // Fine raised terracotta tile rows and a continuous ridge cap.
 for(let z=zBack+.12;z<zFront+.08;z+=.32){for(const sign of [-1,1]){const from=new THREE.Vector3(sign*half,eave+.025,z),to=new THREE.Vector3(0,peak+.025,z);const length=from.distanceTo(to);const strip=box((from.x+to.x)/2,(from.y+to.y)/2,z,length,.04,.045,tileEdge);strip.rotation.z=Math.atan2(to.y-from.y,to.x-from.x);}}
 const ridge=new THREE.Mesh(new THREE.CylinderGeometry(.12,.12,zFront-zBack+.2,10),tileEdge);ridge.rotation.x=Math.PI/2;ridge.position.set(0,peak+.05,(zFront+zBack)/2);group.add(ridge);
 // Thai sign is rendered on the fascia, not baked into a photo billboard.
 const canvas=document.createElement('canvas');canvas.width=1536;canvas.height=192;const ctx=canvas.getContext('2d');ctx.fillStyle='#dfa384';ctx.fillRect(0,0,1536,192);ctx.fillStyle='#242521';ctx.textAlign='center';ctx.textBaseline='middle';ctx.font='bold 112px "Leelawadee UI",Tahoma,sans-serif';ctx.fillText('โรงพยาบาลแม่วงก์',768,103);
 const tex=new THREE.CanvasTexture(canvas);tex.colorSpace=THREE.SRGBColorSpace;const sign=new THREE.Mesh(new THREE.PlaneGeometry(9.4,.96),new THREE.MeshStandardMaterial({map:tex,roughness:1}));sign.position.set(0,3.62,.431);sign.userData.id='admin';group.add(sign);meshes.push(sign);
 // Two curved metal awnings at the outer ends, matching the reference photo.
 function curvedAwning(x){const radius=1.55,spring=2.55,front=2.45,back=-2.7,verts=[],indices=[];for(let i=0;i<=24;i++){const t=i/24*Math.PI;const u=Math.cos(t)*radius,v=spring+Math.sin(t)*radius;verts.push([x+u,v,front],[x+u,v,back]);if(i<24){const k=i*2;indices.push(k,k+1,k+2,k+2,k+1,k+3);}}
  polygon(verts,indices,silver);for(let i=0;i<=16;i++){const u=(i/16*2-1)*radius,h=Math.sqrt(Math.max(0,radius*radius-u*u));box(x+u,spring+h/2,front,.07,Math.max(.06,h),.09,white);}
  for(const dx of [-radius,radius])box(x+dx,1.3,front,.12,2.6,.13,white);
 }
 curvedAwning(-11.1);curvedAwning(11.1);
 // Continuous low white planter and trimmed hedge across the front.
 box(0,.34,2.05,20.7,.65,.94,white);box(0,.7,2.05,20.6,.08,1.0,peach);
 const hedgeGeo=new THREE.IcosahedronGeometry(1,1),hedges=new THREE.InstancedMesh(hedgeGeo,leaf,62),dummy=new THREE.Object3D();for(let i=0;i<62;i++){dummy.position.set(-10.05+i*.33,.99+Math.sin(i*3.3)*.035,2.06);dummy.scale.set(.37,.31,.4);dummy.rotation.y=i*1.2;dummy.updateMatrix();hedges.setMatrixAt(i,dummy.matrix);}hedges.castShadow=true;hedges.receiveShadow=true;group.add(hedges);
 // Handrails, access ramps and the central Thai flag.
 for(const x of [-11.3,11.3]){const ramp=box(x,.10,3,2.3,.16,3.4,floor);ramp.rotation.x=-.035;for(const xx of [x-1.03,x+1.03]){box(xx,.95,3,.07,.07,3.3,metal);for(const zz of [1.5,3,4.5])box(xx,.54,zz,.06,.95,.06,metal);}}
 const pole=new THREE.Mesh(new THREE.CylinderGeometry(.025,.035,1.8,8),metal);pole.position.set(0,peak+.85,-.2);group.add(pole);
 const flagCanvas=document.createElement('canvas');flagCanvas.width=144;flagCanvas.height=96;const fc=flagCanvas.getContext('2d');let fy=0;for(const [color,height] of [['#bc363b',16],['#f4f1e7',16],['#24376f',32],['#f4f1e7',16],['#bc363b',16]]){fc.fillStyle=color;fc.fillRect(0,fy,144,height);fy+=height;}const flagTex=new THREE.CanvasTexture(flagCanvas);flagTex.colorSpace=THREE.SRGBColorSpace;const flagGeo=new THREE.PlaneGeometry(.9,.6,12,3);const positions=flagGeo.attributes.position;for(let i=0;i<positions.count;i++)positions.setZ(i,Math.sin((positions.getX(i)+.45)*9)*.06);flagGeo.computeVertexNormals();const flag=new THREE.Mesh(flagGeo,new THREE.MeshStandardMaterial({map:flagTex,side:THREE.DoubleSide,roughness:1}));flag.position.set(.47,peak+1.35,-.2);group.add(flag);
 group.updateMatrixWorld(true);selectable.push(...meshes);
 // Solid back wall, planter and columns block movement; veranda remains open.
 function collisionRect(cx,cz,w,d){colliders.push([[-w/2,-d/2],[w/2,-d/2],[w/2,d/2],[-w/2,d/2]].map(([x,z])=>group.localToWorld(new THREE.Vector3(cx+x,0,cz+z))));}
 collisionRect(0,-4.65,25.3,2.2);collisionRect(0,2.05,20.7,.94);for(const x of [-12.45,-9.8,-5.5,5.5,9.8,12.45])collisionRect(x,-.45,.4,.5);
 return group;
}
