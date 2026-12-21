<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

class HospitalFlowProjector
{
    private string $date;
    private int $now;
    private array $invalid=[];

    private function time($value, ?string $date=null): ?int
    {
        $value=trim((string)$value);if($value==='')return null;
        if(preg_match('/^\d{1,2}:\d{2}:\d{2}(?:\.\d+)?$/',$value))$value=($date?:$this->date).' '.explode('.',$value)[0];
        foreach(['!Y-m-d H:i:s.uP','!Y-m-d H:i:sP','!Y-m-d H:i:s.u','!Y-m-d H:i:s','!d/m/Y H:i:s'] as $format){
            $t=DateTimeImmutable::createFromFormat($format,$value,new DateTimeZone('Asia/Bangkok'));$e=DateTimeImmutable::getLastErrors();
            if($t&&(!$e||(!$e['warning_count']&&!$e['error_count']))){$n=$t->getTimestamp();return $n<=$this->now?$n:null;}
        }
        return null;
    }
    private function group(array $rows): array {$out=[];foreach($rows as $r)$out[trim((string)($r['vn']??''))][]=$r;return $out;}
    private function code($v): string {return str_pad(trim((string)$v),3,'0',STR_PAD_LEFT);}

    private function appearance(array $rows, array $bands): array
    {
        // Conflicting demographics must not assign an arbitrary appearance to a Visit.
        $unique=[];
        foreach($rows as $row){
            $entry=['sex'=>trim((string)($row['sex']??'')), 'birthday'=>trim((string)($row['birthday']??''))];
            $unique[json_encode($entry)]=$entry;
        }
        $row=count($unique)===1?reset($unique):[];
        $sex=['1'=>'male','2'=>'female'][$row['sex']??'']??'unknown';
        $group='unknown';$value=$row['birthday']??'';
        if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)){
            $birth=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Bangkok'));
            $errors=DateTimeImmutable::getLastErrors();
            $visit=new DateTimeImmutable($this->date,new DateTimeZone('Asia/Bangkok'));
            if($birth&&(!$errors||(!$errors['warning_count']&&!$errors['error_count']))&&$birth<=$visit){
                $age=$birth->diff($visit)->y;
                $group=$age<=$bands['child_max_age']?'child':($age>=$bands['senior_min_age']?'senior':'adult');
            }
        }
        // Only broad groups leave the server. Birthday and exact age are not needed to render an avatar.
        return ['sex'=>$sex,'age_group'=>$group];
    }

    public function project(array $tables,string $date,DateTimeImmutable $now,string $key,bool $replay,array $config): array
    {
        $this->date=$date;$this->now=$now->getTimestamp();$this->invalid=[];
        $groups=[];foreach(['service_time','ovst_service_time','rcpt_print','visit_pttype','er_regist','lab_head','vn_stat','opdscreen','rx_operator','patient_demographics','opd_dep_queue'] as $t)$groups[$t]=$this->group($tables[$t]??[]);
        $bands=$config['avatar_age_bands']??['child_max_age'=>14,'senior_min_age'=>60];
        if(!isset($bands['child_max_age'],$bands['senior_min_age'])||!is_int($bands['child_max_age'])||!is_int($bands['senior_min_age'])||$bands['child_max_age']<0||$bands['senior_min_age']<=$bands['child_max_age'])throw new \InvalidArgumentException('ช่วงวัยตัวละครไม่ถูกต้อง');
        $names=[];foreach($tables['kskdepartment']??[] as $r)$names[$this->code($r['depcode'])]=(string)$r['department'];
        $visits=[];$pcu=[];$satellite=[];$unknown=0;$seen=[];
        foreach($tables['ovst'] as $row){
            $vn=trim((string)$row['vn']);if($vn===''||isset($seen[$vn]))continue;$seen[$vn]=true;
            if(trim((string)($row['an']??''))!=='')continue;
            $main=$this->code($row['main_dep']);$opened=$this->time($row['vsttime']);
            if($opened===null){$unknown++;continue;}
            if((string)$row['pt_subtype']==='1'){$pcu[]=['opened'=>$opened,'main_dep'=>$main];continue;}
            if((int)$main>=600&&(int)$main<=607){$satellite[]=['opened'=>$opened,'main_dep'=>$main];continue;}
            if((string)$row['pt_subtype']!=='0')continue;
            $service=$groups['service_time'][$vn]??[];
            if(count($service)>1)$this->invalid[]='พบ service_time ซ้ำต่อ VN จึงไม่ใช้เวลาบริการของ Visit ที่ซ้ำ';
            $raw=count($service)===1?$service[0]:[];$times=[];$previous=$opened;$timeIssues=[];$serviceEvents=[];
            for($i=1;$i<=20;$i++){
                $field='service'.$i;$at=$this->time($raw[$field]??null);$dep=trim((string)($raw[$field.'_dep']??''));
                if($at!==null&&$at>=$opened&&$dep!==''){
                    $code=$this->code($dep);
                    $serviceEvents[]=['at'=>$at,'department_code'=>$code,'department_name'=>$names[$code]??$code,'source'=>$field];
                }
            }
            usort($serviceEvents,fn($a,$b)=>$a['at']<=>$b['at']?:strnatcmp($a['source'],$b['source']));
            foreach(['service4','service11','service5','service12','service6','service16'] as $field){
                $t=$this->time($raw[$field]??null);
                $dep=trim((string)($raw[$field.'_dep']??''));$expected=$config['service_departments'][$field]??[];
                if(count($service)>1)$timeIssues[$field]='multiple_records';
                elseif(trim((string)($raw[$field]??''))==='')$timeIssues[$field]='missing';
                elseif($t===null)$timeIssues[$field]='invalid_or_future';
                elseif($dep!==''&&$expected&&!in_array($this->code($dep),$expected,true)){$timeIssues[$field]='department_mismatch';$t=null;}
                elseif($t<$previous){$this->invalid[]='ตัดเวลาย้อนลำดับออก';$timeIssues[$field]='out_of_order';$t=null;}
                $times[$field]=$t;if($t!==null)$previous=$t;
            }
            $times['service7']=$this->time($raw['service7']??null);
            if($times['service7']!==null&&$times['service7']<$opened)$times['service7']=null;
            $s7Dep=trim((string)($raw['service7_dep']??''));
            $s6Dep=trim((string)($raw['service6_dep']??''));
            $s5Dep=trim((string)($raw['service5_dep']??''));
            $s2Dep=trim((string)($raw['service2_dep']??''));
            $s1Dep=trim((string)($raw['service1_dep']??''));

            // Extract real HOSxP XE v4 completion timestamps from ovst_service_time, rcpt_print, and service_time
            $dispensedAt=null;$financeDoneAt=null;$rxEntryAt=null;$doctorDoneAt=null;$screenAt=null;
            $ostRows=$groups['ovst_service_time'][$vn]??[];
            foreach($ostRows as $ost){
                $tc=strtoupper(trim((string)($ost['ovst_service_time_type_code']??'')));
                $dc=trim((string)($ost['depcode']??''));
                $depCode=$dc!==''?$this->code($dc):'';
                $begin=$this->time($ost['service_begin_datetime']??null);
                if($begin===null||$begin<$opened)continue;
                $endRaw=$this->time($ost['service_end_datetime']??null);
                $secs=isset($ost['service_time_second'])&&is_numeric($ost['service_time_second'])?max(0,(int)$ost['service_time_second']):null;
                $effEnd=$begin;
                if($endRaw!==null&&$endRaw>=$begin){
                    $effEnd=$secs!==null?min($endRaw,$begin+$secs):$endRaw;
                }elseif($secs!==null){
                    $effEnd=min($this->now,$begin+$secs);
                }
                if($depCode!==''){
                    $serviceEvents[]=['at'=>$effEnd,'department_code'=>$depCode,'department_name'=>$names[$depCode]??$depCode,'source'=>'ovst_service_time.'.($tc?:'EVENT')];
                }
                if($tc==='OPD-RX-DISPENSE'){
                    if($dispensedAt===null||$effEnd>$dispensedAt)$dispensedAt=$effEnd;
                }elseif($tc==='OPD-FINANCE'||in_array($depCode,['007','039'],true)){
                    if($financeDoneAt===null||$effEnd>$financeDoneAt)$financeDoneAt=$effEnd;
                }elseif($tc==='OPD-RX-ENTRY'||$tc==='OPD-RX-CHECK'){
                    if($rxEntryAt===null||$begin<$rxEntryAt)$rxEntryAt=$begin;
                }elseif($tc==='OPD-DOCTOR'||$depCode==='009'){
                    if($doctorDoneAt===null||$effEnd>$doctorDoneAt)$doctorDoneAt=$effEnd;
                }elseif($tc==='OPD-SCREEN'){
                    if($screenAt===null||$begin<$screenAt)$screenAt=$begin;
                }
            }
            // Fallback from rcpt_print (receipt printed = finance completed)
            foreach($groups['rcpt_print'][$vn]??[] as $rp){
                $billAt=$this->time($rp['bill_date_time']??null)??$this->time($rp['bill_time']??null,$rp['bill_date']??null);
                if($billAt!==null&&$billAt>=$opened&&($financeDoneAt===null||$billAt>$financeDoneAt))$financeDoneAt=$billAt;
            }
            // Fallback from Maewong HOSxP XE v4 service_time slots (service1=screen, service2=doctor, service5=rx_entry, service6=finance, service7=rx_dispense)
            if($dispensedAt===null&&$times['service7']!==null&&($s7Dep===''||in_array($this->code($s7Dep),['010','034'],true))){
                $dispensedAt=$times['service7'];
            }
            if($financeDoneAt===null&&$times['service6']!==null&&in_array($this->code($s6Dep),['007','039'],true)){
                $financeDoneAt=$times['service6'];
            }
            if($rxEntryAt===null&&$times['service5']!==null&&in_array($this->code($s5Dep),['010','034'],true)){
                $rxEntryAt=$times['service5'];
            }
            $s2At=$this->time($raw['service2']??null);
            if($doctorDoneAt===null&&$s2At!==null&&$s2At>=$opened&&($s2Dep===''||$this->code($s2Dep)==='009')){
                $doctorDoneAt=$s2At;
            }
            $s1At=$this->time($raw['service1']??null);
            if($screenAt===null&&$s1At!==null&&$s1At>=$opened&&$s1Dep!==''){
                $screenAt=$s1At;
            }
            usort($serviceEvents,fn($a,$b)=>$a['at']<=>$b['at']?:strnatcmp($a['source'],$b['source']));

            $cur=$this->time($row['cur_dep_time']);if($cur!==null&&$cur<$opened)$cur=null;
            $queues=[];
            foreach($groups['opd_dep_queue'][$vn]??[] as $q){
                $queued=$this->time($q['queue_datetime']??null);$dep=trim((string)($q['depcode']??''));
                if($queued===null||$queued<$opened||$dep==='')continue;
                $accepted=$this->time($q['accept_datetime']??null);if($accepted!==null&&$accepted<$queued)$accepted=null;
                $finished=$this->time($q['finish_datetime']??null);if($finished!==null&&$finished<($accepted??$queued))$finished=null;
                $code=$this->code($dep);
                $queues[]=['department_code'=>$code,'department_name'=>$names[$code]??$code,'queued_at'=>$queued,'accepted_at'=>$accepted,'finished_at'=>$finished,'status'=>strtoupper(trim((string)($q['tx_status']??''))),'queue_no'=>trim((string)($q['day_queue_no']??''))!==''?(string)$q['day_queue_no']:null];
            }
            usort($queues,fn($a,$b)=>$a['queued_at']<=>$b['queued_at']);
            $rights=$groups['visit_pttype'][$vn]??[];$allLocked=count($rights)>0;$locked=[];
            foreach($rights as $r){if(($r['confirm_and_locked']??'')!=='Y')$allLocked=false;$t=$this->time($r['confirm_and_locked_datetime']??null);if($t!==null&&$t>=$opened)$locked[]=$t;}
            $lockedAt=$allLocked&&count($locked)===count($rights)?max($locked):null;
            $er=[];foreach($groups['er_regist'][$vn]??[] as $r){$t=$this->time($r['enter_er_time']??null);if($t!==null&&$t>=$opened)$er[]=['at'=>$t,'observe'=>in_array(strtoupper((string)($r['observe']??'')),['Y','1','TRUE'],true)];}
            usort($er,fn($a,$b)=>$a['at']<=>$b['at']);
            $labs=[];foreach($groups['lab_head'][$vn]??[] as $r){
                $order=$this->time($r['order_time']??null,$r['order_date']??null);if($order===null||$order<$opened)continue;
                $receive=$this->time($r['receive_time']??null,$r['receive_date']??$r['order_date']??null);if($receive!==null&&$receive<$order)$receive=null;
                $report=$this->time($r['report_time']??null,$r['report_date']??$r['receive_date']??$r['order_date']??null);if($report!==null&&$report<($receive??$order))$report=null;
                $labs[]=['order'=>$order,'receive'=>$receive,'report'=>$report,'items'=>isset($r['item_count'])&&is_numeric($r['item_count'])&&(int)$r['item_count']>=0?(int)$r['item_count']:null];
            }
            $v=['id'=>hash_hmac('sha256',$date.'|'.$vn,$key),'main_dep'=>$main,'main_name'=>$names[$main]??$main,'cur_dep'=>$this->code($row['cur_dep']),'cur_time'=>$cur,'opened'=>$opened,'queue_no'=>trim((string)$row['oqueue'])!==''?(string)$row['oqueue']:null,'times'=>$times,'completion'=>['dispensed_at'=>$dispensedAt,'finance_done_at'=>$financeDoneAt,'rx_entry_at'=>$rxEntryAt,'doctor_done_at'=>$doctorDoneAt,'screen_at'=>$screenAt],'rights_locked'=>$allLocked,'locked_at'=>$lockedAt,'er'=>$er,'labs'=>$labs];
            $v['appearance']=$this->appearance($groups['patient_demographics'][$vn]??[],$bands);
            $v['service_events']=$serviceEvents;$v['queues']=$queues;$v['time_issues']=$timeIssues;
            if($replay){$v['staff']=[];foreach(['doctor'=>['vn_stat','doctor'],'nurse'=>['opdscreen','staff'],'pharmacist'=>['rx_operator',$config['rx_staff_column']??'']] as $role=>[$table,$column]){$codes=[];foreach($groups[$table][$vn]??[] as $r){$code=trim((string)($r[$column]??''));if($role==='pharmacist'&&$code==='')$code=trim((string)($r[$config['rx_staff_fallback_column']??'']??''));if($code!=='')$codes[$code]=true;}$v['staff'][$role]=array_keys($codes);}}
            $visits[]=$v;
        }
        return ['visits'=>$visits,'pcu'=>$pcu,'satellite'=>$satellite,'invalid_visit_count'=>$unknown,'departments'=>$names,'warnings'=>array_values(array_unique(array_merge($tables['warnings']??[],$this->invalid))),'snapshot_at'=>$this->now,'date'=>$date,'replay'=>$replay,'config'=>['zones'=>$config['zones'],'reviewed'=>(bool)$config['reviewed'],'targets'=>$config['targets'],'avatar_age_bands'=>$bands]];
    }
}
