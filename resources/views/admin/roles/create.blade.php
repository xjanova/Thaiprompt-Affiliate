@extends('layouts.admin-v3')

@section('title', 'สร้างบทบาทใหม่')

@section('content')
<div class="space-y-6">
    {{-- Back Link --}}
    <div>
        <a href="{{ route('admin.roles.index') }}" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition-all text-tr-ink bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับไปรายการบทบาท
        </a>
    </div>

    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-user-shield"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center gap-4">
                <div class="p-4 tr-card">
                    <i class="fas fa-plus-circle text-4xl text-tr-ink drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">สร้างบทบาทใหม่</h1>
                    <p class="text-white/85 text-lg mt-1">กำหนดชื่อและสิทธิ์สำหรับบทบาทใหม่</p>
                </div>
            </div>
        </div>
    </div>

<div class="max-w-4xl mx-auto">

    <!-- Form -->
    <form action="{{ route('admin.roles.store') }}" method="POST">
        @csrf

        <div class="p-6 space-y-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <!-- Role Name -->
            <div>
                <label for="name" class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อบทบาท (ภาษาอังกฤษ) <span class="text-tr-danger">*</span>
                </label>
                <input type="text"
                       id="name"
                       name="name"
                       value="{{ old('name') }}"
                       class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                       placeholder="เช่น manager, supervisor"
                       required>
                <p class="text-xs text-tr-muted mt-1">ใช้ตัวพิมพ์เล็ก ไม่มีช่องว่าง สำหรับระบบภายใน</p>
                @error('name')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Display Name -->
            <div>
                <label for="display_name" class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อที่แสดง <span class="text-tr-danger">*</span>
                </label>
                <input type="text"
                       id="display_name"
                       name="display_name"
                       value="{{ old('display_name') }}"
                       class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                       placeholder="เช่น ผู้จัดการ, ผู้ดูแลระบบ"
                       required>
                <p class="text-xs text-tr-muted mt-1">ชื่อที่จะแสดงให้ผู้ใช้เห็น</p>
                @error('display_name')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Description -->
            <div>
                <label for="description" class="block text-sm font-medium text-tr-ink mb-2">
                    คำอธิบาย
                </label>
                <textarea id="description"
                          name="description"
                          rows="3"
                          class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                          placeholder="อธิบายหน้าที่และความรับผิดชอบของบทบาทนี้">{{ old('description') }}</textarea>
                @error('description')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Permissions -->
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-4">
                    สิทธิ์การเข้าถึง
                </label>

                @if($permissions->count() > 0)
                    <div class="space-y-4">
                        @foreach($permissions as $category => $categoryPermissions)
                            <div class="border border-tr-border rounded-xl p-4">
                                <h4 class="font-semibold text-tr-ink mb-3">
                                    {{ \App\Models\Permission::getCategoryDisplayName($category) }}
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    @foreach($categoryPermissions as $permission)
                                        <label class="flex items-start cursor-pointer hover:bg-tr-sunken dark:bg-gray-800/50/50 p-2 rounded">
                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="{{ $permission->id }}"
                                                   {{ in_array($permission->id, old('permissions', [])) ? 'checked' : '' }}
                                                   class="mt-1 rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                                            <div class="ml-3">
                                                <div class="text-sm font-medium text-tr-ink">
                                                    {{ $permission->display_name }}
                                                </div>
                                                @if($permission->description)
                                                    <div class="text-xs text-tr-muted">
                                                        {{ $permission->description }}
                                                    </div>
                                                @endif
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-tr-muted text-sm">ยังไม่มีสิทธิ์ในระบบ</p>
                @endif

                @error('permissions')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-tr-border">
                <a href="{{ route('admin.roles.index') }}"
                   class="px-4 py-2 border border-tr-border text-tr-ink rounded-xl hover:bg-tr-sunken dark:bg-gray-800/50/50 transition-all duration-200">
                    ยกเลิก
                </a>
                <button type="submit"
                        class="px-6 py-2 rounded-xl transition-all duration-200 flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    บันทึก
                </button>
            </div>
        </div>
    </form>

    @if(session('error'))
    <div class="mt-4 border border-tr-danger text-tr-danger px-4 py-3 rounded-xl bg-tr-danger-soft">
        {{ session('error') }}
    </div>
    @endif
</div>
</div>
@endsection
