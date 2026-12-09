@extends('layouts.theme')

@section('pagetitle', 'Dashboard')

@section('activemenu_dashboard', 'mm-active')
@section('activemenu_dashboard_ipd', 'mm-active')

@section('content')

<?php dump($data);
    //echo($data);
?>
<form method="POST" action="{{ route('submitForm') }}">
    @csrf
    <div>
        <label for="name">CID:</label>
        <input type="number" id="name" name="name">
    </div>
    
    <button type="submit">Submit</button>
</form>

@if (session('success_message'))
    <div>
        {{ session('success_message') }}
    </div>
@endif


@endsection