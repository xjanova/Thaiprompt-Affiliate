@extends('layouts.admin-royal')

@section('title', 'แก้ไขคำขวัญ')

@section('content')
<x-royal.page-header title="แก้ไขคำขวัญ" icon="fa-pen" sub="แก้ไขเนื้อหาและการตั้งค่าคำขวัญ" :back="route('admin.slogans.index')">
    <form action="{{ route('admin.slogans.destroy', $slogan) }}" method="POST"
          data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบคำขวัญนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid grid-cols-3 gap-3 md:gap-4 mb-4 md:mb-5">
    <x-royal.kpi label="แสดงแล้ว" :value="number_format($slogan->display_count)" icon="fa-eye" />
    <x-royal.kpi label="ลำดับความสำคัญ" :value="$slogan->priority.'/10'" icon="fa-star" tone="info" />
    <x-royal.kpi label="สถานะ" :value="$slogan->is_active ? 'เปิด' : 'ปิด'" :icon="$slogan->is_active ? 'fa-circle-check' : 'fa-circle-minus'" :tone="$slogan->is_active ? 'success' : 'warning'" />
</div>

@include('admin.slogans._form', ['slogan' => $slogan, 'action' => route('admin.slogans.update', $slogan)])
@endsection
