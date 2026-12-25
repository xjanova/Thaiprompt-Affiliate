{{--
    ฟอร์มแบน/ปลดแบนผู้ใช้รายบทบาท
    ตัวแปร: banUserId, banRole, banName, isBanned, banReason (ค่าเริ่มของช่องเหตุผล)
--}}
<section class="tr-card p-4 md:p-6">
    <h2 class="mb-1 text-lg font-bold text-tr-ink"><i class="fas fa-ban mr-2 text-tr-danger" aria-hidden="true"></i>แบน{{ \App\Services\Moderation\PartyCatalog::roleLabel($banRole) }}</h2>
    <p class="mb-3 text-xs text-tr-muted">
        {{ $banName ?? 'ผู้ใช้' }} (ID {{ $banUserId }}) ·
        @if($banRole === 'rider') ระงับบัญชีไรเดอร์ + คืนงานค้างเข้าคิว + ไม่ถูกจับคู่งาน
        @elseif($banRole === 'store') ผู้ซื้อสั่งของจากร้านนี้ไม่ได้
        @else สั่งซื้อไม่ได้ทั้งร้านค้าและตลาดไทยพร้อม @endif
    </p>

    @if($isBanned)
        <form method="POST" action="{{ route('admin.moderation.bans.lift') }}"
              data-confirm="ยืนยันปลดแบน?" data-confirm-ok="ปลดแบน" data-once>
            @csrf
            <input type="hidden" name="user_id" value="{{ $banUserId }}">
            <input type="hidden" name="role" value="{{ $banRole }}">
            <p class="mb-3 rounded-lg p-2 text-sm font-semibold text-tr-danger bg-tr-danger-soft">ถูกแบนอยู่</p>
            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-unlock" aria-hidden="true"></i> ปลดแบน</button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.moderation.bans.store') }}" class="space-y-3"
              data-confirm="ยืนยันแบน{{ \App\Services\Moderation\PartyCatalog::roleLabel($banRole) }}คนนี้?" data-confirm-ok="แบน" data-confirm-tone="danger" data-once>
            @csrf
            <input type="hidden" name="user_id" value="{{ $banUserId }}">
            <input type="hidden" name="role" value="{{ $banRole }}">
            <div>
                <label class="mb-1 block text-sm text-tr-muted" for="ban-reason-{{ $banRole }}-{{ $banUserId }}">เหตุผล</label>
                <input id="ban-reason-{{ $banRole }}-{{ $banUserId }}" type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason', $banReason ?? '') }}"
                       class="tr-input">
            </div>
            <div>
                <label class="mb-1 block text-sm text-tr-muted" for="ban-days-{{ $banRole }}-{{ $banUserId }}">จำนวนวัน (เว้นว่าง = ถาวร)</label>
                <input id="ban-days-{{ $banRole }}-{{ $banUserId }}" type="number" name="days" min="1" max="3650" value="{{ old('days') }}"
                       class="tr-input">
            </div>
            <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> แบน</button>
        </form>
    @endif
</section>
