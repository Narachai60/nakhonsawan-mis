<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
//use Illuminate\Support\Facades\DB;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class DesignController extends Controller
{
    
    public function index() {
        
        $result = []; //DB::connection('mysql_hos')->select('SELECT * FROM ward');
        
        $connections = ['mysql', 'mysql_hos'];
        foreach ($connections as $connection) {
            try {
                DB::connection($connection)->getPdo();
                $conn[] = "การเชื่อมต่อฐานข้อมูลสำเร็จกับการเชื่อมต่อ: " .          $connection ;
            } catch (\Exception $e) {
                $conn[] = "ไม่สามารถเชื่อมต่อฐานข้อมูลกับการเชื่อมต่อ: " .$connection .'. ข้อผิดพลาด: ' .$e->getMessage();
            }
        }
        
        try {
            // ทดสอบการดึงข้อมูลจากฐานข้อมูล mysql
            $settings = DB::connection('mysql')->table('settings')->limit(1)->get();
            $mysql_conn = response()->json($settings);
        } catch (\Exception $e) {
            $mysql_conn =  "ไม่สามารถเชื่อมต่อฐานข้อมูล: " .    $e->getMessage();
        }
        
        try {
            // ทดสอบการดึงข้อมูลจากฐานข้อมูล mysql
            $vn_stat = DB::connection('mysql_hos')->table('vn_stat')->limit(2)->get();
            $mysql_hos_conn = response()->json($vn_stat);
        } catch (\Exception $e) {
            $mysql_hos_conn =  "ไม่สามารถเชื่อมต่อฐานข้อมูล: " .    $e->getMessage();
        }
        
        $data_stat = Cache::remember('data_stat', 60, function() {
        return DB::connection('mysql_hos')->select('select v.pdx,i.name, i.tname, count(DISTINCT v.cid) as mm, count(v.hn) as cc
        from vn_stat v
        left join icd101 i on v.pdx=i.code
        where v.vstdate between "2024-10-01" and "2025-09-30"
        and v.pdx not like "z%"
        and i.`name` is not null
        group by v.pdx
        order by cc desc
        limit 10');
            });

        return view('design/index',compact('result','conn','mysql_conn','mysql_hos_conn','vn_stat','settings','data_stat'));
    }
    
}