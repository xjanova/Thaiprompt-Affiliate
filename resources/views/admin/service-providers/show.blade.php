@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายละเอียดผู้ให้บริการ')

@section('content')
<x-royal.page-header :title="$provider->name ?? $provider->display_name ?? 'ผู้ให้บริการ'" icon="fa-helmet-safety"
    :sub="($provider->user->name ?? 'ไม่พบบัญชีผู้ใช้').' · '.($provider->user->email ?? '-')" :back="route('admin.service-providers.index')">
    @if($provider->verification_status == 'pending')
        <x-royal.status value="pending" label="รอตรวจสอบ" />
    @elseif($provider->verification_status == 'approved')
        <x-royal.status value="verified" label="อนุมัติแล้ว" />
    @else
        <x-royal.status value="rejected" />
    @endif
    <a href="{{ route('admin.service-providers.edit', $provider) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
</x-royal.page-header>

<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="งานทั้งหมด" :value="number_format($provider->total_bookings ?? 0)" icon="fa-briefcase" tone="info" />
    <x-royal.kpi label="รายได้รวม" :value="'฿'.number_format($provider->total_earnings ?? 0, 0)" icon="fa-coins" tone="success" />
    <x-royal.kpi label="อัตราการรับงาน" :value="($provider->acceptance_rate ?? 0).'%'" icon="fa-handshake" />
    <x-royal.kpi label="คะแนนเฉลี่ย" :value="number_format($provider->rating ?? 0, 1)" :note="number_format($provider->total_reviews ?? 0).' รีวิว'" icon="fa-star" />
</div>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5">
        <div class="grid md:grid-cols-2 gap-5 items-start">
            <x-royal.card title="ข้อมูลติดต่อ" icon="fa-address-card">
                <dl class="tr-dl">
                    <div><dt>เบอร์โทร</dt><dd>{{ $provider->phone }}</dd></div>
                    <div><dt>อีเมล</dt><dd>{{ $provider->email ?? $provider->user->email ?? '-' }}</dd></div>
                    <div><dt>เลขบัตรประชาชน</dt><dd class="tr-code">{{ $provider->id_card_number ? \Illuminate\Support\Str::mask($provider->id_card_number, '*', 3, -4) : '-' }}</dd></div>
                    <div><dt>วันที่สมัคร</dt><dd>{{ $provider->created_at->format('d/m/Y H:i') }}</dd></div>
                    @if($provider->verification_status == 'rejected' && $provider->rejection_reason)
                        <div><dt>เหตุผลที่ปฏิเสธ</dt><dd>{{ $provider->rejection_reason }}</dd></div>
                    @endif
                </dl>
            </x-royal.card>

            <x-royal.card title="ข้อมูลบัญชีธนาคาร" icon="fa-building-columns">
                <dl class="tr-dl">
                    <div><dt>ธนาคาร</dt><dd>{{ $provider->bank_name ?? '-' }}</dd></div>
                    <div><dt>เลขบัญชี</dt><dd class="tr-code">{{ $provider->bank_account_number ?? '-' }}</dd></div>
                    <div><dt>ชื่อบัญชี</dt><dd>{{ $provider->bank_account_name ?? '-' }}</dd></div>
                </dl>
            </x-royal.card>
        </div>

        <x-royal.card title="งานล่าสุด" icon="fa-clock-rotate-left" flush class="overflow-hidden">
            @if($provider->bookings->count() > 0)
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>เลขที่</th><th>บริการ</th><th>ลูกค้า</th><th>วันที่</th><th>สถานะ</th></tr></thead>
                        <tbody>
                            @foreach($provider->bookings as $booking)
                                <tr>
                                    <td data-label="เลขที่"><a href="{{ route('admin.service-bookings.show', $booking) }}" class="tr-link tr-code">{{ $booking->booking_number }}</a></td>
                                    <td data-label="บริการ">{{ $booking->service->name ?? '-' }}</td>
                                    <td data-label="ลูกค้า">{{ $booking->user->name ?? '-' }}</td>
                                    <td data-label="วันที่">{{ $booking->created_at->format('d/m/Y') }}</td>
                                    <td data-label="สถานะ"><x-royal.status :value="$booking->status" :label="$booking->status_text" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-royal.empty title="ยังไม่มีงาน" />
            @endif
        </x-royal.card>
    </div>

    <x-royal.card title="การดำเนินการ" icon="fa-gears">
        <div class="grid gap-3">
            @if($provider->verification_status == 'pending')
                <form action="{{ route('admin.service-providers.verify', $provider) }}" method="POST" data-confirm="อนุมัติผู้ให้บริการนี้?">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-circle-check" aria-hidden="true"></i> อนุมัติผู้ให้บริการ</button>
                </form>
                <button type="button" onclick="document.getElementById('rejectModal').showModal()" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-circle-xmark" aria-hidden="true"></i> ปฏิเสธ</button>
            @endif
            <form action="{{ route('admin.service-providers.toggle-active', $provider) }}" method="POST" data-once>
                @csrf
                @if($provider->is_active)
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-toggle-off" aria-hidden="true"></i> ปิดใช้งาน</button>
                @else
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-toggle-on" aria-hidden="true"></i> เปิดใช้งาน</button>
                @endif
            </form>
            <form action="{{ route('admin.service-providers.destroy', $provider) }}" method="POST"
                  data-confirm="ลบผู้ให้บริการนี้? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-tone="danger" data-confirm-ok="ลบผู้ให้บริการ">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบผู้ให้บริการ</button>
            </form>
        </div>
    </x-royal.card>
</div>

<dialog class="tr-dialog" id="rejectModal" aria-labelledby="rejectTitle">
    <form action="{{ route('admin.service-providers.reject', $provider) }}" method="POST" data-once>
        @csrf
        <div class="tr-modal-h is-danger"><i class="fas fa-circle-xmark" aria-hidden="true"></i><h2 id="rejectTitle">ปฏิเสธผู้ให้บริการ</h2></div>
        <div class="tr-modal-b">
            <label class="tr-label" for="reject-reason">เหตุผลที่ปฏิเสธ <span class="req">*</span></label>
            <textarea id="reject-reason" name="reason" rows="3" maxlength="500" class="tr-textarea" required></textarea>
        </div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" onclick="this.closest('dialog').close()">ยกเลิก</button>
            <button type="submit" class="tr-btn tr-btn-danger">ยืนยันปฏิเสธ</button>
        </div>
    </form>
</dialog>
@endsection
