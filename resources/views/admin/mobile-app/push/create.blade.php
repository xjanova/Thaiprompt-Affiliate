@extends('layouts.admin-v3')

@section('title', 'ส่ง Push Notification')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
            <span class="text-4xl">📢</span>
            ส่ง Push Notification
        </h1>
        <p class="text-tr-muted mt-2">
            ส่งข้อความถึงผู้ใช้แอพมือถือ
        </p>
    </div>

    {{-- Device Count Info --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        <div class="rounded-xl p-4 border border-tr-info bg-tr-info-soft">
            <div class="text-sm text-tr-info">เครื่องทั้งหมด</div>
            <div class="text-2xl font-bold text-tr-info">{{ number_format($totalDevices) }}</div>
        </div>
        <div class="rounded-xl p-4 border border-tr-border bg-tr-sunken">
            <div class="text-sm text-tr-muted"> iOS</div>
            <div class="text-2xl font-bold text-tr-ink">{{ number_format($iosDevices) }}</div>
        </div>
        <div class="rounded-xl p-4 border border-tr-success bg-tr-success-soft">
            <div class="text-sm text-tr-success">🤖 Android</div>
            <div class="text-2xl font-bold text-tr-success">{{ number_format($androidDevices) }}</div>
        </div>
    </div>

    {{-- Form --}}
    <form action="{{ route('admin.mobile-app.push.store') }}" method="POST"
          class="rounded-xl border border-tr-border p-6 bg-tr-surface">
        @csrf

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Title --}}
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    หัวข้อ <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="title" value="{{ old('title') }}" required
                       class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface"
                       placeholder="เช่น โปรโมชั่นพิเศษ! ลด 50%">
                @error('title')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Body --}}
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ข้อความ <span class="text-tr-danger">*</span>
                </label>
                <textarea name="body" rows="4" required
                          class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface"
                          placeholder="ข้อความที่ต้องการส่ง...">{{ old('body') }}</textarea>
                @error('body')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Image URL --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    รูปภาพ (URL)
                </label>
                <input type="url" name="image" value="{{ old('image') }}"
                       class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface"
                       placeholder="https://example.com/image.jpg">
                @error('image')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Action URL --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    Action URL (เมื่อแตะ notification)
                </label>
                <input type="text" name="action_url" value="{{ old('action_url') }}"
                       class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface"
                       placeholder="เช่น /shopping หรือ /product/123">
                @error('action_url')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Target Platform --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ส่งถึง <span class="text-tr-danger">*</span>
                </label>
                <select name="target" required
                        class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                    <option value="all" {{ old('target') === 'all' ? 'selected' : '' }}>
                        ทุกเครื่อง ({{ number_format($totalDevices) }})
                    </option>
                    <option value="ios" {{ old('target') === 'ios' ? 'selected' : '' }}>
                        iOS เท่านั้น ({{ number_format($iosDevices) }})
                    </option>
                    <option value="android" {{ old('target') === 'android' ? 'selected' : '' }}>
                        Android เท่านั้น ({{ number_format($androidDevices) }})
                    </option>
                </select>
                @error('target')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Schedule --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ตั้งเวลาส่ง (ถ้าต้องการ)
                </label>
                <input type="datetime-local" name="schedule_at" value="{{ old('schedule_at') }}"
                       class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                <p class="mt-1 text-xs text-tr-muted">
                    ถ้าไม่กำหนด จะส่งทันที
                </p>
                @error('schedule_at')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Info Box --}}
        <div class="mt-6 rounded-xl p-4 border border-tr-warning bg-tr-warning-soft">
            <div class="flex items-start gap-3">
                <span class="text-xl">💡</span>
                <div class="text-sm text-tr-warning">
                    <strong>หมายเหตุ:</strong> Push Notification จะถูกส่งไปยังเครื่องที่มี Push Token เท่านั้น
                    หากเครื่องไม่มีเน็ต จะถูกเก็บไว้และส่งใหม่เมื่อเครื่องเชื่อมต่อ
                </div>
            </div>
        </div>

        {{-- Buttons --}}
        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('admin.mobile-app.push.index') }}"
               class="px-6 py-3 hover:bg-tr-sunken text-tr-ink rounded-lg transition bg-tr-sunken">
                ยกเลิก
            </a>
            <button type="submit"
                    class="px-6 py-3 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                📢 ส่ง Push Notification
            </button>
        </div>
    </form>
</div>
@endsection
