@extends('layouts.admin-royal')

@section('title', 'แก้ไขโปรโมชั่น')

@section('content')
<x-royal.page-header title="แก้ไขโปรโมชั่น" icon="fa-tags" :sub="$offer->name" :back="route('admin.hotels.special-offers.show', $offer->id)" />

<form action="{{ route('admin.hotels.special-offers.update', $offer->id) }}" method="POST" enctype="multipart/form-data" x-data="offerForm()" data-once>
    @csrf
    @method('PUT')
    @include('admin.hotels.special-offers._form', ['offer' => $offer])
</form>
@endsection
