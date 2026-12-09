<?php
require __DIR__.'/../../app/Services/HospitalWardInventory.php';
$config=require __DIR__.'/../../config/hospital_flow.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$now=new DateTimeImmutable('2026-10-14 10:00:00',new DateTimeZone('Asia/Bangkok'));
$beds=[];$admissions=[];$assignments=[];
foreach(array_merge($config['inpatient']['regular_bed_numbers'],$config['inpatient']['supplemental_bed_numbers'],['รอรับ']) as $i=>$code){
 $beds[]=['bedno'=>$code,'roomno'=>$code==='รอรับ'?'009':(str_starts_with($code,'T')?'002':(str_starts_with($code,'00')?'010':'001')),'bed_order'=>$i+1];
}
// Synthetic fixtures only. Occupants have been admitted on earlier days as well as today.
foreach(['1','001','T1','P1','C1','รอรับ','รอรับ',null] as $i=>$bed){
 $admissions[]=['an'=>'TEST-AN-'.$i,'vn'=>'TEST-VN-'.$i,'hn'=>'TEST-HN-'.$i,'regdate'=>'2026-10-12','regtime'=>'08:00:00','sex'=>$i%2?'2':'1','birthday'=>$i%3===0?'2018-01-01':($i%3===1?'1950-01-01':'1990-01-01')];
 if($bed!==null)$assignments[]=['an'=>'TEST-AN-'.$i,'bedno'=>$bed,'adm_date'=>'2026-10-14','ipt_bed_stat_id'=>100+$i];
}
$service=new App\Services\HospitalWardInventory();
function project($b=null,$a=null,$s=null){global $service,$beds,$admissions,$assignments,$now,$config;return $service->project($b??$beds,$a??$admissions,$s??$assignments,'2026-10-14',$now,'TEST',$config);}
$result=project();$sum=$result['summary'];
check($sum['beds']===30&&$sum['supplemental_beds']===25,'Confirmed 30 regular / 25 extra, no holding point counted as physical bed');
check($sum['patients']===8&&$sum['unassigned']===1,'Patient total comes from ipt, not number of bed assignments');
check($sum['occupied']===3&&$sum['supplemental_occupied']===2,'Main and supplemental occupancy separate');
check($sum['waiting_beds']===1&&$sum['waiting_patients']===2,'Shared holding point keeps both patients');
check(count($result['wards'][0]['beds'])===32&&count($result['wards'][1]['beds'])===25,'30 bed meshes plus 2 holding visuals, extra 25');
check($result['patients'][0]['bed_id']==='bed:1'&&$result['patients'][1]['bed_id']==='bed:001','Leading zeroes preserved');
check($result['patients'][1]['ward_code']==='IPD_EXTRA','Actual supplemental bed chooses supplemental room');
check($result['patients'][5]['bed_id']!==$result['patients'][6]['bed_id'],'Shared waiting code has separate stable visual positions');
check($result['patients'][0]['id']===hash_hmac('sha256','2026-10-14|TEST-VN-0','TEST'),'Stable opaque ID matches OPD for admission animation');
check(!preg_match('/"(?:an|vn|hn|cid|birthday)"|TEST-(?:AN|VN|HN)-/',json_encode($result))&&!preg_match('/"name"/',json_encode($result['patients'])),'Public payload contains no raw patient identifiers');
$history=$assignments;
$history[]=['an'=>'TEST-AN-0','bedno'=>'2','adm_date'=>'2026-10-13','ipt_bed_stat_id'=>9999];
$history[]=['an'=>'TEST-AN-0','bedno'=>'3','adm_date'=>'2026-10-14','ipt_bed_stat_id'=>200];
$history[]=['an'=>'TEST-AN-0','bedno'=>'4','adm_date'=>'2026-10-15','ipt_bed_stat_id'=>201];
check(project(null,null,$history)['patients'][0]['bed_id']==='bed:3','Latest assignment ranks by date then ID; ignores future');
$history[]=['an'=>'TEST-AN-0','bedno'=>'UNKNOWN','adm_date'=>'2026-10-14','ipt_bed_stat_id'=>202];
check(project(null,null,$history)['patients'][0]['bed_id']===null,'Unknown latest bed cannot fall back to older known bed');
$conflict=$assignments;$conflict[1]['bedno']='1';$p=project(null,null,$conflict);
check($p['summary']['patients']===8&&$p['summary']['unassigned']===3,'Bed conflicts retain ipt count without assigning another free bed');
check($p['wards'][0]['beds'][0]['occupancy']==='unknown','Conflicting bed not shown vacant');
$early=$assignments;$early[0]['adm_date']='2026-10-11';check(project(null,null,$early)['patients'][0]['bed_id']===null,'Bed before admission rejected');
$empty=project($beds,[],[]);check($empty['summary']['patients']===0&&$empty['summary']['beds']===30&&$empty['summary']['waiting_patients']===0,'Empty ward uses catalogue, zero patients');
check(count($empty['wards'][0]['beds'])===31,'Empty shared point displayed once');
$missing=$beds;array_shift($missing);check(project($missing)['summary']['beds']===29,'Missing catalogue row must not be fabricated to reach 30');
$unknown=$beds;$unknown[]=['bedno'=>'UNREVIEWED','roomno'=>'900','bed_order'=>1];check(project($unknown)['summary']['other_beds']===1,'New unclassified catalogue beds kept separate');
file_put_contents(__DIR__.'/ward-fixture.json',json_encode($result,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
file_put_contents(__DIR__.'/config-fixture.json',json_encode($config,JSON_UNESCAPED_UNICODE));
echo "PASS ward projection: ipt total, 30 main/25 extra, latest bed history, leading zeroes, shared waiting, conflicts, missing data, privacy, age/sex fixture.\n";
