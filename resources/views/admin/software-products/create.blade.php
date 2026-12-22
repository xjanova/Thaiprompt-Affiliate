@extends('layouts.admin-royal')

@section('title', 'เพิ่มผลิตภัณฑ์ซอฟต์แวร์')

@section('content')
<x-royal.page-header title="เพิ่มผลิตภัณฑ์ซอฟต์แวร์ใหม่" icon="fa-plus" sub="กรอกข้อมูลผลิตภัณฑ์ของคุณ" :back="route('admin.software-products.index')" />

@include('admin.software-products._form', ['softwareProduct' => null, 'action' => route('admin.software-products.store'), 'cancel' => route('admin.software-products.index')])
@endsection
