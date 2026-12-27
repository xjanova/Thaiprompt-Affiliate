{{--
 | ช่องเลือกบทบาท (ใช้ทั้งสร้างและแก้ไข) — controller รับ role_id จากตาราง roles
 | $current = ไอดีบทบาทปัจจุบัน (null = บทบาทไม่มีในตาราง roles → คงบทบาทเดิมไว้ได้)
 | เฉพาะ Super Admin เท่านั้นที่กำหนดบทบาทอื่นนอกจากผู้ใช้ทั่วไปได้ (controller ตรวจซ้ำ)
 | แอดมินธรรมดา: หน้าแก้ไขล็อกทั้งช่อง ($locked) · หน้าสร้างเลือกได้เฉพาะ "ผู้ใช้ทั่วไป"
 | super_admin เลือกไม่ได้เสมอ: สิทธิ์สูงสุดจริงมาจากธงในบัญชี ไม่ใช่บทบาท
 --}}
@php
    $picked = (string) old('role_id', $current ?? '');
    $access = $roles->mapWithKeys(fn ($r) => [(string) $r->id => $r->accessSummary()]);
@endphp
<div x-data="{ role: @js($picked), access: @js($access) }">
    <label for="role_id" class="tr-label">บทบาท <span class="req">*</span></label>
    <select id="role_id" name="role_id" class="tr-select" x-model="role" @if($locked ?? false) disabled @endif @if($keepLabel ?? null) @else required @endif @error('role_id') aria-invalid="true" @enderror>
        @if($keepLabel ?? null)
            <option value="">คงบทบาทเดิม ({{ $keepLabel }})</option>
        @else
            <option value="">-- เลือกบทบาท --</option>
        @endif
        @foreach($roles as $role)
            <option value="{{ $role->id }}" @selected($picked === (string) $role->id)
                    @disabled(! ($locked ?? false) && $picked !== (string) $role->id && ($role->name === 'super_admin' || ($role->name !== 'user' && ! auth()->user()->is_super_admin)))>{{ $role->display_name }}</option>
        @endforeach
    </select>
    @if($locked ?? false)
        {{-- ช่องที่ disabled ไม่ถูกส่ง จึงแนบค่าเดิมไว้ --}}
        <input type="hidden" name="role_id" value="{{ $current }}">
    @endif
    <p class="tr-help" x-show="access[role]" x-cloak>เข้าใช้งานได้: <span x-text="access[role]"></span></p>
    <p class="tr-help">{{ ($locked ?? false) || ! auth()->user()->is_super_admin ? 'บทบาทอื่นนอกจาก "ผู้ใช้ทั่วไป" กำหนดได้เฉพาะ Super Admin' : 'นักธุรกิจ ร้านตลาดไทยพร้อม และไรเดอร์ ไม่ต้องเปลี่ยนบทบาท ระบบดูจากการสมัครของแต่ละอย่าง' }}</p>
    @error('role_id')<p class="tr-error">{{ $message }}</p>@enderror
</div>
