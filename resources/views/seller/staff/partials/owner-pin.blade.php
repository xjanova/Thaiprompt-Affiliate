{{--
 | ช่อง PIN กระเป๋าเงินของเจ้าของร้าน — ยืนยันก่อนเปลี่ยนว่าใครใช้เครื่องขายได้
 | ตัวแปร: $ownerConfirm (จาก PosCurrentStaffService::staffEditConfirm), $id, $required
 --}}
<div class="tp-card" style="display:flex; flex-direction:column; gap:8px;" data-tour="shop.staff-form.owner-pin">
    <label for="{{ $id }}" style="font-size:12.5px; font-weight:700;">🔐 PIN กระเป๋าเงินของเจ้าของร้าน</label>
    @if($ownerConfirm['pin'])
        <input id="{{ $id }}" type="password" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" @required($required)
               class="tp-input tp-num" style="max-width:240px;">
        <div style="font-size:12px; color:var(--ink2);">{{ $required ? $ownerConfirm['note'] : 'ใส่เมื่อแก้ PIN สิทธิ์ หรือสถานะของพนักงาน แก้ข้อมูลอื่นไม่ต้องใส่' }}</div>
    @else
        <div style="font-size:12.5px; color:var(--ink2);">{{ $ownerConfirm['note'] }}</div>
    @endif
</div>
