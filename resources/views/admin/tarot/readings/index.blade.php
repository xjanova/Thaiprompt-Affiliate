@extends('layouts.admin-royal')

@section('title', 'ประวัติการทำนาย')

@section('content')
<x-royal.page-header title="ประวัติการทำนาย" icon="fa-clock-rotate-left" :sub="'ทั้งหมด '.number_format($readings->total()).' รายการ'" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<section class="tr-card">
    @if($readings->isEmpty())
        <x-royal.empty title="ยังไม่มีการทำนาย" />
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>เลขที่</th><th>ผู้ใช้</th><th>หมวดหมู่</th><th>รูปแบบ</th><th>ค่าบริการ</th><th>วันที่</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @foreach($readings as $reading)
                        <tr>
                            <td data-label="เลขที่">#{{ $reading->id }}</td>
                            <td data-label="ผู้ใช้">{{ $reading->user->name ?? 'ผู้เยี่ยมชม' }}</td>
                            <td data-label="หมวดหมู่">{{ $reading->category->name_th ?? '-' }}</td>
                            <td data-label="รูปแบบ">{{ $reading->spreadType->name_th ?? '-' }}</td>
                            <td data-label="ค่าบริการ">
                                @if($reading->is_free)
                                    <x-royal.status tone="success" icon="fa-gift" label="ฟรี" />
                                @else
                                    <x-royal.status tone="warning" icon="fa-coins" :label="'฿'.number_format($reading->amount_paid)" />
                                @endif
                            </td>
                            <td data-label="วันที่">{{ $reading->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="จัดการ" class="act">
                                <a href="{{ route('admin.tarot.readings.show', $reading->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                <form action="{{ route('admin.tarot.readings.destroy', $reading->id) }}" method="POST" class="inline"
                                      data-confirm="ลบประวัติการทำนาย #{{ $reading->id }}? ลบแล้วกู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@if($readings->hasPages())
    {{ $readings->links('components.royal.pagination') }}
@endif
</div>
@endsection
