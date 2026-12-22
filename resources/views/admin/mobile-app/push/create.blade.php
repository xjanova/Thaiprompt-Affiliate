@extends('layouts.admin-royal')

@section('title', 'ส่ง Push Notification')

@section('content')
<x-royal.page-header title="ส่ง Push Notification" icon="fa-paper-plane" sub="ส่งข้อความถึงผู้ใช้แอปมือถือ" :back="route('admin.mobile-app.push.index')" />

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="เครื่องที่รับได้" :value="number_format($totalDevices)" icon="fa-mobile-screen" />
        <x-royal.kpi label="iOS" :value="number_format($iosDevices)" icon="fa-mobile" tone="info" />
        <x-royal.kpi label="Android" :value="number_format($androidDevices)" icon="fa-robot" tone="success" />
    </div>

    <form action="{{ route('admin.mobile-app.push.store') }}" method="POST" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start"
          data-confirm-title="ยืนยันการส่ง Push" data-confirm="ส่งข้อความนี้ถึงผู้ใช้แอปตามกลุ่มที่เลือก? (ถ้าตั้งเวลาไว้จะส่งตามเวลานั้น) ส่งแล้วเรียกคืนไม่ได้" data-confirm-ok="ส่ง">
        @csrf

        <x-royal.card title="เนื้อหา" icon="fa-message" class="xl:col-span-2">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="tr-label" for="title">หัวข้อ <span class="req">*</span></label>
                    <input type="text" name="title" id="title" value="{{ old('title') }}" required maxlength="100" class="tr-input" placeholder="เช่น โปรโมชั่นพิเศษ! ลด 50%">
                    @error('title')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="body">ข้อความ <span class="req">*</span></label>
                    <textarea name="body" id="body" rows="4" required maxlength="500" class="tr-textarea" placeholder="ข้อความที่ต้องการส่ง...">{{ old('body') }}</textarea>
                    @error('body')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="image"><i class="fas fa-image" aria-hidden="true"></i> รูปภาพ (URL)</label>
                    <input type="url" name="image" id="image" value="{{ old('image') }}" maxlength="500" class="tr-input" placeholder="https://example.com/image.jpg">
                    @error('image')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="action_url"><i class="fas fa-link" aria-hidden="true"></i> Action URL (เมื่อแตะ notification)</label>
                    <input type="text" name="action_url" id="action_url" value="{{ old('action_url') }}" maxlength="500" class="tr-input" placeholder="เช่น /shopping หรือ /product/123">
                    @error('action_url')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การส่ง" icon="fa-paper-plane">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="target">ส่งถึง <span class="req">*</span></label>
                    <select name="target" id="target" required class="tr-select">
                        <option value="all" {{ old('target') === 'all' ? 'selected' : '' }}>ทุกเครื่อง ({{ number_format($totalDevices) }})</option>
                        <option value="ios" {{ old('target') === 'ios' ? 'selected' : '' }}>iOS เท่านั้น ({{ number_format($iosDevices) }})</option>
                        <option value="android" {{ old('target') === 'android' ? 'selected' : '' }}>Android เท่านั้น ({{ number_format($androidDevices) }})</option>
                    </select>
                    @error('target')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="schedule_at"><i class="fas fa-calendar" aria-hidden="true"></i> ตั้งเวลาส่ง (ถ้าต้องการ)</label>
                    <input type="datetime-local" name="schedule_at" id="schedule_at" value="{{ old('schedule_at') }}" class="tr-input">
                    <p class="tr-help">ถ้าไม่กำหนด จะส่งทันที</p>
                    @error('schedule_at')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <x-royal.alert tone="warning">
                    <strong>หมายเหตุ:</strong> Push Notification จะถูกส่งไปยังเครื่องที่มี Push Token เท่านั้น
                    หากเครื่องไม่มีเน็ต จะถูกเก็บไว้และส่งใหม่เมื่อเครื่องเชื่อมต่อ
                </x-royal.alert>
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่ง Push Notification</button>
                <a href="{{ route('admin.mobile-app.push.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
            </div>
        </x-royal.card>
    </form>
</div>
@endsection
