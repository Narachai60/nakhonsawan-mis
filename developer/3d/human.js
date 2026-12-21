import * as THREE from 'three';

export function appearanceKey(profile={}) {
    const sex=['male','female'].includes(profile?.sex)?profile.sex:'unknown';
    const age=['child','adult','senior'].includes(profile?.age_group)?profile.age_group:'unknown';
    return sex+':'+age;
}

function variantSeed(value) {
    if(typeof value==='number')return value>>>0;
    let seed=2166136261;
    for(const char of String(value)){seed^=char.charCodeAt(0);seed=Math.imul(seed,16777619);}
    return seed>>>0;
}

// An articulated civilian character facing local +Z. Appearance is a visual symbol, not a portrait.
export function makeHuman(identity, primitives, profile={}) {
    const {mesh, sphere, capsule, box} = primitives;
    const key=appearanceKey(profile),[sex,age]=key.split(':'),index=variantSeed(identity);
    const female=sex==='female',child=age==='child',senior=age==='senior';
    const root = new THREE.Group();
    const body = new THREE.Group();
    root.add(body);
    root.userData.appearance={sex,age_group:age};
    const shirts = ['#3779ab','#178b86','#ca8b69','#707dba','#e4e9e9','#b66d8d'];
    const skin = ['#dcad85','#bd8b65','#e9c6a4'][index % 3];
    const hair = senior?['#c6c9cb','#e3e3dd','#adb6be'][index%3]:['#3f3530','#2a3035','#6a5141'][index % 3];
    const shirt = sex==='unknown'&&age==='unknown'?'#83939c':shirts[index % shirts.length];
    const trousers = ['#38485d','#566572','#324c62'][index % 3];
    const scale = (child?.70:senior?.94:female?.96:1.02)+(index%3)*.015;
    const shoulderWidth=female?.25:.275;
    const walkSpeed=child?1.85:senior?1.55:2.2;
    const phasePerMetre=child?7.4:senior?6.1:5.5;
    const strideSize=child?.60:senior?.34:.52;
    root.scale.setScalar(scale);
    const pelvis = mesh(sphere, trousers, body, [0,.88,0], [.23,.15,.14]);
    mesh(sphere, shirt, body, [0,1.18,0], [female?.245:.27,.34,.165]);
    mesh(box, shirt, body, [0,.98,0], [.40,.17,.27]);
    mesh(capsule, skin, body, [0,1.50,0], [.072,.105,.072]);
    const head=new THREE.Group();head.position.set(0,1.69,0);body.add(head);
    if(child)head.scale.setScalar(1.14);
    mesh(sphere, skin, head, [0,0,0], [.155,.20,.15]);
    mesh(sphere, hair, head, [0,.11,-.025], [.16,.108,.15]);
    mesh(sphere, skin, head, [0,-.01,.149], [.035,.045,.045]);
    if(female){
        mesh(sphere,hair,head,[0,-.065,-.105],[.16,.19,.075]);
        mesh(sphere,hair,head,[0,-.09,-.22],[child?.085:.095,senior?.10:.19,.085]);
        mesh(sphere,'#71b9b2',head,[0,-.025,-.205],[.098,.025,.025]);
        for(const side of [-1,1]){
            mesh(sphere,hair,head,[side*.15,-.105,.015],[.052,senior?.15:.22,.075]);
            if(child){
                mesh(sphere,hair,head,[side*.205,-.08,-.075],[.065,.135,.065]);
                mesh(sphere,'#71b9b2',head,[side*.18,-.005,-.065],[.045,.025,.044]);
            }
        }
    }else if(sex==='male'){
        mesh(box,hair,head,[0,.08,-.12],[.26,.13,.06]);
    }
    [-1,1].forEach(side=>{
        mesh(sphere, skin, head, [side*.155,0,-.005], [.025,.05,.029]);
        mesh(sphere, '#293b43', head, [side*.060,.03,.139], [.013,.014,.009]);
        mesh(box, hair, head, [side*.061,.064,.135], [.049,.012,.008]);
    });
    if(senior){
        // A cardigan and grey hair distinguish age without adding a mobility aid or diagnosis.
        mesh(box,'#dae3df',body,[0,1.18,.166],[.13,.45,.018]);
        for(const side of [-1,1])mesh(box,shirt,body,[side*.15,1.03,.15],[.09,.09,.025]);
    }else if(child){
        mesh(box,'#eff1df',body,[0,1.21,.167],[.24,.085,.018]);
    }else if(age==='adult'){
        mesh(box,'#e5eae7',body,[0,1.19,.166],[.018,.39,.016]);
        for(const side of [-1,1]){
            const collar=mesh(box,'#e5eae7',body,[side*.065,1.44,.11],[.10,.05,.04]);collar.rotation.z=side*.35;
        }
    }
    const legs=[], knees=[], arms=[], elbows=[];
    for (const side of [-1,1]) {
        const hip = new THREE.Group(); hip.position.set(side*.118,.89,0); body.add(hip);
        mesh(capsule,trousers,hip,[0,-.20,0],[.088,.22,.089]);
        const knee=new THREE.Group(); knee.position.y=-.40; hip.add(knee);
        mesh(capsule,child?skin:trousers,knee,[0,-.18,0],[.075,.21,.078]);
        mesh(sphere,'#34404b',knee,[0,-.386,.053],[.092,.067,.166]);
        legs.push(hip); knees.push(knee);
        const shoulder=new THREE.Group(); shoulder.position.set(side*shoulderWidth,1.40,0); body.add(shoulder);
        mesh(capsule,shirt,shoulder,[side*.02,-.12,0],[.079,.16,.083]);
        const elbow=new THREE.Group(); elbow.position.set(side*.025,-.27,0); shoulder.add(elbow);
        mesh(capsule,skin,elbow,[0,-.105,.01],[.052,.145,.056]);
        mesh(sphere,skin,elbow,[0,-.26,.018],[.061,.080,.042]);
        arms.push(shoulder); elbows.push(elbow);
    }
    if(index%4===2&&!child) {
        mesh(box,'#a27b59',body,[.31,.91,-.01],[.14,.22,.23]);
        const strap=mesh(box,'#775c42',body,[.14,1.18,.175],[.035,.62,.025]); strap.rotation.z=-.46;
    }
    function pose(phase, moving=true) {
        const stride=moving ? Math.sin(phase)*strideSize : 0;
        legs[0].rotation.x=stride; legs[1].rotation.x=-stride;
        knees[0].rotation.x=moving?Math.max(0,-Math.sin(phase))*(senior?.45:.70):0;
        knees[1].rotation.x=moving?Math.max(0,Math.sin(phase))*(senior?.45:.70):0;
        arms[0].rotation.x=-stride*.65; arms[1].rotation.x=stride*.65;
        elbows[0].rotation.x=-.13-Math.max(0,stride)*.3;
        elbows[1].rotation.x=-.13-Math.max(0,-stride)*.3;
        body.position.set(0,moving?Math.abs(Math.cos(phase))*(child?.035:senior?.012:.025):0,0);
        body.rotation.x=senior?.035:0;
        body.rotation.y=moving?Math.sin(phase)*.035:0;
        pelvis.rotation.z=moving?Math.sin(phase)*.02:0;
    }
    pose(0,false);
    function sit() {
        pose(0,false);
        body.rotation.x=0;
        // Keep every age on the same chair cushion; children's feet may dangle naturally.
        body.position.y=.55/scale-.89;
        legs.forEach(leg=>leg.rotation.x=-Math.PI/2);
        knees.forEach(knee=>knee.rotation.x=Math.PI/2);
        arms.forEach(arm=>arm.rotation.x=-.25);
        elbows.forEach(elbow=>elbow.rotation.x=-.35);
    }
    function lie() {
        pose(0,false);
        body.rotation.x=-Math.PI/2;
        body.position.set(0,.72/scale,.9);
        arms.forEach(arm=>arm.rotation.x=-.08);
    }
    function serve() {
        pose(0,false);
        body.rotation.x=.08;
        body.position.set(0,0,0);
        arms[0].rotation.x=-.45;
        arms[1].rotation.x=-.35;
        elbows[0].rotation.x=-.55;
        elbows[1].rotation.x=-.45;
    }
    return {root,pose,sit,lie,serve,appearanceKey:key,walkSpeed,phasePerMetre,avatarHeight:1.95*scale};
}
