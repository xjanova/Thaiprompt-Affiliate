@extends('layouts.admin-royal')

@section('title', 'สลิปเติมเงินรอตรวจ')

@php
    // ป้ายผลตรวจ SlipOK ล่าสุดของแต่ละบิล [ข้อความ, โทนสี, ไอคอน]
    $decisionLabel = [
        'review' => ['รอแอดมิน', 'warning', 'fa-clock'],
        'duplicate' => ['สลิปถูกใช้แล้ว', 'danger', 'fa-triangle-exclamation'],
        'approved' => ['ผ่าน (เติมแล้ว)', 'success', 'fa-circle-check'],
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

<div class="space-y-4 md:space-y-5">
    {{-- สถานะระบบ --}}
    @if(! $companyAccount)
        <x-royal.alert tone="danger" title="ยังไม่ได้ตั้งบัญชีรับโอนของบริษัท" role="alert">
            ลูกค้าจะไม่เห็นช่องทางโอนธนาคารจนกว่าจะเพิ่มบัญชีที่เปิดใช้งาน (มีเลขบัญชีและชื่อบัญชี) ในหน้า "บัญชีธนาคาร"@if($bankTransferOn) — ตอนนี้เปิดสวิตช์โอนธนาคารไว้แล้ว@endif
        </x-royal.alert>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 md:gap-4">
            <div class="tr-card p-4 min-w-0 break-words">
                <p class="tr-hint m-0">บัญชีรับโอนที่ลูกค้าเห็น</p>
                <p class="font-bold mt-1 mb-0">{{ $companyAccount['bank_name'] }} · <span class="tr-num">{{ $companyAccount['account_number'] }}</span></p>
                <p class="text-tr-muted m-0">{{ $companyAccount['account_name'] }}</p>
            </div>
            <div class="tr-card p-4">
                <p class="tr-hint mb-2 mt-0">ช่องทางโอนธนาคาร</p>
                <x-royal.status :tone="$bankTransferOn ? 'success' : 'neutral'" :icon="$bankTransferOn ? 'fa-circle-check' : 'fa-circle-minus'" :label="$bankTransferOn ? 'เปิดให้ลูกค้าใช้' : 'ปิดอยู่'" />
            </div>
            <div class="tr-card p-4">
                <p class="tr-hint mb-2 mt-0">อนุมัติอัตโนมัติด้วยสลิป (SlipOK)</p>
                <x-royal.status :tone="$autoApproveOn ? 'success' : 'warning'" :icon="$autoApproveOn ? 'fa-circle-check' : 'fa-triangle-exclamation'" :label="$autoApproveOn ? 'เปิด' : 'ปิด — ทุกสลิปรอแอดมิน'" />
            </div>
        </div>
    @endif

    {{-- รอตรวจ --}}
    <x-royal.card title="รอตรวจ" icon="fa-clock" hint="({{ number_format($pending->total()) }} รายการ · เก่าสุดก่อน)" flush>
        <div class="divide-y divide-tr-border">
            @forelse($pending as $txn)
                @php
                    $check = (array) data_get($txn->metadata, 'slip_check', []);
                    $requested = (float) data_get($txn->metadata, 'original_amount', $txn->amount);
                    [$dLabel, $dTone, $dIcon] = $decisionLabel[$check['decision'] ?? ''] ?? ['ยังไม่ได้ตรวจ', 'neutral', 'fa-circle'];
                @endphp
                <article class="p-4 md:p-5 grid grid-cols-1 lg:grid-cols-[160px_minmax(0,1fr)_minmax(0,320px)] gap-5"
                         x-data="{ showReject: false, showApprove: false, busy: false, credit: '' }" @pageshow.window="busy = false">
                    {{-- รูปสลิป --}}
                    <a href="{{ route('admin.wallet-topup-slips.slip', $txn->id) }}" target="_blank" rel="noopener" class="block">
                        <img src="{{ route('admin.wallet-topup-slips.slip', $txn->id) }}" alt="สลิปของ {{ $txn->transaction_id }}" loading="lazy"
                             class="w-full max-w-[160px] h-56 object-cover rounded-lg border border-tr-border">
                        <span class="tr-link block text-xs text-center mt-1">เปิดรูปเต็ม</span>
                    </a>

                    {{-- รายละเอียด --}}
                    <div class="min-w-0 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <b class="tr-code">{{ $txn->transaction_id }}</b>
                            <x-royal.status :tone="$dTone" :icon="$dIcon" :label="$dLabel" />
                        </div>
                        <p class="m-0 break-words">
                            <b>{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</b>
                            <span class="text-tr-muted">{{ $txn->user->email ?? '' }}</span>
                        </p>
                        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 m-0 break-words">
                            <dt class="text-tr-muted">ยอดที่แจ้ง</dt><dd class="tr-num font-bold">฿{{ number_format($requested, 2) }}</dd>
                            @isset($check['slip_amount'])
                                <dt class="text-tr-muted">ยอดในสลิป</dt>
                                <dd class="tr-num font-bold {{ abs((float) $check['slip_amount'] - $requested) >= 0.01 ? 'text-tr-danger' : '' }}">฿{{ number_format((float) $check['slip_amount'], 2) }}</dd>
                            @endisset
                            @if(! empty($check['sender_name']))<dt class="text-tr-muted">ผู้โอน</dt><dd>{{ $check['sender_name'] }}</dd>@endif
                            @if(! empty($check['receiver_account']))<dt class="text-tr-muted">บัญชีปลายทาง</dt><dd class="tr-num">{{ $check['receiver_account'] }} {{ $check['receiver_name'] ?? '' }}</dd>@endif
                            @if(! empty($check['trans_ref']))<dt class="text-tr-muted">เลขอ้างอิง</dt><dd class="tr-code break-all">{{ $check['trans_ref'] }}</dd>@endif
                            @if(! empty($check['trans_timestamp']))<dt class="text-tr-muted">เวลาในสลิป</dt><dd>{{ \Illuminate\Support\Carbon::parse($check['trans_timestamp'])->setTimezone('Asia/Bangkok')->format('d/m/Y H:i') }}</dd>@endif
                            <dt class="text-tr-muted">ส่งเมื่อ</dt><dd>{{ $txn->created_at->format('d/m/Y H:i') }} <span class="text-tr-muted">({{ $txn->created_at->diffForHumans() }})</span></dd>
                            @if(! empty(data_get($txn->metadata, 'note')))<dt class="text-tr-muted">หมายเหตุลูกค้า</dt><dd class="break-words">{{ data_get($txn->metadata, 'note') }}</dd>@endif
                        </dl>
                        <x-royal.alert>
                            <strong>ผลตรวจ SlipOK:</strong> {{ $check['reason'] ?? 'ยังไม่มีผลตรวจ (ระบบอาจยังตรวจไม่เสร็จ หรือหยุดกลางทาง — กด "ตรวจซ้ำ")' }}
                            @if(! empty($check['checked_at']))<span class="block tr-hint">ตรวจเมื่อ {{ \Illuminate\Support\Carbon::parse($check['checked_at'])->format('d/m/Y H:i') }}</span>@endif
                        </x-royal.alert>
                    </div>

                    {{-- ปุ่มจัดการ --}}
                    <div class="min-w-0 space-y-2">
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.recheck', $txn->id) }}" @submit="busy = true" data-once>
                            @csrf
                            <button type="submit" :disabled="busy" class="tr-btn tr-btn-block">
                                <i class="fas fa-rotate" aria-hidden="true"></i>
                                <span x-text="busy ? 'กำลังตรวจกับ SlipOK…' : 'ตรวจซ้ำด้วย SlipOK'">ตรวจซ้ำด้วย SlipOK</span>
                            </button>
                        </form>

                        <button type="button" @click="showApprove = ! showApprove; showReject = false" :aria-expanded="showApprove" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ (เติมเงิน)</button>
                        {{-- ยอดบนหน้าต่างยืนยันตามช่อง "ยอดที่จะเติม" (ว่าง = ยอดที่แจ้ง) --}}
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.approve', $txn->id) }}" x-show="showApprove" x-cloak x-transition
                              class="space-y-2 rounded-xl border border-tr-success p-3"
                              data-confirm="ยืนยันเติมเงินเข้ากระเป๋าลูกค้า?"
                              data-confirm-amount="฿{{ number_format($requested, 2) }}"
                              :data-confirm-amount="'฿' + Number(credit || {{ round($requested, 2) }}).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"
                              @submit="busy = true">
                            @csrf
                            <label class="tr-label" for="credit-{{ $txn->id }}">ยอดที่จะเติม (ว่าง = ยอดที่แจ้ง ฿{{ number_format($requested, 2) }})</label>
                            <div class="tr-affix"><span>฿</span><input id="credit-{{ $txn->id }}" type="number" name="credit_amount" step="0.01" min="1" inputmode="decimal" x-model="credit"
                                   placeholder="{{ number_format($requested, 2, '.', '') }}" class="tr-input tr-num"></div>
                            <button type="submit" :disabled="busy" class="tr-btn tr-btn-success tr-btn-block">ยืนยันอนุมัติ</button>
                        </form>

                        <button type="button" @click="showReject = ! showReject; showApprove = false" :aria-expanded="showReject" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-xmark" aria-hidden="true"></i> ปฏิเสธ</button>
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.reject', $txn->id) }}" x-show="showReject" x-cloak x-transition
                              class="space-y-2 rounded-xl border border-tr-danger p-3" @submit="busy = true" data-once>
                            @csrf
                            <label class="tr-label" for="reason-{{ $txn->id }}">เหตุผล (ลูกค้าเห็นข้อความนี้)</label>
                            <textarea id="reason-{{ $txn->id }}" name="reason" rows="2" required minlength="3" maxlength="500" placeholder="เช่น ไม่พบยอดเข้าบัญชีบริษัท" class="tr-textarea"></textarea>
                            <button type="submit" :disabled="busy" class="tr-btn tr-btn-danger tr-btn-block">ยืนยันปฏิเสธ</button>
                        </form>
                    </div>
                </article>
            @empty
                <x-royal.empty icon="fa-circle-check" title="ไม่มีสลิปรอตรวจ" />
            @endforelse
        </div>
    </x-royal.card>

    {{ $pending->links('components.royal.pagination') }}

    {{-- โอนเกินยอด --}}
    @if($overpaid->isNotEmpty())
        <x-royal.card title="โอนเกินยอด — รอจัดการส่วนเกิน" icon="fa-scale-unbalanced" flush>
            <p class="text-tr-muted px-4 md:px-[22px] mt-2 mb-3">ระบบเติมตามยอดที่ลูกค้าแจ้งแล้ว ส่วนเกินให้ติดต่อลูกค้าเพื่อเติมเพิ่ม (หน้าจัดการกระเป๋า) หรือคืนเงิน แล้วกดบันทึก</p>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>รหัส / ลูกค้า</th><th class="num">เติมแล้ว</th><th class="num">ยอดในสลิป</th><th class="num">ส่วนเกิน</th><th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($overpaid as $txn)
                            <tr>
                                <td data-label="รหัส / ลูกค้า"><span><span class="tr-code">{{ $txn->transaction_id }}</span><span class="sub">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</span></span></td>
                                <td data-label="เติมแล้ว" class="num">฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</td>
                                <td data-label="ยอดในสลิป" class="num">฿{{ number_format((float) data_get($txn->metadata, 'slip_check.slip_amount', 0), 2) }}</td>
                                <td data-label="ส่วนเกิน" class="num"><b class="text-tr-gold-ink">฿{{ number_format((float) data_get($txn->metadata, 'overpay.amount', 0), 2) }}</b></td>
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
        </x-royal.card>
    @endif

    {{-- ล่าสุดที่ปิดไปแล้ว --}}
    <x-royal.card title="ปิดไปล่าสุด" icon="fa-clock-rotate-left" flush>
        <div class="tr-table-wrap mt-3">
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
    </x-royal.card>
</div>
@endsection
