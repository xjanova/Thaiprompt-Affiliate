@extends('layouts.admin-royal')

@section('title', 'ปฏิทินห้องว่าง - ' . $roomType->name)

@section('content')
@php
    $first = \Carbon\Carbon::create((int) $year, (int) $month, 1);
    $prev = $first->copy()->subMonth();
    $next = $first->copy()->addMonth();
    $days = $calendar->keyBy(fn ($a) => $a->date->format('Y-m-d'));
    $thaiMonths = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    $monthUrl = fn ($d) => route('admin.hotels.rooms.availability', [$hotel->id, $roomType->id, 'month' => $d->month, 'year' => $d->year]);
@endphp
<div x-data="{ start: @js(old('start_date', '')), end: @js(old('end_date', '')), action: @js(old('action', 'update_price')),
              pick(date) { if (!this.start || this.end !== this.start || date < this.start) { this.start = date; this.end = date; } else { this.end = date; } } }">
    <x-royal.page-header title="ปฏิทินห้องว่าง" icon="fa-calendar-days" :sub="$roomType->name.' · '.$hotel->name" :back="route('admin.hotels.rooms.index', $hotel->id)">
        <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $roomType->id]) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูข้อมูลห้อง</a>
    </x-royal.page-header>

    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ปฏิทินความพร้อม" icon="fa-calendar" class="xl:col-span-2">
            <div class="flex items-center justify-between gap-3 mb-3">
                <a href="{{ $monthUrl($prev) }}" class="tr-btn" aria-label="เดือนก่อนหน้า"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
                <b class="text-lg">{{ $thaiMonths[$first->month] }} {{ $first->year + 543 }}</b>
                <a href="{{ $monthUrl($next) }}" class="tr-btn" aria-label="เดือนถัดไป"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
            </div>
            <div class="grid grid-cols-7 gap-1 text-center text-sm font-semibold text-tr-muted mb-1">
                @foreach(['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'] as $dow)<div>{{ $dow }}</div>@endforeach
            </div>
            <div class="grid grid-cols-7 gap-1">
                @for($i = 0; $i < $first->dayOfWeek; $i++)<div></div>@endfor
                @for($d = 1; $d <= $first->daysInMonth; $d++)
                    @php($date = $first->copy()->day($d)->format('Y-m-d'))
                    @php($row = $days->get($date))
                    <button type="button" @click="pick('{{ $date }}')"
                            class="min-w-0 rounded-lg border p-1 md:p-2 text-left {{ $date === now()->format('Y-m-d') ? 'border-tr-gold-line' : 'border-tr-border' }} {{ ! $row ? 'bg-tr-sunken' : ($row->is_available && $row->available_rooms > 0 ? 'bg-tr-success-soft' : 'bg-tr-danger-soft') }}"
                            :class="start && '{{ $date }}' >= start && '{{ $date }}' <= (end || start) ? 'ring-2 ring-tr-gold' : ''">
                        <b class="block">{{ $d }}</b>
                        @if($row)
                            <span class="block text-xs truncate">{{ $row->available_rooms }} ห้อง</span>
                            <span class="block text-[10px] md:text-xs truncate tr-num"><span class="hidden md:inline">฿</span>{{ number_format($row->price) }}</span>
                        @else
                            <span class="block text-xs text-tr-muted">-</span>
                        @endif
                    </button>
                @endfor
            </div>
            <p class="tr-hint mb-0 mt-3">สีเขียว = มีห้องว่าง · สีแดง = ห้องเต็มหรือปิด · เทา = ยังไม่ได้ตั้งปฏิทิน · กดวันแรกแล้วกดวันสุดท้ายเพื่อเลือกช่วง</p>
        </x-royal.card>

        <div class="grid gap-5 min-w-0">
            <x-royal.card title="ข้อมูลห้อง" icon="fa-bed">
                <dl class="tr-dl">
                    <div><dt>จำนวนห้องทั้งหมด</dt><dd>{{ $roomType->total_rooms }} ห้อง</dd></div>
                    <div><dt>ราคาพื้นฐาน</dt><dd class="tr-num">฿{{ number_format($roomType->base_price) }}</dd></div>
                    @if($roomType->weekend_price)<div><dt>ราคาวันหยุด</dt><dd class="tr-num">฿{{ number_format($roomType->weekend_price) }}</dd></div>@endif
                </dl>
            </x-royal.card>

            <x-royal.card title="แก้ไขห้องว่างและราคา" icon="fa-pen">
                <form method="POST" action="{{ route('admin.hotels.rooms.availability.update', [$hotel->id, $roomType->id]) }}" data-once class="grid gap-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="tr-label" for="av-start">ตั้งแต่วันที่ <span class="req">*</span></label>
                            <input type="date" id="av-start" name="start_date" class="tr-input" x-model="start" required>
                        </div>
                        <div>
                            <label class="tr-label" for="av-end">ถึงวันที่ <span class="req">*</span></label>
                            <input type="date" id="av-end" name="end_date" class="tr-input" x-model="end" :min="start" required>
                        </div>
                    </div>
                    <div>
                        <label class="tr-label" for="av-action">การทำรายการ</label>
                        <select id="av-action" name="action" class="tr-select" x-model="action">
                            <option value="update_price">ปรับราคา</option>
                            <option value="block">ปิดรับจอง</option>
                            <option value="unblock">เปิดรับจอง</option>
                        </select>
                    </div>
                    <div x-show="action === 'update_price'">
                        <label class="tr-label" for="av-price">ราคา (บาท) <span class="req">*</span></label>
                        <input type="number" id="av-price" name="price" step="0.01" min="0" class="tr-input tr-num" value="{{ old('price') }}" :required="action === 'update_price'" :disabled="action !== 'update_price'">
                    </div>
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">บันทึก</button>
                </form>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
