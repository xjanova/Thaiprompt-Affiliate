@extends('layouts.admin-v3')

@section('title', 'แก้ไขบทบาท')

@section('content')
<div class="space-y-6">
    {{-- Back Link --}}
    <div>
        <a href="{{ route('admin.roles.index') }}" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition-all text-tr-ink bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับไปรายการบทบาท
        </a>
    </div>

    {{-- Premium Hero Header (Orange-Amber-Yellow for Edit) --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-user-edit"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center gap-4">
                <div class="p-4 tr-card">
                    <i class="fas fa-user-edit text-4xl text-tr-ink drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">แก้ไขบทบาท</h1>
                    <p class="text-white/85 text-lg mt-1">แก้ไขข้อมูลและสิทธิ์ของบทบาท: {{ $role->display_name }}</p>
                </div>
            </div>
        </div>
    </div>

<div class="max-w-4xl mx-auto">

    {{-- Form Card --}}
    <div class="border border-tr-border rounded-xl p-8 bg-tr-surface">
        <h2 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <i class="fas fa-edit text-tr-warning"></i>
            แก้ไขข้อมูลบทบาท
        </h2>

        <form action="{{ route('admin.roles.update', $role) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')
            {{-- Role Name --}}
            <div>
                <label for="name" class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อบทบาท (ภาษาอังกฤษ) <span class="text-tr-danger">*</span>
                </label>
                <input type="text"
                       id="name"
                       name="name"
                       value="{{ old('name', $role->name) }}"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('name') border-tr-danger @enderror"
                       placeholder="เช่น manager, supervisor"
                       required>
                <p class="text-xs text-tr-muted mt-1">ใช้ตัวพิมพ์เล็ก ไม่มีช่องว่าง สำหรับระบบภายใน</p>
                @error('name')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Display Name --}}
            <div>
                <label for="display_name" class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อที่แสดง <span class="text-tr-danger">*</span>
                </label>
                <input type="text"
                       id="display_name"
                       name="display_name"
                       value="{{ old('display_name', $role->display_name) }}"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('display_name') border-tr-danger @enderror"
                       placeholder="เช่น ผู้จัดการ, ผู้ดูแลระบบ"
                       required>
                <p class="text-xs text-tr-muted mt-1">ชื่อที่จะแสดงให้ผู้ใช้เห็น</p>
                @error('display_name')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Description --}}
            <div>
                <label for="description" class="block text-sm font-medium text-tr-ink mb-2">
                    คำอธิบาย
                </label>
                <textarea id="description"
                          name="description"
                          rows="3"
                          class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('description') border-tr-danger @enderror"
                          placeholder="อธิบายหน้าที่และความรับผิดชอบของบทบาทนี้">{{ old('description', $role->description) }}</textarea>
                @error('description')
                    <p class="text-tr-danger text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- System Role Notice --}}
            @if($role->is_system_role)
            <div class="border-l-4 border-tr-warning rounded-xl p-6 bg-tr-warning-soft">
                <div class="flex items-start gap-3">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                            <i class="fas fa-exclamation-triangle text-tr-warning text-xl"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <h3 class="font-bold text-tr-warning mb-2 text-lg">⚠️ บทบาทระบบ</h3>
                        <p class="text-sm text-tr-warning">
                            นี่คือบทบาทระบบที่สำคัญต่อการทำงานของแอปพลิเคชัน กรุณาระมัดระวังในการแก้ไข
                        </p>
                    </div>
                </div>
            </div>
            @endif

            {{-- Permissions --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-4">
                    <i class="fas fa-shield-alt text-tr-info mr-2"></i>
                    สิทธิ์การเข้าถึง
                </label>

                @if($permissions->count() > 0)
                    <div class="space-y-4">
                        @foreach($permissions as $category => $categoryPermissions)
                            <div class="border-2 border-tr-border rounded-xl p-6 shadow-sm bg-tr-sunken">
                                <h4 class="font-bold text-tr-ink mb-4 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                    {{ \App\Models\Permission::getCategoryDisplayName($category) }}
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    @foreach($categoryPermissions as $permission)
                                        <label class="flex items-start cursor-pointer hover:bg-tr-sunken p-3 rounded-lg transition-all">
                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="{{ $permission->id }}"
                                                   {{ in_array($permission->id, old('permissions', $rolePermissions)) ? 'checked' : '' }}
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

            {{-- Action Buttons --}}
            <div class="flex items-center justify-between pt-6 border-t border-tr-border">
                <a href="{{ route('admin.roles.index') }}"
                   class="px-5 py-2.5 text-tr-ink border border-tr-border rounded-xl hover:bg-tr-sunken transition-all duration-200 bg-tr-sunken">
                    <i class="fas fa-times mr-2"></i>
                    ยกเลิก
                </a>

                <button type="submit"
                        style="background: var(--arrow-x-primary-gradient)"
                        class="px-6 py-2.5 text-tr-ink font-semibold rounded-xl focus:outline-none transition-all duration-200 transform">
                    <i class="fas fa-save mr-2"></i>
                    บันทึกการแก้ไข
                </button>
            </div>
        </form>
    </div>

    @if(session('error'))
    <div class="mt-4 border border-tr-danger text-tr-danger px-4 py-3 rounded-xl bg-tr-danger-soft">
        {{ session('error') }}
    </div>
    @endif
</div>
</div>
@endsection
