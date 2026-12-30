@extends('layouts.hotel-admin')

@section('title', 'ห้องพัก')
@section('page-title', 'ห้องพัก')

@section('content')
<div class="hotel-page an-page">
    <section class="an-card" aria-labelledby="an-rooms">
        <div class="an-card-h" style="display:flex; flex-wrap:wrap; gap:8px 16px; align-items:center; justify-content:space-between;">
            <div><h2 id="an-rooms">แบบห้องที่เปิดขาย</h2><p>ผลงาน 30 วันที่ผ่านมา</p></div>
            <a class="an-btn" href="{{ route('hotel-admin.rooms.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>เพิ่มแบบห้อง</a>
        </div>
        @if($types->isEmpty())
            <div class="an-empty"><strong>ยังไม่มีห้องที่เปิดขาย</strong><p>เพิ่มแบบห้องและจำนวนห้อง ลูกค้าจึงจะจองได้</p></div>
        @else
            <table class="an-table is-cards is-tri">
                <thead><tr><th>แบบห้อง</th><th class="num">จำนวนห้อง</th><th class="num">อัตราเข้าพัก</th><th class="num">โรงแรมได้</th></tr></thead>
                <tbody>
                    @foreach($types as $type)
                        <tr><td>{{ $type->name }}</td><td data-label="จำนวนห้อง" class="num">{{ number_format($type->rooms) }}</td><td data-label="อัตราเข้าพัก" class="num">{{ number_format($type->rate, 1) }}%</td><td data-label="โรงแรมได้" class="num">฿{{ number_format($type->value) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
@endsection
