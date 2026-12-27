@extends('layouts.admin-royal')

@section('title', 'สิทธิ์ของ ' . $user->name)

@php
    use App\Support\AdminPermissionCatalog;

    $super = (bool) $user->is_super_admin;
    $direct = old('permissions', $user->permissions ?? []);
    $opensBackOffice = in_array($user->role, ['admin', 'super_admin'], true);
    // สิทธิ์อื่นนอกจากกลุ่มที่มีผลจริง ต้องแสดงครบ เพราะการบันทึกเขียนทับทั้งชุด สิทธิ์ที่ไม่มีช่องติ๊กจะหายไป
    $others = array_values(array_diff($availablePermissions, array_keys(AdminPermissionCatalog::ENFORCED)));
    // ชื่อสิทธิ์ => จากบทบาทให้อะไร (ใช้บอกข้างช่องติ๊ก)
    $roleGives = array_values(array_intersect(array_keys(AdminPermissionCatalog::ENFORCED), $rolePermissions));
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="'สิทธิ์ของ ' . $user->name" icon="fa-key" :sub="'บทบาท: ' . $user->getRoleDisplayName()" :back="route('admin.users.show', $user)" />

    @if($super)
        <x-royal.alert tone="warning" icon="fa-crown" title="บัญชีนี้เป็น Super Admin">ทำได้ทุกอย่างอยู่แล้ว สิทธิ์ด้านล่างแสดงให้ดูเท่านั้น</x-royal.alert>
    @elseif(! $opensBackOffice)
        <x-royal.alert tone="warning" title="บัญชีนี้เข้าหลังบ้านไม่ได้">
            สิทธิ์ด้านล่างจะมีผลเมื่อเปลี่ยนบทบาทเป็นผู้ดูแลระบบก่อน <a href="{{ route('admin.users.edit', $user) }}" class="tr-link">เปลี่ยนบทบาท</a>
        </x-royal.alert>
    @endif

    <form method="POST" action="{{ route('admin.users.permissions.update', $user) }}" class="space-y-4" data-once
          x-data="{ fromRole: @js((bool) old('use_role_permissions', $roleLinked)) }">
        @csrf
        @method('PUT')

        @if($role && ! $super)
            <x-royal.card title="สิทธิ์จากบทบาท" icon="fa-user-shield">
                <input type="hidden" name="use_role_permissions" value="0">
                <label class="tr-option">
                    <input type="checkbox" name="use_role_permissions" value="1" class="tr-check" x-model="fromRole">
                    <span class="min-w-0">
                        <span class="block font-semibold">ใช้สิทธิ์ของบทบาท "{{ $role->display_name }}" ด้วย</span>
                        <span class="tr-hint block">
                            {{ $roleGives === [] ? 'บทบาทนี้ยังไม่ได้ให้สิทธิ์เรื่องเงินหรือคีย์ระบบ' : 'จะได้เพิ่ม: ' . collect($roleGives)->map(fn ($p) => AdminPermissionCatalog::ENFORCED[$p][0])->implode(' · ') }}
                        </span>
                    </span>
                </label>
            </x-royal.card>
        @endif

        <x-royal.card title="สิทธิ์ที่มีผลจริง" icon="fa-shield-halved" hint="ไม่ติ๊ก = ทำไม่ได้">
            <div class="grid md:grid-cols-2 gap-2">
                @foreach(AdminPermissionCatalog::ENFORCED as $name => [$label, $what])
                    <label class="tr-option">
                        <input type="checkbox" name="permissions[]" value="{{ $name }}" class="tr-check"
                               @checked($super || in_array($name, $direct, true)) @disabled($super)>
                        <span class="min-w-0">
                            <span class="block font-semibold">{{ $label }}</span>
                            <span class="tr-hint block">{{ $what }}</span>
                            @if(! $super && in_array($name, $roleGives, true))
                                <span class="tr-hint block text-tr-success" x-show="fromRole" x-cloak><i class="fas fa-circle-check" aria-hidden="true"></i> ได้จากบทบาทแล้ว</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="tr-help mt-3">งานอื่นในหลังบ้าน เช่น ผู้ใช้ ออเดอร์ ร้าน ไรเดอร์ และตรวจตัวตน ผู้ดูแลระบบทุกคนทำได้โดยไม่ต้องติ๊ก</p>
        </x-royal.card>

        <details class="tr-card">
            <summary class="tr-card-body cursor-pointer font-semibold">สิทธิ์อื่นอีก {{ count($others) }} รายการ <span class="tr-hint">ยังไม่มีหน้าไหนใช้ตรวจ ติ๊กหรือไม่ติ๊กผลเท่ากัน</span></summary>
            <div class="tr-card-body grid md:grid-cols-2 2xl:grid-cols-3 gap-2 border-t border-tr-line">
                @foreach($others as $name)
                    <label class="tr-option">
                        <input type="checkbox" name="permissions[]" value="{{ $name }}" class="tr-check"
                               @checked($super || in_array($name, $direct, true)) @disabled($super)>
                        <span class="min-w-0">
                            <span class="block">{{ $permissionLabels[$name] ?? $name }}</span>
                            <span class="tr-code text-tr-muted">{{ $name }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </details>

        @error('permissions.*')<p class="tr-error">{{ $message }}</p>@enderror

        @unless($super)
            <x-royal.savebar label="บันทึกสิทธิ์" :cancel="route('admin.users.show', $user)" />
        @endunless
    </form>
</div>
@endsection
