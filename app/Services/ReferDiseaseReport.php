<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

class ReferDiseaseReport
{
    private function columns($db, string $table): array
    {
        $schema=$db->getSchemaBuilder();
        return $schema->hasTable($table)?$schema->getColumnListing($table):[];
    }

    public function read(string $start, string $end, array $config): array
    {
        $ref=DB::connection($config['refer_connection']);$hos=DB::connection($config['hosxp_connection']);
        $refColumns=$this->columns($ref,'referout');$vn=$config['vn_column'];
        if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$vn)||array_diff(['refer_date',$vn],$refColumns))throw new \RuntimeException('Missing referout date/VN columns');
        $warnings=[];
        if(!in_array('refer_cancel',$refColumns,true))$warnings[]='ไม่มีคอลัมน์สถานะยกเลิกในฐานรีเฟอร์ จึงยังแยกรายการยกเลิกไม่ได้';
        if(!in_array('refer_no',$refColumns,true))throw new \RuntimeException('Missing referout reference number');
        $referrals=array_map(fn($r)=>(array)$r,$ref->select($this->referSql($refColumns,$vn),[
            'start_date'=>$start,'end_exclusive'=>(new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d'),
        ]));
        $schema=[];
        foreach(['ovst','ipt','vn_stat','patient','pttype','kskdepartment'] as $table)$schema[$table]=$this->columns($hos,$table);
        if(array_diff(['vn','hn','vstdate'],$schema['ovst'])||array_diff(['vn','pdx'],$schema['vn_stat']))throw new \RuntimeException('Missing HOSxP visit/PDX schema');
        if(array_diff(['hn','sex','birthday'],$schema['patient']))$warnings[]='ข้อมูลเพศ/อายุจาก patient ไม่ครบ แสดงเฉพาะส่วนที่อ่านได้';
        if(!in_array('pttype',$schema['ovst'],true)||array_diff(['pttype','name'],$schema['pttype']))$warnings[]='ยังอ่านข้อมูลสิทธิ์การรักษาจาก HOSxP ไม่ครบ';
        if(!in_array('main_dep',$schema['ovst'],true)||array_diff(['depcode','department'],$schema['kskdepartment']))$warnings[]='ยังอ่านข้อมูลแผนกลงทะเบียนจาก HOSxP ไม่ครบ';
        $allowAn=!empty($config['allow_an_lookup'])&&!array_diff(['an','vn'],$schema['ipt']);
        if(!empty($config['allow_an_lookup'])&&!$allowAn)$warnings[]='ยังค้นรหัส AN ไม่ได้ เนื่องจากโครงสร้าง ipt ไม่ครบ';
        $keys=[];
        foreach($referrals as $r){$id=trim((string)($r['identifier']??''));if($id!==''&&!$this->cancelled($r['cancelled']??null))$keys['k:'.$id]=$id;}
        $linked=[];$size=max(1,min(500,(int)($config['batch_size']??400)));
        foreach(array_chunk(array_values($keys),$size) as $chunk){
            foreach($hos->select($this->hosxpSql(count($chunk),$schema,$allowAn),$chunk) as $row)$linked[]=(array)$row;
        }
        $names=[];$nameSql=file_get_contents(__DIR__.'/../../resources/sql/refer-disease-group-names.sql');
        if($nameSql===false)throw new \RuntimeException('Missing disease group labels');
        foreach($hos->select($nameSql) as $row)$names[(int)$row->code]=(string)$row->name;
        if(count($names)!==299)throw new \RuntimeException('Incomplete disease group labels');
        $hospitals=$this->dictionary($ref,'hospcode','hospcode','hospname');
        $reasons=$this->dictionary($ref,'cause_referout','cause_referout_id','cause_referout_name');
        return $this->summarize($referrals,$linked,$names,$hospitals,$reasons,$start,$end,$warnings);
    }

    private function dictionary($db,string $table,string $code,string $label): array
    {
        if(array_diff([$code,$label],$this->columns($db,$table)))return [];
        // All identifiers above are server-side constants. Lookups are independent of
        // Refer rows so duplicate dictionary rows cannot multiply referral counts.
        $result=[];
        foreach($db->select("SELECT `$code` AS code, CONVERT(`$label` USING utf8mb4) AS label FROM `$table`") as $row){$key=trim((string)$row->code);$name=trim((string)$row->label);if($key!==''&&$name!=='')$result[$key]=$result[$key]??$name;}
        return $result;
    }

    public function referSql(array $columns,string $vn): string
    {
        if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$vn))throw new \InvalidArgumentException('Invalid VN column');
        $select=['DATE(ro.refer_date) AS refer_date'];
        foreach(['refer_no'=>'refer_id',$vn=>'identifier','refer_hospcode'=>'hospital_code','cause_referout_id'=>'reason_code',
            'location_name'=>'department','station_name'=>'station','referout_patient_type'=>'patient_type','level_acute'=>'acuity','refer_cancel'=>'cancelled'] as $field=>$alias){
            $select[]=in_array($field,$columns,true)?"CONVERT(TRIM(CAST(ro.`$field` AS CHAR)) USING utf8mb4) AS $alias":"NULL AS $alias";
        }
        return 'SELECT '.implode(',',$select).' FROM referout ro WHERE ro.refer_date >= :start_date AND ro.refer_date < :end_exclusive ORDER BY ro.refer_date,ro.refer_no';
    }

    public function hosxpSql(int $count,array $schema,bool $allowAn): string
    {
        if($count<1||$count>500)throw new \InvalidArgumentException('Invalid batch size');
        $values=implode(',',array_fill(0,$count,'(CAST(? AS text))'));
        $an=$allowAn?' UNION SELECT q.identifier,i.vn FROM requested q JOIN ipt i ON i.an=q.identifier JOIN ovst o ON o.vn=i.vn':'';
        $hasIpt=!array_diff(['vn','an'],$schema['ipt']);
        $patient=in_array('hn',$schema['patient'],true);
        $sex=$patient&&in_array('sex',$schema['patient'],true)?'p.sex::text':'NULL::text';
        $birth=$patient&&in_array('birthday',$schema['patient'],true)?'p.birthday::text':'NULL::text';
        $rights=in_array('pttype',$schema['ovst'],true)&&!array_diff(['pttype','name'],$schema['pttype']);
        $department=in_array('main_dep',$schema['ovst'],true)&&!array_diff(['depcode','department'],$schema['kskdepartment']);
        $rightsSql=$rights?"(SELECT min(nullif(trim(t.name::text),'')) FROM pttype t WHERE t.pttype=o.pttype)":'NULL::text';
        $depSql=$department?"(SELECT min(nullif(trim(k.department::text),'')) FROM kskdepartment k WHERE k.depcode=o.main_dep)":'NULL::text';
        $isIpt=$hasIpt?"EXISTS(SELECT 1 FROM ipt i WHERE i.vn=o.vn AND nullif(trim(i.an::text),'') IS NOT NULL)":(in_array('an',$schema['ovst'],true)?"nullif(trim(o.an::text),'') IS NOT NULL":'NULL::boolean');
        // The selected interval belongs to referout.refer_date, never ovst.vstdate.
        // Apply the exact supplied 299-group CASE to vn_stat.pdx. Do not normalize or
        // rewrite its LIKE/BETWEEN boundaries; that would change the user's mapping.
        $classification=file_get_contents(__DIR__.'/../../resources/sql/refer-disease-classification.sql');
        if($classification===false)throw new \RuntimeException('Missing disease classification');
        return "WITH requested(identifier) AS (VALUES $values), candidates AS (
            SELECT q.identifier,o.vn FROM requested q JOIN ovst o ON o.vn=q.identifier $an
        ) SELECT c.identifier::text,o.vn::text,o.hn::text,o.vstdate::text,$sex AS sex,$birth AS birthday,
            $rightsSql AS rights,$depSql AS department,$isIpt AS admitted,
            (SELECT coalesce(jsonb_agg(DISTINCT jsonb_build_object('code',trim(vn_stat.pdx::text),'group',($classification))),'[]'::jsonb)::text
             FROM vn_stat WHERE vn_stat.vn=o.vn AND nullif(trim(vn_stat.pdx::text),'') IS NOT NULL) AS diagnoses
        FROM candidates c JOIN ovst o ON o.vn=c.vn ".($patient?'LEFT JOIN patient p ON p.hn=o.hn':'');
    }

    private function cancelled($value): bool {return in_array(strtoupper(trim((string)$value)),['Y','YES','1','TRUE','T'],true);}
    private function diagnoses($value): array
    {
        if(is_string($value))$value=json_decode($value,true,512,JSON_THROW_ON_ERROR);
        $result=[];foreach($value?:[] as $item){$code=trim((string)($item['code']??''));$group=(int)($item['group']??0);if($code!=='')$result['d:'.$code.':'.$group]=['code'=>$code,'group'=>$group];}ksort($result);return array_values($result);
    }
    private function date(string $value): ?DateTimeImmutable
    {
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Bangkok'));$e=DateTimeImmutable::getLastErrors();
        return $d&&(!$e||(!$e['warning_count']&&!$e['error_count']))?$d:null;
    }
    private function age($birth,string $day): ?int
    {
        $b=$this->date(trim((string)$birth));$d=$this->date($day);if(!$b||!$d||$b>$d)return null;$age=$b->diff($d)->y;return $age<=120?$age:null;
    }

    public function summarize(array $records,array $matches,array $names,array $hospitals,array $reasons,string $start,string $end,array $warnings=[]): array
    {
        $events=[];$duplicate=0;
        foreach($records as $i=>$row){
            $id=trim((string)($row['refer_id']??''));$key=$id!==''?'r:'.$id:'row:'.$i;
            if(isset($events[$key])){
                $duplicate++;
                if(trim((string)$events[$key]['identifier'])!==trim((string)$row['identifier'])||$events[$key]['refer_date']!==$row['refer_date'])$events[$key]['link_conflict']=true;
                if($this->cancelled($row['cancelled']??null))$events[$key]['cancelled']='Y';
                continue;
            }
            $events[$key]=$row;
        }
        $byIdentifier=[];
        foreach($matches as $row){
            $key='k:'.trim((string)$row['identifier']);$visit='v:'.trim((string)$row['vn']);
            $row['diagnoses']=$this->diagnoses($row['diagnoses']??[]);
            if(isset($byIdentifier[$key][$visit])&&$byIdentifier[$key][$visit]!==$row)$byIdentifier[$key][$visit]['link_conflict']=true;
            else $byIdentifier[$key][$visit]=$row;
        }
        $summary=['source_rows'=>count($records),'duplicate_rows'=>$duplicate,'all_referrals'=>count($events),'cancelled'=>0,'referrals'=>0,
            'matched_referrals'=>0,'vn_matches'=>0,'an_matches'=>0,'blank_identifier'=>0,'not_found'=>0,'ambiguous'=>0,
            'visits'=>0,'patients'=>0,'missing_hn'=>0,'diagnosed_visits'=>0,'classified_visits'=>0,'unmapped_diagnosis'=>0,'missing_diagnosis'=>0,'opd_visits'=>0,'ipd_visits'=>0,'unknown_visit_type'=>0];
        $buckets=[];$daily=[];$cohort=[];$patientIds=[];$diseases=[];
        foreach($names as $code=>$name)$diseases['g:'.$code]=['code'=>(int)$code,'name'=>$name,'visits'=>0,'referrals'=>0,'people'=>[],'opd'=>0,'ipd'=>0,'unknown_type'=>0,'icd_codes'=>[]];
        for($day=$this->date($start);$day&&$day->format('Y-m-d')<=$end;$day=$day->modify('+1 day'))$daily[$day->format('Y-m-d')]=['date'=>$day->format('Y-m-d'),'referrals'=>0,'matched'=>0,'unmatched'=>0,'cancelled'=>0];
        foreach($events as $event){
            $day=(string)$event['refer_date'];if(!isset($daily[$day]))continue;
            if($this->cancelled($event['cancelled']??null)){$summary['cancelled']++;$daily[$day]['cancelled']++;continue;}
            $summary['referrals']++;$daily[$day]['referrals']++;
            $identifier=trim((string)($event['identifier']??''));$candidates=array_values($byIdentifier['k:'.$identifier]??[]);
            $match=null;$status='';
            if(!empty($event['link_conflict']))$status='ambiguous';elseif($identifier==='')$status='blank_identifier';elseif(!$candidates)$status='not_found';
            elseif(count($candidates)>1||!empty($candidates[0]['link_conflict']))$status='ambiguous';else $match=$candidates[0];
            if(!$match){$summary[$status]++;$daily[$day]['unmatched']++;}else{
                $summary['matched_referrals']++;$daily[$day]['matched']++;$summary[$identifier===(string)$match['vn']?'vn_matches':'an_matches']++;
                $v='v:'.$match['vn'];
                if(!isset($cohort[$v]))$cohort[$v]=['row'=>$match,'day'=>$day,'referrals'=>0];
                if($day<$cohort[$v]['day'])$cohort[$v]['day']=$day;
                $cohort[$v]['referrals']++;
            }
            $hospital=trim((string)($event['hospital_code']??''));$reason=trim((string)($event['reason_code']??''));
            $department=trim((string)($event['department']??''))?:trim((string)($event['station']??''));
            $type=strtolower(trim((string)($event['patient_type']??'')));
            foreach(['destinations'=>$hospitals[$hospital]??($hospital!==''?'รพ.รหัส '.$hospital:'ไม่ระบุโรงพยาบาลปลายทาง'),
                'reasons'=>$reasons[$reason]??($reason!==''?'รหัสเหตุผล '.$reason:'ไม่ระบุเหตุผล'),
                'refer_departments'=>$department?:'ไม่ระบุแผนก','refer_types'=>['opd'=>'OPD','ipd'=>'IPD','er'=>'ER'][$type]??($type!==''?$type:'ไม่ระบุประเภท'),
                'acuities'=>trim((string)($event['acuity']??''))?:'ไม่ระบุ'] as $bucket=>$label)$this->addBucket($buckets,$bucket,$label,$match,true);
        }
        $ages=[];
        foreach($cohort as $entry){
            $row=$entry['row'];$summary['visits']++;$hn=trim((string)($row['hn']??''));if($hn!=='')$patientIds['p:'.$hn]=true;else $summary['missing_hn']++;
            $admitted=$row['admitted'];$type=in_array($admitted,[true,1,'1','t','true'],true)?'ipd':(in_array($admitted,[false,0,'0','f','false'],true)?'opd':'unknown');
            $summary[$type==='unknown'?'unknown_visit_type':$type.'_visits']++;
            $sex=['1'=>'ชาย','2'=>'หญิง'][trim((string)($row['sex']??''))]??'ไม่ระบุเพศ';$age=$this->age($row['birthday']??null,$entry['day']);
            if($age!==null)$ages[]=$age;
            $ageLabel=$age===null?'ไม่ระบุอายุ':($age<1?'ต่ำกว่า 1 ปี':($age<=14?'1–14 ปี':($age<=29?'15–29 ปี':($age<=44?'30–44 ปี':($age<=59?'45–59 ปี':'60 ปีขึ้นไป')))));
            foreach(['sexes'=>$sex,'age_groups'=>$ageLabel,'rights'=>trim((string)($row['rights']??''))?:'ไม่ระบุสิทธิ์','hosxp_departments'=>trim((string)($row['department']??''))?:'ไม่ระบุแผนก'] as $bucket=>$label)$this->addBucket($buckets,$bucket,$label,$row,false);
            $codes=$row['diagnoses'];if(!$codes){$summary['missing_diagnosis']++;continue;}$summary['diagnosed_visits']++;
            $groupsForVisit=[];
            foreach($codes as $item){$group=$item['group'];if(!isset($diseases['g:'.$group]))continue;$groupsForVisit[$group]=true;$diseases['g:'.$group]['icd_codes']['d:'.$item['code']]=$item['code'];}
            if($groupsForVisit)$summary['classified_visits']++;else $summary['unmapped_diagnosis']++;
            foreach(array_keys($groupsForVisit) as $group){
                $d=&$diseases['g:'.$group];$d['visits']++;$d['referrals']+=$entry['referrals'];if($hn!=='')$d['people']['p:'.$hn]=true;$d[$type==='unknown'?'unknown_type':$type]++;unset($d);
            }
        }
        $summary['patients']=count($patientIds);$summary['disease_count']=count(array_filter($diseases,fn($d)=>$d['visits']>0));$summary['group_count']=count($diseases);$summary['age_samples']=count($ages);$summary['average_age']=$ages?round(array_sum($ages)/count($ages),1):null;
        $summary['match_rate']=$summary['referrals']?round(100*$summary['matched_referrals']/$summary['referrals'],1):null;
        $summary['diagnosis_coverage']=$summary['visits']?round(100*$summary['diagnosed_visits']/$summary['visits'],1):null;
        $ranking=[];foreach($diseases as $d){$d['patients']=count($d['people']);unset($d['people']);$d['icd_codes']=array_values($d['icd_codes']);sort($d['icd_codes']);$d['percent']=$summary['classified_visits']?round(100*$d['visits']/$summary['classified_visits'],1):null;$ranking[]=$d;}
        usort($ranking,fn($a,$b)=>($b['visits']<=>$a['visits'])?:($a['code']<=>$b['code']));
        $groups=[];foreach($buckets as $name=>$rows){$groups[$name]=[];foreach($rows as $row){$row['visits']=count($row['visits']);$row['patients']=count($row['patients']);$groups[$name][]=$row;}usort($groups[$name],fn($a,$b)=>($b['count']<=>$a['count'])?:strcmp($a['label'],$b['label']));}
        if($duplicate)$warnings[]='รวมรายการ Refer เลขเดียวกันที่ซ้ำในฐาน '.$duplicate.' แถว';
        if($summary['ambiguous'])$warnings[]='รหัสที่จับคู่ได้หลาย Visit หรือข้อมูลขัดแย้งจะไม่นำไปจัดอันดับโรค';
        if($summary['missing_hn'])$warnings[]='Visit ที่ไม่มี HN ไม่นับเป็นผู้ป่วยไม่ซ้ำ และไม่สร้างรหัสคนทดแทน';
        return ['summary'=>$summary,'ranking'=>$ranking,'daily'=>array_values($daily),'groups'=>$groups,'warnings'=>array_values(array_unique($warnings)),
            'definitions'=>['date_basis'=>'วันที่ส่งต่อจาก referout.refer_date','diagnosis_basis'=>'กลุ่มโรค 1–299 จาก vn_stat.pdx ตาม CASE ที่หน่วยบริการส่งมา','age_basis'=>'อายุ ณ วันส่งต่อครั้งแรกของ Visit ภายในช่วงที่เลือก','ranking_basis'=>'Visit (VN) ไม่ซ้ำต่อกลุ่มโรค','cancel_basis'=>'แยกเฉพาะรายการที่ refer_cancel เป็น Y / 1 / true']];
    }

    private function addBucket(array &$buckets,string $bucket,string $label,?array $match,bool $event): void
    {
        $key='label:'.$label;
        if(!isset($buckets[$bucket][$key]))$buckets[$bucket][$key]=['label'=>$label,'count'=>0,'matched'=>0,'visits'=>[],'patients'=>[]];
        $row=&$buckets[$bucket][$key];$row['count']++;if($match){$row['matched']++;$row['visits']['v:'.$match['vn']]=true;$hn=trim((string)($match['hn']??''));if($hn!=='')$row['patients']['p:'.$hn]=true;}unset($row);
    }
}
