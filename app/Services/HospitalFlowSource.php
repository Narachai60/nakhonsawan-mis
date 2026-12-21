<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalFlowSource
{
    private array $columns = [];
    private array $warnings = [];

    private function columns(string $table): array
    {
        if (!isset($this->columns[$table])) $this->columns[$table] = Schema::connection('pgsql')->getColumnListing($table);
        return $this->columns[$table];
    }

    private function rows(string $table, array $vns, array $fields): array
    {
        $columns = $this->columns($table);
        if (!in_array('vn', $columns, true)) { $this->warnings[] = 'ไม่มีข้อมูลจาก '.$table; return []; }
        $select = array_values(array_intersect(array_unique(array_merge(['vn'], $fields)), $columns));
        foreach ($fields as $field) if (!in_array($field, $columns, true)) $this->warnings[] = 'ไม่มีคอลัมน์ '.$table.'.'.$field;
        return DB::connection('pgsql')->table($table)->whereIn('vn', $vns)->select($select)->get()->map(fn($r)=>(array)$r)->all();
    }

    public function read(string $date, bool $replay): array
    {
        $this->warnings = [];
        $required=['vn','vstdate','vsttime','main_dep','cur_dep','cur_dep_time','pt_subtype','oqueue','an'];
        if (array_diff($required, $this->columns('ovst'))) throw new \RuntimeException('โครงสร้าง ovst ไม่ครบ');
        foreach(['service_time'=>['vn','service4','service11','service5','service12','service6','service16','service7'],'visit_pttype'=>['vn','confirm_and_locked','confirm_and_locked_datetime'],'er_regist'=>['vn','enter_er_time','observe']] as $table=>$fields){
            if(array_diff($fields,$this->columns($table)))throw new \RuntimeException('โครงสร้าง '.$table.' ไม่ครบ');
        }
        $visits=DB::connection('pgsql')->table('ovst')->where('vstdate',$date)->select($required)->get()->map(fn($r)=>(array)$r)->all();
        $vns=array_values(array_unique(array_column($visits,'vn')));
        $data=['ovst'=>$visits,'kskdepartment'=>DB::connection('pgsql')->table('kskdepartment')->select(['depcode','department'])->get()->map(fn($r)=>(array)$r)->all()];
        // One batch read for all avatars. HN is used only in the join, never selected or sent to the browser.
        $data['patient_demographics']=[];
        try {
            $patientColumns=$this->columns('patient');
            if (!in_array('hn',$this->columns('ovst'),true) || !in_array('hn',$patientColumns,true)) {
                $this->warnings[]='ข้อมูลเพศ/วันเกิดไม่ครบ ใช้ตัวละครไม่ระบุในส่วนที่ไม่มีข้อมูล';
            } else {
                $fields=array_values(array_intersect(['sex','birthday'],$patientColumns));
                if(count($fields)<2)$this->warnings[]='ข้อมูลเพศ/วันเกิดไม่ครบ ใช้ตัวละครไม่ระบุในส่วนที่ไม่มีข้อมูล';
                $data['patient_demographics']=DB::connection('pgsql')->table('ovst as o')
                    ->leftJoin('patient as p','p.hn','=','o.hn')->where('o.vstdate',$date)
                    ->select(array_merge(['o.vn'],array_map(fn($field)=>'p.'.$field,$fields)))->get()->map(fn($r)=>(array)$r)->all();
            }
        } catch (\Throwable $error) {
            report($error);
            $this->warnings[]='ยังอ่านเพศ/ช่วงวัยไม่ได้ ใช้ตัวละครไม่ระบุชั่วคราว';
        }
        $serviceFields=[];
        for($i=1;$i<=20;$i++){$serviceFields[]='service'.$i;$serviceFields[]='service'.$i.'_dep';}
        $data['service_time']=$this->rows('service_time',$vns,$serviceFields);
        $data['opd_dep_queue']=[];
        try {
            $data['opd_dep_queue']=$this->rows('opd_dep_queue',$vns,['depcode','queue_datetime','accept_datetime','finish_datetime','tx_status','day_queue_no']);
        } catch(\Throwable $error) {
            report($error);$this->warnings[]='ยังอ่านประวัติคิวรายจุดไม่ได้ จึงใช้เฉพาะหลักฐานเวลาอื่น';
        }
        $data['ovst_service_time']=[];
        try {
            if (!empty($vns)) {
                $data['ovst_service_time']=$this->rows('ovst_service_time',$vns,['depcode','ovst_service_time_type_code','service_begin_datetime','service_end_datetime','service_time_second']);
            }
        } catch(\Throwable $error) {
            report($error);
        }
        $data['rcpt_print']=[];
        try {
            if (!empty($vns)) {
                $data['rcpt_print']=$this->rows('rcpt_print',$vns,['bill_date_time','bill_date','bill_time']);
            }
        } catch(\Throwable $error) {
            report($error);
        }
        $data['visit_pttype']=$this->rows('visit_pttype',$vns,['confirm_and_locked','confirm_and_locked_datetime']);
        $data['er_regist']=$this->rows('er_regist',$vns,['enter_er_time','observe']);
        $mapping=config('hospital_flow.lab_columns');
        $labColumns=$this->columns('lab_head');
        if(array_diff(array_values($mapping),$labColumns))throw new \RuntimeException('โครงสร้าง lab_head ไม่ครบ');
        $labVn=$mapping['vn'];
        $data['lab_head']=[];
        if (in_array($labVn,$labColumns,true)) {
            $select=[];
            foreach($mapping as $alias=>$column) {
                if(in_array($column,$labColumns,true)) $select[]=$column.' as '.$alias;
                else $this->warnings[]='ไม่มีคอลัมน์ lab_head.'.$column;
            }
            $data['lab_head']=DB::connection('pgsql')->table('lab_head')->whereIn($labVn,$vns)->select($select)->get()->map(fn($r)=>(array)$r)->all();
        } else $this->warnings[]='ยังจับคู่ VN ของ lab_head ไม่ได้';
        if($replay){
            $data['vn_stat']=$this->rows('vn_stat',$vns,['doctor']);
            $data['opdscreen']=$this->rows('opdscreen',$vns,['staff']);
            $rxColumn=config('hospital_flow.rx_staff_column');
            $data['rx_operator']=$rxColumn?$this->rows('rx_operator',$vns,array_filter([$rxColumn,config('hospital_flow.rx_staff_fallback_column')])):[];
            if(!$rxColumn)$this->warnings[]='ยังไม่กำหนดคอลัมน์รหัสเภสัชกร จึงยังกรองเภสัชกรไม่ได้';
        }
        $data['warnings']=array_values(array_unique($this->warnings));
        return $data;
    }
}
