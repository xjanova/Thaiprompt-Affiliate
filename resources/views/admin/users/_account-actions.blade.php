{{-- ระงับ/ลบ ในเมนู ⋯ (ใช้ร่วมหน้ารายชื่อและหน้ารายละเอียด): ซ่อนกับตัวเอง super admin และทีมงานที่ผู้ดูไม่มีสิทธิ์ --}}
@if(! $u->is_super_admin && Gate::allows('delete', $u))
    {{-- 🔒 ระงับ (ย้อนกลับได้ — เด้งออกจากแอป/เว็บทันที) / ยกเลิกระงับ --}}
    @if($u->blocked_at)
        <form action="{{ route('admin.users.unsuspend', $u) }}" method="POST" class="inline" data-confirm="ยกเลิกการระงับบัญชีนี้?">
            @csrf
            <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" title="ยกเลิกระงับ"><i class="fas fa-unlock"></i><span>ยกเลิกระงับ</span></button>
        </form>
    @else
        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="ระงับ"
                @click="sel = @js(['suspendUrl' => route('admin.users.suspend', $u), 'name' => $u->name])"><i class="fas fa-ban"></i><span>ระงับ</span></button>
    @endif
    {{-- 🗑️ ลบ = ปกปิดข้อมูลส่วนบุคคล + soft delete (ไม่ลบประวัติออเดอร์/การเงิน) บล็อกถ้ายังมีเงิน/ออเดอร์ค้าง --}}
    <form action="{{ route('admin.users.destroy', $u) }}" method="POST" class="inline"
          data-confirm="ลบบัญชีนี้? ข้อมูลส่วนบุคคลจะถูกปกปิดถาวร (ประวัติออเดอร์/การเงินยังเก็บไว้) — หากแค่ต้องการหยุดการใช้งาน ให้ใช้ปุ่มระงับ"
          data-confirm-title="ลบบัญชี" data-confirm-ok="ลบบัญชี" data-confirm-tone="danger">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger" title="ลบ"><i class="fas fa-trash"></i><span>ลบ</span></button>
    </form>
@endif
