@extends('layouts.admin-v3')

@section('title', 'สลิปเติมเงินรอตรวจ')

@php
    // ป้ายผลตรวจ SlipOK ล่าสุดของแต่ละบิล
    $decisionLabel = [
        'review' => ['รอแอดมิน', 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'],
        'duplicate' => ['สลิปถูกใช้แล้ว', 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'],
        'approved' => ['ผ่าน (เติมแล้ว)', 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'],
    ];
@endphp

@section('content')
{{-- 🧾 คิวสลิปเติมเงิน (โอนธนาคาร + แนบสลิป) ที่ SlipOK ตัดสินเองไม่ได้ — อนุมัติ/ปฏิเสธ/ตรวจซ้ำ --}}
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white">สลิปเติมเงินรอตรวจ</h2>
            <p class="text-gray-600 dark:text-gray-400 mt-1 text-sm">ลูกค้าโอนเข้าบัญชีบริษัทแล้วแนบสลิป — ระบบตรวจด้วย SlipOK ก่อน ผ่านครบเติมเงินเอง รายการที่เหลืออยู่ในหน้านี้</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(Route::has('admin.payment-bank-accounts.index'))
                <a href="{{ route('admin.payment-bank-accounts.index') }}" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition text-center">🏦 บัญชีธนาคาร</a>
            @endif
            @if(Route::has('admin.wallet-settings.index'))
                <a href="{{ route('admin.wallet-settings.index') }}" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition text-center">⚙️ ตั้งค่ากระเป๋าเงิน</a>
            @endif
        </div>
    </div>

    {{-- สถานะระบบ --}}
    @if(! $companyAccount)
        <div class="rounded-xl border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/30 p-4 text-red-800 dark:text-red-200" role="alert">
            <p class="font-semibold">ยังไม่ได้ตั้งบัญชีรับโอนของบริษัท</p>
            <p class="text-sm mt-1">ลูกค้าจะไม่เห็นช่องทางโอนธนาคารจนกว่าจะเพิ่มบัญชีที่เปิดใช้งาน (มีเลขบัญชีและชื่อบัญชี) ในหน้า "บัญชีธนาคาร"@if($bankTransferOn) — ตอนนี้เปิดสวิตช์โอนธนาคารไว้แล้ว@endif</p>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="glass-fusion rounded-xl shadow-lg p-5 border border-white/20 dark:border-white/10">
                <p class="text-sm text-gray-500 dark:text-gray-400">บัญชีรับโอนที่ลูกค้าเห็น</p>
                <p class="font-bold text-gray-900 dark:text-white mt-1">{{ $companyAccount['bank_name'] }} · <span class="font-mono">{{ $companyAccount['account_number'] }}</span></p>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $companyAccount['account_name'] }}</p>
            </div>
            <div class="glass-fusion rounded-xl shadow-lg p-5 border border-white/20 dark:border-white/10">
                <p class="text-sm text-gray-500 dark:text-gray-400">ช่องทางโอนธนาคาร</p>
                <p class="text-lg font-bold mt-1 {{ $bankTransferOn ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400' }}">{{ $bankTransferOn ? 'เปิดให้ลูกค้าใช้' : 'ปิดอยู่' }}</p>
            </div>
            <div class="glass-fusion rounded-xl shadow-lg p-5 border border-white/20 dark:border-white/10">
                <p class="text-sm text-gray-500 dark:text-gray-400">อนุมัติอัตโนมัติด้วยสลิป (SlipOK)</p>
                <p class="text-lg font-bold mt-1 {{ $autoApproveOn ? 'text-green-600 dark:text-green-400' : 'text-amber-600 dark:text-amber-400' }}">{{ $autoApproveOn ? 'เปิด' : 'ปิด — ทุกสลิปรอแอดมิน' }}</p>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- รอตรวจ --}}
    <section class="glass-fusion rounded-xl shadow-lg border border-white/20 dark:border-white/10 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">รอตรวจ <span class="text-sm font-normal text-gray-500 dark:text-gray-400">({{ number_format($pending->total()) }} รายการ · เก่าสุดก่อน)</span></h3>
        </div>
        <div class="divide-y divide-gray-200 dark:divide-gray-700">
            @forelse($pending as $txn)
                @php
                    $check = (array) data_get($txn->metadata, 'slip_check', []);
                    $requested = (float) data_get($txn->metadata, 'original_amount', $txn->amount);
                    [$dLabel, $dClass] = $decisionLabel[$check['decision'] ?? ''] ?? ['ยังไม่ได้ตรวจ', 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'];
                @endphp
                <article class="p-5 grid grid-cols-1 lg:grid-cols-[160px_minmax(0,1fr)_minmax(0,320px)] gap-5"
                         x-data="{ showReject: false, showApprove: false, busy: false }" @pageshow.window="busy = false">
                    {{-- รูปสลิป --}}
                    <a href="{{ route('admin.wallet-topup-slips.slip', $txn->id) }}" target="_blank" rel="noopener" class="block">
                        <img src="{{ route('admin.wallet-topup-slips.slip', $txn->id) }}" alt="สลิปของ {{ $txn->transaction_id }}" loading="lazy"
                             class="w-full max-w-[160px] h-56 object-cover rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-800">
                        <span class="block text-xs text-center text-indigo-600 dark:text-indigo-400 mt-1">เปิดรูปเต็ม</span>
                    </a>

                    {{-- รายละเอียด --}}
                    <div class="min-w-0 space-y-2 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-semibold text-gray-900 dark:text-white">{{ $txn->transaction_id }}</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $dClass }}">{{ $dLabel }}</span>
                        </div>
                        <p class="text-gray-700 dark:text-gray-300">
                            <span class="font-semibold">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</span>
                            <span class="text-gray-400 dark:text-gray-500">{{ $txn->user->email ?? '' }}</span>
                        </p>
                        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1">
                            <dt class="text-gray-500 dark:text-gray-400">ยอดที่แจ้ง</dt><dd class="font-bold text-gray-900 dark:text-white">฿{{ number_format($requested, 2) }}</dd>
                            @isset($check['slip_amount'])
                                <dt class="text-gray-500 dark:text-gray-400">ยอดในสลิป</dt>
                                <dd class="font-bold {{ abs((float) $check['slip_amount'] - $requested) >= 0.01 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-900 dark:text-white' }}">฿{{ number_format((float) $check['slip_amount'], 2) }}</dd>
                            @endisset
                            @if(! empty($check['sender_name']))<dt class="text-gray-500 dark:text-gray-400">ผู้โอน</dt><dd class="text-gray-900 dark:text-white">{{ $check['sender_name'] }}</dd>@endif
                            @if(! empty($check['receiver_account']))<dt class="text-gray-500 dark:text-gray-400">บัญชีปลายทาง</dt><dd class="font-mono text-gray-900 dark:text-white">{{ $check['receiver_account'] }} {{ $check['receiver_name'] ?? '' }}</dd>@endif
                            @if(! empty($check['trans_ref']))<dt class="text-gray-500 dark:text-gray-400">เลขอ้างอิง</dt><dd class="font-mono text-gray-900 dark:text-white break-all">{{ $check['trans_ref'] }}</dd>@endif
                            @if(! empty($check['trans_timestamp']))<dt class="text-gray-500 dark:text-gray-400">เวลาในสลิป</dt><dd class="text-gray-900 dark:text-white">{{ \Illuminate\Support\Carbon::parse($check['trans_timestamp'])->setTimezone('Asia/Bangkok')->format('d/m/Y H:i') }}</dd>@endif
                            <dt class="text-gray-500 dark:text-gray-400">ส่งเมื่อ</dt><dd class="text-gray-900 dark:text-white">{{ $txn->created_at->format('d/m/Y H:i') }} <span class="text-gray-400 dark:text-gray-500">({{ $txn->created_at->diffForHumans() }})</span></dd>
                            @if(! empty(data_get($txn->metadata, 'note')))<dt class="text-gray-500 dark:text-gray-400">หมายเหตุลูกค้า</dt><dd class="text-gray-900 dark:text-white break-words">{{ data_get($txn->metadata, 'note') }}</dd>@endif
                        </dl>
                        <p class="rounded-lg bg-gray-50 dark:bg-gray-800 px-3 py-2 text-gray-700 dark:text-gray-300">
                            <span class="font-semibold">ผลตรวจ SlipOK:</span> {{ $check['reason'] ?? 'ยังไม่มีผลตรวจ (ระบบอาจยังตรวจไม่เสร็จ หรือหยุดกลางทาง — กด "ตรวจซ้ำ")' }}
                            @if(! empty($check['checked_at']))<span class="block text-xs text-gray-400 dark:text-gray-500 mt-0.5">ตรวจเมื่อ {{ \Illuminate\Support\Carbon::parse($check['checked_at'])->format('d/m/Y H:i') }}</span>@endif
                        </p>
                    </div>

                    {{-- ปุ่มจัดการ --}}
                    <div class="space-y-2">
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.recheck', $txn->id) }}" @submit="busy = true">
                            @csrf
                            <button type="submit" :disabled="busy" class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-semibold">
                                <span x-text="busy ? 'กำลังตรวจกับ SlipOK…' : '🔄 ตรวจซ้ำด้วย SlipOK'">🔄 ตรวจซ้ำด้วย SlipOK</span>
                            </button>
                        </form>

                        <button type="button" @click="showApprove = ! showApprove; showReject = false" class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-green-600 hover:bg-green-700 text-white font-semibold">✅ อนุมัติ (เติมเงิน)</button>
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.approve', $txn->id) }}" x-show="showApprove" x-cloak x-transition
                              class="space-y-2 rounded-xl border border-green-200 dark:border-green-800 p-3"
                              @submit="if (! confirm('ยืนยันเติมเงินเข้ากระเป๋าลูกค้า?')) { $event.preventDefault(); return; } busy = true">
                            @csrf
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300" for="credit-{{ $txn->id }}">ยอดที่จะเติม (ว่าง = ยอดที่แจ้ง ฿{{ number_format($requested, 2) }})</label>
                            <input id="credit-{{ $txn->id }}" type="number" name="credit_amount" step="0.01" min="1" inputmode="decimal" placeholder="{{ number_format($requested, 2, '.', '') }}"
                                   class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                            <button type="submit" :disabled="busy" class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-green-700 hover:bg-green-800 disabled:opacity-60 text-white font-semibold">ยืนยันอนุมัติ</button>
                        </form>

                        <button type="button" @click="showReject = ! showReject; showApprove = false" class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-900/50 font-semibold">✖ ปฏิเสธ</button>
                        <form method="POST" action="{{ route('admin.wallet-topup-slips.reject', $txn->id) }}" x-show="showReject" x-cloak x-transition
                              class="space-y-2 rounded-xl border border-red-200 dark:border-red-800 p-3" @submit="busy = true">
                            @csrf
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300" for="reason-{{ $txn->id }}">เหตุผล (ลูกค้าเห็นข้อความนี้)</label>
                            <textarea id="reason-{{ $txn->id }}" name="reason" rows="2" required minlength="3" maxlength="500" placeholder="เช่น ไม่พบยอดเข้าบัญชีบริษัท"
                                      class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white"></textarea>
                            <button type="submit" :disabled="busy" class="w-full min-h-[44px] px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 disabled:opacity-60 text-white font-semibold">ยืนยันปฏิเสธ</button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="px-5 py-12 text-center text-gray-500 dark:text-gray-400">ไม่มีสลิปรอตรวจ 🎉</div>
            @endforelse
        </div>
        @if($pending->hasPages())
            <div class="px-5 py-4 border-t border-gray-200 dark:border-gray-700">{{ $pending->links() }}</div>
        @endif
    </section>

    {{-- โอนเกินยอด --}}
    @if($overpaid->isNotEmpty())
        <section class="glass-fusion rounded-xl shadow-lg border border-amber-300/60 dark:border-amber-700/60 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">โอนเกินยอด — รอจัดการส่วนเกิน</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400">ระบบเติมตามยอดที่ลูกค้าแจ้งแล้ว ส่วนเกินให้ติดต่อลูกค้าเพื่อเติมเพิ่ม (หน้าจัดการกระเป๋า) หรือคืนเงิน แล้วกดบันทึก</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">รหัส / ลูกค้า</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">เติมแล้ว</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">ยอดในสลิป</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">ส่วนเกิน</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($overpaid as $txn)
                            <tr class="align-top">
                                <td class="px-4 py-3"><span class="font-mono text-gray-900 dark:text-white">{{ $txn->transaction_id }}</span><p class="text-gray-600 dark:text-gray-300">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</p></td>
                                <td class="px-4 py-3 text-right text-gray-900 dark:text-white">฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</td>
                                <td class="px-4 py-3 text-right text-gray-900 dark:text-white">฿{{ number_format((float) data_get($txn->metadata, 'slip_check.slip_amount', 0), 2) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-amber-600 dark:text-amber-400">฿{{ number_format((float) data_get($txn->metadata, 'overpay.amount', 0), 2) }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('admin.wallet-topup-slips.resolve-overpay', $txn->id) }}" class="flex flex-col sm:flex-row gap-2"
                                          x-data @submit="if (! confirm('บันทึกว่าจัดการส่วนเกินเรียบร้อยแล้ว?')) $event.preventDefault()">
                                        @csrf
                                        <input type="text" name="note" maxlength="300" placeholder="เช่น เติมเพิ่มแล้ว / คืนเงินแล้ว"
                                               class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        <button type="submit" class="min-h-[44px] px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold whitespace-nowrap">จัดการแล้ว</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- ล่าสุดที่ปิดไปแล้ว --}}
    <section class="glass-fusion rounded-xl shadow-lg border border-white/20 dark:border-white/10 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">ปิดไปล่าสุด</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">รหัส / ลูกค้า</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">ยอด</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">ผล</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">โดย</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($recent as $txn)
                        @php
                            $by = data_get($txn->metadata, 'auto_approved') ? 'SlipOK อัตโนมัติ'
                                : (data_get($txn->metadata, 'admin_approval.name') ?? data_get($txn->metadata, 'rejected.name')
                                    ?? (data_get($txn->metadata, 'approved_by') ? 'แอดมิน (แอป SMS Checker)' : '-'));
                        @endphp
                        <tr>
                            <td class="px-4 py-3"><span class="font-mono text-gray-900 dark:text-white">{{ $txn->transaction_id }}</span><p class="text-gray-600 dark:text-gray-300">{{ $txn->user->name ?? 'ผู้ใช้ #'.$txn->user_id }}</p></td>
                            <td class="px-4 py-3 text-right text-gray-900 dark:text-white">฿{{ number_format((float) data_get($txn->metadata, 'original_amount', $txn->amount), 2) }}</td>
                            <td class="px-4 py-3">
                                @if($txn->status === 'completed')
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300">เติมแล้ว</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300">ปฏิเสธ</span>
                                    @if($txn->notes)<p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ $txn->notes }}</p>@endif
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $by }} <span class="block text-xs text-gray-400 dark:text-gray-500">{{ $txn->updated_at->format('d/m/Y H:i') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">ยังไม่มีรายการ</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
