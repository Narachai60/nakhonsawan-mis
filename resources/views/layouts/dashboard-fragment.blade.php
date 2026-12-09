{{-- Returned only to the dashboard loader. Keep the existing sections and scripts in order. --}}
<div data-dashboard-fragment>
    @stack('styles')
    @yield('content')
    @stack('scripts')
</div>
