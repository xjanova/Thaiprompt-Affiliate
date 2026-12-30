@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'Flash Deals')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     Lazada Hub — ตั้งค่า Flash Deals หน้าแรก
     "ระบบหยิบของที่ Lazada ลดราคาจริงมาขึ้นหน้าแรกเอง"

     🚨 หน้านี้เขียนลง marketplace_settings (คีย์ขึ้นต้น lazada_deals_) เท่านั้น
        และถูกอ่านกลับผ่าน App\Support\LazadaDealSettings ที่เดียว
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="Flash Deals หน้าแรก" icon="fa-bolt" sub="Chrome ของเราอ่านราคาก่อนลดจาก Lazada แล้วระบบตรวจราคาจริงและค่าคอมกับฟีดทางการ ก่อนเอาขึ้นหน้าแรก">
        <form method="POST" action="{{ route('admin.lazada-hub.flash-deals.scan') }}">
                @csrf
                <button type="submit" class="tr-btn tr-btn-primary" @disabled($isRunning)>
                    <i class="fas {{ $isRunning ? 'fa-spinner fa-spin' : 'fa-bolt' }}" aria-hidden="true"></i>
                    <span>{{ $isRunning ? ($searchesLeft > 0 ? 'กำลังค้น เหลือ '.$searchesLeft.' หน้า' : 'กำลังกวาด…') : 'กวาดเดี๋ยวนี้' }}</span>
                </button>
            </form>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="tr-btn">
                <i class="fas fa-up-right-from-square" aria-hidden="true"></i> <span>ดูหน้าแรก</span>
            </a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @if($errors->any())<div class="tr-card ![border-left:4px_solid_var(--tr-danger)] !text-[.88rem] !text-tr-ink p-5"><i class="fas fa-circle-xmark [color:var(--tr-danger)]"></i> {{ $errors->first() }}</div>@endif

    {{-- ── ไม่มีของใหม่มาหลายวัน (ปิดการกวาดไว้เองไม่เตือน) ── --}}
    @if($silentSince)
        <x-royal.alert tone="danger" title="ไม่มีของใหม่ขึ้นหน้าแรกมา {{ (int) abs($silentSince->diffInDays(now())) }} วันแล้ว">
            ได้ของครั้งสุดท้าย {{ $silentSince->copy()->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} น.
            @if(!empty($lastRun['note'])) สาเหตุรอบล่าสุด: {{ $lastRun['note'] }} @endif
            <a class="underline font-semibold" href="{{ route('admin.lazada-hub.sourcing.index') }}">ดูสถานะเครื่อง Chrome</a>
        </x-royal.alert>
    @endif

    {{-- ── สถานะตอนนี้ ── --}}
    <div class="tr-card flex !items-center !gap-[22px] !flex-wrap p-5" style="{{ $live->isEmpty() ? 'border-left:4px solid var(--tr-warning);' : 'border-left:4px solid var(--tr-success);' }};">
        <div>
            <div class="text-tr-muted text-xs font-semibold">ดีลที่โชว์อยู่หน้าแรกตอนนี้</div>
            <div class="tr-num text-[1.5rem] font-extrabold text-tr-ink">
                {{ number_format($live->count()) }} <span class="text-tr-muted text-[.8rem] font-semibold">ชิ้น</span>
            </div>
        </div>

        @if($lastRun)
            <div>
                <div class="text-tr-muted text-xs font-semibold">กวาดล่าสุด</div>
                <div class="text-[.9rem] text-tr-ink font-bold">
                    {{ \Carbon\Carbon::parse($lastRun['at'] ?? now())->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} น.
                </div>
                <div class="text-tr-muted text-xs">
                    เห็น {{ number_format($lastRun['seen'] ?? 0) }} · เข้าเกณฑ์ {{ number_format($lastRun['candidates'] ?? 0) }}
                    · ขึ้นหน้าแรก {{ number_format($lastRun['published'] ?? 0) }}
                    @if(($lastRun['expired'] ?? 0) > 0) · หมดอายุ {{ number_format($lastRun['expired']) }} @endif
                </div>
            </div>
        @endif

        <div>
            <div class="text-tr-muted text-xs font-semibold">กวาดอัตโนมัติ</div>
            <span class="tr-pill ![color:var(--tr-surface)] !text-xs" style="background:{{ $enabled ? 'var(--tr-success)' : 'var(--ink2)' }};">
                {{ $enabled ? 'เปิด · ทุก '.$rescanHours.' ชม.' : 'ปิดอยู่' }}
            </span>
        </div>

        @if(!empty($lastRun['note']) && ! $silentSince)
            <div class="[color:var(--tr-warning)] text-[.8rem] flex-1 min-w-[240px]">
                <i class="fas fa-triangle-exclamation"></i> {{ $lastRun['note'] }}
            </div>
        @elseif($live->isEmpty() && ! $silentSince)
            <div class="[color:var(--tr-warning)] text-[.8rem] flex-1 min-w-[240px]">
                <i class="fas fa-triangle-exclamation"></i> ยังไม่มีดีล — แถบ Flash Deals หน้าแรกจะไม่แสดงจนกว่าจะกวาดเจอของ
            </div>
        @endif

        @if($live->isNotEmpty())
            <form class="[margin-left:auto]" method="POST" action="{{ route('admin.lazada-hub.flash-deals.clear') }}"
                  data-confirm="ล้างดีลทั้งหมดออกจากหน้าแรก?&#10;&#10;สินค้ายังอยู่ในร้านและยังกดซื้อได้ตามเดิม — ล้างแค่ป้ายลดราคาเท่านั้น" data-confirm-tone="danger">
                @csrf
                <button type="submit" class="tr-btn tr-btn-sm">
                    <i class="fas fa-eraser"></i> <span>ล้างดีลออกจากหน้าแรก</span>
                </button>
            </form>
        @endif
    </div>

    <form class="flex flex-col gap-[18px]" method="POST" action="{{ route('admin.lazada-hub.flash-deals.update') }}">
        @csrf
        @method('PUT')

        {{-- ── สวิตช์ใหญ่ ── --}}
        <div class="tr-card flex !items-center !gap-[14px] !flex-wrap p-5" style="border-left:4px solid {{ $enabled ? 'var(--tr-success)' : 'var(--ink2)' }};">
            <label class="flex items-center gap-[10px] cursor-pointer">
                <input type="hidden" name="enabled" value="0">
                <input class="w-[20px] h-[20px] [accent-color:var(--tr-success)] cursor-pointer" type="checkbox" name="enabled" value="1" @checked(old('enabled', $enabled))>
                <span class="font-extrabold text-tr-ink text-[1rem]">กวาดดีลอัตโนมัติ</span>
            </label>
            <span class="text-tr-muted text-[.82rem]">
                ปิดตัวนี้ = หยุดกวาดตามรอบ (ปุ่ม “กวาดเดี๋ยวนี้” ยังใช้ได้เสมอ) · ดีลที่ขึ้นอยู่จะค่อย ๆ หมดอายุไปเอง
            </span>
        </div>

        {{-- ── เกณฑ์คัดของ ── --}}
        <div class="tr-card p-5">
            <div class="font-bold text-tr-ink mb-[2px]"><i class="fas fa-filter [color:var(--deep1)]"></i> เกณฑ์คัดของ</div>
            <p class="text-tr-muted text-[.8rem] [margin:0_0_14px]">
                ยิ่งเข้มยิ่งได้ของดี แต่ถ้าเข้มเกินไปจะไม่เหลือของขึ้นหน้าแรกเลย
            </p>

            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))] gap-[16px]">
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ส่วนลดขั้นต่ำ (%)</label>
                    <input type="number" name="min_discount_percent" value="{{ old('min_discount_percent', $filters['min_discount_percent']) }}" min="1" max="95" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ต่ำกว่านี้ไม่เรียกว่าดีล</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ส่วนลดสูงสุด (%)</label>
                    <input type="number" name="max_discount_percent" value="{{ old('max_discount_percent', $filters['max_discount_percent']) }}" min="1" max="99" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ลดเกินนี้ = ราคาก่อนลดไม่น่าเชื่อถือ (ผู้ขายตั้งเองได้)</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ค่าคอมขั้นต่ำ (%)</label>
                    <input type="number" step="0.1" name="min_commission_percent" value="{{ old('min_commission_percent', $filters['min_commission_percent']) }}" min="0" max="100" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ต่ำกว่านี้ไม่คุ้มพื้นที่หน้าแรก</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ราคาต่ำสุด (บาท)</label>
                    <input type="number" step="1" name="min_price" value="{{ old('min_price', (int) $filters['min_price']) }}" min="0" max="1000000" class="tr-input tr-num !w-[120px]">
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ราคาสูงสุด (บาท)</label>
                    <input type="number" step="1" name="max_price" value="{{ old('max_price', (int) $filters['max_price']) }}" min="1" max="1000000" class="tr-input tr-num !w-[120px]">
                </div>
            </div>

            <div class="[border-top:1px_solid_var(--line,rgba(0,0,0,.08))] [margin:16px_0_14px]"></div>

            <div class="font-bold text-tr-ink mb-[2px] text-[.92rem]"><i class="fas fa-shield-halved [color:var(--deep1)]"></i> ด่านคุณภาพ</div>
            <p class="text-tr-muted text-[.8rem] [margin:0_0_14px]">
                ส่วนลดอย่างเดียวเชื่อไม่ได้ — ผู้ขายตั้งราคาก่อนลดเองได้ แต่ปลอมรีวิว/ยอดขายยากกว่ามาก
            </p>

            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))] gap-[16px]">
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">เรตติ้งขั้นต่ำ (0-5)</label>
                    <input type="number" step="0.1" name="min_rating" value="{{ old('min_rating', $filters['min_rating']) }}" min="0" max="5" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">0 = ไม่ตรวจ</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">รีวิวขั้นต่ำ (ชิ้น)</label>
                    <input type="number" name="min_reviews" value="{{ old('min_reviews', $filters['min_reviews']) }}" min="0" max="100000" class="tr-input tr-num !w-[110px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ของไม่มีรีวิวจะถูกตัดออกด้วยช่องนี้</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ยอดขายขั้นต่ำ (ชิ้น)</label>
                    <input type="number" name="min_sold" value="{{ old('min_sold', $filters['min_sold']) }}" min="0" max="1000000" class="tr-input tr-num !w-[110px]">
                </div>
            </div>
        </div>

        {{-- ── เพดาน + จังหวะ ── --}}
        <div class="tr-card p-5">
            <div class="font-bold text-tr-ink mb-[2px]"><i class="fas fa-gauge-high [color:var(--deep1)]"></i> เพดานต่อรอบ + จังหวะเวลา</div>
            <p class="text-tr-muted text-[.8rem] [margin:0_0_14px]">
                Chrome ทยอยค้นรอบละไม่กี่คำ ครบทุกคำในราวหนึ่งวัน · ค่าที่ตั้งไว้ = เปิดหน้าค้น Lazada วันละไม่เกิน {{ number_format($pagesPerDay) }} หน้า
                · ราคาจริงถามฟีดทางการใหม่ทุกรอบ
            </p>

            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(190px,1fr))] gap-[16px]">
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ค้นกี่หน้าต่อคำค้น</label>
                    <input type="number" name="pages_per_keyword" value="{{ old('pages_per_keyword', $limits['pages_per_keyword']) }}" min="1" max="5" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">หน้าละ ~40 ชิ้น · ยิ่งมาก Chrome ยิ่งเปิดหน้า Lazada ถี่ เสี่ยงถูกขอยืนยันตัวตน</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">เก็บของใหม่สูงสุด (ชิ้น/รอบ)</label>
                    <input type="number" name="publish_limit" value="{{ old('publish_limit', $limits['publish_limit']) }}" min="1" max="60" class="tr-input tr-num !w-[100px]">
                    {{-- ⚠️ ต้องเขียนว่า "ต่อรอบ" ให้ชัด — ของรอบก่อนที่ยังไม่หมดอายุยังอยู่
                         วัดจริง: กวาด 2 รอบ (24 + 13) ได้ดีลรวม 31 ชิ้น ไม่ใช่ 24 --}}
                    <div class="text-tr-muted text-xs mt-[3px]">
                        ต่อ 1 รอบกวาด — ของรอบก่อนที่ยังไม่หมดอายุยังอยู่ ยอดรวมจึงมากกว่านี้ได้ ·
                        แถบหน้าแรกโชว์ 12 ชิ้นแรก ที่เหลืออยู่ในหน้า “ดูทั้งหมด”
                    </div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">คำค้นละไม่เกิน (ชิ้น)</label>
                    <input type="number" name="max_per_seed" value="{{ old('max_per_seed', $limits['max_per_seed']) }}" min="1" max="20" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">กันแถบดีลกลายเป็นของหมวดเดียวเรียงกันทั้งแถว</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ขอลิงก์ค่าคอมสูงสุด (ชิ้น/รอบ)</label>
                    <input type="number" name="link_budget" value="{{ old('link_budget', $limits['link_budget']) }}" min="1" max="120" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ตัวนี้คือคอขวด (~1.2 วิ/ชิ้น)</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">ดีลสดได้กี่ชั่วโมง</label>
                    <input type="number" name="fresh_hours" value="{{ old('fresh_hours', $freshHours) }}" min="1" max="168" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">เกินนี้แล้วยังไม่ได้ตรวจซ้ำ = ร่วงจากหน้าแรกเอง</div>
                </div>
                <div>
                    <label class="text-tr-muted block text-xs font-semibold mb-[4px]">รอบตรวจราคาซ้ำ (ชม.)</label>
                    <input type="number" name="rescan_hours" value="{{ old('rescan_hours', $rescanHours) }}" min="1" max="24" class="tr-input tr-num !w-[100px]">
                    <div class="text-tr-muted text-xs mt-[3px]">ตัวเลขบนนาฬิกานับถอยหลังหน้าแรก</div>
                </div>
            </div>

            <div class="tr-card !mt-[14px] ![background:var(--surf)] ![border-left:3px_solid_var(--tr-warning)] !text-[.8rem] !text-tr-muted ![line-height:1.7] p-5">
                <i class="fas fa-circle-info [color:var(--tr-warning)]"></i>
                <b>“ดีลสดได้กี่ชั่วโมง” ต้องมากกว่า “รอบตรวจราคาซ้ำ” เสมอ</b> — แนะนำอย่างน้อย 2 เท่า
                เผื่อรอบกวาดพลาดไป 1 ครั้ง หน้าแรกจะได้ไม่ว่างเป็นช่วง ๆ
                <br>
                <span class="text-tr-muted">หมายเหตุ: การเปลี่ยน “รอบตรวจราคาซ้ำ” ที่นี่มีผลกับนาฬิกาที่ลูกค้าเห็นเท่านั้น
                ตารางเวลาจริงของ cron ตั้งอยู่ในโค้ด (ทุก 3 ชม.) — ถ้าจะเปลี่ยนของจริงต้องแจ้งทีมพัฒนา</span>
            </div>
        </div>

        {{-- ── คำค้น ── --}}
        <div class="tr-card p-5" x-data="dealSeeds()">
            <div class="flex items-start justify-between gap-[12px] flex-wrap">
                <div>
                    <div class="font-bold text-tr-ink"><i class="fas fa-magnifying-glass [color:var(--deep1)]"></i> คำค้นที่ใช้กวาด</div>
                    <p class="text-tr-muted text-[.8rem] [margin:4px_0_0]">
                        Chrome เอาคำเหล่านี้ไปค้นบน Lazada แล้วระบบคัดเฉพาะของที่ลดราคาจริง ·
                        เลือกหมวดไว้เพื่อให้สินค้าไปอยู่ถูกหมวดบนหน้าร้าน
                    </p>
                </div>
                <button type="button" class="tr-btn tr-btn-sm" @click="add()">
                    <i class="fas fa-plus"></i> <span>เพิ่มคำค้น</span>
                </button>
            </div>

            <div class="mt-[14px] flex flex-col gap-[8px]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="flex gap-[8px] items-center flex-wrap">
                        <input type="text" :name="`seeds[${i}][keyword]`" x-model="row.keyword"
                               placeholder="เช่น หม้อทอดไร้น้ำมัน" maxlength="120"
                               class="tr-input !flex-1 !min-w-[200px]">
                        <select :name="`seeds[${i}][category]`" x-model="row.category" class="tr-select !w-[230px]">
                            <option value="">— ไม่ระบุหมวด (ลงหมวดสินค้าจาก Lazada) —</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->slug }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="tr-btn tr-btn-sm" @click="remove(i)" title="ลบคำค้นนี้">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </template>

                <p x-show="rows.length === 0" x-cloak class="text-tr-muted text-[.82rem] [margin:6px_0_0]">
                    ยังไม่มีคำค้น — กด “เพิ่มคำค้น” ก่อน ไม่งั้นบันทึกแล้วระบบจะปิดการกวาดอัตโนมัติให้
                </p>
            </div>

            <div class="text-tr-muted text-[.75rem] mt-[10px]">
                สูงสุด 40 คำ · คำซ้ำจะถูกตัดออกให้อัตโนมัติ · คำใหม่ถูกค้นภายในราวหนึ่งวัน หรือกด “กวาดเดี๋ยวนี้” ให้ค้นเลย
            </div>
        </div>

        <div class="flex gap-[10px] flex-wrap">
            <button type="submit" class="tr-btn tr-btn-primary">
                <i class="fas fa-floppy-disk"></i> <span>บันทึกการตั้งค่า</span>
            </button>
            <span class="text-tr-muted text-[.8rem] [align-self:center]">
                บันทึกแล้วมีผลกับรอบกวาดถัดไป · เกณฑ์ที่แก้ใช้กับผลค้นที่มีอยู่ได้เลย
            </span>
        </div>
    </form>

    {{-- ── ดีลที่โชว์อยู่ตอนนี้ ── --}}
    <div class="tr-card !p-0 !overflow-hidden">
        <div class="[padding:14px_16px]">
            <div class="font-bold text-tr-ink"><i class="fas fa-list [color:var(--deep1)]"></i> ดีลที่โชว์อยู่ตอนนี้</div>
            <p class="text-tr-muted text-[.8rem] [margin:4px_0_0]">เรียงตามส่วนลด · 12 ชิ้นแรกคือที่โผล่บนแถบหน้าแรก</p>
        </div>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>สินค้า</th>
                        <th class="num">ราคา</th>
                        <th class="text-center">ลด</th>
                        <th class="text-center">เรตติ้ง</th>
                        <th class="num">ขายแล้ว</th>
                        <th class="num">PV</th>
                        <th>ตรวจล่าสุด</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($live as $index => $product)
                        <tr class="[border-top:1px_solid_var(--line,rgba(0,0,0,.06))]" style="{{ $index === 12 ? 'border-top:2px dashed var(--ink2);' : '' }};">
                            <td class="text-tr-muted" data-label="#">{{ $index + 1 }}</td>
                            <td class="text-tr-ink max-w-[340px]" data-label="สินค้า">
                                <a class="text-tr-ink no-underline" href="{{ route('shop.show', $product->slug ?: $product->id) }}" target="_blank" rel="noopener"
