@extends('layouts.theme')

@section('pagetitle', 'Design')

<!--@section('activemenu_login', 'mm-active')-->
@section('activemenu_dashboard', 'mm-active')
@section('activemenu_dashboard_design', 'mm-active')

@section('content')

<a class="mb-2 me-2 btn-square btn-transition btn btn-outline-primary" href="{{ url('/webtheme/architectui') }}" target="_blank">
	<i class="fa fa-fw" aria-hidden="true"></i> Theme support (architectui)
</a>
<a class="mb-2 me-2 btn-square btn-transition btn btn-outline-primary" href="https://getbootstrap.com/docs/5.0/getting-started/introduction/" target="_blank">
	<i class="fa fa-fw" aria-hidden="true"></i> Bootstrap 5
</a>
<a class="mb-2 me-2 btn-square btn-transition btn btn-outline-primary" href="https://www.highcharts.com/demo" target="_blank">
	<i class="fa fa-fw" aria-hidden="true"></i> Highcharts
</a>

<hr>

<p><b><i class="fa fa-database"></i> Test Connection: </b>[mysql, mysql_hos]</p>
        @dump($conn)
        @dump($mysql_conn)
        @dump($mysql_hos_conn)
    <hr>
        <b>Hash:</b> {{Hash::make('00046')}}
    <hr>
    @php
        //***Check JSON
        $array_data = json_decode($mysql_hos_conn, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                echo 'JSON error: ' . json_last_error_msg();
            }
        dump($array_data);
        
        //***Json --> Array/Object
        $data = json_decode($vn_stat, true); //*Array
        $data2 = json_decode($vn_stat); //*Object
    @endphp
    <div class="row">
        <div class="col-md-6">
            @if(is_array($data) || is_object($data))
                @if(is_array($data[0]))
                    {{'$vn_stat [Array]'}}
                    <br>
                        {{'$data'}};
                        @dump($data)
                        {{'$data[0]'}}
                        @dump($data[0])
                        {{'$data[0]["vn"]'}}
                        @dump($data[0]['vn'])
                @endif
                @if(is_object($data[0]))
                    {{'$vn_stat [Object]'}}
                    <br>
                        {{'$data'}};
                        @dump($data)
                        {{'$data[0]'}}
                        @dump($data[0])
                        {{'$data[0] -> vn'}}
                        @dump($data[0]->vn)
                @endif
            @else 
                {{'Field'}}
            @endif
        </div>
        <div class="col-md-6">
            @if(is_array($data2) || is_object($data2))
                @if(is_array($data2[0]))
                    {{'$vn_stat [Array]'}}
                    <br>
                        {{'$data'}};
                        @dump($data)
                        {{'$data[0]'}}
                        @dump($data[0])
                        {{'$data[0]["vn"]'}}
                        @dump($data[0]['vn'])
                @endif
                @if(is_object($data2[0]))
                    {{'$vn_stat [Object]'}}
                    <br>
                        {{'$data'}};
                        @dump($data2)
                        {{'$data[0]'}}
                        @dump($data2[0])
                        {{'$data[0] -> vn'}}
                        @dump($data2[0]->vn)
                @endif
            @else 
                {{'Field'}}
            @endif
        </div>
    </div>
    
    <hr>
    <p>DB: อันดับโรคผู้ป่วยนอก</p>
        @php
            $data_array2opject = $data_stat;
            $data_array2array = json_decode(json_encode($data_stat),true);
        @endphp
        [{...},{...}]
        @dump($data_array2opject)
        [[...],[...]]
        @dump($data_array2array)
    <hr>
    
@endsection