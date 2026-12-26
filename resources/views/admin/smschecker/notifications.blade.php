@extends('layouts.admin-royal')

@section('title', 'ประวัติ SMS Notifications')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ประวัติ SMS" icon="fa-envelope" sub="SMS ที่ได้รับจากอุปกรณ์ทั้งหมด" :back="route('admin.smschecker.index')" class="!mb-0" />

    <section class="tr-card">
        <form method="GET" action="{{ route('admin.smschecker.notifications') }}" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1.6fr_1fr_1.4fr_1fr_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" class="tr-input" placeholder="Ref, ผู้ส่ง, Device ID">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach(['pending' => 'รอจับคู่', 'matched' => 'จับคู่แล้ว', 'confirmed' => 'ยืนยันแล้ว', 'rejected' => 'ปฏิเสธ', 'expired' => 'หมดอายุ', 'external' => 'ของ จันทรา.online'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-bank">ธนาคาร</label>
                <select id="f-bank" name="bank" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach($banks as $code => $name)
                        <option value="{{ $code }}" @selected(request('bank') === $code)>{{ $name }} ({{ $code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="credit" @selected(request('type') === 'credit')>เงินเข้า</option>
                    <option value="debit" @selected(request('type') === 'debit')>เงินออก</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <a href="{{ route('admin.smschecker.notifications') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="รายการ SMS" icon="fa-list" :hint="number_format($notifications->total()).' รายการ'" flush>
        @if($notifications->isEmpty())
            <x-royal.empty icon="fa-envelope-open" title="ไม่พบ SMS" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>ID</th><th>เวลา</th><th>ธนาคาร</th><th>ประเภท</th><th class="num">จำนวนเงิน</th><th>ผู้ส่ง/ผู้รับ</th><th>Reference</th><th>อุปกรณ์</th><th>สถานะ</th><th>Transaction</th></tr></thead>
                <tbody>
                    @foreach($notifications as $notification)
                        <tr>
                            <td data-label="ID" class="tr-num">#{{ $notification->id }}</td>
                            <td data-label="เวลา">{{ $notification->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="ธนาคาร"><span><i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i> {{ $notification->bank }}</span></td>
                            <td data-label="ประเภท">@include('admin.smschecker._sms-type', ['n' => $notification])</td>
                            <td data-label="จำนวนเงิน" class="num {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">{{ $notification->type === 'credit' ? '+' : '-' }}{{ number_format($notification->amount, 2) }}</td>
                            <td data-label="ผู้ส่ง/ผู้รับ">{{ Str::limit($notification->sender_or_receiver, 20) ?: '-' }}</td>
                            <td data-label="Reference"><span class="tr-code">{{ $notification->reference_number ?: '-' }}</span></td>
                            <td data-label="อุปกรณ์"><span class="tr-code">{{ Str::limit($notification->device_id, 15) }}</span></td>
                            <td data-label="สถานะ">@include('admin.smschecker._sms-status', ['n' => $notification])</td>
                            <td data-label="Transaction" class="tr-num">{{ $notification->matched_transaction_id ? '#'.$notification->matched_transaction_id : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>

    {{ $notifications->links('components.royal.pagination') }}
</div>
@endsection
