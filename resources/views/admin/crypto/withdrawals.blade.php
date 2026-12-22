@extends('layouts.admin-royal')

@section('title', 'คำขอถอนคริปโต')

@section('content')
@php
    $coin = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $statusMap = [
        'pending' => ['warning', 'fa-clock', 'รอดำเนินการ'], 'verifying' => ['info', 'fa-magnifying-glass', 'กำลังยืนยันตัวตน'],
        'reviewing' => ['info', 'fa-magnifying-glass', 'กำลังตรวจสอบ'], 'approved' => ['info', 'fa-circle-check', 'อนุมัติแล้ว'],
        'processing' => ['info', 'fa-spinner', 'กำลังดำเนินการ'], 'broadcasted' => ['info', 'fa-tower-broadcast', 'ส่งเข้าเครือข่ายแล้ว'],
        'confirming' => ['info', 'fa-spinner', 'รอการยืนยัน'], 'completed' => ['success', 'fa-circle-check', 'เสร็จสิ้น'],
        'rejected' => ['danger', 'fa-ban', 'ปฏิเสธ'], 'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก'],
        'failed' => ['danger', 'fa-circle-xmark', 'ล้มเหลว'],
        'sending' => ['info', 'fa-spinner', 'กำลังส่ง'], 'send_review' => ['danger', 'fa-triangle-exclamation', 'ต้องตรวจการส่ง'],
    ];
@endphp
<x-royal.page-header title="คำขอถอนคริปโต" icon="fa-circle-arrow-up" sub="ตรวจที่อยู่ปลายทางก่อนอนุมัติ อนุมัติแล้วระบบส่งธุรกรรมขึ้นบล็อกเชนทันที" />

