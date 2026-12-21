<?php
require __DIR__.'/../../app/Services/HospitalWardInventory.php';
$config=require __DIR__.'/../../config/hospital_flow.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$now=new DateTimeImmutable('2026-11-10 15:00:00',new DateTimeZone('Asia/Bangkok'));$service=new App\Services\HospitalWardInventory();
$beds=[];$admissions=[];$assignments=[];$registry=[['ward'=>'01','bedcount'=>52],['ward'=>'04','bedcount'=>5],['ward'=>'02','bedcount'=>0],['ward'=>'03','bedcount'=>0]];
$labels=array_merge(array_map('strval',range(1,24)),['C1','C2','P1','P2','P3','P4'],array_map(fn($n)=>'T'.$n,range(1,20)),['001','002','003','004','005','รอรับ']);
foreach($labels as $i=>$code)$beds[]=['bedno'=>$code,'roomno'=>in_array($code,['001','002','003','004','005'],true)?'010':(str_starts_with($code,'T')?'002':($code==='รอรับ'?'009':'001')),'bed_order'=>$i+1];
$rows=[
 ['01','1','1','2026-11-01',null],['01','P1','2','2026-11-10',null],['01','C1','2','2026-11-01',null],
 ['01','T1','1','2026-11-01',null],['01','T2',null,'2026-11-10',null],
 ['04','001','2','2026-11-01',null],['04',null,'1','2026-11-10',null],
 ['01','รอรับ','1','2026-11-10',null],['01',null,'2','2026-11-01',null],['01','003','1','2026-11-01',null],
 ['02','2','2','2026-11-01',null],['04','1','2','2026-11-01',null],
 ['01','3','1','2026-11-10','2026-11-10'],['04',null,'2','2026-11-10','2026-11-10'],
 ['01','4','1','2026-11-01',null],['01','5','2','2026-11-11',null],
];
foreach($rows as $i=>[$ward,$bed,$sex,$reg,$dch]){
 $an='SYNTHETIC-AN-'.($i+1);$admissions[]=['an'=>$an,'vn'=>'SYNTHETIC-VN-'.($i+1),'ward'=>$ward,'regdate'=>$reg,'regtime'=>'08:00:00','dchdate'=>$dch,'sex'=>$sex,'birthday'=>'1980-01-01'];
 if($bed!==null)$assignments[]=['an'=>$an,'bedno'=>$bed,'adm_date'=>$i===14?'2026-11-11':$reg,'ipt_bed_stat_id'=>100+$i];
}
$admissions[]=$admissions[0];$assignments[]=['an'=>'SYNTHETIC-AN-1','bedno'=>'T3','adm_date'=>'2026-10-31','ipt_bed_stat_id'=>9999];
function snapshot($b=null,$a=null,$s=null,$r=null){global $service,$beds,$admissions,$assignments,$registry,$now,$config;return $service->project($b??$beds,$a??$admissions,$s??$assignments,'2026-11-10',$now,'TEST',$config,$r??$registry);}
$data=snapshot();$ipd=$data['dashboard_summary']['inpatient'];$home=$data['home_ward'];
check($ipd['patients']===5&&$ipd['regular_patients']===3&&$ipd['supplemental_patients']===2,'Current ipt census: regular + T only, unique AN');
check($ipd['regular_beds']===30&&$ipd['supplemental_beds']===20,'Real catalogue capacity, not ward01 bedcount=52 or fixed 30');
check($ipd['regular_occupied']===3&&$ipd['regular_free']===27&&$ipd['active_beds']===5&&$ipd['occupancy_percent']===16.7,'Active beds (regular + T) over 30 confirmed base beds = 16.7% (excludes HOME WARD/holding)');
check($ipd['male']===2&&$ipd['female']===2&&$ipd['unknown_sex']===1,'Gender counts match eligible ipt cohort');
check($ipd['new_today']===3&&$ipd['discharged_today']===1,'Today admissions include a same-day discharge; exclude HOME WARD/holding');
check($home['patients']===3&&$home['male']===1&&$home['female']===2&&$home['capacity']===5,'HOME WARD uses ipt.ward=04 including no-bed patient, ward bedcount capacity');
check($home['new_today']===2&&$home['discharged_today']===1,'Separate HOME WARD daily counters');
check($data['dashboard_summary']['unassigned']===3,'Unknown/unmatched/future-only assignment is explicitly excluded, not put on a random bed');
$wardsByCode=[];foreach($data['wards'] as $w)$wardsByCode[$w['code']]=$w;
check(count($data['wards'])===5&&count($wardsByCode['IPD']['beds'])===24&&count($wardsByCode['IPD_SPECIAL']['beds'])===4&&count($wardsByCode['IPD_ISOLATION']['beds'])===2&&count($wardsByCode['IPD_EXTRA']['beds'])===20&&count($wardsByCode['HOME_WARD']['beds'])===5,'Map splits IPD into 1-24 (24), Special P (4), Isolation C (2), Supplemental T (20), and HOME WARD 001-005 (5)');
check(count(array_filter($data['patients'],fn($p)=>empty($p['is_home_ward'])))===5&&$data['summary']['waiting_patients']===0,'Ward 01 IPD map contains 5 active patients and excludes holding people');
check(!preg_match('/"(?:an|vn|hn|birthday|dchdate)"|SYNTHETIC-(?:AN|VN)-/',json_encode($data)),'No identifiers in public snapshot');
$missing=$beds;array_shift($missing);check(snapshot($missing)['summary']['beds']===29,'No fabricated bed to reach 30');
$more=$beds;foreach(['01','P5','C3','T21','0001','25'] as $i=>$code)$more[]=['bedno'=>$code,'roomno'=>'001','bed_order'=>200+$i];
$p=snapshot($more);check($p['summary']['beds']===33&&$p['summary']['supplemental_beds']===21,'01 is distinct from 1; P/C/T prefixes supported; 0001 and 25 excluded');
$moved=$admissions;$moved[4]['ward']='04';$p=snapshot(null,$moved);check($p['summary']['patients']===4&&$p['home_ward']['patients']===4&&$p['summary']['supplemental_occupied']===1,'Move to HOME WARD does not occupy a hospital T bed');
$p=snapshot(null,null,null,[['ward'=>'01','bedcount'=>52]]);check($p['home_ward']['patients']===3&&$p['home_ward']['capacity']===null,'Missing HOME WARD capacity is unknown, never fallback 5');
$conflict=$assignments;$conflict[1]['bedno']='1';$p=snapshot(null,null,$conflict);check($p['summary']['patients']===5&&$p['summary']['occupied']===2&&$p['dashboard_summary']['conflicting_beds']===1,'Bed conflict retains unique patient census and distinct used-bed count');
file_put_contents(__DIR__.'/snapshot.json',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
file_put_contents(__DIR__.'/source-fixture.json',json_encode(compact('beds','admissions','assignments','registry'),JSON_UNESCAPED_UNICODE));
echo "PASS: ipt ward 01/04 split, main/P/C vs T, holding exclusion, unique AN, real capacities, gender/daily counters, missing and conflicting bed data, map consistency, privacy.\n";
