{{--
    ฟอร์มแบน/ปลดแบนผู้ใช้รายบทบาท
    ตัวแปร: banUserId, banRole, banName, isBanned, banReason (ค่าเริ่มของช่องเหตุผล)
--}}
<section class="rounded-xl p-6 bg-tr-surface" x-data="{ busy: false }">
    <h2 class="mb-1 text-lg font-bold text-tr-ink">⛔ แบน{{ \App\Services\Moderation\PartyCatalog::roleLabel($banRole) }}</h2>
    <p class="mb-3 text-xs text-tr-muted">
        {{ $banName ?? 'ผู้ใช้' }} (ID {{ $banUserId }}) ·
        @if($banRole === 'rider') ระงับบัญชีไรเดอร์ + คืนงานค้างเข้าคิว + ไม่ถูกจับคู่งาน
        @elseif($banRole === 'store') ผู้ซื้อสั่งของจากร้านนี้ไม่ได้
        @else สั่งซื้อไม่ได้ทั้งร้านค้าและตลาดสด @endif
    </p>

    @if($isBanned)
        <form method="POST" action="{{ route('admin.moderation.bans.lift') }}"
              @submit="if (busy || ! confirm('ยืนยันปลดแบน?')) { $event.preventDefault(); return; } busy = true">
            @csrf
            <input type="hidden" name="user_id" value="{{ $banUserId }}">
            <input type="hidden" name="role" value="{{ $banRole }}">
            <p class="mb-3 rounded-lg p-2 text-sm font-semibold text-tr-danger bg-tr-danger-soft">ถูกแบนอยู่</p>
            <button type="submit" :disabled="busy" class="min-h-[44px] w-full rounded-lg px-4 py-2 font-semibold text-white hover:opacity-90 disabled:opacity-60 bg-tr-success-fill">ปลดแบน</button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.moderation.bans.store') }}" class="space-y-3"
              @submit="if (busy || ! confirm('ยืนยันแบน{{ \App\Services\Moderation\PartyCatalog::roleLabel($banRole) }}คนนี้?')) { $event.preventDefault(); return; } busy = true">
            @csrf
            <input type="hidden" name="user_id" value="{{ $banUserId }}">
            <input type="hidden" name="role" value="{{ $banRole }}">
            <div>
                <label class="mb-1 block text-sm text-tr-muted" for="ban-reason-{{ $banRole }}-{{ $banUserId }}">เหตุผล</label>
                <input id="ban-reason-{{ $banRole }}-{{ $banUserId }}" type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason', $banReason ?? '') }}"
                       class="w-full rounded-lg border-tr-field">
            </div>
            <div>
                <label class="mb-1 block text-sm text-tr-muted" for="ban-days-{{ $banRole }}-{{ $banUserId }}">จำนวนวัน (เว้นว่าง = ถาวร)</label>
                <input id="ban-days-{{ $banRole }}-{{ $banUserId }}" type="number" name="days" min="1" max="3650" value="{{ old('days') }}"
                       class="w-full rounded-lg border-tr-field">
            </div>
            <button type="submit" :disabled="busy" class="min-h-[44px] w-full rounded-lg px-4 py-2 font-semibold text-white disabled:opacity-60 bg-tr-danger-fill">แบน</button>
        </form>
    @endif
</section>
