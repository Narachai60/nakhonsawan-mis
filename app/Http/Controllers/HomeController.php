<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        // return view('home');
        
        return redirect('/');
        
        // return view('dashboard', [
        //     //'data' => "Data",
        //     'message' => 'โปรแกรมเชื่อมโยงข้อมูลหน่วยบริการจังหวัดพิจิตร',
        //     'version' => '1.0.190867',
        //     'last_update' => "2024-08-19"
        // ]);
    }
}
