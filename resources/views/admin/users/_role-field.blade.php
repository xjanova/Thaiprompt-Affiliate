{{--
 | ช่องเลือกบทบาท (ใช้ทั้งสร้างและแก้ไข) — controller รับ role_id จากตาราง roles
 | $current = role_id ปัจจุบัน (null = ยังไม่ผูกกับตาราง roles → คงบทบาทเดิมไว้ได้)
 | เฉพาะ Super Admin เท่านั้นที่กำหนดบทบาทอื่นนอกจากผู้ใช้ทั่วไปได้ (controller ตรวจซ้ำ)
 | แอดมินธรรมดา: หน้าแก้ไขล็อกทั้งช่อง ($locked) · หน้าสร้างเลือกได้เฉพาะ "ผู้ใช้ทั่วไป"
 --}}
<div>
    <label for="role_id" class="tr-label">บทบาท <span class="req">*</span></label>
    <select id="role_id" name="role_id" class="tr-select" @if($locked ?? false) disabled @endif @if($keepLabel ?? null) @else required @endif @error('role_id') aria-invalid="true" @enderror>
        @if($keepLabel ?? null)
            <option value="">คงบทบาทเดิม ({{ $keepLabel }})</option>
        @else
            <option value="">-- เลือกบทบาท --</option>
        @endif
        @foreach($roles as $role)
            <option value="{{ $role->id }}" @selected((string) old('role_id', $current ?? '') === (string) $role->id)
                    @disabled(! ($locked ?? false) && $role->name !== 'user' && ! auth()->user()->is_super_admin)>{{ $role->display_name }}</option>
        @endforeach
    </select>
    @if($locked ?? false)
        {{-- ช่องที่ disabled ไม่ถูกส่ง จึงแนบค่าเดิมไว้ --}}
        <input type="hidden" name="role_id" value="{{ $current }}">
    @endif
    <p class="tr-help">การกำหนดบทบาทอื่นนอกจาก "ผู้ใช้ทั่วไป" ทำได้เฉพาะ Super Admin</p>
    @error('role_id')<p class="tr-error">{{ $message }}</p>@enderror
</div>
