<?php
namespace Illuminate\Support\Facades {
 class DB {public static $adapter;public static function connection($name){return self::$adapter;}}
 class Schema {public static $adapter;public static function connection($name){return self::$adapter;}}
}
namespace {
require __DIR__.'/../../app/Services/HospitalWardInventory.php';
function report($e){$GLOBALS['test_errors'][]=$e->getMessage();}
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$pdo=new PDO('pgsql:host=127.0.0.1;port=54333;dbname=postgres','mis_test','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema='home_ward_test_'.bin2hex(random_bytes(4));$pdo->exec('CREATE SCHEMA '.$schema.'; SET search_path='.$schema);
try {
 $pdo->exec('CREATE TABLE bedno(bedno text,roomno text,bed_order integer);
 CREATE TABLE ipt(an text,vn text,hn text,ward text,regdate date,regtime time,dchdate date);
 CREATE TABLE ipt_bed_stat(ipt_bed_stat_id integer,an text,adm_date date,bedno text);
 CREATE TABLE patient(hn text PRIMARY KEY,sex text,birthday date); CREATE TABLE ward(ward text,bedcount integer)');
 $fixture=json_decode(file_get_contents(__DIR__.'/source-fixture.json'),true,512,JSON_THROW_ON_ERROR);
 $q=$pdo->prepare('INSERT INTO bedno VALUES(?,?,?)');foreach($fixture['beds'] as $b)$q->execute([$b['bedno'],$b['roomno'],$b['bed_order']]);
 $q=$pdo->prepare('INSERT INTO ipt VALUES(?,?,?,?,?,?,?)');$p=$pdo->prepare('INSERT INTO patient VALUES(?,?,?) ON CONFLICT(hn) DO NOTHING');
 foreach($fixture['admissions'] as $a){$hn='TEST-HN-'.$a['an'];$q->execute([$a['an'],$a['vn'],$hn,$a['ward'],$a['regdate'],$a['regtime'],$a['dchdate']]);$p->execute([$hn,$a['sex'],$a['birthday']]);}
 $q=$pdo->prepare('INSERT INTO ipt_bed_stat VALUES(?,?,?,?)');foreach($fixture['assignments'] as $b)$q->execute([$b['ipt_bed_stat_id'],$b['an'],$b['adm_date'],$b['bedno']]);
 $q=$pdo->prepare('INSERT INTO ward VALUES(?,?)');foreach($fixture['registry'] as $w)$q->execute([$w['ward'],$w['bedcount']]);
 $adapter=new class($pdo,$schema) {
  public $pdo,$schema,$missingWard=false,$queries=[];
  public function __construct($pdo,$schema){$this->pdo=$pdo;$this->schema=$schema;}
  public function getColumnListing($table){if($this->missingWard&&$table==='ward')return [];$q=$this->pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=? AND table_name=?');$q->execute([$this->schema,$table]);return $q->fetchAll(PDO::FETCH_COLUMN);}
  public function select($sql,$params=[]){if(!preg_match('/^SELECT\b/i',ltrim($sql)))throw new RuntimeException('Unexpected write');$this->queries[]=$sql;$q=$this->pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_OBJ);}
 };
 \Illuminate\Support\Facades\DB::$adapter=$adapter;\Illuminate\Support\Facades\Schema::$adapter=$adapter;
 $pdo->beginTransaction();$pdo->exec('SET TRANSACTION READ ONLY');
 $service=new App\Services\HospitalWardInventory();$config=require __DIR__.'/../../config/hospital_flow.php';$now=new DateTimeImmutable('2026-11-10 15:00:00',new DateTimeZone('Asia/Bangkok'));
 $result=$service->read('2026-11-10',$now,'TEST',$config);check($result['available'],'Actual PostgreSQL source query');
 $expected=json_decode(file_get_contents(__DIR__.'/snapshot.json'),true);check($result['dashboard_summary']==$expected['dashboard_summary'],'Actual source matches expected ward/daily/bed/sex aggregates');
 check($result['summary']===$expected['summary']&&$result['home_ward']==$expected['home_ward'],'Shared map and dashboard counts');
 check(!str_contains(implode(' ',$adapter->queries),'an_stat'),'No an_stat census');
 $adapter->missingWard=true;$failed=$service->read('2026-11-10',$now,'TEST',$config);check(!$failed['available']&&!isset($failed['summary']),'Missing source never creates a false zero census');
 $pdo->rollBack();echo "PASS actual read-only PostgreSQL: ipt census/daily totals, ward 01 vs 04, latest bed history, real bed capacities, no an_stat, source failure state.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP SCHEMA '.$schema.' CASCADE');}
}
