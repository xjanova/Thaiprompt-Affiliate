@extends('layouts.admin-royal')

@section('title', 'เครดิตดูดวงฟรีรายคน')

@section('content')
{{-- เครดิตฟรีรายคน — โต๊ะจัดการ: เลือกคนทางซ้าย คำสั่งอยู่ในแผงขวา · ฟอร์ม/route เดิมทั้งหมด --}}
<div x-data="{ showAddForm: @js($errors->any()) }">
<x-royal.page-header title="เครดิตดูดวงฟรีรายคน" icon="fa-gift" sub="เพิ่มเครดิต / รีเซ็ตสิทธิ์ฟรี / ให้ดูฟรีไม่จำกัดเป็นรายคน">
    <button type="button" @click="showAddForm = !showAddForm" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเครดิตผู้ใช้</button>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ผู้ใช้ทั้งหมด', 'value' => number_format($stats['total_users']), 'unit' => 'คน', 'icon' => 'fa-users'],
        ['label' => 'ดูฟรีไม่จำกัด', 'value' => number_format($stats['unlimited_users']), 'unit' => 'คน', 'icon' => 'fa-star'],
        ['label' => 'มีเครดิตเหลือ', 'value' => number_format($stats['users_with_credits']), 'unit' => 'คน', 'icon' => 'fa-ticket', 'tone' => 'success'],
        ['label' => 'เครดิตแจกทั้งหมด', 'value' => number_format($stats['total_credits_given']), 'icon' => 'fa-gift', 'note' => 'ใช้ไปแล้ว '.number_format($stats['total_credits_used'])],
    ]" />

    <section class="tr-card" x-show="showAddForm" x-cloak>
        <div class="tr-card-h"><i class="fas fa-gift" aria-hidden="true"></i><h2>เพิ่มเครดิตให้ผู้ใช้</h2></div>
        <form action="{{ route('admin.fortune.credits.add-credits') }}" method="POST" class="tr-card-body space-y-4" data-once>
            @csrf
            <div class="grid md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div><label class="tr-label" for="cr-uid">Facebook User ID <span class="req">*</span></label><input id="cr-uid" type="text" name="facebook_user_id" value="{{ old('facebook_user_id') }}" required placeholder="เช่น 1234567890" class="tr-input"></div>
                <div><label class="tr-label" for="cr-name">ชื่อผู้ใช้ (ถ้ามี)</label><input id="cr-name" type="text" name="facebook_user_name" value="{{ old('facebook_user_name') }}" placeholder="ชื่อ Facebook" class="tr-input"></div>
                <div><label class="tr-label" for="cr-amount">จำนวนเครดิต <span class="req">*</span></label><input id="cr-amount" type="number" name="amount" required min="1" max="999" value="{{ old('amount', 5) }}" class="tr-input"></div>
                <div><label class="tr-label" for="cr-note">หมายเหตุ</label><input id="cr-note" type="text" name="note" value="{{ old('note') }}" placeholder="เหตุผลที่เพิ่ม" class="tr-input"></div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเครดิต</button>
                <button type="button" @click="showAddForm = false" class="tr-btn">ยกเลิก</button>
            </div>
        </form>
    </section>

    <x-royal.desk :ids="$credits->pluck('id')" title="จัดการเครดิต" icon="fa-gift">
        <section class="tr-card">
            <x-royal.toolbar :action="route('admin.fortune.credits.index')" search="search" placeholder="ค้นหา Facebook User ID หรือชื่อ">
                <label class="tr-check-row"><input type="checkbox" name="has_credits" value="1" class="tr-check" @checked(request('has_credits'))> มีเครดิตเหลือ</label>
                <label class="tr-check-row"><input type="checkbox" name="unlimited" value="1" class="tr-check" @checked(request('unlimited'))> ไม่จำกัด</label>
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th class="num">เครดิตเหลือ</th><th>สถานะพิเศษ</th><th>อัปเดตล่าสุด</th></tr></thead>
                    <tbody>
                        @forelse($credits as $credit)
                            <tr data-row="{{ $credit->id }}">
                                <td data-label="ผู้ใช้"><span><button type="button" class="tr-rowlink" data-open="{{ $credit->id }}">{{ $credit->facebook_user_name ?? '-' }}</button><span class="sub tr-code">{{ $credit->facebook_user_id }}</span></span></td>
                                <td data-label="เครดิตเหลือ" class="num"><span>{{ number_format($credit->getRemainingCredits()) }}<span class="sub">ใช้ {{ $credit->credits_used }} / {{ $credit->bonus_credits }}</span></span></td>
                                <td data-label="สถานะพิเศษ">
                                    @if($credit->isCurrentlyUnlimited())<x-royal.status tone="info" icon="fa-star" label="ไม่จำกัด" />
                                    @elseif($credit->isDailyResetActive())<x-royal.status tone="success" icon="fa-rotate" label="รีเซ็ตวันนี้" />
                                    @elseif($credit->getRemainingCredits() > 0)<x-royal.status tone="neutral" icon="fa-ticket" label="มีเครดิต" />
                                    @else <span class="text-tr-muted">—</span>@endif
                                </td>
                                <td data-label="อัปเดตล่าสุด" class="whitespace-nowrap"><span>{{ $credit->updated_at?->format('d/m/Y') ?? '—' }}<span class="sub">{{ $credit->updated_at?->format('H:i') }} น.</span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty icon="fa-gift" title="ยังไม่มีข้อมูลเครดิตพิเศษ" text="กด “เพิ่มเครดิตผู้ใช้” เพื่อเริ่มต้น" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $credits->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($credits as $credit)
                @php $tpWho = $credit->facebook_user_name ?: $credit->facebook_user_id; @endphp
                <div data-detail="{{ $credit->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div><b>{{ $credit->facebook_user_name ?? '-' }}</b><span class="block tr-code">{{ $credit->facebook_user_id }}</span></div>
                        <div class="tr-total"><span class="text-tr-muted">เครดิตเหลือ</span><b>{{ number_format($credit->getRemainingCredits()) }}</b></div>
                        <dl class="tr-dl">
                            <div><dt>ช่องทาง</dt><dd>{{ $credit->platform ?: '—' }}</dd></div>
                            <div><dt>ใช้ไป / ได้รับ</dt><dd class="tr-num">{{ $credit->credits_used }} / {{ $credit->bonus_credits }}</dd></div>
                            <div><dt>ดูฟรีไม่จำกัด</dt><dd>{{ $credit->isCurrentlyUnlimited() ? 'เปิด' : 'ปิด' }}@if($credit->isCurrentlyUnlimited() && $credit->unlimited_until) · ถึง {{ $credit->unlimited_until->format('d/m/Y') }}@endif</dd></div>
                            <div><dt>หมายเหตุ</dt><dd>{{ $credit->note ?? '—' }}</dd></div>
                        </dl>

                        <div class="space-y-2">
                            <form action="{{ route('admin.fortune.credits.reset-daily', $credit) }}" method="POST" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ตสิทธิ์ฟรีวันนี้</button>
                            </form>
                            <form action="{{ route('admin.fortune.credits.set-unlimited', $credit) }}" method="POST" data-once>
                                @csrf
                                <input type="hidden" name="is_unlimited" value="{{ $credit->is_unlimited ? 0 : 1 }}">
                                <button type="submit" class="tr-btn tr-btn-block"><i class="fas {{ $credit->is_unlimited ? 'fa-stop' : 'fa-star' }}" aria-hidden="true"></i> {{ $credit->is_unlimited ? 'ปิดดูฟรีไม่จำกัด' : 'เปิดดูฟรีไม่จำกัด' }}</button>
                            </form>
                        </div>
                    </div>
                    <div class="tr-desk-f">
                        <form action="{{ route('admin.fortune.credits.reset-all', $credit) }}" method="POST" data-once
                              data-confirm="ยืนยันรีเซ็ตเครดิตทั้งหมดของ {{ $tpWho }}?" data-confirm-tone="danger" data-confirm-ok="รีเซ็ต">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-arrows-rotate" aria-hidden="true"></i> รีเซ็ตทั้งหมด</button>
                        </form>
                        <form action="{{ route('admin.fortune.credits.destroy', $credit) }}" method="POST" data-once
                              data-confirm="ยืนยันลบข้อมูลเครดิตของ {{ $tpWho }}?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                            @csrf @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>
</div>
@endsection
