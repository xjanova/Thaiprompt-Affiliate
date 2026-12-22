@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'เพิ่มผู้ให้บริการใหม่')

@section('content')
<div class="">
    <div class="mb-6 p-6 rounded-xl bg-tr-surface">
        <h1 class="text-2xl font-bold text-tr-ink">
            <i class="fas fa-user-plus mr-3"></i>{{ $pageTitle ?? 'เพิ่มผู้ให้บริการใหม่' }}
        </h1>
    </div>

    <form action="{{ route('admin.service-providers.store') }}" method="POST" class="space-y-6">
        @csrf

        <div class="p-6 rounded-xl space-y-4 bg-tr-surface">
            <h2 class="text-xl font-bold text-tr-ink mb-4">ข้อมูลพื้นฐาน</h2>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">เลือกผู้ใช้ <span class="text-tr-danger">*</span></label>
                <select name="user_id" class="w-full px-4 py-2 rounded-lg border border-tr-field @error('user_id') border-tr-danger @enderror" required>
                    <option value="">-- เลือกผู้ใช้ --</option>
                    @foreach(\App\Models\User::whereDoesntHave('serviceProvider')->orderBy('name')->get() as $user)
                        <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>{{ $user->name }} ({{ $user->email }})</option>
                    @endforeach
                </select>
                @error('user_id')<p class="text-tr-danger text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ชื่อที่แสดง <span class="text-tr-danger">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" class="w-full px-4 py-2 rounded-lg border border-tr-field @error('name') border-tr-danger @enderror" required>
                @error('name')<p class="text-tr-danger text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">เบอร์โทร <span class="text-tr-danger">*</span></label>
                    <input type="tel" name="phone" value="{{ old('phone') }}" class="w-full px-4 py-2 rounded-lg border border-tr-field @error('phone') border-tr-danger @enderror" required>
                    @error('phone')<p class="text-tr-danger text-sm mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">อีเมล</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="w-full px-4 py-2 rounded-lg border border-tr-field">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ที่อยู่</label>
                <textarea name="address" rows="2" class="w-full px-4 py-2 rounded-lg border border-tr-field">{{ old('address') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">รายละเอียด/แนะนำตัว</label>
                <textarea name="description" rows="3" class="w-full px-4 py-2 rounded-lg border border-tr-field">{{ old('description') }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">เลขบัตรประชาชน</label>
                <input type="text" name="id_card_number" value="{{ old('id_card_number') }}" maxlength="13" class="w-full px-4 py-2 rounded-lg border border-tr-field font-mono">
            </div>
        </div>

        <div class="flex gap-4">
            <button type="submit" class="flex-1 px-6 py-3 text-white rounded-xl transition bg-tr-warning-fill">
                <i class="fas fa-save mr-2"></i>บันทึก
            </button>
            <a href="{{ route('admin.service-providers.index') }}" class="px-6 py-3 text-tr-ink rounded-xl hover:bg-tr-sunken transition text-center bg-tr-sunken">
                ยกเลิก
            </a>
        </div>
    </form>
</div>
@endsection
