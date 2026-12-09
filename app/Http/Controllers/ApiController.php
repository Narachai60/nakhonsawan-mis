<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
//use Illuminate\Support\Facades\DB;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

class ApiController extends Controller
{
    
    public function request() {
        
        
        return view('api/request');
    }
    
}