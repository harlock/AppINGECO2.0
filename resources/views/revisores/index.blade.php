@extends('layouts.app')

@section('content')
@include('usuarios.mesa-assignments', ['title' => 'Árbitros por mesa', 'role' => \App\Models\UserRole::REVIEWER])
@endsection
