@extends('layouts.admin-royal')

@section('title', 'โอนเงินถอนด้วยไฟล์ SCB')

@section('content')
<x-royal.page-header title="โอนเงินถอนด้วยไฟล์ SCB" icon="fa-file-excel" sub="รวมคำขอที่อนุมัติแล้วเป็นไฟล์ แล้วอัปโหลดให้ธนาคารโอนผ่าน SCB Business Anywhere">
    <a href="{{ route('admin.withdrawal-batches.extension') }}" class="tr-btn"><i class="fas fa-puzzle-piece" aria-hidden="true"></i> ส่วนขยาย Chrome</a>
    <a href="{{ route('admin.withdrawals.pending') }}" class="tr-btn">คำขอถอนเงิน <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'withdrawals'])

@php
    $net = $ready->mapWithKeys(fn ($row) => [$row['w']->id => (float) $row['w']->net_amount]);
    $labels = collect(\App\Models\WithdrawalPayoutBatch::PRODUCTS)->map(fn ($p) => $p[0]);
    $picked = collect(old('withdrawal_ids', $net->keys()->all()))->map(fn ($id) => (string) $id)->filter(fn ($id) => $net->has((int) $id))->values();
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'พร้อมเข้าไฟล์', 'value' => number_format($ready->count()), 'unit' => 'รายการ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ยอดสุทธิที่พร้อมโอน', 'value' => '฿'.number_format($net->sum(), 2), 'icon' => 'fa-coins'],
        ['label' => 'เข้าไฟล์ไม่ได้', 'value' => number_format($blocked->count()), 'unit' => 'รายการ', 'icon' => 'fa-triangle-exclamation', 'tone' => $blocked->isEmpty() ? null : 'warning'],
        ['label' => 'ไฟล์ที่รอผล', 'value' => number_format($openCount), 'unit' => 'ไฟล์', 'icon' => 'fa-clock', 'tone' => 'info'],
    ]" />

    <x-royal.card title="เลือกคำขอเข้าไฟล์" icon="fa-list-check" hint="เรียงตามลำดับที่ยื่น" flush>
        @if($ready->isEmpty())
            <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอที่พร้อมเข้าไฟล์" text="คำขอต้องอนุมัติแล้ว ถึงวันโอน และชื่อบัญชีตรงกับ KYC" />
        @else
            <form method="POST" action="{{ route('admin.withdrawal-batches.store') }}"
                  x-data="{
                      net: @js($net), ids: @js($picked),
                      get all() { return this.ids.length === Object.keys(this.net).length; },
                      get sum() { return '฿' + this.ids.reduce((t, id) => t + this.net[id], 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                  }"
                  data-confirm="สร้างไฟล์โอนจากคำขอที่เลือก? คำขอในไฟล์จะโอนทางอื่นไม่ได้จนกว่าจะบันทึกผล" data-confirm-ok="สร้างไฟล์" :data-confirm-amount="sum">
                @csrf
                <label class="md:hidden flex items-center gap-3 px-4 py-3 border-b border-tr-border">
                    <input type="checkbox" class="tr-check" :checked="all" @change="ids = $event.target.checked ? Object.keys(net) : []"> เลือกทั้งหมด
                </label>
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr>
                                <th><input type="checkbox" class="tr-check" aria-label="เลือกทั้งหมด" :checked="all" @change="ids = $event.target.checked ? Object.keys(net) : []"></th>
                                <th>คำขอ</th><th>ชื่อบัญชี</th><th>บัญชีปลายทาง</th><th>บริการโอน</th><th class="num">ยอดสุทธิ</th><th>เวลาที่ขอ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($ready as $row)
                                @php [$w, $check] = [$row['w'], $row['check']]; @endphp
                                <tr>
                                    <td><input type="checkbox" class="tr-check" name="withdrawal_ids[]" value="{{ $w->id }}" x-model="ids" aria-label="เลือกคำขอ {{ $w->request_id }}"></td>
                                    <td data-label="คำขอ"><a href="{{ route('admin.withdrawals.show', $w->id) }}" class="tr-link" title="{{ $w->request_id }}">{{ Str::limit($w->request_id, 14) }}</a></td>
                                    <td data-label="ชื่อบัญชี">{{ $check['name'] }}</td>
                                    <td data-label="บัญชีปลายทาง"><span>{{ $check['bank_code'] ? ($w->payment_details['bank_name'] ?? '—') : 'พร้อมเพย์' }}<span class="sub tr-num">{{ $check['number'] }}</span></span></td>
                                    <td data-label="บริการโอน">{{ $labels[$check['product']] }}</td>
                                    <td data-label="ยอดสุทธิ" class="num"><b>฿{{ number_format($w->net_amount, 2) }}</b></td>
                                    <td data-label="เวลาที่ขอ" class="whitespace-nowrap">{{ $w->created_at->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 md:p-5 border-t border-tr-border grid gap-4 md:grid-cols-3 md:items-end">
                    <div>
                        <label for="payer_account_no" class="tr-label">เลขบัญชี SCB ของบริษัท (10 หลัก)</label>
                        <input id="payer_account_no" name="payer_account_no" type="text" inputmode="numeric" maxlength="10" pattern="\d{10}" required class="tr-input tr-num" value="{{ old('payer_account_no', $payerAccount) }}">
                    </div>
                    <div>
                        <label for="value_date" class="tr-label">วันที่ให้ธนาคารโอน</label>
                        <input id="value_date" name="value_date" type="date" required min="{{ today()->toDateString() }}" max="{{ today()->addDays(30)->toDateString() }}" class="tr-input" value="{{ old('value_date', today()->toDateString()) }}">
                    </div>
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="!ids.length"><i class="fas fa-file-circle-plus" aria-hidden="true"></i> <span>สร้างไฟล์ <span x-text="ids.length"></span> รายการ · <span x-text="sum"></span></span></button>
                </div>
            </form>
        @endif
    </x-royal.card>

    @if($blocked->isNotEmpty())
        <x-royal.card title="เข้าไฟล์ไม่ได้" icon="fa-triangle-exclamation" hint="เปิดคำขอเพื่อตรวจ แล้วโอนเองหรือปฏิเสธ" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>คำขอ</th><th>ผู้ขอ</th><th>เหตุผล</th><th class="num">ยอดสุทธิ</th></tr></thead>
                    <tbody>
                        @foreach($blocked as $row)
                            <tr>
                                <td data-label="คำขอ"><a href="{{ route('admin.withdrawals.show', $row['w']->id) }}" class="tr-link" title="{{ $row['w']->request_id }}">{{ Str::limit($row['w']->request_id, 14) }}</a></td>
                                <td data-label="ผู้ขอ">{{ $row['w']->user->name ?? '—' }}</td>
                                <td data-label="เหตุผล">{{ $row['check']['reason'] }}</td>
                                <td data-label="ยอดสุทธิ" class="num">฿{{ number_format($row['w']->net_amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    @endif

    <x-royal.card title="ไฟล์ที่สร้างแล้ว" icon="fa-folder-open" flush>
        @if($batches->isEmpty())
            <x-royal.empty icon="fa-folder-open" title="ยังไม่เคยสร้างไฟล์โอน" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>อ้างอิงกลุ่ม</th><th>บริการโอน</th><th class="num">รายการ</th><th class="num">ยอดรวม</th><th>สถานะ</th><th>สร้างโดย</th></tr></thead>
                    <tbody>
                        @foreach($batches as $b)
                            <tr>
                                <td data-label="อ้างอิงกลุ่ม"><a href="{{ route('admin.withdrawal-batches.show', $b) }}" class="tr-link tr-num">{{ $b->batch_ref }}</a></td>
                                <td data-label="บริการโอน">{{ $b->product_label }}</td>
                                <td data-label="รายการ" class="num">{{ number_format($b->items_count) }}</td>
                                <td data-label="ยอดรวม" class="num"><b>฿{{ number_format($b->total_amount, 2) }}</b></td>
                                <td data-label="สถานะ"><x-royal.status :value="$b->isOpen() ? 'pending' : $b->status" :label="$b->status_label" /></td>
                                <td data-label="สร้างโดย"><span>{{ $b->creator->name ?? '—' }}<span class="sub">{{ $b->created_at->format('d/m/Y H:i') }}</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>
    {{ $batches->links('components.royal.pagination') }}
</div>
@endsection
