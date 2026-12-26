@extends('layouts.admin-royal')

@section('title', 'รายละเอียดเจ้าของโรงแรม')

@section('content')
<div x-data="ownerBlock()">
    <x-royal.page-header :title="$hotelOwner->name" icon="fa-user-tie" :sub="'เจ้าของโรงแรม #'.$hotelOwner->id" :back="route('admin.hotel-owners.index')">
        <x-royal.status :value="$hotelOwner->blocked_at ? 'suspended' : 'active'" :label="$hotelOwner->blocked_at ? 'ถูกบล็อก' : 'ใช้งานปกติ'" />
        @can('update', $hotelOwner)
        <a href="{{ route('admin.hotel-owners.edit', $hotelOwner->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไขข้อมูล</a>
        @if($hotelOwner->blocked_at)
            <button type="button" class="tr-btn tr-btn-success" :disabled="busy" @click="ask('unblock')"><i class="fas fa-lock-open" aria-hidden="true"></i> ยกเลิกบล็อก</button>
        @else
            <button type="button" class="tr-btn tr-btn-danger-outline" :disabled="busy" @click="ask('block')"><i class="fas fa-ban" aria-hidden="true"></i> บล็อกบัญชี</button>
        @endif
        @endcan
    </x-royal.page-header>

    @cannot('update', $hotelOwner)
        <div class="mb-5">@include('admin.users._staff-locked')</div>
    @endcannot

    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ข้อมูลบัญชี" icon="fa-address-card">
            <dl class="tr-dl">
                <div><dt>อีเมล</dt><dd>{{ $hotelOwner->email }}</dd></div>
                <div><dt>เบอร์โทรศัพท์</dt><dd>{{ $hotelOwner->phone ?? '-' }}</dd></div>
                <div><dt>วันที่เข้าร่วม</dt><dd>{{ $hotelOwner->created_at->format('d/m/Y') }}</dd></div>
            </dl>
        </x-royal.card>

        <div class="xl:col-span-2 grid gap-5 min-w-0">
            @if($hotelOwner->managedHotel)
                <x-royal.card title="โรงแรมที่ดูแล" icon="fa-hotel">
                    <x-slot:actions>
                        <a href="{{ route('admin.hotels.show', $hotelOwner->managedHotel->id) }}" class="tr-btn tr-btn-sm">ดูรายละเอียดโรงแรม</a>
                    </x-slot:actions>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <b class="text-base block">{{ $hotelOwner->managedHotel->name }}</b>
                            <span class="tr-hint block">{{ $hotelOwner->managedHotel->address }}</span>
                            <span class="tr-hint block">{{ $hotelOwner->managedHotel->city }}, {{ $hotelOwner->managedHotel->country }}</span>
                        </div>
                        <div class="flex gap-2">
                            <span class="tr-pill">{{ ucfirst($hotelOwner->managedHotel->type) }}</span>
                            <x-royal.status :value="$hotelOwner->managedHotel->is_active ? 'active' : 'inactive'" :label="$hotelOwner->managedHotel->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                        </div>
                    </div>
                </x-royal.card>

                @if($statistics)
                    <x-royal.stats :items="[
                        ['label' => 'การจองทั้งหมด', 'value' => number_format($statistics['total_bookings']), 'icon' => 'fa-calendar-check'],
                        ['label' => 'เสร็จสิ้นแล้ว', 'value' => number_format($statistics['completed_bookings']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
                        ['label' => 'รายได้รวม', 'value' => '฿'.number_format($statistics['total_revenue'], 2), 'icon' => 'fa-coins', 'tone' => 'success'],
                        ['label' => 'คะแนนเฉลี่ย', 'value' => $statistics['average_rating'], 'icon' => 'fa-star', 'note' => number_format($statistics['total_reviews']).' รีวิว'],
                        ['label' => 'ห้องพักทั้งหมด', 'value' => number_format($statistics['total_rooms']), 'icon' => 'fa-bed'],
                    ]" />
                @endif
            @else
                <x-royal.card>
                    <x-royal.empty title="ยังไม่มีโรงแรมที่ดูแล" text="เจ้าของโรงแรมท่านนี้ยังไม่ได้รับมอบหมายโรงแรม" icon="fa-hotel">
                        @can('update', $hotelOwner)
                            <a href="{{ route('admin.hotel-owners.edit', $hotelOwner->id) }}" class="tr-btn tr-btn-primary">กำหนดโรงแรม</a>
                        @endcan
                    </x-royal.empty>
                </x-royal.card>
            @endif
        </div>
    </div>

    <dialog class="tr-dialog" x-ref="dlg" aria-labelledby="blockTitle">
        <div class="tr-modal-h" :class="action === 'block' && 'is-danger'"><i class="fas" :class="action === 'block' ? 'fa-ban' : 'fa-lock-open'" aria-hidden="true"></i><h2 id="blockTitle" x-text="action === 'block' ? 'บล็อกบัญชีเจ้าของโรงแรม' : 'ยกเลิกบล็อกบัญชี'"></h2></div>
        <div class="tr-modal-b">
            <p class="m-0" x-text="action === 'block' ? 'บัญชีนี้จะใช้งานระบบไม่ได้ และโรงแรมที่ดูแลจะถูกปิดใช้งานด้วย ยืนยันหรือไม่?' : 'คืนสิทธิ์การใช้งานให้บัญชีนี้ (โรงแรมที่ถูกปิดไว้ต้องเปิดเองอีกครั้ง) ยืนยันหรือไม่?'"></p>
        </div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" @click="$refs.dlg.close()">ปิด</button>
            <button type="button" class="tr-btn" :class="action === 'block' ? 'tr-btn-danger' : 'tr-btn-primary'" :disabled="busy" @click="send()">ยืนยัน</button>
        </div>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
function ownerBlock() {
    const urls = {
        block: @js(route('admin.hotel-owners.block', $hotelOwner->id)),
        unblock: @js(route('admin.hotel-owners.unblock', $hotelOwner->id))
    };
    return {
        action: 'block',
        busy: false,
        ask(action) { this.action = action; this.$refs.dlg.showModal(); },
        async send() {
            this.busy = true;
            try {
                const res = await fetch(urls[this.action], {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) throw new Error(data.message || 'ทำรายการไม่สำเร็จ');
                location.reload();
            } catch (e) {
                this.$refs.dlg.close();
                this.busy = false;
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: e.message } }));
            }
        }
    }
}
</script>
@endpush
