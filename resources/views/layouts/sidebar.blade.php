<div class="app-sidebar sidebar-shadow">
    <div class="scrollbar-sidebar">
        <div class="app-sidebar__inner">
            <ul class="vertical-nav-menu">
                <li class="app-sidebar__heading">Menu</li>
                <li class="@yield('activemenu_dashboard')">
                    <a href="#">
                        <i class="metismenu-icon pe-7s-home"></i>
                        MIS Hospital
                        <i class="metismenu-state-icon pe-7s-angle-down caret-left"></i>
                    </a>
                    <ul>
                        <li>
                            <a href="/" class="@yield('activemenu_dashboard_home')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                Dashboard
                            </a>
                        </li>
                    </ul>
                </li>

                <!--NS-->
                <li class="@yield('activemenu_opd')">
                    <a href="#">
                        <i class="metismenu-icon pe-7s-diamond"></i>
                        HIS-OPD
                        <i class="metismenu-state-icon pe-7s-angle-down caret-left"></i>
                    </a>
                    <ul>
                        <li>
                            <a href="{{url('opd/stat')}}" class="@yield('activemenu_opd_stat')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                อันดับโรคผู้ป่วยนอก
                            </a>
                        </li>
                        <li>
                            <a href="{{url('opd/service-points')}}" class="@yield('activemenu_opd_service_point')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                ผู้มารับบริการ แยกจุดบริการ
                            </a>
                        </li>
                         <li>
                            <a href="{{url('opd/waiting-dashboard')}}" class="@yield('activemenu_opd_waiting_dashboard')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                ระยะเวลารอคอย
                            </a>
                        </li>
                        <li>
                            <a href="{{url('opd/top-drugs')}}" class="@yield('activemenu_opd_drug')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                อันดับยาที่จ่ายสูงสุด (OPD)
                            </a>
                        </li>
                        <li>
                            <a href="{{url('opd/telemedicine')}}" class="@yield('activemenu_opd_telemedicine')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                แพทย์ทางไกล 
                            </a>
                        </li>
                        <li>
                            <a href="{{url('opd/refer')}}" class="@yield('activemenu_opd_refer')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                การส่งต่อผู้ป่วย Refer
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="@yield('activemenu_ipd')">
                    <a href="#">
                        <i class="metismenu-icon pe-7s-diamond"></i>
                        HIS-IPD
                        <i class="metismenu-state-icon pe-7s-angle-down caret-left"></i>
                    </a>
                    <ul>
                        <li>
                            <a href="{{url('ipd/stat')}}" class="@yield('activemenu_ipd_stat')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                อันดับโรคผู้ป่วยใน
                            </a>
                        </li>
                             <li>
                            <a href="{{url('ipd/top-drugs')}}" class="@yield('activemenu_ipd_drug')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                อันดับยาที่จ่ายสูงสุด (IPD)
                            </a>
                        </li>
                              <li>
                            <a href="{{url('ipd/readmit-28-by-disease')}}" class="@yield('IPD Re-admit 28 วันตามโรค')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                               IPD Re-admit ภายใน 28 วัน
                            </a>
                        </li>
                        <li>
                            <a href="{{url('opd/refer')}}" class="@yield('activemenu_opd_refer')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                               การส่งต่อผู้ป่วย Refer
                            </a>
                        </li>
                               <li>
                            <a href="{{url('ipd/cmi')}}" class="@yield('activemenu_ipd_cmi')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                               ข้อมูล CMI
                            </a>
                        </li>
                        <li>
                            <a href="{{url('ipd/exipd')}}" class="@yield('activemenu_ipd_exipd')">
                                <i class="fa fa-th" aria-hidden="true"></i>
                                <i class="metismenu-icon"></i>
                                รายงาน IPD-02
                            </a>
                        </li>
                    </ul>
                </li>
                <!--<li class="{{ Request::is('api/request') ? 'mm-active' : '' }}">-->
                <!-- <li class="@yield('activemenu_api')">
                    <a href="#">
                        <i class="metismenu-icon pe-7s-browser"></i>
                        API
                        <i class="metismenu-state-icon pe-7s-angle-down caret-left"></i>
                    </a>
                    <ul class="mm-collapse">
                        <li> -->
                            <!--<a href="{{url('api/request')}}" class="{{ Request::is('api/request') ? 'mm-active' : '' }}">-->
                            <!-- <a href="{{url('api/request')}}" class="@yield('activemenu_api_request')">
                                <i class="metismenu-icon"></i>
                                Request APIs
                            </a> -->
                        <!-- </li>
                    </ul>
                </li> -->
                <!--NS-->

            </ul>
        </div>
    </div>
</div>