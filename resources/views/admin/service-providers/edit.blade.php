@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'แก้ไขผู้ให้บริการ')

@section('content')
<x-royal.page-header :title="$pageTitle ?? 'แก้ไขผู้ให้บริการ'" icon="fa-user-pen" :back="route('admin.service-providers.show', $provider)" />

<form action="{{ route('admin.service-providers.update', $provider) }}" method="POST" data-once>
    @csrf
    @method('PUT')

    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-address-card" class="xl:col-span-2">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <span class="tr-label">ผู้ใช้</span>
                    <input type="text" class="tr-input" value="{{ $provider->user->name ?? 'ไม่พบบัญชีผู้ใช้' }} ({{ $provider->user->email ?? '-' }})" readonly aria-label="ผู้ใช้">
                </div>
                <div>
                    <label class="tr-label" for="sp-name">ชื่อที่แสดง <span class="req">*</span></label>
                    <input type="text" id="sp-name" name="name" value="{{ old('name', $provider->name ?? $provider->display_name) }}" class="tr-input" required @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-phone">เบอร์โทร <span class="req">*</span></label>
                    <input type="tel" id="sp-phone" name="phone" value="{{ old('phone', $provider->phone) }}" class="tr-input" required @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-email">อีเมล</label>
                    <input type="email" id="sp-email" name="email" value="{{ old('email', $provider->email) }}" class="tr-input" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="รายละเอียด" icon="fa-align-left">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="sp-address">ที่อยู่</label>
                    <textarea id="sp-address" name="address" rows="3" class="tr-textarea" @error('address') aria-invalid="true" @enderror>{{ old('address', $provider->address) }}</textarea>
                    @error('address')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-desc">รายละเอียด/แนะนำตัว</label>
                    <textarea id="sp-desc" name="description" rows="5" class="tr-textarea" @error('description') aria-invalid="true" @enderror>{{ old('description', $provider->description) }}</textarea>
                    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>
    </div>

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.service-providers.show', $provider) }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
    </div>
</form>
@endsection
