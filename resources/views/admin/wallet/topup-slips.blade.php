@extends('layouts.admin-royal')

@section('title', 'สลิปเติมเงินรอตรวจ')

@use('App\Support\Wallet\TopupSlips')
@php
    // ป้ายผลตรวจ SlipOK ล่าสุดของแต่ละบิล [ข้อความ, โทนสี, ไอคอน]
    $decisionLabel = [
        'review' => ['รอแอดมิน', 'warning', 'fa-clock'],
        'duplicate' => ['สลิปถูกใช้แล้ว', 'danger', 'fa-triangle-exclamation'],
        'approved' => ['ผ่าน (เติมแล้ว)', 'success', 'fa-circle-check'],
    ];
    $tabs = [
        ['label' => 'รอตรวจ', 'icon' => 'fa-clock', 'href' => route('admin.wallet-topup-slips.index'), 'active' => $tab === 'pending', 'count' => $pending->total(), 'hot' => true],
        ['label' => 'โอนเกินยอด', 'icon' => 'fa-scale-unbalanced', 'href' => route('admin.wallet-topup-slips.index', ['tab' => 'overpaid']), 'active' => $tab === 'overpaid', 'count' => $overpaid->count(), 'hot' => true],
        ['label' => 'ปิดไปล่าสุด', 'icon' => 'fa-clock-rotate-left', 'href' => route('admin.wallet-topup-slips.index', ['tab' => 'recent']), 'active' => $tab === 'recent'],
    ];
@endphp

@section('content')
{{-- 🧾 คิวสลิปเติมเงิน (โอนธนาคาร + แนบสลิป) ที่ SlipOK ตัดสินเองไม่ได้ — อนุมัติ/ปฏิเสธ/ตรวจซ้ำ --}}
<x-royal.page-header title="สลิปเติมเงินรอตรวจ" icon="fa-receipt"
                     sub="ลูกค้าโอนเข้าบัญชีบริษัทแล้วแนบสลิป — ระบบตรวจด้วย SlipOK ก่อน ผ่านครบเติมเงินเอง รายการที่เหลืออยู่ในหน้านี้">
    @if(Route::has('admin.payment-bank-accounts.index'))
        <a href="{{ route('admin.payment-bank-accounts.index') }}" class="tr-btn"><i class="fas fa-building-columns" aria-hidden="true"></i> บัญชีธนาคาร</a>
    @endif
    @if(Route::has('admin.wallet-settings.index'))
        <a href="{{ route('admin.wallet-settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่ากระเป๋าเงิน</a>
    @endif
</x-royal.page-header>

