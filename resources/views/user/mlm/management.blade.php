@extends('layouts.user-nova')

@section('title', 'ผังผู้บริหาร')

{{--
    หน้าชั่วคราว (placeholder) — แสดงตัวเลขหลักจาก ManagementTreeService::summaryFor เป็นรายการธรรมดา
    หน้าจริงจะมาแทนไฟล์นี้ทั้งไฟล์
--}}
@section('content')
<div>
    <h1>ผังผู้บริหาร</h1>

    @if(session('success'))<p>{{ session('success') }}</p>@endif
    @if(session('info'))<p>{{ session('info') }}</p>@endif
    @if($errors->any())
        <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif

    @if(! $summary)
        <p>บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน</p>
    @else
        <ul>
            <li>ประเภท: {{ $summary['is_business'] ? 'นักธุรกิจ' : 'ผู้บริโภค' }}</li>
            <li>เป็นนักธุรกิจเมื่อ: {{ $summary['business_since'] ?? '-' }}</li>
            <li>แม่ในผังผู้บริหาร: {{ $summary['management_parent'] ? ($summary['management_parent']['name'].' ('.$summary['management_parent']['member_code'].')') : '-' }}</li>
            <li>นักธุรกิจในสายล่างทั้งหมด: {{ number_format($summary['total_downline']) }} คน</li>
            <li>ค่าบริหารสายงานเดือนนี้: {{ number_format($summary['payouts']['this_month'], 2) }} บาท</li>
            <li>ค่าบริหารสายงานทั้งหมด: {{ number_format($summary['payouts']['all_time'], 2) }} บาท</li>
        </ul>

        <h2>จำนวนนักธุรกิจต่อชั้น</h2>
        <ul>
            @foreach($summary['levels'] as $level => $count)
                <li>ชั้น {{ $level }}: {{ number_format($count) }} คน · เดือนนี้ {{ number_format($summary['payouts']['by_level_this_month'][$level] ?? 0, 2) }} บาท</li>
            @endforeach
        </ul>

        <h2>รายการล่าสุด</h2>
        <ul>
            @forelse($summary['payouts']['latest'] as $row)
                <li>ออเดอร์ #{{ $row['order_id'] }} · ชั้น {{ $row['level'] }} · {{ number_format($row['amount'], 2) }} บาท · {{ $row['created_at'] }}</li>
            @empty
                <li>ยังไม่มีรายการ</li>
            @endforelse
        </ul>

        @unless($summary['is_business'])
            <form method="POST" action="{{ route('user.mlm.management.upgrade') }}">
                @csrf
                <label for="mgmt-ref">รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)</label>
                <input id="mgmt-ref" type="text" name="referral_code" maxlength="64" value="{{ old('referral_code') }}">
                <button type="submit">อัปเกรดเป็นนักธุรกิจ</button>
            </form>
        @endunless
    @endif
</div>
@endsection
