@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการจอง')

@section('content')
@php($place = $booking->locations->firstWhere('type', 'service_location'))
<x-royal.page-header :title="$booking->display_name" icon="fa-calendar-check" :sub="$booking->booking_number" :back="route('admin.service-bookings.index')">
    @include('admin.service-bookings._status')
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 grid gap-5 min-w-0">
        <div class="grid md:grid-cols-2 gap-5 items-start">
            <x-royal.card title="ข้อมูลลูกค้า" icon="fa-user">
                <dl class="tr-dl">
                    <div><dt>ชื่อ</dt><dd>{{ $booking->user->name ?? '-' }}</dd></div>
                    <div><dt>อีเมล</dt><dd>{{ $booking->user->email ?? '-' }}</dd></div>
                    <div><dt>เบอร์โทร</dt><dd>{{ $place?->contact_phone ?? $booking->user->phone ?? '-' }}</dd></div>
                </dl>
            </x-royal.card>

            <x-royal.card title="ผู้ให้บริการ" icon="fa-user-tie">
                @if($booking->provider)
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd><a href="{{ route('admin.service-providers.show', $booking->provider) }}" class="tr-link">{{ $booking->provider->name }}</a></dd></div>
                        <div><dt>เบอร์โทร</dt><dd>{{ $booking->provider->phone ?? '-' }}</dd></div>
                        @if($booking->provider_accepted_at)
                            <div><dt>รับงานเมื่อ</dt><dd>{{ $booking->provider_accepted_at->format('d/m/Y H:i') }}</dd></div>
                        @endif
                    </dl>
                @elseif(in_array($booking->status, ['completed', 'cancelled']))
                    <x-royal.empty title="ไม่มีผู้ให้บริการ" icon="fa-user-slash" />
                @else
                    <x-royal.empty title="กำลังหาผู้ให้บริการ..." icon="fa-hourglass-half" />
                @endif
            </x-royal.card>
        </div>

        @if($place)
            <x-royal.card title="สถานที่ให้บริการ" icon="fa-location-dot">
                <p class="m-0">{{ $place->address }}</p>
                @if($place->landmark)
                    <p class="tr-hint mt-2"><i class="fas fa-building" aria-hidden="true"></i> {{ $place->landmark }}</p>
                @endif
            </x-royal.card>
        @endif

        @if($job)
            <x-royal.card title="สิ่งที่ลูกค้าแจ้งตอนเรียก" icon="fa-clipboard-question">
                <dl class="tr-dl">
                    <div><dt>เรื่อง</dt><dd>{{ $job['headline'] }}</dd></div>
                    <div><dt>เวลา</dt><dd>{{ $job['when_text'] }}</dd></div>
                    @foreach($job['answers'] as $a)<div><dt>{{ $a['label'] }}</dt><dd>{{ $a['text'] }}</dd></div>@endforeach
                    @if($job['destination'])<div><dt>{{ $job['destination']['label'] }}</dt><dd>{{ $job['destination']['address'] }}</dd></div>@endif
                    <div><dt>ค่างานที่ตกลงกัน</dt><dd>{{ $job['agreed_price'] !== null ? '฿'.number_format($job['agreed_price'], 2) : 'ยังไม่ได้สรุปในระบบ' }}</dd></div>
                    @if($job['payment'] && $job['payment']['state'] !== 'none')
                        <div><dt>จ่ายค่างานผ่านแพลตฟอร์ม</dt><dd>{{ ['held' => 'พักเงินไว้', 'disputed' => 'พักไว้ รอทีมงานตัดสิน', 'released' => 'จ่ายคนรับงานแล้ว', 'refunded' => 'คืนลูกค้าแล้ว'][$job['payment']['state']] ?? $job['payment']['state'] }}
                            @if($job['payment']['state'] !== 'refunded') · คนรับงาน ฿{{ number_format($job['payment']['provider_amount'], 2) }} · GP ฿{{ number_format($job['payment']['gp_amount'], 2) }}@endif
                            @if($job['payment']['refunded_amount'] > 0) · คืน ฿{{ number_format($job['payment']['refunded_amount'], 2) }}@endif</dd></div>
                    @endif
                </dl>
                @include('admin.order-chat._order-link', ['chatType' => 'service', 'chatOrderId' => $booking->id])
            </x-royal.card>
        @endif

        @if($booking->customer_notes)
            <div class="tr-alert is-info">
                <i class="fas fa-comment" aria-hidden="true"></i>
                <div><strong>หมายเหตุจากลูกค้า</strong><p class="m-0">{{ $booking->customer_notes }}</p></div>
            </div>
        @endif

        @if($booking->status === 'cancelled' && $booking->cancellation_reason)
            <div class="tr-alert is-danger">
                <i class="fas fa-ban" aria-hidden="true"></i>
                <div><strong>เหตุผลที่ยกเลิก</strong><p class="m-0">{{ $booking->cancellation_reason }}</p></div>
            </div>
        @endif
    </div>

    <div class="grid gap-5 min-w-0">
        <x-royal.card title="สรุปการจอง" icon="fa-clipboard-list">
            <dl class="tr-dl">
                <div><dt>วันที่นัดหมาย</dt><dd>{{ $booking->scheduled_at?->format('d/m/Y') ?? '-' }}</dd></div>
                <div><dt>เวลา</dt><dd>{{ $booking->scheduled_at ? $booking->scheduled_at->format('H:i').' น.' : '-' }}</dd></div>
                <div><dt>ระยะเวลา</dt><dd>{{ $booking->service_duration_minutes ?? $booking->service?->duration_minutes ?? '-' }} นาที</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="ราคา" icon="fa-receipt">
            <dl class="tr-dl mb-3">
                <div><dt>{{ $job ? 'ค่าธรรมเนียมเรียกบริการ' : 'ค่าบริการ' }}</dt><dd class="tr-num">฿{{ number_format($booking->base_price ?? 0, 2) }}</dd></div>
                @if($booking->distance_price > 0)
                    <div><dt>ค่าระยะทาง</dt><dd class="tr-num">฿{{ number_format($booking->distance_price, 2) }}</dd></div>
                @endif
                @if(! $job && $booking->platform_fee_amount > 0)
                    <div><dt>ค่าแพลตฟอร์ม</dt><dd class="tr-num">฿{{ number_format($booking->platform_fee_amount, 2) }}</dd></div>
                @endif
            </dl>
            <div class="tr-total"><span class="tr-hint">รวมทั้งหมด</span><b>฿{{ number_format($booking->total_amount ?? 0, 2) }}</b></div>
        </x-royal.card>

        @php($canAssign = ! $booking->provider && in_array($booking->status, ['paid', 'waiting_provider']))
        @php($canCancel = in_array($booking->status, ['pending', 'paid']))
        @if($canAssign || $canCancel)
            <x-royal.card title="จัดการ" icon="fa-gears">
                <div class="grid gap-3">
                    @if($canAssign)
                        <button type="button" class="tr-btn tr-btn-primary tr-btn-block" onclick="document.getElementById('assignModal').showModal()"><i class="fas fa-user-plus" aria-hidden="true"></i> มอบหมายผู้ให้บริการ</button>
                    @endif
                    @if($canCancel)
                        <button type="button" class="tr-btn tr-btn-danger tr-btn-block" onclick="document.getElementById('cancelModal').showModal()"><i class="fas fa-xmark" aria-hidden="true"></i> ยกเลิกการจอง</button>
                    @endif
                </div>
            </x-royal.card>
        @endif
    </div>