{{-- กดอะไรในแผงรายละเอียด = จำรายการไว้ใน ?open= เพื่อให้ตรวจซ้ำ/ฟอร์มผิดแล้วกลับมาที่รายการเดิม --}}
<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    {{-- สถานะระบบ --}}
    @if(! $companyAccount)
        <x-royal.alert tone="danger" title="ยังไม่ได้ตั้งบัญชีรับโอนของบริษัท" role="alert">
            ลูกค้าจะไม่เห็นช่องทางโอนธนาคารจนกว่าจะเพิ่มบัญชีที่เปิดใช้งาน (มีเลขบัญชีและชื่อบัญชี) ในหน้า "บัญชีธนาคาร"@if($bankTransferOn) — ตอนนี้เปิดสวิตช์โอนธนาคารไว้แล้ว@endif
        </x-royal.alert>
    @endif

    <x-royal.stats :items="[
        ['label' => 'รอตรวจ', 'value' => number_format($pending->total()), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'ยอดที่แจ้งรวม', 'value' => '฿'.number_format($pendingSum, 2), 'icon' => 'fa-coins'],
        ['label' => 'ช่องทางโอนธนาคาร', 'value' => $bankTransferOn ? 'เปิดให้ลูกค้าใช้' : 'ปิดอยู่', 'icon' => 'fa-building-columns', 'tone' => $bankTransferOn ? 'success' : 'warning'],
        ['label' => 'อนุมัติอัตโนมัติ (SlipOK)', 'value' => $autoApproveOn ? 'เปิด' : 'ปิด', 'note' => $autoApproveOn ? '' : 'ทุกสลิปรอแอดมิน', 'icon' => $autoApproveOn ? 'fa-circle-check' : 'fa-triangle-exclamation', 'tone' => $autoApproveOn ? 'success' : 'warning'],
    ]" />

    @if($companyAccount)
        <p class="tr-hint m-0 break-words"><i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i> บัญชีรับโอนที่ลูกค้าเห็น: <b>{{ $companyAccount['bank_name'] }}</b> · <span class="tr-num">{{ $companyAccount['account_number'] }}</span> · {{ $companyAccount['account_name'] }}</p>
    @endif

    @if($tab === 'pending' && $pending->isNotEmpty())
        <x-royal.desk :ids="$pending->pluck('id')" title="ตรวจสลิป" icon="fa-receipt">
            <section class="tr-card">
                <x-royal.tabs label="คิวสลิปเติมเงิน" :items="$tabs" />
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>รหัส / ลูกค้า</th><th class="num">ยอดที่แจ้ง</th><th>ผลตรวจ</th><th>ส่งเมื่อ</th></tr></thead>
                        <tbody>
                            @foreach($pending as $txn)
                                @php
                                    $check = (array) data_get($txn->metadata, 'slip_check', []);
                                    [$dLabel, $dTone, $dIcon] = $decisionLabel[$check['decision'] ?? ''] ?? ['ยังไม่ได้ตรวจ', 'neutral', 'fa-circle'];
                                    $slipCount = count(TopupSlips::all($txn->metadata));
                                @endphp
                                <tr data-row="{{ $txn->id }}">
                                    <td data-label="รหัส / ลูกค้า"><span><button type="button" class="tr-rowlink break-all" data-open="{{ $txn->id }}">{{ $txn->transaction_id }}</button><span class="sub">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</span></span></td>
                                    <td data-label="ยอดที่แจ้ง" class="num"><b>฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</b></td>
                                    <td data-label="ผลตรวจ"><span><x-royal.status :tone="$dTone" :icon="$dIcon" :label="$dLabel" />@if($slipCount > 1)<span class="sub font-bold">แนบสลิป {{ $slipCount }} ใบ</span>@endif</span></td>
                                    <td data-label="ส่งเมื่อ" class="whitespace-nowrap"><span>{{ $txn->created_at->format('d/m/Y') }}<span class="sub">{{ $txn->created_at->format('H:i') }} น.</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <div class="mt-4">{{ $pending->links('components.royal.pagination') }}</div>

            <x-slot:panel>
                @foreach($pending as $txn)
                    @php
                        $slips = TopupSlips::all($txn->metadata);
                        $slipCount = count($slips);
                        $check = (array) data_get($txn->metadata, 'slip_check', []);
                        $requested = (float) data_get($txn->metadata, 'original_amount', $txn->amount);
                        $creditCap = TopupSlips::creditCap($txn->metadata, $requested);
                        [$dLabel, $dTone, $dIcon] = $decisionLabel[$check['decision'] ?? ''] ?? ['ยังไม่ได้ตรวจ', 'neutral', 'fa-circle'];
                    @endphp
                    {{-- open(): x-show แสดงช่องกรอกช้ากว่า $nextTick — ต้องรอให้ขึ้นก่อนจึงเลื่อนไปหาและโฟกัสได้ --}}
                    <div data-detail="{{ $txn->id }}" hidden x-data="{ mode: '', credit: '', open(mode, el) { this.mode = mode; setTimeout(() => { el.scrollIntoView({ block: 'center' }); el.focus({ preventScroll: true }); }, 50); } }">
                        <div class="tr-desk-b space-y-4">
                            <div class="flex items-center justify-between gap-3">
                                <b class="tr-code">{{ $txn->transaction_id }}</b>
                                <x-royal.status :tone="$dTone" :icon="$dIcon" :label="$dLabel" />
                            </div>

                            <div class="tr-total">
                                <span class="text-tr-muted">ยอดที่แจ้ง</span>
                                <b>฿{{ number_format($requested, 2) }}</b>
                            </div>

                            {{-- ยอดที่จะเติม (เปิดเมื่อกดอนุมัติ) — ยอดบนหน้าต่างยืนยันตามช่องนี้ (ว่าง = ยอดที่แจ้ง) --}}
                            <form id="approve-{{ $txn->id }}" method="POST" action="{{ route('admin.wallet-topup-slips.approve', $txn->id) }}" x-show="mode === 'approve'" x-cloak
                                  class="space-y-2 rounded-xl border border-tr-success p-3"
                                  data-confirm="ยืนยันเติมเงินเข้ากระเป๋าลูกค้า?"
                                  data-confirm-amount="฿{{ number_format($requested, 2) }}"
                                  :data-confirm-amount="'฿' + Number(credit || {{ round($requested, 2) }}).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })">
                                @csrf
                                <input type="hidden" name="slips_seen" value="{{ $slipCount }}">
                                <label class="tr-label" for="credit-{{ $txn->id }}">ยอดที่จะเติม (ว่าง = ยอดที่แจ้ง ฿{{ number_format($requested, 2) }})</label>
                                <div class="tr-affix"><span>฿</span><input id="credit-{{ $txn->id }}" type="number" name="credit_amount" step="0.01" min="1" inputmode="decimal" x-model="credit" x-ref="credit"
                                       placeholder="{{ number_format($requested, 2, '.', '') }}" class="tr-input tr-num"></div>
                                @if($slipCount > 1)
                                    <p class="tr-hint m-0">บิลนี้มีสลิป {{ $slipCount }} ใบ ตรวจเงินเข้าบัญชีทุกใบก่อน แล้วใส่ยอดรวมที่เข้าจริง · เติมได้ไม่เกิน ฿{{ number_format($creditCap, 2) }}</p>
                                @endif
                            </form>

                            <form id="reject-{{ $txn->id }}" method="POST" action="{{ route('admin.wallet-topup-slips.reject', $txn->id) }}" x-show="mode === 'reject'" x-cloak
                                  class="space-y-2 rounded-xl border border-tr-danger p-3" data-once>
                                @csrf
                                <input type="hidden" name="slips_seen" value="{{ $slipCount }}">
                                <label class="tr-label" for="reason-{{ $txn->id }}">เหตุผล (ลูกค้าเห็นข้อความนี้)</label>
                                <textarea id="reason-{{ $txn->id }}" name="reason" rows="3" required minlength="3" maxlength="500" x-ref="reason" placeholder="เช่น ไม่พบยอดเข้าบัญชีบริษัท" class="tr-textarea"></textarea>
                            </form>

                            @if($slipCount > 1)
                                <x-royal.alert tone="warning" title="ลูกค้าแนบสลิป {{ $slipCount }} ใบ">
                                    อาจเป็นการโอนคนละครั้ง หรือรูปของการโอนครั้งเดียวกัน ดูยอด เวลา และเลขอ้างอิงให้ครบทุกใบก่อนกำหนดยอดที่เติม
                                </x-royal.alert>
                            @endif

                            <dl class="tr-dl">
                                <div><dt>ลูกค้า</dt><dd><a href="{{ route('admin.wallet.member', $txn->user_id) }}" class="tr-link">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</a><span class="block tr-hint">{{ $txn->user->email ?? '' }}</span></dd></div>
                                <div><dt>ส่งเมื่อ</dt><dd>{{ $txn->created_at->format('d/m/Y H:i') }} <span class="text-tr-muted">({{ $txn->created_at->diffForHumans() }})</span></dd></div>
                                @if(! empty(data_get($txn->metadata, 'note')))<div><dt>หมายเหตุลูกค้า</dt><dd>{{ data_get($txn->metadata, 'note') }}</dd></div>@endif
                            </dl>

                            {{-- สลิปทุกใบ ใหม่สุดก่อน — แต่ละใบมีรูป ผลตรวจ และปุ่มตรวจซ้ำของตัวเอง --}}
                            @foreach(array_reverse($slips) as $slip)
                                @php
                                    $slipUrl = route('admin.wallet-topup-slips.slip', [$txn->id, $slip['no']]);
                                    $slipCheck = $slip['check'];
                                    $slipAmount = TopupSlips::amount($slip);
                                @endphp
                                <section class="space-y-3 {{ $slipCount > 1 ? 'rounded-xl border border-tr-border p-3' : '' }}" aria-label="สลิปใบที่ {{ $slip['no'] }}">
                                    @if($slipCount > 1)
                                        <div class="flex items-center justify-between gap-3">
                                            <b>สลิปใบที่ {{ $slip['no'] }} จาก {{ $slipCount }}</b>
                                            @if($slip['latest'])<x-royal.status tone="info" icon="fa-clock" label="ล่าสุด" />@endif
                                        </div>
                                    @endif
                                    <div>
                                        <button type="button" class="block w-full min-h-[120px] rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" @click="$dispatch('desk-zoom', @js($slipUrl))" aria-label="ขยายรูปสลิปใบที่ {{ $slip['no'] }}">
                                            <img src="{{ $slipUrl }}" alt="สลิปใบที่ {{ $slip['no'] }} ของ {{ $txn->transaction_id }}" loading="lazy" class="w-full object-contain" style="max-height:460px;">
                                        </button>
                                        <a href="{{ $slipUrl }}" target="_blank" rel="noopener" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดรูปเต็ม</a>
                                    </div>

                                    <x-royal.alert>
                                        <strong>ผลตรวจ SlipOK:</strong> {{ $slipCheck['reason'] ?? 'ยังไม่มีผลตรวจ (ระบบอาจยังตรวจไม่เสร็จ หรือหยุดกลางทาง — กด "ตรวจซ้ำ")' }}
                                        @if(! empty($slipCheck['checked_at']))<span class="block tr-hint">ตรวจเมื่อ {{ \Illuminate\Support\Carbon::parse($slipCheck['checked_at'])->format('d/m/Y H:i') }}</span>@endif
                                    </x-royal.alert>

                                    <dl class="tr-dl">
                                        @if($slipAmount !== null)
                                            <div><dt>ยอดในสลิป</dt><dd class="tr-num font-bold {{ abs($slipAmount - $requested) >= 0.01 ? 'text-tr-danger' : '' }}">฿{{ number_format($slipAmount, 2) }}</dd></div>
                                        @endif
                                        @if(! empty($slipCheck['sender_name']))<div><dt>ผู้โอน</dt><dd>{{ $slipCheck['sender_name'] }}</dd></div>@endif
                                        @if(! empty($slipCheck['receiver_account']))<div><dt>บัญชีปลายทาง</dt><dd class="tr-num">{{ $slipCheck['receiver_account'] }} {{ $slipCheck['receiver_name'] ?? '' }}</dd></div>@endif
                                        @if(TopupSlips::ref($slip) !== '')<div><dt>เลขอ้างอิง</dt><dd class="tr-code break-all">{{ TopupSlips::ref($slip) }}</dd></div>@endif
                                        @if(! empty($slipCheck['trans_timestamp']))<div><dt>เวลาในสลิป</dt><dd>{{ \Illuminate\Support\Carbon::parse($slipCheck['trans_timestamp'])->setTimezone('Asia/Bangkok')->format('d/m/Y H:i') }}</dd></div>@endif
                                        @if($slip['attached_at'])<div><dt>แนบเมื่อ</dt><dd>{{ \Illuminate\Support\Carbon::parse($slip['attached_at'])->setTimezone('Asia/Bangkok')->format('d/m/Y H:i') }}</dd></div>@endif
                                    </dl>

                                    <form method="POST" action="{{ route('admin.wallet-topup-slips.recheck', $txn->id) }}" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false" data-once>
                                        @csrf
                                        <input type="hidden" name="slip" value="{{ $slip['no'] }}">
                                        <button type="submit" :disabled="busy" class="tr-btn tr-btn-block">
                                            <i class="fas fa-rotate" aria-hidden="true"></i>
                                            <span x-text="busy ? 'กำลังตรวจกับ SlipOK…' : 'ตรวจซ้ำด้วย SlipOK'">ตรวจซ้ำด้วย SlipOK</span>
                                        </button>
                                    </form>
                                </section>
                            @endforeach
                        </div>
                        <div class="tr-desk-f" x-show="mode === ''">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="open('reject', $refs.reason)"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                            <button type="button" class="tr-btn tr-btn-success" @click="open('approve', $refs.credit)"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ (เติมเงิน)</button>
                        </div>
                        <div class="tr-desk-f" x-show="mode === 'approve'" x-cloak>
                            <button type="button" class="tr-btn" @click="mode = ''">ยกเลิก</button>
                            <button type="submit" form="approve-{{ $txn->id }}" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันอนุมัติ</button>
                        </div>
                        <div class="tr-desk-f" x-show="mode === 'reject'" x-cloak>
                            <button type="button" class="tr-btn" @click="mode = ''">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $txn->id }}" class="tr-btn tr-btn-danger">ยืนยันปฏิเสธ</button>
                        </div>
                    </div>
                @endforeach
            </x-slot:panel>
        </x-royal.desk>
        @include('admin.partials.desk-zoom')
    @else
        <section class="tr-card">
            <x-royal.tabs label="คิวสลิปเติมเงิน" :items="$tabs" />

            @if($tab === 'pending')
                <x-royal.empty icon="fa-circle-check" title="ไม่มีสลิปรอตรวจ" />
            @elseif($tab === 'overpaid')
                {{-- โอนเกินยอด --}}
                @if($overpaid->isEmpty())
                    <x-royal.empty icon="fa-circle-check" title="ไม่มียอดโอนเกินรอจัดการ" />
                @else
                    <p class="text-tr-muted px-4 md:px-[22px] my-3">เติมเงินตามบิลไปแล้ว แต่ยังมียอดเกินหรือสลิปใบอื่นในบิลเดียวกัน ตรวจเงินเข้าบัญชีก่อน แล้วเติมเพิ่ม (หน้าจัดการกระเป๋า) หรือคืนเงิน จากนั้นกดบันทึก</p>
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead>
                                <tr><th>รหัส / ลูกค้า</th><th class="num">เติมแล้ว</th><th class="num">ยอดในสลิป</th><th class="num">ส่วนเกิน</th><th class="act">จัดการ</th></tr>
                            </thead>
                            <tbody>
                                @foreach($overpaid as $txn)
                                    @php
                                        $otherSlips = (int) data_get($txn->metadata, 'overpay.other_slips', 0);
                                        $overAmount = (float) data_get($txn->metadata, 'overpay.amount', 0);
                                        $slips = TopupSlips::all($txn->metadata);
                                    @endphp
                                    <tr>
                                        <td data-label="รหัส / ลูกค้า"><span><span class="tr-code">{{ $txn->transaction_id }}</span><span class="sub">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</span></span></td>
                                        <td data-label="เติมแล้ว" class="num">฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</td>
                                        <td data-label="ยอดในสลิป" class="num"><span>
                                            @foreach($slips as $slip)
                                                <a class="tr-link whitespace-nowrap" href="{{ route('admin.wallet-topup-slips.slip', [$txn->id, $slip['no']]) }}" target="_blank" rel="noopener">@if(count($slips) > 1)ใบที่ {{ $slip['no'] }} · @endif{{ TopupSlips::amount($slip) === null ? 'อ่านยอดไม่ได้' : '฿'.number_format(TopupSlips::amount($slip), 2) }}</a>@if(! $loop->last)<br>@endif
                                            @endforeach
                                        </span></td>
                                        <td data-label="ส่วนเกิน" class="num"><span><b class="text-tr-gold-ink">{{ $overAmount > 0 ? '฿'.number_format($overAmount, 2) : 'ดูยอดในสลิป' }}</b>@if($otherSlips > 0)<span class="sub">สลิปอีก {{ $otherSlips }} ใบยังไม่ได้จัดการ</span>@endif</span></td>
                                        <td class="act">
                                            <form method="POST" action="{{ route('admin.wallet-topup-slips.resolve-overpay', $txn->id) }}" class="flex flex-col sm:flex-row sm:justify-end gap-2"
                                                  data-confirm="บันทึกว่าจัดการส่วนเกินเรียบร้อยแล้ว?">
                                                @csrf
                                                <input type="text" name="note" maxlength="300" placeholder="เช่น เติมเพิ่มแล้ว / คืนเงินแล้ว" aria-label="บันทึกการจัดการส่วนเกิน" class="tr-input sm:!w-60">
                                                <button type="submit" class="tr-btn tr-btn-primary">จัดการแล้ว</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @else
                {{-- ล่าสุดที่ปิดไปแล้ว --}}
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr><th>รหัส / ลูกค้า</th><th class="num">ยอด</th><th>ผล</th><th>โดย</th></tr>
                        </thead>
                        <tbody>
                            @forelse($recent as $txn)
                                @php
                                    $by = data_get($txn->metadata, 'auto_approved') ? 'SlipOK อัตโนมัติ'
                                        : (data_get($txn->metadata, 'admin_approval.name') ?? data_get($txn->metadata, 'rejected.name')
                                            ?? (data_get($txn->metadata, 'approved_by') ? 'แอดมิน (แอป SMS Checker)' : '-'));
                                @endphp
                                <tr>
                                    <td data-label="รหัส / ลูกค้า"><span><span class="tr-code">{{ $txn->transaction_id }}</span><span class="sub">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</span></span></td>
                                    <td data-label="ยอด" class="num">฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</td>
                                    <td data-label="ผล">
                                        @if($txn->status === 'completed')
                                            <x-royal.status tone="success" icon="fa-circle-check" label="เติมแล้ว" />
                                        @else
                                            <span><x-royal.status value="rejected" />@if($txn->notes)<span class="sub">{{ $txn->notes }}</span>@endif</span>
                                        @endif
                                    </td>
                                    <td data-label="โดย"><span>{{ $by }}<span class="sub">{{ $txn->updated_at->format('d/m/Y H:i') }}</span></span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีรายการ" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        @if($tab === 'pending'){{ $pending->links('components.royal.pagination') }}@endif
    @endif
</div>
@endsection
