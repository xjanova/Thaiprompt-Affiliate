@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'เพิ่มผู้ให้บริการใหม่')

@section('content')
<x-royal.page-header :title="$pageTitle ?? 'เพิ่มผู้ให้บริการใหม่'" icon="fa-user-plus" :back="route('admin.service-providers.index')" />

<form action="{{ route('admin.service-providers.store') }}" method="POST" data-once>
    @csrf

    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-address-card" class="xl:col-span-2">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="sp-user">เลือกผู้ใช้ <span class="req">*</span></label>
                    <select id="sp-user" name="user_id" class="tr-select" required @error('user_id') aria-invalid="true" @enderror>
                        <option value="">-- เลือกผู้ใช้ --</option>
                        @foreach(\App\Models\User::whereDoesntHave('serviceProvider')->orderBy('name')->get() as $user)
                            <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>{{ $user->name }} ({{ $user->email }})</option>
                        @endforeach
                    </select>
                    @error('user_id')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-name">ชื่อที่แสดง <span class="req">*</span></label>
                    <input type="text" id="sp-name" name="name" value="{{ old('name') }}" class="tr-input" required @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-phone">เบอร์โทร <span class="req">*</span></label>
                    <input type="tel" id="sp-phone" name="phone" value="{{ old('phone') }}" class="tr-input" required @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-email">อีเมล</label>
                    <input type="email" id="sp-email" name="email" value="{{ old('email') }}" class="tr-input" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-idcard">เลขบัตรประชาชน</label>
                    <input type="text" id="sp-idcard" name="id_card_number" value="{{ old('id_card_number') }}" class="tr-input" maxlength="13" inputmode="numeric" @error('id_card_number') aria-invalid="true" @enderror>
                    @error('id_card_number')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="รายละเอียด" icon="fa-align-left">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="sp-address">ที่อยู่</label>
                    <textarea id="sp-address" name="address" rows="3" class="tr-textarea" @error('address') aria-invalid="true" @enderror>{{ old('address') }}</textarea>
                    @error('address')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="sp-desc">รายละเอียด/แนะนำตัว</label>
                    <textarea id="sp-desc" name="description" rows="5" class="tr-textarea" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>
    </div>

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.service-providers.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
    </div>
</form>
@endsection