>
                                    {{ \Illuminate\Support\Str::limit($product->name, 68) }}
                                </a>
                            </td>
                            <td data-label="ราคา" class="num whitespace-nowrap">
                                <b class="text-tr-ink">฿{{ number_format($product->price, 0) }}</b>
                                <span class="text-tr-muted [text-decoration:line-through] text-[.78rem]">฿{{ number_format($product->compare_at_price, 0) }}</span>
                            </td>
                            <td class="text-center" data-label="ลด">
                                <span class="tr-pill ![background:var(--tr-danger-fill)] !text-white !text-xs">-{{ $product->deal_discount_percent }}%</span>
                            </td>
                            <td class="text-center" data-label="เรตติ้ง">
                                {{ $product->rating_average > 0 ? number_format((float) $product->rating_average, 1) : '—' }}
                            </td>
                            <td data-label="ขายแล้ว" class="num">{{ number_format($product->sales_count) }}</td>
                            <td data-label="PV" class="num">{{ number_format((float) $product->pv_value, 2) }}</td>
                            <td data-label="ตรวจล่าสุด" class="text-tr-muted">
                                {{ optional($product->deal_verified_at)->timezone('Asia/Bangkok')->format('d/m H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty title="ยังไม่มีดีล กด “กวาดเดี๋ยวนี้” ให้ Chrome ไปหาของที่ลดราคาจริงมาให้" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
/**
 * ตัวจัดการรายการคำค้น (เพิ่ม/ลบแถว)
 *
 * ⚠️ ชื่อ input ต้องเป็น seeds[i][keyword] โดย i เรียงต่อกันไม่ข้าม
 *    จึงผูก :name กับดัชนีของ x-for ไม่ใช่กับ uid ของแถว
 *    (uid มีไว้ให้ :key เท่านั้น — ถ้าใช้ index เป็น key แถวจะสลับค่ากันตอนลบกลางลิสต์)
 */
function dealSeeds() {
    return {
        uid: 0,
        rows: [],

        init() {
            const initial = @json(array_values($seeds));
            this.rows = initial.map((row) => ({
                uid: ++this.uid,
                keyword: row.keyword ?? '',
                category: row.category ?? '',
            }));
        },

        add() {
            this.rows.push({ uid: ++this.uid, keyword: '', category: '' });
        },

        remove(index) {
            this.rows.splice(index, 1);
        },
    };
}
</script>
@endpush
@endsection
