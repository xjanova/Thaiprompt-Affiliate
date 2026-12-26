@extends('layouts.admin-royal')

@section('title', 'บิลลอย')

@section('content')
{{-- บิลที่รับเงินแล้วแต่ยังจับคู่กับผู้ใช้ไม่ได้ — แอดมินจับคู่เองรายบิล --}}
<x-royal.page-header title="บิลลอย" icon="fa-link-slash" sub="รับเงินแล้ว แต่ยังไม่รู้ว่าเป็นของใคร"
    :back="route('admin.fortune.bills.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'บิลลอยทั้งหมด', 'value' => number_format($stats['total_count']), 'unit' => 'รายการ', 'icon' => 'fa-layer-group'],
        ['label' => 'ยอดรอจับคู่', 'value' => '฿'.number_format($stats['total_amount'], 2), 'icon' => 'fa-coins', 'tone' => 'warning'],
        ['label' => 'ใหม่วันนี้', 'value' => number_format($stats['today_count']), 'unit' => 'รายการ', 'icon' => 'fa-calendar-day'],
        ['label' => 'ยอดเข้าวันนี้', 'value' => '฿'.number_format($stats['today_amount'], 2), 'icon' => 'fa-sack-dollar'],
    ]" />

    <x-royal.alert title="บิลลอยเกิดจากอะไร">
        ได้ SMS แจ้งโอนเงิน แต่จับคู่กับผู้ใช้ที่รอชำระไม่ได้ เช่น โอนผิดจำนวน โอนก่อนสร้างคำสั่งซื้อ หรือ SMS มาช้ากว่าที่ผู้ใช้รอ
        <span class="block tr-hint">ก่อนจับคู่: เทียบชื่อผู้โอนกับชื่อ Facebook และยอดกับราคาที่ตั้งไว้ (เช่น 49.xx บาท) ไม่แน่ใจให้ถามลูกค้าทาง Messenger · ถ้าหาเจ้าของไม่พบ ควรเก็บข้อมูลไว้อย่างน้อย 30 วัน</span>
    </x-royal.alert>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.billing.floating-bills')" search="search" placeholder="ค้นหาผู้โอน ธนาคาร หรือชื่อ Facebook" />

        @if($floatingBills->isEmpty())
            <x-royal.empty
                :title="request('search') ? 'ไม่พบบิลที่ค้นหา' : 'ไม่มีบิลลอย'"
                :text="request('search') ? 'ลองคำค้นอื่น หรือกดล้างตัวกรอง' : 'ระบบจับคู่การชำระเงินได้ครบทุกรายการ'" />
        @else
            <div class="overflow-x-auto">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>วันที่ชำระ</th>
                            <th>ผู้โอน</th>
                            <th class="text-right">จำนวนเงิน</th>
                            <th>ข้อมูล Facebook</th>
                            <th>จับคู่กับผู้ใช้</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($floatingBills as $bill)
                            <tr>
                                <td data-label="วันที่ชำระ">
                                    <span>
                                        {{ $bill->paid_at?->format('d/m/Y') ?? '-' }}
                                        <span class="sub">{{ $bill->paid_at ? $bill->paid_at->format('H:i:s').' น.' : '' }}</span>
                                    </span>
                                </td>
                                <td data-label="ผู้โอน">
                                    <span>
                                        <strong>{{ $bill->sender_info ?? 'ไม่ระบุ' }}</strong>
                                        <span class="sub">{{ $bill->sender_bank ?? '-' }}@if($bill->smsNotification) · SMS ID: {{ $bill->sms_notification_id }}@endif</span>
                                    </span>
                                </td>
                                <td data-label="จำนวนเงิน" class="text-right tabular-nums"><strong>฿{{ number_format($bill->amount_paid, 2) }}</strong></td>
                                <td data-label="ข้อมูล Facebook">
                                    <span>
                                        @if($bill->facebook_user_name)
                                            <strong>{{ $bill->facebook_user_name }}</strong>
                                            <span class="sub">{{ $bill->facebook_user_id }}</span>
                                        @else
                                            <span class="tr-hint">ไม่มีข้อมูล</span>
                                        @endif
                                    </span>
                                </td>
                                <td data-label="จับคู่กับผู้ใช้">
                                    <form action="{{ route('admin.fortune.billing.assign', $bill) }}" method="POST"
                                          class="flex flex-wrap items-center gap-2"
                                          data-confirm="จับคู่บิลนี้กับผู้ใช้ที่เลือก? จับคู่แล้วบิลจะออกจากรายการบิลลอย"
                                          data-confirm-ok="จับคู่" data-confirm-amount="฿{{ number_format($bill->amount_paid, 2) }}">
                                        @csrf
                                        <div class="w-60 max-w-full" x-data="billUserPicker" @click.outside="open = false" @keydown.escape.stop="open = false">
                                            <input type="hidden" name="user_id" :value="picked?.id">
                                            <input type="text" x-model="q" required autocomplete="off" class="tr-input"
                                                   placeholder="พิมพ์ชื่อ อีเมล หรือรหัส" aria-label="ค้นหาผู้ใช้สำหรับบิลนี้"
                                                   @input.debounce.300ms="search()" @focus="open = rows.length > 0"
                                                   x-effect="$el.setCustomValidity(picked ? '' : 'เลือกผู้ใช้จากรายการที่ค้นพบ')">
                                            <div x-show="open" x-cloak class="mt-1 max-h-56 overflow-y-auto rounded-lg border border-tr-border bg-tr-surface">
                                                <template x-for="u in rows" :key="u.id">
                                                    <button type="button" class="block w-full px-3 py-2 text-left hover:bg-tr-sunken" @click="pick(u)">
                                                        <span class="block font-semibold" x-text="u.name"></span>
                                                        <span class="block text-xs text-tr-muted" x-text="[u.member_number, u.email].filter(Boolean).join(' · ')"></span>
                                                    </button>
                                                </template>
                                                <p x-show="!rows.length" class="px-3 py-2 text-sm text-tr-muted" x-text="failed ? 'ค้นหาไม่สำเร็จ ลองใหม่อีกครั้ง' : 'ไม่พบผู้ใช้'"></p>
                                            </div>
                                        </div>
                                        <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm">
                                            <i class="fas fa-user-check" aria-hidden="true"></i> จับคู่
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{ $floatingBills->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection

@push('scripts')
<script>
// ค้นหาผู้ใช้ฝั่งเซิร์ฟเวอร์ — เดิมโหลดมาแค่ 500 ชื่อแรก สมาชิกที่เหลือเลือกไม่ได้
document.addEventListener('alpine:init', () => Alpine.data('billUserPicker', () => ({
    q: '', rows: [], picked: null, open: false, failed: false, turn: 0,
    async search() {
        this.picked = null;
        const turn = ++this.turn, q = this.q.trim();
        if (q.length < 2) { this.rows = []; this.open = false; return; }
        let rows = [], failed = false;
        try {
            const res = await fetch(@js(route('admin.fortune.billing.search-users')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error(res.status);
            rows = await res.json();
        } catch (e) { failed = true; }
        if (turn !== this.turn) return;
        this.rows = rows; this.failed = failed; this.open = true;
    },
    pick(u) { this.turn++; this.picked = u; this.q = u.name; this.open = false; },
})));
</script>
@endpush
