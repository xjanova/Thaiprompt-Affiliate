@extends('layouts.admin-royal')

@section('title', 'แก้ไขแบนเนอร์หน้าร้าน')

@section('content')
<x-royal.page-header :title="'แก้ไขแบนเนอร์ '.($banner->title ? '· '.$banner->title : '#'.$banner->id)" icon="fa-pen" :sub="'แสดงแล้ว '.(number_format((int) $banner->view_count)).' ครั้ง · คลิก '.(number_format((int) $banner->click_count)).' ครั้ง · CTR '.($banner->ctr).'%'">
        <a href="{{ route('admin.storefront.banners.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการแบนเนอร์</a>
            <form method="POST" action="{{ route('admin.storefront.banners.destroy', $banner->id) }}"
                  data-confirm="ลบแบนเนอร์นี้ถาวร (รวมไฟล์รูป)?" data-confirm-tone="danger">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
            </form>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @include('admin.storefront.banners.partials.form', [
        'banner' => $banner,
        'action' => route('admin.storefront.banners.update', $banner->id),
        'method' => 'PUT',
    ])
</div>
@endsection
