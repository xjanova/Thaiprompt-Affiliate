@extends('layouts.admin-royal')

@section('title', 'เพิ่มหมวดหมู่ซอฟต์แวร์')

@section('content')
<x-royal.page-header title="เพิ่มหมวดหมู่ซอฟต์แวร์" icon="fa-plus" :back="route('admin.software-categories.index')" />

@include('admin.software-categories._form', ['category' => null, 'action' => route('admin.software-categories.store')])
@endsection
