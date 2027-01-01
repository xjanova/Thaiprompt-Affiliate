@extends('layouts.admin-royal')

@section('own-errors', '1')
@section('title', $pageTitle)

@php
    $online = $workers->contains(fn ($w) => $w->isOnline());
    $captcha = $workers->first(fn ($w) => $w->captcha && $w->isOnline());
    $target = $categories->count() * $settings['daily_per_category'];
    $originText = ['auto' => 'อัตโนมัติ', 'eve' => 'Eve หาให้ลูกค้า', 'manual' => 'เพิ่มเอง'];
    $jobText = ['search' => 'ค้นหา', 'product' => 'เปิดหน้าสินค้า', 'order' => 'สั่งซื้อ'];
@endphp

@section('content')
<x-royal.page-header :title="$pageTitle" icon="fa-magnifying-glass" sub="Chrome บนเครื่องของเราหาของขายดีจาก Lazada บวกกำไรแล้วลงขายในร้านทางการให้เอง">
    <form method="POST" action="{{ route('admin.lazada-hub.sourcing.run') }}">
        @csrf
        <button class="tr-btn tr-btn-primary" @disabled(! $online)><i class="fas fa-play" aria-hidden="true"></i> หาของตอนนี้</button>
    </form>
    <a class="tr-btn" href="{{ route('admin.lazada-hub.sourcing.keywords') }}"><i class="fas fa-tags" aria-hidden="true"></i> คำค้นและแคมเปญ</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif

    @if($token = session('sourcing_token'))
        <x-royal.card title="โทเคนของเครื่องใหม่" icon="fa-key">
            <p class="tr-hint mb-3">คัดลอกไปวางในหน้าตั้งค่าของส่วนขยายตอนนี้เลย ปิดหน้านี้แล้วจะดูซ้ำไม่ได้</p>
            <div class="flex flex-wrap items-center gap-2" x-data="{ done: false }">
                <input class="tr-input tr-code flex-1 min-w-[240px]" readonly value="{{ $token }}" x-ref="token" @focus="$el.select()" aria-label="โทเคน">
                <button type="button" class="tr-btn tr-btn-gold" @click="$refs.token.select(); navigator.clipboard.writeText($refs.token.value).then(() => done = true)">
                    <i class="fas fa-copy" aria-hidden="true"></i> <span x-text="done ? 'คัดลอกแล้ว' : 'คัดลอก'">คัดลอก</span>
                </button>
            </div>
        </x-royal.card>
    @endif

    @if($captcha)
        <x-royal.alert tone="warning">
            Lazada ขอให้ยืนยันตัวตนที่เครื่อง {{ $captcha->name }}
            @if($captcha->captcha_retry_at)
                ระบบพักอยู่และจะลองใหม่เอง{{ $captcha->captcha_retry_at->isFuture() ? 'เวลา '.$captcha->captcha_retry_at->timezone('Asia/Bangkok')->format('H:i').' น.' : 'กับงานถัดไป' }} ไม่ต้องทำอะไร
            @endif
            ถ้าอยากให้ทำต่อทันที เปิด Chrome บนเครื่องนั้น กดไอคอนส่วนขยาย กด "เปิดหน้ายืนยัน" ทำให้ผ่าน แล้วกด "แก้แล้ว ทำงานต่อ"
        </x-royal.alert>
    @elseif($workers->isNotEmpty() && ! $online)
        <x-royal.alert tone="warning">ยังไม่มีเครื่องออนไลน์ ระบบจึงยังหาของและตรวจราคาไม่ได้ ตรวจว่า Chrome บนเครื่องยังเปิดอยู่</x-royal.alert>
    @endif

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="นำเข้าวันนี้" :value="number_format($counts['today'])" unit="ชิ้น" icon="fa-box-open" :note="'เป้าประจำหมวด '.number_format($target).' ชิ้น'" />
        <x-royal.kpi label="กำลังขาย" :value="number_format($counts['selling'])" unit="ชิ้น" icon="fa-store" tone="success" :note="'หยุดขายเพราะต้นทางหมด '.number_format($counts['stopped'])" />
        <x-royal.kpi label="รอสั่งซื้อที่ Lazada" :value="number_format($counts['buy'])" unit="รายการ" icon="fa-cart-shopping" :tone="$counts['buy'] ? 'warning' : 'gold'" :href="route('admin.lazada-hub.sourcing.purchases')" note="ลูกค้าจ่ายเงินแล้ว" />
        <x-royal.kpi label="งานในคิว" :value="number_format($counts['queue'])" unit="งาน" icon="fa-list-check" :tone="$online ? 'info' : 'gold'" :note="$online ? 'เครื่องออนไลน์' : 'รอเครื่องออนไลน์'" />
    </div>

    <div class="grid lg:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="เครื่องที่เปิด Chrome" icon="fa-desktop">
            @forelse($workers as $w)
                <div class="flex flex-wrap items-center gap-3 py-2">
                    <div class="flex-1 min-w-[160px]">
                        <strong>{{ $w->name }}</strong>
                        <div class="tr-hint">{{ $w->token_prefix }}… · {{ $w->last_seen_at ? 'ติดต่อล่าสุด '.$w->last_seen_at->diffForHumans() : ($w->picksOnly() ? 'ไม่รับงานอัตโนมัติ' : 'ยังไม่เคยเชื่อมต่อ') }}{{ $w->version ? ' · รุ่น '.$w->version : '' }}</div>
                        @if($w->canBuy())<div class="tr-hint">จ่ายที่ Lazada ด้วย{{ \App\Services\Sourcing\SourcingBuyer::PAYMENTS[$w->paymentMethod()] }} เปลี่ยนได้ในหน้าตั้งค่าของส่วนขยาย</div>@endif
                        @if($w->addresses_left > 0)<div class="tr-hint text-tr-danger">ที่อยู่ลูกค้าค้างในสมุดที่อยู่ Lazada {{ $w->addresses_left }} รายการ ระบบจะลองลบใหม่เอง</div>@endif
                    </div>
                    @if($w->captcha && $w->isOnline())
                        <x-royal.status tone="warning" icon="fa-user-shield" :label="$w->captcha_retry_at ? 'พัก จะลองใหม่เอง' : 'รอยืนยันตัวตน'" />
                    @elseif($w->isOnline())
                        <x-royal.status tone="success" icon="fa-circle-check" label="ออนไลน์" />
                    @elseif($w->picksOnly())
                        <x-royal.status tone="info" icon="fa-hand-pointer" label="เลือกสินค้าเอง" />
                    @else
                        <x-royal.status tone="neutral" icon="fa-circle-minus" label="ออฟไลน์" />
                    @endif
                    <form method="POST" action="{{ route('admin.lazada-hub.sourcing.workers.destroy', $w) }}" data-confirm="ยกเลิกโทเคนของ {{ $w->name }}? เครื่องนี้จะหยุดทำงานทันที" data-confirm-tone="danger">
                        @csrf @method('DELETE')
                        <button class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger">ยกเลิก</button>
                    </form>
                </div>
            @empty
                <ol class="list-decimal pl-5 space-y-2">
                    <li>ดาวน์โหลดส่วนขยายด้านล่าง แตกไฟล์ไว้ในโฟลเดอร์ถาวรบนเครื่อง</li>
                    <li>เปิด <span class="tr-code">chrome://extensions</span> เปิดโหมดนักพัฒนา กด Load unpacked แล้วเลือกโฟลเดอร์นั้น</li>
                    <li>ตั้งชื่อเครื่องด้านล่าง กดออกโทเคน แล้วนำไปวางในหน้าตั้งค่าของส่วนขยาย</li>
                </ol>
            @endforelse
            <hr class="tr-divider">
            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.workers.store') }}" class="flex flex-wrap gap-2">
                @csrf
                <input name="name" class="tr-input flex-1 min-w-[180px]" maxlength="100" required placeholder="ชื่อเครื่อง เช่น เครื่อง 250" aria-label="ชื่อเครื่อง">
                <button class="tr-btn"><i class="fas fa-key" aria-hidden="true"></i> ออกโทเคน</button>
                <a class="tr-btn" href="{{ route('admin.lazada-hub.sourcing.extension') }}"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลดส่วนขยาย</a>
            </form>
        </x-royal.card>

        <x-royal.card title="เพิ่มสินค้าเอง" icon="fa-hand-pointer">
            <p class="tr-help !mt-0 mb-3">Chrome ที่ติดตั้งส่วนขยายรุ่น 1.3 ขึ้นไป เปิดหน้าสินค้าใน Lazada แล้วกด "เพิ่มสินค้าชนิดนี้" หรือติ๊กหลายชิ้นจากหน้าค้นหาแล้วเพิ่มพร้อมกันได้เลย ใช้ราคาตอนกดสั่งซื้อรวมค่าส่งเต็ม ไม่หักคูปอง</p>
            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.import') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="tr-label" for="src-urls">ลิงก์สินค้า Lazada</label>
                    <textarea id="src-urls" name="urls" rows="3" class="tr-textarea w-full" required placeholder="วางได้หลายลิงก์ บรรทัดละ 1 ลิงก์">{{ old('urls') }}</textarea>
                    <p class="tr-help">ใช้ลิงก์จากช่องที่อยู่ของเบราว์เซอร์ (ลงท้าย .html) ครั้งละไม่เกิน 50 ลิงก์</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <select name="category_id" class="tr-select flex-1 min-w-[180px]" aria-label="หมวด">
                        <option value="">ให้ระบบเลือกหมวด</option>
                        @foreach($allCategories as $c)<option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    <button class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเข้าร้าน</button>
                </div>
            </form>
        </x-royal.card>
    </div>

    <x-royal.card title="ความคืบหน้าวันนี้" icon="fa-chart-simple" :hint="$settings['enabled'] ? null : 'ปิดการนำเข้าอัตโนมัติอยู่'">
        @if($categories->isEmpty() && $campaigns->isEmpty())
            <x-royal.empty title="ยังไม่มีคำค้น" text="เพิ่มคำค้นของแต่ละหมวดก่อน ระบบจึงจะหาของให้" icon="fa-tags" />
        @else
            <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-x-6 gap-y-4">
                @foreach($campaigns->map(fn ($c) => ['name' => 'แคมเปญ '.$c['name']] + $c)->concat($categories->map(fn ($c) => $c + ['quota' => $settings['daily_per_category']])) as $row)
                    <div>
                        <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $row['name'] }}</span><span class="tr-num">{{ $row['done'] }}/{{ $row['quota'] }}</span></div>
                        <div class="h-2 mt-1 rounded-full overflow-hidden [background:var(--tr-line)]" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $row['quota'] }}" aria-valuenow="{{ $row['done'] }}" aria-label="{{ $row['name'] }}"><div class="h-full rounded-full [background:var(--tr-success)]" style="width:{{ round(min(1, $row['done'] / max(1, $row['quota'])) * 100) }}%"></div></div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-royal.card>

    <form method="POST" action="{{ route('admin.lazada-hub.sourcing.settings') }}" class="space-y-4 md:space-y-5">
        @csrf @method('PUT')
        @php
            $v = fn ($k) => old($k, $settings[$k]);
            $num = fn ($k) => is_numeric($v($k)) ? rtrim(rtrim(number_format((float) $v($k), 2, '.', ''), '0'), '.') : $v($k);
        @endphp

        <x-royal.card title="กำไรและราคาขาย" icon="fa-baht-sign">
            <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="tr-label" for="s-markup">บวกกำไร (%)</label>
                    <input id="s-markup" type="number" step="0.01" min="0" max="500" name="markup_percent" value="{{ $num('markup_percent') }}" class="tr-input tr-num w-full" required>
                    <p class="tr-help">ใช้ค่าเดียวกับสินค้าขายเองใน Lazada Hub</p>
                </div>
                <div>
                    <label class="tr-label" for="s-minprofit">กำไรขั้นต่ำต่อชิ้น (บาท)</label>
                    <input id="s-minprofit" type="number" step="0.01" min="0" name="min_profit" value="{{ $num('min_profit') }}" class="tr-input tr-num w-full" required>
                    <p class="tr-help">ของราคาถูกบวก % แล้วได้น้อย ใช้ค่านี้แทน</p>
                </div>
                <div>
                    <label class="tr-label" for="s-round">ปัดเศษราคา</label>
                    <select id="s-round" name="rounding" class="tr-select w-full">
                        @foreach(['baht' => 'ปัดขึ้นเป็นบาท', 'nine' => 'ลงท้ายด้วย 9', 'ten' => 'ปัดขึ้นหลักสิบ', 'none' => 'ไม่ปัด'] as $k => $t)<option value="{{ $k }}" @selected($v('rounding') === $k)>{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="s-ship">ค่าส่งจากต้นทาง</label>
                    <select id="s-ship" name="shipping_mode" class="tr-select w-full">
                        <option value="included" @selected($v('shipping_mode') === 'included')>รวมในราคา แล้วส่งฟรี</option>
                        <option value="separate" @selected($v('shipping_mode') === 'separate')>เก็บแยกจากลูกค้า</option>
                    </select>
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3 mt-4">
                <label class="tr-option"><input type="hidden" name="vat_add" value="0"><input type="checkbox" class="tr-switch" name="vat_add" value="1" @checked($v('vat_add'))><span><strong>บวก VAT เพิ่มจากราคา</strong><span class="block tr-hint">ปิดไว้ = VAT หักออกจากกำไรที่บวก</span></span></label>
                <label class="tr-option"><input type="hidden" name="vat_claimable" value="0"><input type="checkbox" class="tr-switch" name="vat_claimable" value="1" @checked($v('vat_claimable'))><span><strong>ขอคืนภาษีซื้อได้</strong><span class="block tr-hint">เปิดเมื่อได้ใบกำกับภาษีจากร้านต้นทาง</span></span></label>
            </div>
            <div class="tr-table-wrap mt-4">
                <table class="tr-table">
                    <caption class="tr-hint text-left pb-2">ตัวอย่างตามค่าที่บันทึกไว้</caption>
                    <thead><tr><th>ทุน</th><th>ค่าส่ง</th><th>ราคาขาย</th><th>VAT</th><th>กำไรก่อนแบ่งสายงาน</th><th>PV</th></tr></thead>
                    <tbody>
                        @foreach($examples as $e)
                            <tr><td class="tr-num">{{ number_format($e['cost'], 2) }}</td><td class="tr-num">{{ number_format($e['ship'], 2) }}</td><td class="tr-num"><strong>{{ number_format($e['price'], 2) }}</strong></td><td class="tr-num">{{ number_format($e['vat'], 2) }}</td><td class="tr-num {{ $e['profit'] <= 0 ? '!text-tr-danger' : '' }}">{{ number_format($e['profit'], 2) }}</td><td class="tr-num">{{ number_format($e['pv'], 2) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="เลือกของแบบไหน" icon="fa-filter" hint="ของแบบเดียวกันระบบเลือกชิ้นที่ถูกที่สุด">
            <div class="grid sm:grid-cols-2 gap-3 mb-4">
                <label class="tr-option"><input type="hidden" name="enabled" value="0"><input type="checkbox" class="tr-switch" name="enabled" value="1" @checked($v('enabled'))><span><strong>นำเข้าอัตโนมัติทุกวัน</strong><span class="block tr-hint">ปิดแล้วของเดิมยังขายและตรวจราคาต่อ</span></span></label>
                <label class="tr-option"><input type="hidden" name="eve_search" value="0"><input type="checkbox" class="tr-switch" name="eve_search" value="1" @checked($v('eve_search'))><span><strong>ให้น้อง Eve หาต่อที่ Lazada</strong><span class="block tr-hint">เมื่อลูกค้าถามหาของที่ในร้านไม่มี</span></span></label>
            </div>
            <div class="grid grid-cols-2 xl:grid-cols-5 gap-4">
                @foreach([
                    'daily_per_category' => ['ชิ้นต่อหมวดต่อวัน', '1'], 'min_sold' => ['ขายแล้วมากกว่า (ชิ้น)', '1'], 'min_rating' => ['คะแนนขั้นต่ำ', '0.1'],
                    'min_price' => ['ราคาต่ำสุด (บาท)', '0.01'], 'max_price' => ['ราคาสูงสุด (บาท)', '0.01'],
                ] as $k => [$label, $step])
                    <div>
                        <label class="tr-label" for="s-{{ $k }}">{{ $label }}</label>
                        <input id="s-{{ $k }}" type="number" step="{{ $step }}" min="0" name="{{ $k }}" value="{{ $num($k) }}" class="tr-input tr-num w-full" required>
                    </div>
                @endforeach
            </div>
            <div class="grid lg:grid-cols-2 gap-4 mt-4">
                <div>
                    <label class="tr-label" for="s-blocked">คำต้องห้ามในชื่อสินค้า</label>
                    <textarea id="s-blocked" name="blocked_words" rows="5" class="tr-textarea w-full">{{ $v('blocked_words') }}</textarea>
                    <p class="tr-help">บรรทัดละ 1 คำ ของที่ชื่อมีคำเหล่านี้จะไม่เข้าร้าน และ Eve ไม่ค้นให้</p>
                </div>
                <div>
                    <label class="tr-label" for="s-image">รูปสินค้า</label>
                    <select id="s-image" name="image_mode" class="tr-select w-full">
                        <option value="main" @selected($v('image_mode') === 'main')>เก็บรูปหลักไว้ที่เว็บเรา รูปอื่นใช้ลิงก์</option>
                        <option value="all" @selected($v('image_mode') === 'all')>เก็บทุกรูปไว้ที่เว็บเรา</option>
                        <option value="link" @selected($v('image_mode') === 'link')>ใช้ลิงก์จากต้นทางทั้งหมด</option>
                    </select>
                    <p class="tr-help">มีผลกับสินค้าที่นำเข้าหลังจากนี้</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="จังหวะทำงานและตรวจราคา" icon="fa-rotate">
            <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach([
                    'order_check_minutes' => ['ก่อนรับเงิน ต้องเช็กสต็อกภายใน (นาที)', 'ลูกค้ากดจ่ายไม่ได้จนกว่าเครื่องเช็กว่า Lazada มีของ ถ้าไม่มีเครื่องออนไลน์จะยังไม่รับเงิน ใส่ 0 = ไม่เช็ก'],
                    'page_gap_seconds' => ['เว้นระยะระหว่างหน้า (วินาที)', 'งานที่ลูกค้ารอไม่ต้องรอ ถ้า Lazada ขอยืนยันตัวตนบ่อยให้เพิ่มค่านี้'],
                    'recheck_hours' => ['ตรวจซ้ำทุก (ชั่วโมง)', 'ราคาขายและสต็อกปรับตามต้นทุนล่าสุด'],
                    'stale_hours' => ['หยุดขายเมื่อตรวจไม่ได้เกิน (ชั่วโมง)', 'กันขายขาดทุนเมื่อเครื่องปิดนาน'],
                    'max_products' => ['สินค้าที่ดูแลพร้อมกันสูงสุด', 'ครบแล้วหยุดนำเข้าเพิ่ม เว้น 60 วินาที 1 เครื่องดูแลได้ราว 3,000 ชิ้น'],
                    'cost_tolerance_percent' => ['ทุนขึ้นได้ไม่เกิน (%)', 'เกินกว่านี้ให้คนตรวจก่อนสั่งซื้อ'],
                ] as $k => [$label, $help])
                    <div>
                        <label class="tr-label" for="s-{{ $k }}">{{ $label }}</label>
                        <input id="s-{{ $k }}" type="number" step="{{ $k === 'cost_tolerance_percent' ? '0.1' : '1' }}" min="0" name="{{ $k }}" value="{{ $num($k) }}" class="tr-input tr-num w-full" required>
                        <p class="tr-help">{{ $help }}</p>
                    </div>
                @endforeach
            </div>
        </x-royal.card>
        <div class="flex justify-end"><button class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button></div>
    </form>

    <x-royal.card title="เข้าร้านล่าสุด" icon="fa-clock-rotate-left" flush>
        @if($latest->isEmpty())
            <x-royal.empty title="ยังไม่มีสินค้า" text="สินค้าที่หาได้จะขึ้นที่นี่และขายในร้านทางการทันที" icon="fa-box-open" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สินค้า</th><th>ทุนรวมส่ง</th><th>ราคาขาย</th><th>กำไร</th><th>สถานะ</th><th></th></tr></thead>
                    <tbody>
                        @foreach($latest as $s)
                            <tr>
                                <td><div class="max-w-[340px]"><a class="tr-link" href="{{ route('admin.official-shop.products.edit', $s->product_id) }}">{{ \Illuminate\Support\Str::limit($s->product->name, 70) }}</a><div class="tr-hint">{{ $originText[$s->origin] ?? $s->origin }} · {{ $s->created_at->diffForHumans() }}</div></div></td>
                                <td class="tr-num">{{ number_format($s->cost + $s->shipping_cost, 2) }}</td>
                                <td class="tr-num">{{ number_format((float) $s->product->price, 2) }}@if(($latestPrices[$s->product_id][1] ?? 0) > (float) $s->product->price)<div class="tr-hint">แบบถูกสุด แพงสุด {{ number_format($latestPrices[$s->product_id][1], 2) }}</div>@endif</td>
                                <td class="tr-num">{{ number_format($s->profit, 2) }}</td>
                                <td>@if($s->status === 'active')<x-royal.status tone="success" icon="fa-circle-check" label="ขายอยู่" />@else<x-royal.status tone="warning" icon="fa-circle-pause" :label="$s->status_note ?: 'หยุดขาย'" />@endif</td>
                                <td><a class="tr-btn tr-btn-sm" href="{{ $s->url }}" target="_blank" rel="noopener noreferrer">ดูต้นทาง</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    @if($failures->isNotEmpty())
        <x-royal.card title="งานที่ไม่สำเร็จล่าสุด" icon="fa-circle-info" hint="ระบบข้ามแล้วไปหาชิ้นอื่นต่อเอง">
            <ul class="space-y-1.5 text-sm">
                @foreach($failures as $f)
                    <li><span class="tr-hint">{{ $f->finished_at?->timezone('Asia/Bangkok')->format('d/m H:i') }}</span> {{ $jobText[$f->type] ?? $f->type }} {{ $f->payload['keyword'] ?? $f->payload['item_id'] ?? '' }}: {{ $f->error_message ?: $f->error_code }}</li>
                @endforeach
            </ul>
        </x-royal.card>
    @endif
</div>
@endsection
