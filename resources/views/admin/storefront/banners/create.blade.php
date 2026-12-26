@extends('layouts.admin-royal')

@section('title', 'เพิ่มแบนเนอร์หน้าร้าน')

@section('content')
<x-royal.page-header title="เพิ่มแบนเนอร์ใหม่" icon="fa-plus" sub="แบนเนอร์บนหน้าแรกหรือหน้าหมวดหมู่ของตลาดรวมร้านค้า">
        <a href="{{ route('admin.storefront.banners.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการแบนเนอร์</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @include('admin.storefront.banners.partials.form', [
        'banner' => null,
        'action' => route('admin.storefront.banners.store'),
        'method' => 'POST',
    ])
</div>
@endsection
