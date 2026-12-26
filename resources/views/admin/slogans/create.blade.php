@extends('layouts.admin-royal')

@section('title', 'เพิ่มคำขวัญใหม่')

@section('content')
<x-royal.page-header title="เพิ่มคำขวัญใหม่" icon="fa-plus" sub="สร้างคำขวัญ/คำคมสำหรับสร้างแรงบันดาลใจ" :back="route('admin.slogans.index')" />

@include('admin.slogans._form', ['slogan' => null, 'action' => route('admin.slogans.store')])
@endsection
