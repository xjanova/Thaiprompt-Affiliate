@extends('layouts.admin-royal')

@section('title', 'แก้ไขหมวดหมู่ซอฟต์แวร์')

@section('content')
<x-royal.page-header title="แก้ไขหมวดหมู่ซอฟต์แวร์" icon="fa-pen" :sub="$softwareCategory->name" :back="route('admin.software-categories.index')" />

@include('admin.software-categories._form', ['category' => $softwareCategory, 'action' => route('admin.software-categories.update', $softwareCategory)])
@endsection