</div>

@if($canAssign)
    <dialog class="tr-dialog" id="assignModal" aria-labelledby="assignTitle">
        <form action="{{ route('admin.service-bookings.assign-provider', $booking) }}" method="POST" data-once>
            @csrf
            <div class="tr-modal-h"><i class="fas fa-user-plus" aria-hidden="true"></i><h2 id="assignTitle">มอบหมายผู้ให้บริการ</h2></div>
            <div class="tr-modal-b grid gap-4">
                <div>
                    <label class="tr-label" for="assign-provider">ผู้ให้บริการที่ว่าง <span class="req">*</span></label>
                    <select id="assign-provider" name="provider_id" class="tr-select" required>
                        <option value="">-- เลือกผู้ให้บริการ --</option>
                        @foreach($availableProviders as $p)
                            <option value="{{ $p->id }}">{{ $p->name ?? $p->display_name }} (คะแนน {{ number_format($p->rating ?? 0, 1) }}){{ in_array($p->id, $offHoursIds, true) ? ' · นอกเวลาทำงาน' : '' }}</option>
                        @endforeach
                    </select>
                    @if($availableProviders->isEmpty())<p class="tr-help">ตอนนี้ไม่มีผู้ให้บริการที่ว่าง</p>@endif
                </div>
                <div>
                    <label class="tr-label" for="assign-minutes">ให้เวลาตอบรับ (นาที)</label>
                    <input type="number" id="assign-minutes" name="response_minutes" value="15" min="5" max="60" class="tr-input tr-num">
                </div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" onclick="this.closest('dialog').close()">ปิด</button>
                <button type="submit" class="tr-btn tr-btn-primary">มอบหมาย</button>
            </div>
        </form>
    </dialog>
@endif

@if($canCancel)
    <dialog class="tr-dialog" id="cancelModal" aria-labelledby="cancelTitle">
        <form action="{{ route('admin.service-bookings.cancel', $booking) }}" method="POST" data-once>
            @csrf
            <div class="tr-modal-h is-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><h2 id="cancelTitle">ยกเลิกการจอง {{ $booking->booking_number }}</h2></div>
            <div class="tr-modal-b">
                <p class="mt-0">ถ้าลูกค้าชำระเงินแล้ว ระบบจะคืนเงินตามกติกาการยกเลิก และย้อนกลับไม่ได้</p>
                <label class="tr-label" for="cancel-reason">เหตุผล <span class="req">*</span></label>
                <textarea id="cancel-reason" name="reason" rows="3" maxlength="500" class="tr-textarea" required></textarea>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" onclick="this.closest('dialog').close()">ปิด</button>
                <button type="submit" class="tr-btn tr-btn-danger">ยืนยันยกเลิกการจอง</button>
            </div>
        </form>
    </dialog>
@endif
@endsection
