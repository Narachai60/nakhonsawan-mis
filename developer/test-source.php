<?php
namespace Illuminate\Support\Facades {
 class DB {public static $connections=[];public static function connection($name){return self::$connections[$name];}}
}
namespace {
require __DIR__.'/../app/Services/ReferDiseaseReport.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$mysql=new PDO('mysql:host=127.0.0.1;port=33316;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pg=new PDO('pgsql:host=127.0.0.1;port=54333;dbname=postgres','mis_test','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='refer_test_'.bin2hex(random_bytes(4));$mysql->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; USE '.$name);$pg->exec('CREATE SCHEMA '.$name.'; SET search_path='.$name);
try {
 $mysql->exec('CREATE TABLE referout(refer_no varchar(40),vn varchar(40),refer_date datetime,refer_hospcode varchar(20),cause_referout_id varchar(20),location_name varchar(80),station_name varchar(80),referout_patient_type varchar(20),level_acute varchar(10),refer_cancel varchar(10));
 CREATE TABLE hospcode(hospcode varchar(20),hospname varchar(80)); CREATE TABLE cause_referout(cause_referout_id varchar(20),cause_referout_name varchar(80));
 CREATE TABLE referout_reply(referout_no varchar(20),vn varchar(40))');
 $mysql->exec("INSERT INTO hospcode VALUES('HOS1','โรงพยาบาลทดสอบ'),('HOS1','โรงพยาบาลทดสอบ'); INSERT INTO cause_referout VALUES('C1','เพื่อรักษาต่อ'),('C1','เพื่อรักษาต่อ'); INSERT INTO referout_reply VALUES('REFER-IN','MISSING')");
 $refs=['V1','V1','A1','V2','001','1','','MISSING','COLLIDE','V6','V7','V8'];$insert=$mysql->prepare('INSERT INTO referout VALUES(?,?,?,?,?,?,?,?,?,?)');
 foreach($refs as $i=>$id)$insert->execute(['R'.($i+1),$id,'2026-11-'.str_pad((string)($i%5+1),2,'0',STR_PAD_LEFT).' 23:59:59','HOS1','C1','แผนกทดสอบ','OPD',$i===4?'ipd':'opd','2','N']);
 $insert->execute(['R2','V1','2026-11-02 23:59:59','HOS1','C1','แผนกทดสอบ','OPD','opd','2','N']);
 $insert->execute(['CANCEL','MISSING','2026-11-05 10:00:00','HOS1','C1','แผนกทดสอบ','OPD','opd','2','Y']);
 $insert->execute(['NEXT','V1','2026-11-06 00:00:00','HOS1','C1','แผนกทดสอบ','OPD','opd','2','N']);
 $insert->execute(['OLD','V1','2026-10-31 23:59:59','HOS1','C1','แผนกทดสอบ','OPD','opd','2','N']);
 $pg->exec('CREATE TABLE ovst(vn text,hn text,vstdate date,pttype text,main_dep text,an text);
 CREATE TABLE ipt(an text,vn text); CREATE TABLE vn_stat(vn text,pdx text);
 CREATE TABLE patient(hn text,sex text,birthday date); CREATE TABLE pttype(pttype text,name text); CREATE TABLE kskdepartment(depcode text,department text)');
 $pg->exec("INSERT INTO ovst VALUES('V1','TEST-PATIENT-1','2026-10-01','UC','031','A1'),('V2','TEST-PATIENT-1','2026-11-02','UC','031',NULL),
 ('V3','TEST-PATIENT-3','2026-09-01','SSS','030','001'),('COLLIDE','TEST-PATIENT-4','2026-11-01','UC','031',NULL),
 ('V5','TEST-PATIENT-5','2026-11-01','UC','031','COLLIDE'),('V6','TEST-PATIENT-6','2026-11-01','UC','031',NULL),
 ('V7',NULL,'2026-11-01',NULL,NULL,NULL),('V8','TEST-PATIENT-8','2026-11-01','UC','031',NULL);
 INSERT INTO ipt VALUES('A1','V1'),('A1','V1'),('001','V3'),('COLLIDE','V5');
 INSERT INTO vn_stat VALUES('V1','I10'),('V1','I10'),('V2','I10'),('V3','U071'),('V6',NULL),('V7','UNMAPPED'),('V8','A00');
 INSERT INTO patient VALUES('TEST-PATIENT-1','1','1950-01-01'),('TEST-PATIENT-3','2','2018-01-01'),('TEST-PATIENT-6','2','1990-01-01'),('TEST-PATIENT-8','1','2000-01-01');
 INSERT INTO pttype VALUES('UC','สิทธิ์ทดสอบ'),('UC','สิทธิ์ทดสอบ'),('SSS','สิทธิ์ทดสอบ 2');
 INSERT INTO kskdepartment VALUES('031','ผู้ป่วยนอก'),('031','ผู้ป่วยนอก'),('030','ฉุกเฉิน')");
 $makeAdapter=function($pdo,$schema,$driver){return new class($pdo,$schema,$driver){
  public $pdo,$schema,$driver,$queries=[];
  public function __construct($pdo,$schema,$driver){$this->pdo=$pdo;$this->schema=$schema;$this->driver=$driver;}
  public function getSchemaBuilder(){return $this;}
  public function getColumnListing($table){$q=$this->pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=? AND table_name=?');$q->execute([$this->schema,$table]);return $q->fetchAll(PDO::FETCH_COLUMN);}
  public function hasTable($table){return count($this->getColumnListing($table))>0;}
  public function select($sql,$bindings=[]){if(!preg_match('/^\s*(SELECT|WITH)\b/i',$sql))throw new RuntimeException('Unexpected write');$this->queries[]=$sql;$q=$this->pdo->prepare($sql);$q->execute($bindings);return $q->fetchAll(PDO::FETCH_OBJ);}
 };};
 $myAdapter=$makeAdapter($mysql,$name,'mysql');$pgAdapter=$makeAdapter($pg,$name,'pgsql');
 \Illuminate\Support\Facades\DB::$connections=['mysql2'=>$myAdapter,'pgsql'=>$pgAdapter];
 $mysql->exec('SET TRANSACTION READ ONLY');$mysql->beginTransaction();$pg->beginTransaction();$pg->exec('SET TRANSACTION READ ONLY');
 $service=new App\Services\ReferDiseaseReport();$config=require __DIR__.'/../config/refer_disease.php';$config['batch_size']=2;
 $data=$service->read('2026-11-01','2026-11-05',$config);$s=$data['summary'];
 check($s['source_rows']===14&&$s['all_referrals']===13&&$s['duplicate_rows']===1&&$s['cancelled']===1&&$s['referrals']===12,'Refer out date interval, cancellation and dedup');
 check($s['matched_referrals']===8&&$s['visits']===6&&$s['patients']===4,'Cross-database event, visit and person denominators');
 check($s['vn_matches']===6&&$s['an_matches']===2,'VN and AN both resolve; previous-period admissions included');
 check($s['not_found']===2&&$s['blank_identifier']===1&&$s['ambiguous']===1,'Missing keys, exact leading zeroes, conflicting VN-vs-AN');
 check($s['diagnosed_visits']===5&&$s['classified_visits']===4&&$s['unmapped_diagnosis']===1&&$s['missing_diagnosis']===1,'Missing PDX versus PDX outside mapping');
 check($s['missing_hn']===1&&$s['opd_visits']===4&&$s['ipd_visits']===2,'Missing HN is not a fabricated person; admit classification');
 $rank=array_column($data['ranking'],null,'code');check(count($rank)===299&&$s['disease_count']===3,'All 299 labelled groups, including true zero groups');
 check($rank[145]['visits']===2&&$rank[145]['referrals']===4&&$rank[145]['patients']===1,'Group I10: multiple referrals and repeat patient do not inflate visits/persons');
 check($rank[299]['visits']===1&&$rank[1]['visits']===1&&$rank[2]['visits']===0,'Supplied Covid/cholera mapping and zero groups');
 check(array_sum(array_column($data['groups']['rights'],'count'))===6&&array_sum(array_column($data['daily'],'referrals'))===12,'Group/daily totals');
 $json=json_encode($data,JSON_UNESCAPED_UNICODE);check(!preg_match('/"(?:hn|vn|an|cid|identifier|refer_id|birthday|fname|lname|pname|memodiag)"|TEST-PATIENT-|COLLIDE|MISSING/',$json),'Aggregate-only payload, no personal identifiers or narratives');
 check(!str_contains(implode(' ',$myAdapter->queries),'referout_reply'),'Never includes Refer in/back');
 $empty=$service->read('2020-01-01','2020-01-02',$config);check($empty['summary']['referrals']===0&&$empty['summary']['match_rate']===null&&count($empty['ranking'])===299,'Empty period keeps 299 real reference groups, no fabricated counts');
 $schema=[];foreach(['ovst','ipt','vn_stat','patient','pttype','kskdepartment'] as $table)$schema[$table]=$pgAdapter->getColumnListing($table);
 $minimal=$schema;$minimal['patient']=$minimal['pttype']=$minimal['kskdepartment']=[];
 $q=$pg->prepare($service->hosxpSql(1,$minimal,true));$q->execute(['V1']);$minimalRow=$q->fetch(PDO::FETCH_ASSOC);check($minimalRow['sex']===null&&$minimalRow['rights']===null,'Optional tables cannot fabricate demographics');
 file_put_contents(__DIR__.'/fixture.json',json_encode(['ok'=>true,'start_date'=>'2026-11-01','end_date'=>'2026-11-05','generated_at'=>'2026-11-05T12:00:00+07:00','data'=>$data],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
 echo "PASS actual MySQL + PostgreSQL: read-only report, Refer out only, VN/AN, exact zeroes, prior admissions, duplicate prevention, 299 groups, missing/ambiguous/unmapped data, privacy, empty period.\n";
 $mysql->rollBack();$pg->rollBack();
} finally {if($mysql->inTransaction())$mysql->rollBack();if($pg->inTransaction())$pg->rollBack();$mysql->exec('DROP DATABASE '.$name);$pg->exec('DROP SCHEMA '.$name.' CASCADE');}
}
