@extends('layouts.app')

@section('content')
@include('usuarios.mesa-assignments', ['title' => 'Líderes de mesa', 'role' => \App\Models\UserRole::LEADER])
@endsection
