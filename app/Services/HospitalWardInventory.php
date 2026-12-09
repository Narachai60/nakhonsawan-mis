<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalWardInventory
{
    public function read(string $date, DateTimeImmutable $now, string $key, array $config): array
    {
        try {
            if($key==='')throw new \RuntimeException('Missing application key');
            $schema=Schema::connection('pgsql');
            foreach(['bedno'=>['bedno','roomno','bed_order'],'ipt'=>['an','vn','hn','ward','regdate','regtime','dchdate'],
                'ipt_bed_stat'=>['ipt_bed_stat_id','an','adm_date','bedno'],'ward'=>['ward','bedcount']] as $table=>$fields){
                if(array_diff($fields,$schema->getColumnListing($table)))throw new \RuntimeException('Incomplete inpatient schema: '.$table);
            }
            $db=DB::connection('pgsql');
            $beds=$db->select('SELECT bedno::text,roomno::text,bed_order FROM bedno ORDER BY roomno,bed_order,bedno');
            $registry=$db->select('SELECT ward::text,bedcount FROM ward');
            $patientColumns=$schema->getColumnListing('patient');
            $demographics=!array_diff(['hn','sex','birthday'],$patientColumns);
            // Include today's discharged/new admissions for the separate daily counters.
            // Current census always uses ipt.dchdate IS NULL below, never an_stat.
            $admissions=$db->select('SELECT i.an::text,i.vn::text,i.ward::text,i.regdate::text,i.regtime::text,i.dchdate::text,'.
                ($demographics?'p.sex::text,p.birthday::text':'NULL::text AS sex,NULL::text AS birthday').'
                FROM ipt i '.($demographics?'LEFT JOIN patient p ON p.hn=i.hn':'').'
                WHERE i.regdate<=CAST(:as_of AS date) AND (i.dchdate IS NULL OR i.regdate=CAST(:reg_day AS date) OR i.dchdate=CAST(:dch_day AS date))',
                ['as_of'=>$date,'reg_day'=>$date,'dch_day'=>$date]);
            // Rank before joining the catalogue: an unknown latest bed cannot fall back
            // to a previous, known bed. Do not cast bed identifiers to numbers.
            $assignments=$db->select('SELECT DISTINCT ON(s.an) s.an::text,s.bedno::text,s.adm_date::text,s.ipt_bed_stat_id
                FROM ipt_bed_stat s JOIN ipt i ON i.an=s.an
                WHERE i.regdate<=CAST(:as_of AS date) AND s.adm_date<=CAST(:bed_day AS date)
                  AND (i.dchdate IS NULL OR i.regdate=CAST(:reg_day AS date) OR i.dchdate=CAST(:dch_day AS date))
                ORDER BY s.an,s.adm_date DESC,s.ipt_bed_stat_id DESC',
                ['as_of'=>$date,'bed_day'=>$date,'reg_day'=>$date,'dch_day'=>$date]);
            return $this->project(array_map(fn($r)=>(array)$r,$beds),array_map(fn($r)=>(array)$r,$admissions),
                array_map(fn($r)=>(array)$r,$assignments),$date,$now,$key,$config,array_map(fn($r)=>(array)$r,$registry));
        } catch(\Throwable $e) {
            report($e);
            return ['available'=>false,'message'=>'ยังอ่านข้อมูลแยกหอผู้ป่วยใน / HOME WARD ไม่ได้ กรุณาลองใหม่','wards'=>[],'patients'=>[]];
        }
    }

    private function date(string $value): ?DateTimeImmutable
    {
        foreach(['!Y-m-d','!d/m/Y'] as $format){$d=DateTimeImmutable::createFromFormat($format,trim($value),new DateTimeZone('Asia/Bangkok'));$e=DateTimeImmutable::getLastErrors();if($d&&(!$e||(!$e['warning_count']&&!$e['error_count'])))return $d;}
        return null;
    }

    private function wardCode($value): string {return str_pad(trim((string)$value),2,'0',STR_PAD_LEFT);}

    private function appearance(array $row,string $date,array $config): array
    {
        $sex=['1'=>'male','2'=>'female'][trim((string)($row['sex']??''))]??'unknown';$ageGroup='unknown';
        $birth=$this->date((string)($row['birthday']??''));$today=$this->date($date);
        if($birth&&$birth<=$today){$age=$birth->diff($today)->y;if($age<=120){$bands=$config['avatar_age_bands'];$ageGroup=$age<=$bands['child_max_age']?'child':($age>=$bands['senior_min_age']?'senior':'adult');}}
        return ['sex'=>$sex,'age_group'=>$ageGroup];
    }

    private function emptySummary(): array
    {
        return ['patients'=>0,'male'=>0,'female'=>0,'unknown_sex'=>0,'new_today'=>0,'discharged_today'=>0];
    }

    public function project(array $beds,array $admissions,array $assignments,string $date,DateTimeImmutable $now,string $key,array $config,array $registry=[]): array
    {
        if(array_diff(['ward_code','home_ward_code','occupancy_base_beds','regular_bed_pattern','supplemental_bed_pattern','waiting_bed_numbers'],array_keys($config['inpatient']??[])))throw new \RuntimeException('Missing ward classification configuration');
        $options=$config['inpatient'];$ipdCode=$this->wardCode($options['ward_code']);$homeCode=$this->wardCode($options['home_ward_code']);
        $baseBeds=filter_var($options['occupancy_base_beds'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($baseBeds===false)throw new \RuntimeException('Invalid real-bed denominator');
        $waiting=$options['waiting_bed_numbers'];$catalog=[];$latest=[];$byAn=[];$patients=[];$vnCounts=[];$warnings=[];
        foreach($beds as $bed){
            $code=trim((string)($bed['bedno']??''));if($code==='')continue;
            $kind=in_array($code,$waiting,true)?'waiting':(preg_match($options['regular_bed_pattern'],$code)?'regular':(preg_match($options['supplemental_bed_pattern'],$code)?'supplemental':'other'));
            $id='bed:'.$code;
            if(isset($catalog[$id])){$catalog[$id]['ambiguous']=true;continue;}
            $catalog[$id]=['id'=>$id,'label'=>$code,'kind'=>$kind,'room_number'=>trim((string)($bed['roomno']??'')),
                'order'=>is_numeric($bed['bed_order']??null)?(int)$bed['bed_order']:PHP_INT_MAX,'outside'=>false,'occupancy'=>'vacant'];
        }
        foreach($admissions as $row){
            $an=trim((string)($row['an']??''));$start=$this->date((string)($row['regdate']??''));
            if($an===''||!$start||$start->format('Y-m-d')>$date)continue;
            if(isset($byAn[$an])){if($byAn[$an]!==$row)$byAn[$an]['ambiguous']=true;continue;}
            $byAn[$an]=$row;$vn=trim((string)($row['vn']??''));if($vn!=='')$vnCounts[$vn]=($vnCounts[$vn]??0)+1;
        }
        foreach($assignments as $row){
            $an=trim((string)($row['an']??''));$day=$this->date((string)($row['adm_date']??''));if(!isset($byAn[$an])||!$day||$day->format('Y-m-d')>$date)continue;
            $rank=[$day->getTimestamp(),(int)($row['ipt_bed_stat_id']??0)];
            if(!isset($latest[$an])||$rank>$latest[$an]['rank'])$latest[$an]=['rank'=>$rank,'bed'=>'bed:'.trim((string)($row['bedno']??''))];
        }
        $ipd=$this->emptySummary()+['regular_patients'=>0,'supplemental_patients'=>0];$home=$this->emptySummary();
        $home['capacity']=null;$homeCounts=[];
        foreach($registry as $r)if($this->wardCode($r['ward']??'')===$homeCode&&is_numeric($r['bedcount']??null)&&(int)$r['bedcount']>=0)$homeCounts[(int)$r['bedcount']]=true;
        if(count($homeCounts)===1)$home['capacity']=(int)array_key_first($homeCounts);else $warnings[]='ยังยืนยันจำนวนรองรับ HOME WARD จากทะเบียนหอไม่ได้';
        $occupants=[];$unassigned=0;
        foreach($byAn as $an=>$row){
            $ward=$this->wardCode($row['ward']??'');$start=$this->date((string)$row['regdate']);
            $current=trim((string)($row['dchdate']??''))==='';$discharged=$this->date((string)($row['dchdate']??''));
            $bed=$latest[$an]['bed']??null;
            if(isset($latest[$an])&&$latest[$an]['rank'][0]<$start->getTimestamp())$bed=null;
            if($bed!==null&&in_array(substr($bed,4),$waiting,true))continue;
            if(!isset($catalog[$bed??''])||!empty($catalog[$bed]['ambiguous'])||!empty($row['ambiguous']))$bed=null;
            $kind=$bed?$catalog[$bed]['kind']:null;
            if($ward===$homeCode)$group='home';
            elseif($ward===$ipdCode&&in_array($kind,['regular','supplemental'],true))$group='ipd';
            else {if($current&&$ward===$ipdCode)$unassigned++;continue;}
            $admitted=null;$clock=trim((string)($row['regtime']??''));
            if(preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]+)?$/D',$clock)){
                $at=new DateTimeImmutable($start->format('Y-m-d').' '.$clock,new DateTimeZone('Asia/Bangkok'));if($at>$now)continue;$admitted=$at->getTimestamp();
            }
            $stats=&${$group};
            if($start->format('Y-m-d')===$date)$stats['new_today']++;
            if($discharged&&$discharged->format('Y-m-d')===$date)$stats['discharged_today']++;
            if(!$current){unset($stats);continue;}
            $stats['patients']++;$profile=$this->appearance($row,$date,$config);$stats[$profile['sex']==='unknown'?'unknown_sex':$profile['sex']]++;
            if($group==='home'){unset($stats);continue;}
            $stats[$kind==='regular'?'regular_patients':'supplemental_patients']++;unset($stats);
            $vn=trim((string)($row['vn']??''));$id=hash_hmac('sha256',$vn!==''&&$vnCounts[$vn]===1?$date.'|'.$vn:$date.'|inpatient|'.$an,$key);
            $code=$kind==='regular'?'IPD':'IPD_EXTRA';
            $patients[$id]=['id'=>$id,'ward_code'=>$code,'ward_name'=>$kind==='regular'?'หอผู้ป่วยใน':'เตียงแทรกผู้ป่วยใน',
                'bed_id'=>$bed,'bed_label'=>$catalog[$bed]['label'],'room_number'=>$catalog[$bed]['room_number'],'outside'=>false,'admitted_at'=>$admitted,'appearance'=>$profile];
            $occupants[$bed][]=$id;
        }
        $wards=[];$counts=[];$conflicts=0;
        foreach(['regular'=>['IPD','หอผู้ป่วยใน'],'supplemental'=>['IPD_EXTRA','เตียงแทรกผู้ป่วยใน']] as $kind=>[$code,$name]){
            $group=array_filter($catalog,fn($b)=>$b['kind']===$kind);$used=0;
            uasort($group,fn($a,$b)=>strnatcmp($a['room_number'],$b['room_number'])?:($a['order']<=>$b['order'])?:strnatcmp($a['label'],$b['label']));
            foreach($group as &$bed){
                $ids=$occupants[$bed['id']]??[];if($ids)$used++;
                if(count($ids)>1||!empty($bed['ambiguous'])){$conflicts++;$bed['occupancy']='unknown';foreach($ids as $id)$patients[$id]['bed_id']=null;}
                elseif($ids)$bed['occupancy']='occupied';
            }unset($bed);
            $counts[$kind]=['beds'=>count($group),'occupied'=>$used,'free'=>count($group)-$used];
            if($group)$wards[]=['code'=>$code,'name'=>$name,'beds'=>array_values(array_map(fn($b)=>array_intersect_key($b,array_flip(['id','label','room_number','outside','occupancy'])),$group)),
                'patients'=>$kind==='regular'?$ipd['regular_patients']:$ipd['supplemental_patients'],'occupied'=>$used,'waiting_patients'=>0,'waiting_points'=>0];
        }
        $ipd['regular_beds']=$counts['regular']['beds'];$ipd['regular_occupied']=$counts['regular']['occupied'];$ipd['regular_free']=$counts['regular']['free'];
        $ipd['supplemental_beds']=$counts['supplemental']['beds'];$ipd['supplemental_occupied']=$counts['supplemental']['occupied'];$ipd['supplemental_free']=$counts['supplemental']['free'];
        // Active beds are distinct occupied regular and supplemental beds, not patients.
        $ipd['active_beds']=$ipd['regular_occupied']+$ipd['supplemental_occupied'];
        $ipd['occupancy_base_beds']=$baseBeds;
        $ipd['occupancy_percent']=round(100*$ipd['active_beds']/$baseBeds,1);
        $ipd['base_beds_remaining']=max(0,$baseBeds-$ipd['active_beds']);
        $ipd['over_capacity_beds']=max(0,$ipd['active_beds']-$baseBeds);
        $home['occupancy_percent']=$home['capacity']?round(100*$home['patients']/$home['capacity'],1):null;
        $home['remaining']=$home['capacity']===null?null:max(0,$home['capacity']-$home['patients']);
        if($unassigned)$warnings[]='หอผู้ป่วยในที่ยังจับคู่เตียงตามเกณฑ์ไม่ได้ '.$unassigned.' ราย แยกออกจากยอดที่ยืนยันแล้ว';
        if($conflicts)$warnings[]='ข้อมูลผูกเตียงขัดแย้ง '.$conflicts.' เตียง ไม่เลือกวางตัวละครโดยคาดเดา';
        return ['available'=>true,'snapshot_at'=>$now->getTimestamp(),'wards'=>$wards,'patients'=>array_values($patients),'home_ward'=>$home,
            'dashboard_summary'=>['inpatient'=>$ipd,'home_ward'=>$home,'unassigned'=>$unassigned,'conflicting_beds'=>$conflicts],
            'summary'=>['patients'=>$ipd['patients'],'beds'=>$ipd['regular_beds'],'occupied'=>$ipd['regular_occupied'],
                'supplemental_beds'=>$ipd['supplemental_beds'],'supplemental_occupied'=>$ipd['supplemental_occupied'],
                'other_beds'=>0,'waiting_beds'=>0,'waiting_patients'=>0,'unassigned'=>$unassigned],
            'warnings'=>$warnings];
    }
}
