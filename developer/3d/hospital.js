import * as THREE from 'three';
import {makeHuman} from './human.js';

const palette = {
    low: ['#ddf2ea','#279b89'], medium: ['#faf0d3','#b98b27'],
    high: ['#f9e1ce','#cf773b'], critical: ['#f7dde1','#ce6072']
};
export class HospitalMap {
    constructor(host, options={}) {
        this.host=host; this.options=options; this.disposed=false; this.webglFailed=false; this.visible=true;
        this.motionMedia=typeof window!=='undefined'&&window.matchMedia?window.matchMedia('(prefers-reduced-motion: reduce)'):null;
        this.paused=Boolean(options.paused??this.motionMedia?.matches??false);
        this.materials=new Map(); this.textures=[]; this.signMaterials=[]; this.labels=[];
        try {
            this.renderer=new THREE.WebGLRenderer({antialias:true,alpha:false,powerPreference:'low-power'});
        } catch (err) {
            this.disposed=true; this.webglFailed=true; this.renderer=null;
            options.onError?.(err);
            return;
        }
        this.box=new THREE.BoxGeometry(1,1,1);
        this.sphere=new THREE.SphereGeometry(1,12,10);
        this.capsule=new THREE.CapsuleGeometry(1,1,4,8);
        this.plane=new THREE.PlaneGeometry(1,1);
        this.scene=new THREE.Scene(); this.scene.background=new THREE.Color('#e4edf0');
        this.renderer.setPixelRatio(Math.min(devicePixelRatio||1,1.5));
        this.renderer.shadowMap.enabled=true; this.renderer.shadowMap.type=THREE.PCFSoftShadowMap;
        this.renderer.outputColorSpace=THREE.SRGBColorSpace;
        this.renderer.domElement.setAttribute('aria-label','ผังห้องบริการสามมิติ คลิกห้องหรือผู้รับบริการ ลากเพื่อเลื่อน เลื่อนลูกกลิ้งเพื่อซูม');
        this.renderer.domElement.setAttribute('role','img');
        host.appendChild(this.renderer.domElement);
        this.camera=new THREE.OrthographicCamera(-20,20,12,-12,1,480);
        this.target=new THREE.Vector3(); this.offset=new THREE.Vector3(0,104,100);
        this.hemiLight=new THREE.HemisphereLight('#f5fafc','#b5c6bc',1.48);
        this.scene.add(this.hemiLight);
        this.sun=new THREE.DirectionalLight('#fff4e0',1.55);
        this.sun.position.set(-40,76,42); this.sun.castShadow=true;
        this.sun.shadow.mapSize.set(2048,2048); this.sun.shadow.bias=-.0003; this.sun.shadow.normalBias=.04;
        this.sun.shadow.camera.left=-145; this.sun.shadow.camera.right=145;
        this.sun.shadow.camera.top=105; this.sun.shadow.camera.bottom=-105;
        this.sun.shadow.camera.near=5; this.sun.shadow.camera.far=320;
        this.scene.add(this.sun); this.scene.add(this.sun.target);
        this.fillLight=new THREE.DirectionalLight('#dcecf4',.42);
        this.fillLight.position.set(55,32,-45); this.fillLight.castShadow=false;
        this.scene.add(this.fillLight);
        this.world=new THREE.Group(); this.scene.add(this.world);
        this.onContextLost=e=>{e.preventDefault(); this.stop(); options.onError?.();};
        this.renderer.domElement.addEventListener('webglcontextlost',this.onContextLost);
        this.setupInput();
        this.resizeObserver=new ResizeObserver(()=>this.resize()); this.resizeObserver.observe(host);
        this.intersection=new IntersectionObserver(entries=>{
            this.visible=entries[0]?.isIntersecting??true;
            if(this.visible){this.draw();this.wake();}else{this.stop();}
        });
        this.intersection.observe(host);
        this.onVisibility=()=>{if(document.hidden)this.stop();else{this.draw();this.wake();}};
        document.addEventListener('visibilitychange',this.onVisibility);
        this.onPageHide=()=>this.stop(); window.addEventListener('pagehide',this.onPageHide);
        this.onPageShow=()=>{this.draw();this.wake();}; window.addEventListener('pageshow',this.onPageShow);
        this.onMotionChange=e=>this.setPaused(e.matches);
        this.motionMedia?.addEventListener?.('change',this.onMotionChange);
        this.resize();
    }
    updateShadowBounds(bounds) {
        if(!bounds||!this.sun)return;
        const minX=Number.isFinite(bounds.minX)?bounds.minX:-120;
        const maxX=Number.isFinite(bounds.maxX)?bounds.maxX:120;
        const minZ=Number.isFinite(bounds.minZ)?bounds.minZ:-85;
        const maxZ=Number.isFinite(bounds.maxZ)?bounds.maxZ:85;
        const cx=(minX+maxX)/2, cz=(minZ+maxZ)/2;
        const halfW=Math.max(55,(maxX-minX)*.62+18);
        const halfD=Math.max(45,(maxZ-minZ)*.68+18);
        this.sun.target.position.set(cx,0,cz);
        this.sun.target.updateMatrixWorld();
        this.sun.position.set(cx-45,Math.max(72,Math.max(halfW,halfD)*.72),cz+48);
        this.sun.shadow.camera.left=-halfW;
        this.sun.shadow.camera.right=halfW;
        this.sun.shadow.camera.top=halfD;
        this.sun.shadow.camera.bottom=-halfD;
        this.sun.shadow.camera.near=5;
        this.sun.shadow.camera.far=Math.max(260,Math.hypot(halfW,halfD)*3.2+120);
        this.sun.shadow.camera.updateProjectionMatrix();
    }
    material(color) {
        if(!this.materials.has(color)) this.materials.set(color,new THREE.MeshLambertMaterial({color}));
        return this.materials.get(color);
    }
    mesh(geometry,color,parent,position=[0,0,0],scale=[1,1,1]) {
        const mesh=new THREE.Mesh(geometry,this.material(color));
        mesh.position.set(...position); mesh.scale.set(...scale);
        if(geometry===this.capsule) mesh.scale.y/=1.5;
        mesh.castShadow=true; mesh.receiveShadow=true; parent.add(mesh); return mesh;
    }
    boxAt(parent,color,x,y,z,w,h,d) {return this.mesh(this.box,color,parent,[x,y,z],[w,h,d]);}
    makePlant(x,z,parent=this.world) {
        this.boxAt(parent,'#f8fafb',x,.24,z,.43,.48,.43);
        this.mesh(this.capsule,'#916f49',parent,[x,.65,z],[.05,.32,.05]);
        this.mesh(this.sphere,'#5aaf8c',parent,[x,1.05,z],[.35,.58,.34]);
        this.mesh(this.sphere,'#83c5a1',parent,[x-.12,1.27,z+.06],[.25,.35,.23]);
    }
    sign(room) {
        const canvas=document.createElement('canvas'); canvas.width=768; canvas.height=260;
        const c=canvas.getContext('2d'); c.fillStyle='#fff';c.fillRect(0,0,768,260);
        c.fillStyle=room.accent;c.fillRect(0,0,768,12);
        c.font='bold 26px Tahoma, sans-serif';c.fillStyle='#73869a';c.fillText(room.code,25,51);
        c.font='bold 66px Tahoma, sans-serif';c.fillStyle='#214d70';
        const count=Number(room.count).toLocaleString('th-TH');
        c.textAlign='right';c.fillText(count,742,78);c.font='24px Tahoma, sans-serif';c.fillText('คน',742,112);c.textAlign='left';
        c.font='bold 36px Tahoma, sans-serif';c.fillStyle='#1d415f';
        let line='',lines=[];
        for(const char of Array.from(room.name)) {
            if(c.measureText(line+char).width>712){lines.push(line);line=char;}else line+=char;
        }
        if(line)lines.push(line);
        lines.slice(0,2).forEach((text,i)=>c.fillText(text,25,157+i*47));
        c.font='22px Tahoma, sans-serif';c.fillStyle=room.accent;c.fillText(room.densityLabel,25,239);
        const texture=new THREE.CanvasTexture(canvas); texture.colorSpace=THREE.SRGBColorSpace;
        texture.anisotropy=Math.min(4,this.renderer.capabilities.getMaxAnisotropy()); this.textures.push(texture);
        const material=new THREE.MeshBasicMaterial({map:texture,side:THREE.DoubleSide});this.signMaterials.push(material);
        const panel=new THREE.Mesh(this.plane,material); panel.scale.set(4.2,1.42,1);
        panel.position.set(room.x,2.9,room.z+room.side*.65);this.world.add(panel);this.labels.push(panel);
    }
    buildRoom(room) {
        const w=5.2, d=4.7, halfCorridor=2.3;
        const g=this.world,x=room.x,z=room.z;
        this.boxAt(g,room.floor,x,.045,z,w-.10,.09,d-.05);
        this.boxAt(g,'#dfe9ed',x-w/2, .64,z,.12,1.28,d);
        this.boxAt(g,'#fbfdfd',x, .67,z+room.side*d/2,w,1.34,.14);
        this.boxAt(g,room.accent,x,.10,z-room.side*d/2,w,.14,.08);
        for(const dir of [-1,1]) this.boxAt(g,'#e9f0f1',x+dir*1.88,.34,z-room.side*d/2,1.34,.65,.11);
        this.boxAt(g,'#ffffff',x,.025,room.wingZ+room.side*halfCorridor,1.15,.035,.5);
        const back=z+room.side*1.35;
        this.boxAt(g,'#d5b990',x+.85,.62,back,1.8,.12,.75);
        this.boxAt(g,'#e9d7b9',x+.85,.30,back,1.55,.6,.55);
        this.boxAt(g,'#34566f',x+.86,.91,back, .50,.42,.07);
        this.boxAt(g,'#9abfc7',x+.86,.91,back-room.side*.04,.43,.32,.015);
        this.boxAt(g,'#8eabb6',x+.86,.70,back,.07,.2,.08);
        for(let i=0;i<3;i++) {
            const cx=x-1.57,cz=z-.65+i*.67;
            this.boxAt(g,'#76acba',cx,.46,cz,.49,.13,.45);
            this.boxAt(g,'#3e8ea7',cx-.20,.76,cz,.10,.6,.45);
            for(const dz of [-.16,.16]) this.boxAt(g,'#78939c',cx,.24,cz+dz,.37,.46,.045);
        }
        this.sign(room);
    }
    update(items) {
        if(this.disposed||!this.renderer)return;
        const focusCode=this.focusCode;
        const layoutKey=items.map(item=>item.code).join('|');
        const layoutChanged=layoutKey!==this.layoutKey;this.layoutKey=layoutKey;
        this.textures.forEach(t=>t.dispose());this.signMaterials.forEach(m=>m.dispose());
        this.textures=[];this.signMaterials=[];this.labels=[];this.world.clear();
        const count=items.length, cols=Math.max(1,Math.min(6,Math.ceil(Math.min(count,12)/2)));
        const banks=Math.ceil(count/(cols*2)); const width=cols*5.2;
        this.width=width+4.5;this.depth=Math.max(1,banks)*15;
        this.spineX=-width/2-1.15;
        this.boxAt(this.world,'#ccdce2',0,-.25,0,this.width,.5,this.depth+.9);
        this.boxAt(this.world,'#e8eff1',0,-.015,0,this.width-.18,.07,this.depth+.7);
        this.boxAt(this.world,'#fafcfc',this.spineX,.02,0,1.8,.04,this.depth);
        for(let b=0;b<banks;b++) {
            const z=(b-(banks-1)/2)*15;
            this.boxAt(this.world,'#f9fcfc',0,.025,z,width+2.7,.05,4.6);
            this.boxAt(this.world,'#b4d5cf',0,.06,z,width+2.6,.018,.04);
            for(let x=-width/2;x<width/2;x+=1.8) this.boxAt(this.world,'#d1e4e4',x,.065,z+.73,.6,.014,.06);
            this.makePlant(-width/2-.4,z+1.4); this.makePlant(width/2+.55,z-1.4);
        }
        this.rooms=items.map((item,index)=>{
            const bank=Math.floor(index/(cols*2)), local=index%(cols*2), side=local<cols?-1:1;
            const x=(local%cols-(cols-1)/2)*5.2;
            const wingZ=(bank-(banks-1)/2)*15;
            const [floor,accent]=palette[item.densityLevel]||palette.low;
            return {...item,x,z:wingZ+side*4.65,side,wingZ,floor,accent};
        });
        this.rooms.forEach(room=>this.buildRoom(room));
        const maxX=width/2;
        for(let b=0;b<banks;b++)this.boxAt(this.world,'#e2ecef',maxX,.64,(b-(banks-1)/2)*15-4.65,.12,1.28,4.7);
        const humanCount=Math.min(26,this.rooms.reduce((total,r)=>total+Math.min(3,Math.ceil(Math.sqrt(r.count))),0));
        this.walkers=[];
        for(let i=0;i<humanCount;i++) {
            const model=makeHuman(i,{mesh:this.mesh.bind(this),box:this.box,sphere:this.sphere,capsule:this.capsule});
            this.world.add(model.root);
            const walker={...model,index:i,from:i%count,to:(i+1)%count,dwell:0,phase:i,segment:0,progress:0};
            this.setRoute(walker);
            this.walkers.push(walker);
            this.move(walker, (i*.77)%12, true);
        }
        if(!this.fitted || layoutChanged) {this.fit();this.fitted=true;}
        if(focusCode && this.rooms.some(r=>r.code===focusCode)) this.focus(focusCode);
        this.draw();this.wake();
    }
    setRoute(walker) {
        const a=this.rooms[walker.from],b=this.rooms[walker.to];
        const lane=.3+(walker.index%3)*.45;
        const points=[[a.x,a.z],[a.x,a.wingZ+a.side*2.0],[a.x,a.wingZ+lane]];
        if(a.wingZ!==b.wingZ) points.push([this.spineX,a.wingZ+lane],[this.spineX,b.wingZ+lane]);
        points.push([b.x,b.wingZ+lane],[b.x,b.wingZ+b.side*2.0],[b.x,b.z]);
        walker.points=points.map(([x,z])=>new THREE.Vector3(x,.095,z));
        walker.segment=0;walker.progress=0;walker.root.position.copy(walker.points[0]);
    }
    move(w,dt,seed=false) {
        if(w.dwell>0) {w.dwell-=dt;w.pose(w.phase,false);return;}
        let distance=dt*(.72+(w.index%4)*.08);
        w.phase+=distance*7;
        while(distance>0) {
            const a=w.points[w.segment],b=w.points[w.segment+1];
            const length=a.distanceTo(b);
            const remaining=length-w.progress;
            if(distance>=remaining) {
                w.root.position.copy(b);distance-=remaining;w.segment++;w.progress=0;
                if(w.segment>=w.points.length-1) {
                    w.from=w.to; w.to=(w.to+1+(w.index%3))%this.rooms.length;
                    this.setRoute(w);w.dwell=seed?0:1.4+(w.index%3)*.4;distance=0;break;
                }
            } else {
                w.progress+=distance;distance=0;
                w.root.position.lerpVectors(a,b,w.progress/length);
                const heading=Math.atan2(b.x-a.x,b.z-a.z);
                const diff=Math.atan2(Math.sin(heading-w.root.rotation.y),Math.cos(heading-w.root.rotation.y));
                w.root.rotation.y+=diff*Math.min(1,dt*9);
            }
        }
        w.pose(w.phase,!w.dwell);
    }
    hasActiveAnimation() {return Boolean(this.walkers&&this.walkers.length);}
    clearActors() {}
    resize() {
        if(this.disposed||!this.renderer)return;
        const width=Math.max(1,this.host.clientWidth),height=Math.max(1,this.host.clientHeight);
        this.renderer.setSize(width,height,false);
        const aspect=width/height,span=this.span||11;
        this.camera.left=-span*aspect;this.camera.right=span*aspect;this.camera.top=span;this.camera.bottom=-span;
        this.camera.updateProjectionMatrix();this.draw();
    }
    fit() {
        if(this.disposed||!this.renderer)return;
        this.focusCode=null;this.target.set(0,0,0);this.camera.zoom=1;
        const aspect=Math.max(.4,this.host.clientWidth/Math.max(1,this.host.clientHeight));
        this.span=Math.max((this.depth||15)*.55+3,((this.width||36)+8)/(2*aspect));
        this.resize();
    }
    focus(code) {
        if(this.disposed||!this.renderer)return;
        const room=this.rooms?.find(r=>r.code===code);if(!room)return;
        this.focusCode=code;this.target.set(room.x,.6,room.z);
        this.camera.zoom=Math.min(4,Math.max(1.4,this.span/5));this.draw();
    }
    zoom(factor) {
        if(this.disposed||!this.renderer)return;
        this.camera.zoom=THREE.MathUtils.clamp(this.camera.zoom*factor,.65,5);this.draw();
    }
    pan(dx,dy) {
        if(this.disposed||!this.renderer)return;
        const unit=2*this.span/(Math.max(1,this.host.clientHeight)*this.camera.zoom);
        const right=new THREE.Vector3().setFromMatrixColumn(this.camera.matrixWorld,0);
        const up=new THREE.Vector3().setFromMatrixColumn(this.camera.matrixWorld,1);up.y=0;up.normalize();
        this.target.addScaledVector(right,-dx*unit).addScaledVector(up,dy*unit);
        const cx=this.centerX||0, cz=this.centerZ||0;
        const rx=Math.max(60,this.width||60), rz=Math.max(40,this.depth||40);
        this.target.x=THREE.MathUtils.clamp(this.target.x,cx-rx,cx+rx);
        this.target.z=THREE.MathUtils.clamp(this.target.z,cz-rz,cz+rz);this.focusCode=null;this.draw();
    }
    setupInput() {
        const canvas=this.renderer.domElement, pointers=new Map();
        const center=()=>{const list=[...pointers.values()];return {x:list.reduce((s,p)=>s+p.x,0)/list.length,y:list.reduce((s,p)=>s+p.y,0)/list.length};};
        const distance=()=>{const p=[...pointers.values()];return p.length<2?0:Math.hypot(p[1].x-p[0].x,p[1].y-p[0].y);};
        canvas.addEventListener('pointerdown',e=>{pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});canvas.setPointerCapture(e.pointerId);});
        canvas.addEventListener('pointermove',e=>{
            if(!pointers.has(e.pointerId))return;
            const prev=center(),before=distance();pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});
            const next=center(),after=distance();this.pan(next.x-prev.x,next.y-prev.y);
            if(before>0&&after>0)this.zoom(after/before);
        });
        ['pointerup','pointercancel','lostpointercapture'].forEach(name=>canvas.addEventListener(name,e=>pointers.delete(e.pointerId)));
        this.onWheel=e=>{
            if(this.disposed)return;
            e.preventDefault();
            const factor=e.deltaY<0?1.12:1/1.12;
            this.zoom(factor);
        };
        canvas.addEventListener('wheel',this.onWheel,{passive:false});
    }
    setPaused(value) {
        if(this.disposed||!this.renderer)return;
        // Preserve OS prefers-reduced-motion auto-pause if an initial default setPaused(false) fires before first render
        if(!value&&!this.hasInitialized&&this.motionMedia?.matches)return;
        this.paused=!!value;this.wake();this.draw();
    }
    draw() {
        if(!this.renderer || this.disposed)return;
        this.camera.position.copy(this.target).add(this.offset);this.camera.lookAt(this.target);this.camera.updateProjectionMatrix();
        this.labels.forEach(label=>label.quaternion.copy(this.camera.quaternion));
        this.renderer.render(this.scene,this.camera);
    }
    stop() {cancelAnimationFrame(this.frame);this.frame=null;this.lastTime=null;}
    wake() {
        this.stop();
        if(this.disposed||!this.renderer||this.paused||document.hidden||!this.visible||!this.hasActiveAnimation())return;
        const tick=now=>{
            if(this.disposed)return;
            if(this.paused||document.hidden||!this.visible||!this.hasActiveAnimation()){this.stop();return;}
            this.frame=requestAnimationFrame(tick);
            if(this.lastTime && now-this.lastTime<32)return;
            const dt=this.lastTime?Math.min((now-this.lastTime)/1000,.1):0;this.lastTime=now;
            (this.walkers||[]).forEach(w=>this.move(w,dt));
            this.onFrameTick?.(dt);
            this.draw();
            if(!this.hasActiveAnimation())this.stop();
        };
        this.frame=requestAnimationFrame(tick);
    }
    destroy() {
        if(this.disposed&&!this.renderer)return;
        this.disposed=true;this.stop();this.resizeObserver?.disconnect();this.intersection?.disconnect();
        document.removeEventListener('visibilitychange',this.onVisibility);
        window.removeEventListener('pagehide',this.onPageHide);window.removeEventListener('pageshow',this.onPageShow);
        this.motionMedia?.removeEventListener?.('change',this.onMotionChange);
        if(this.renderer?.domElement){
            this.renderer.domElement.removeEventListener('webglcontextlost',this.onContextLost);
            if(this.onWheel)this.renderer.domElement.removeEventListener('wheel',this.onWheel);
        }
        this.textures.forEach(t=>t.dispose());this.signMaterials.forEach(m=>m.dispose());this.materials.forEach(m=>m.dispose());
        this.materials.clear();this.textures=[];this.signMaterials=[];this.labels=[];
        this.sun?.shadow?.map?.dispose?.();
        [this.box,this.sphere,this.capsule,this.plane].forEach(g=>g?.dispose());
        this.world?.clear();this.scene?.clear();
        if(this.renderer){
            try{this.renderer.forceContextLoss?.();}catch(_){}
            this.renderer.dispose();this.renderer.domElement?.remove();this.renderer=null;
        }
    }
}
window.MisDepartment3D={create:(host,options)=>new HospitalMap(host,options)};
