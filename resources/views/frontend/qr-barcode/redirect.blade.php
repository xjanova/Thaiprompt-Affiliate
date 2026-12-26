{{-- หน้าคั่นของลิงก์ติดตาม /q/{รหัส}: บอกปลายทางก่อนออกนอกเว็บ · สินค้าปิดขาย · ลิงก์ถูกปิด --}}
@extends('layouts.app')

@section('title', $target['state'] === 'confirm' ? 'กำลังออกจากไทยพร้อม' : 'ลิงก์นี้ใช้ไม่ได้')

@section('content')
@include('frontend.qr-barcode.partials.base')
<div class="qs qs-land">
    <main class="nvm-card qs-land__box">
        @if($target['state'] === 'confirm')
            <img src="{{ asset('images/qr/icons/link.webp') }}" alt="">
            <h1>กำลังจะไปที่เว็บนี้</h1>
            <div class="qs-land__host">{{ $target['host'] }}</div>
            <p>QR นี้ผู้ใช้เป็นคนสร้าง ตรวจชื่อเว็บก่อนไปต่อนะคะ</p>
            <a class="nvm-btn nvm-btn--gold" href="{{ $target['url'] }}" rel="nofollow noopener noreferrer ugc">ไปต่อ</a>
            <small>อย่ากรอกรหัสผ่าน รหัส OTP หรือข้อมูลบัตรในเว็บที่ไม่รู้จัก</small>
            <small>{{ $target['url'] }}</small>
        @elseif($target['state'] === 'gone')
            <img src="{{ asset('images/qr/icons/bag.webp') }}" alt="">
            <h1>{{ $target['title'] ?: 'สินค้านี้' }}</h1>
            <p>ตอนนี้ร้านปิดขายสินค้านี้อยู่ค่ะ ลองดูสินค้าอื่นได้เลย</p>
            <a class="nvm-btn nvm-btn--gold" href="{{ $target['url'] ?: url('/') }}">ดูสินค้าอื่น</a>
        @else
            <img src="{{ asset('images/qr/icons/link.webp') }}" alt="">
            <h1>ลิงก์นี้ปิดอยู่</h1>
            <p>เจ้าของ QR ปิดลิงก์ไว้ หรือลิงก์นี้ไม่มีแล้ว ลองถามร้านที่ติดป้ายอีกครั้งนะคะ</p>
            <a class="nvm-btn nvm-btn--gold" href="{{ url('/') }}">ไปหน้าแรก</a>
        @endif
    </main>
</div>
@endsection
