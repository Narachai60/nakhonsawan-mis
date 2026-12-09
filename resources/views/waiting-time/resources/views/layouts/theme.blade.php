<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta http-equiv="Content-Language" content="en">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <title>@yield('pagetitle') - {{ env('APP_NAME') }}</title>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Build whatever layout you need with our Architect framework.">
        <link rel="icon" type="image/png" href="{{ asset('assets/images/mis-hosinfo-logo-mini.png') }}">
        <!-- Disable tap highlight on IE -->
        <meta name="msapplication-tap-highlight" content="no">
        <link rel="stylesheet" href="{{ asset('assets/vendors/@fortawesome/fontawesome-free/css/all.min.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/vendors/ionicons-npm/css/ionicons.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/vendors/linearicons-master/dist/web-font/style.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/vendors/pixeden-stroke-7-icon-master/pe-icon-7-stroke/dist/pe-icon-7-stroke.css') }}">
        <link href="{{asset('assets/styles/css/base.css') }}" rel="stylesheet">
        
        <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai&display=swap" rel="stylesheet">
        

        <!-- DataTables CSS (Bootstrap 4 skin) -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap4.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap4.min.css">

<!-- เพิ่ม CSS สำหรับ Datepicker -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.9.0/css/bootstrap-datepicker.min.css">

    <style type="text/css">
        body{
            font-family: 'Noto Sans Thai', sans-serif;
        }
    </style>

        @yield('header-script')

   
    <link rel="stylesheet" href="{{ asset('css/mis-responsive.css') }}?v=mobile-all-1">
</head>
    <body class="mis-responsive mis-legacy">
        <div class="app-container app-theme-white body-tabs-shadow fixed-header fixed-sidebar">

            @include('layouts.header')

            <div class="ui-theme-settings">

                {{-- @include('layouts.setting') --}}

            </div>

            <div class="app-main">

                @include('layouts.sidebar')

                <div class="app-main__outer">
                    <div class="app-main__inner">

                        @yield('content')

                    </div>

                    <div class="app-wrapper-footer">

                        @include('layouts.footer')

                    </div>
                </div>

            </div>
        </div>

        <script>
            function myFunctionLogoMini() {
              var x = document.getElementById("div_mini");
              var x2 = document.getElementById("hamburger_b2");
              var x3 = document.getElementById("hamburger_b1");
              x.style.display = "block";
              x2.style.display = "block";
              x3.style.display = "none";
            }
            function myFunctionLogoFull() {
                var x = document.getElementById("div_mini");
                var x2 = document.getElementById("hamburger_b2");
                var x3 = document.getElementById("hamburger_b1");
                x.style.display = "none";
                x2.style.display = "none";
                x3.style.display = "block";
            }
        </script>

        {{-- <div class="app-drawer-wrapper">

            @include('layouts.rightmenu')

        </div> --}}
        <div class="app-drawer-overlay d-none animated fadeIn"></div>
        <!-- plugin dependencies -->
        <script type="text/javascript" src="{{asset('assets/vendors/jquery/dist/jquery.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/moment/moment.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/metismenu/dist/metisMenu.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/bootstrap4-toggle/js/bootstrap4-toggle.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/jquery-circle-progress/dist/circle-progress.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/perfect-scrollbar/dist/perfect-scrollbar.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/toastr/build/toastr.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/jquery.fancytree/dist/jquery.fancytree-all-deps.min.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/vendors/apexcharts/dist/apexcharts.min.js') }}"></script>
        <!-- custome.js -->
        <script type="text/javascript" src="{{asset('assets/js/charts/apex-charts.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/circle-progress.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/demo.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/scrollbar.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/toastr.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/treeview.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/form-components/toggle-switch.js') }}"></script>
        <script type="text/javascript" src="{{asset('assets/js/app.js') }}"></script>
        


<!-- DataTables core + Bootstrap 4 integration -->
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap4.min.js"></script>

<!-- Buttons + dependencies -->
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap4.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>


        
<!-- เพิ่ม JS สำหรับ Datepicker -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.9.0/js/bootstrap-datepicker.min.js"></script>

        @yield('footer-script')
        @yield('scripts')
     
    <script src="{{ asset('js/mis-responsive.js') }}?v=mobile-all-1" defer></script>
</body>

</html>
