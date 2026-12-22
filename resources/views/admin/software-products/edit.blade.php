@extends('layouts.admin-royal')

@section('title', 'แก้ไข: '.$softwareProduct->name)

@section('content')
<x-royal.page-header title="แก้ไขผลิตภัณฑ์" icon="fa-pen" :sub="$softwareProduct->name" :back="route('admin.software-products.show', $softwareProduct)" />

@include('admin.software-products._form', ['softwareProduct' => $softwareProduct, 'action' => route('admin.software-products.update', $softwareProduct), 'cancel' => route('admin.software-products.show', $softwareProduct)])
@endsection