<div class="space-y-4 md:space-y-5">
    @php $cur = (string) request('status'); @endphp
    <x-royal.desk :ids="$withdrawals->pluck('id')" title="รายละเอียดคำขอ" icon="fa-circle-arrow-up">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอ" :items="[
                ['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.crypto.withdrawals'), 'active' => $cur === ''],
                ['label' => 'รอดำเนินการ', 'icon' => 'fa-clock', 'href' => route('admin.crypto.withdrawals', ['status' => 'pending']), 'active' => $cur === 'pending', 'count' => $stats['pending'] ?? 0, 'hot' => true],
                ['label' => 'อนุมัติแล้ว', 'icon' => 'fa-circle-check', 'href' => route('admin.crypto.withdrawals', ['status' => 'approved']), 'active' => $cur === 'approved', 'count' => $stats['approved'] ?? 0],
                ['label' => 'กำลังดำเนินการ', 'icon' => 'fa-spinner', 'href' => route('admin.crypto.withdrawals', ['status' => 'processing']), 'active' => $cur === 'processing', 'count' => $stats['processing'] ?? 0],
                ['label' => 'ต้องตรวจการส่ง', 'icon' => 'fa-triangle-exclamation', 'href' => route('admin.crypto.withdrawals', ['status' => 'send_review']), 'active' => $cur === 'send_review', 'count' => $stats['send_review'] ?? 0, 'hot' => true],
                ['label' => 'ปฏิเสธ', 'icon' => 'fa-ban', 'href' => route('admin.crypto.withdrawals', ['status' => 'rejected']), 'active' => $cur === 'rejected', 'count' => $stats['rejected'] ?? 0],
            ]" />
            <x-royal.toolbar :action="route('admin.crypto.withdrawals')">
                <select name="status" class="tr-select" aria-label="สถานะ">
                    <option value="">ทุกสถานะ</option>
                    @foreach($statusMap as $value => $info)
                        <option value="{{ $value }}" @selected($cur === $value)>{{ $info[2] }}</option>
                    @endforeach
                </select>
                <select name="currency" class="tr-select" aria-label="สกุลเงิน">
                    <option value="">ทุกสกุลเงิน</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->code }}" @selected(request('currency') === $currency->code)>{{ $currency->code }} - {{ $currency->name }}</option>
                    @endforeach
                </select>
                <input type="text" inputmode="numeric" name="user_id" value="{{ request('user_id') }}" class="tr-input" placeholder="รหัสผู้ใช้" aria-label="รหัสผู้ใช้">
            </x-royal.toolbar>
            @if($withdrawals->isEmpty())
                <x-royal.empty title="ไม่พบคำขอถอนเงิน" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>คำขอ</th><th>ผู้ใช้</th><th class="num">จำนวน</th><th>ที่อยู่ปลายทาง</th><th>สถานะ</th><th>วันที่</th></tr></thead>
                        <tbody>
                            @foreach($withdrawals as $withdrawal)
                                @php $st = $statusMap[$withdrawal->status] ?? ['neutral', 'fa-circle', $withdrawal->status]; @endphp
                                <tr data-row="{{ $withdrawal->id }}">
                                    <td data-label="คำขอ"><button type="button" class="tr-rowlink" data-open="{{ $withdrawal->id }}">#{{ $withdrawal->id }}</button></td>
                                    <td data-label="ผู้ใช้"><span>{{ $withdrawal->user->name ?? 'ไม่ระบุ' }}<span class="sub">ID: {{ $withdrawal->user_id }}</span></span></td>
                                    <td data-label="จำนวน" class="num"><b>{{ $coin($withdrawal->amount) }} {{ $withdrawal->currency->code ?? '' }}</b></td>
                                    <td data-label="ที่อยู่ปลายทาง"><span class="tr-code" title="{{ $withdrawal->to_address }}">{{ $withdrawal->to_address ? Str::limit($withdrawal->to_address, 10).substr($withdrawal->to_address, -6) : '-' }}</span></td>
                                    <td data-label="สถานะ"><x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" /></td>
                                    <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $withdrawal->created_at->format('d/m/Y') }}<span class="sub">{{ $withdrawal->created_at->format('H:i') }} น.</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <div class="mt-4">{{ $withdrawals->appends(request()->query())->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($withdrawals as $withdrawal)
                @php
                    $code = $withdrawal->currency->code ?? '';
                    $st = $statusMap[$withdrawal->status] ?? ['neutral', 'fa-circle', $withdrawal->status];
                    $userName = $withdrawal->user->name ?? 'ไม่ระบุ';
                    $canDecide = in_array($withdrawal->status, ['pending', 'reviewing'], true);
                @endphp
                <div data-detail="{{ $withdrawal->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3"><b>คำขอ #{{ $withdrawal->id }}</b><x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" /></div>
                        @if($withdrawal->status === 'send_review')
                            <p class="text-tr-danger" role="alert"><b>ห้ามส่งซ้ำและห้ามคืนยอดจนกว่าจะตรวจบนบล็อกเชน</b><br>{{ $withdrawal->tx_hash ? 'เหรียญถูกส่งออกไปแล้ว แต่ระบบบันทึกผลไม่ครบ ตรวจจาก tx hash ด้านล่าง' : 'ระบบไม่ได้รับผลการส่ง เหรียญอาจออกไปแล้ว ตรวจรายการขาออกของกระเป๋าผู้ใช้ไปยังที่อยู่ปลายทาง' }}</p>
                        @endif
                        <div class="tr-total"><span class="text-tr-muted">จำนวนที่ต้องส่ง</span><b class="break-all">{{ $coin($withdrawal->amount) }} {{ $code }}</b></div>
                        <div>
                            <span class="tr-label">ที่อยู่ปลายทาง</span>
                            <div class="tr-code break-all select-all">{{ $withdrawal->to_address ?? '-' }}</div>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ค่าธรรมเนียม</dt><dd class="tr-num">{{ $coin($withdrawal->total_fee) }} {{ $code }}</dd></div>
                            <div><dt>เครือข่าย</dt><dd>{{ $withdrawal->network ?: '—' }}</dd></div>
                            <div><dt>ผู้ใช้</dt><dd>{{ $userName }}<span class="block tr-hint">ID: {{ $withdrawal->user_id }}{{ $withdrawal->user?->email ? ' · '.$withdrawal->user->email : '' }}</span></dd></div>
                            <div><dt>เวลาที่ขอ</dt><dd>{{ $withdrawal->created_at->format('d/m/Y H:i') }}<span class="block tr-hint">{{ $withdrawal->created_at->locale('th')->diffForHumans() }}</span></dd></div>
                            @if($withdrawal->tx_hash)<div><dt>tx hash</dt><dd class="tr-code break-all">{{ $withdrawal->tx_hash }}</dd></div>@endif
                            @if($withdrawal->error_message && in_array($withdrawal->status, ['failed', 'send_review'], true))<div><dt>รายละเอียดข้อผิดพลาด</dt><dd class="break-all">{{ $withdrawal->error_message }}</dd></div>@endif
                            @if($withdrawal->rejection_reason)<div><dt>เหตุผลที่ปฏิเสธ</dt><dd class="text-tr-danger">{{ $withdrawal->rejection_reason }}</dd></div>@endif
                        </dl>
                        <a href="{{ route('admin.crypto.wallets', ['user_id' => $withdrawal->user_id]) }}" class="tr-link"><i class="fas fa-wallet" aria-hidden="true"></i> ดูกระเป๋าของผู้ใช้</a>
                        @if($canDecide)
                            <form id="reject-{{ $withdrawal->id }}" x-show="rejecting" x-cloak action="{{ route('admin.crypto.withdrawals.reject', $withdrawal->id) }}" method="POST" data-once>
                                @csrf
                                <label class="tr-label" for="reason-{{ $withdrawal->id }}">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                                <textarea name="reason" id="reason-{{ $withdrawal->id }}" x-ref="reason" rows="3" required maxlength="500" class="tr-textarea" placeholder="กรุณาระบุเหตุผลที่ปฏิเสธคำขอถอนเงิน"></textarea>
                            </form>
                        @endif
                    </div>
                    @if($canDecide)
                        <div class="tr-desk-f" x-show="!rejecting">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                            <form action="{{ route('admin.crypto.withdrawals.approve', $withdrawal->id) }}" method="POST"
                                  data-confirm-title="อนุมัติคำขอถอนเงิน" data-confirm-amount="{{ $coin($withdrawal->amount) }} {{ $code }}"
                                  data-confirm="ผู้ใช้: {{ $userName }}&#10;ปลายทาง: {{ $withdrawal->to_address }}&#10;อนุมัติแล้วระบบจะส่งธุรกรรมขึ้นบล็อกเชนทันที ย้อนกลับไม่ได้" data-confirm-ok="อนุมัติ">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                            </form>
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $withdrawal->id }}" class="tr-btn tr-btn-danger">ยืนยันปฏิเสธ</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>
@endsection
