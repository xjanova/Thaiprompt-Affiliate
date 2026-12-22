@extends('layouts.admin-royal')

@section('title', 'ร้านค้าทั้งหมด')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $statusMeta = [
        'active' => ['เปิดอยู่', $c['ok']],
        'pending' => ['รออนุมัติ', $c['warn']],
        'suspended' => ['ถูกระงับ', $c['bad']],
        'closed' => ['ปิดถาวร', $c['mute']],
    ];
    // ร้าน closed มี 2 ที่มา: ใบสมัครถูกปฏิเสธ (เจ้าของยังอยู่) / เจ้าของลบบัญชีตาม PDPA (user ถูก soft delete → relation ว่าง)
    $closedLabel = fn ($store) => $store->user ? 'ใบสมัครถูกปฏิเสธ' : 'บัญชีเจ้าของถูกลบ';
    // สถานะที่เปิดขายจากสวิตช์ไม่ได้ (ต้องเปิดคืน/อนุมัติที่หน้ารายละเอียด)
    $switchLocked = ['suspended', 'closed', 'pending'];
@endphp

@section('content')
<div class="flex flex-col gap-[18px]"
     x-data="{
        statusUrl: @js(route('admin.storefront.vendor-stores.toggle-status', ['store' => '__ID__'])),
        featuredUrl: @js(route('admin.storefront.vendor-stores.toggle-featured', ['store' => '__ID__'])),
        busy: {},
        async flip(kind, id) {
            if (this.busy[id]) return;
            this.busy[id] = true;
            const url = (kind === 'status' ? this.statusUrl : this.featuredUrl).replace('__ID__', id);
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    const err = new Error('fail');
                    err.userMessage = data.message || null;
                    throw err;
                }
                this.$dispatch('notify', { type: 'success', message: data.message || 'บันทึกแล้ว' });
                setTimeout(() => window.location.reload(), 600);
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: e.userMessage || 'บันทึกไม่สำเร็จ กรุณาลองใหม่' });
            } finally {
                this.busy[id] = false;
            }
        }
     }">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header title="ร้านค้าทั้งหมด" icon="fa-store" sub="ดูข้อมูลร้าน เปลี่ยนแพ็กเกจ/GP ตั้งค่า VAT ระงับหรือเปิดร้าน">
        <a href="{{ route('admin.seller-applications.index') }}" class="tr-btn">
                <i class="fas fa-inbox" aria-hidden="true"></i> คำขอเปิดร้าน
                @if(($stats['pending'] ?? 0) > 0)<span class="tr-count">{{ number_format($stats['pending']) }}</span>@endif
            </a>
            <a href="{{ route('admin.featured-stores.index') }}" class="tr-btn"><i class="fas fa-award" aria-hidden="true"></i> ร้านแนะนำ</a>
            <a href="{{ route('admin.storefront.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าหน้าร้าน</a>
    </x-royal.page-header>

    {{-- ===== KPI ===== --}}
    @php
        $trStats = [];
        foreach ([
            ['ทั้งหมด', $stats['total'] ?? 0, 'fa-store', null, ''],
            ['เปิดใช้งาน', $stats['active'] ?? 0, 'fa-circle-check', $c['ok'], 'active'],
            ['รออนุมัติ', $stats['pending'] ?? 0, 'fa-hourglass-half', $c['warn'], 'pending'],
            ['ถูกระงับ', $stats['suspended'] ?? 0, 'fa-ban', $c['bad'], 'suspended'],
            ['ปิดถาวร', $stats['closed'] ?? 0, 'fa-store-slash', null, 'closed'],
            ['ยืนยันแล้ว', $stats['verified'] ?? 0, 'fa-certificate', $c['info'], 'verified'],
            ['ร้านแนะนำ', $stats['featured'] ?? 0, 'fa-award', null, 'featured'],
        ] as [$label, $value, $icon, $color, $status]) {
            $trStats[] = ['label' => $label, 'value' => number_format($value), 'icon' => $icon, 'href' => route('admin.storefront.vendor-stores.index', $status ? ['status' => $status] : []), 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.storefront.vendor-stores.index')" search="search" placeholder="ชื่อร้าน slug ชื่อหรืออีเมลเจ้าของ">
            <select aria-label="สถานะ" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') === 'active')>เปิดใช้งาน</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>ปิดใช้งาน</option>
                    <option value="pending" @selected(request('status') === 'pending')>รออนุมัติ</option>
                    <option value="suspended" @selected(request('status') === 'suspended')>ถูกระงับ</option>
                    <option value="closed" @selected(request('status') === 'closed')>ปิดถาวร (ใบสมัครถูกปฏิเสธ/บัญชีถูกลบ)</option>
                    <option value="verified" @selected(request('status') === 'verified')>ยืนยันแล้ว</option>
                    <option value="featured" @selected(request('status') === 'featured')>ร้านแนะนำ</option>
                    <option value="rider" @selected(request('status') === 'rider')>ส่งด้วยไรเดอร์</option>
                </select>
            <select aria-label="เรียงตาม" name="sort_by" class="tr-select">
                    <option value="created_at" @selected(request('sort_by', 'created_at') === 'created_at')>สมัครล่าสุด</option>
                    <option value="store_name" @selected(request('sort_by') === 'store_name')>ชื่อร้าน</option>
                    <option value="orders_count" @selected(request('sort_by') === 'orders_count')>จำนวนออเดอร์</option>
                    <option value="products_count" @selected(request('sort_by') === 'products_count')>จำนวนสินค้า</option>
                    <option value="rating_average" @selected(request('sort_by') === 'rating_average')>คะแนนรีวิว</option>
                </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ร้าน</th>
                        <th>เจ้าของ</th>
                        <th>แพ็กเกจ / GP</th>
                        <th class="num">สินค้า / ออเดอร์</th>
                        <th>สถานะ</th>
                        <th class="text-center">เปิดขาย</th>
                        <th class="text-center">แนะนำ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($stores as $store)
                        @php [$sLabel, $sColor] = $statusMeta[$store->status] ?? [$store->status ?: 'ไม่ระบุ', $c['mute']]; @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="ร้าน">
                                <div class="flex items-center gap-[10px]">
                                    @if($store->logo_url)
                                        <img class="w-[40px] h-[40px] rounded-[12px] object-cover flex-none" src="{{ $store->logo_url }}" alt="" loading="lazy">
                                    @else
                                        <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[40px] h-[40px] text-[15px] font-extrabold">{{ mb_strtoupper(mb_substr($store->store_name ?: '?', 0, 1)) }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <a class="font-bold text-tr-ink no-underline block max-w-[210px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.storefront.vendor-stores.show', $store) }}">{{ $store->store_name }}</a>
                                        <div class="tr-num text-xs text-tr-muted">{{ $store->store_slug }}</div>
                                        <div class="flex gap-[4px] flex-wrap mt-[3px]">
                                            @if($store->is_verified)<span class="tr-pill" style="{{ $pill($c['info']) }}"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันแล้ว</span>@endif
                                            @if($store->vat_registered)<span class="tr-pill">VAT</span>@endif
                                            @if($store->rider_delivery_enabled)<span class="tr-pill"><i class="fas fa-motorcycle" aria-hidden="true"></i> ไรเดอร์</span>@endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="เจ้าของ">
                                <div class="font-semibold max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $store->user?->name ?? '-' }}</div>
                                <div class="text-xs text-tr-muted max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $store->user?->email }}</div>
                            </td>
                            <td data-label="แพ็กเกจ / GP">
                                <div>{{ $store->package?->display_name ?? $store->package?->package_name ?? 'ไม่มีแพ็กเกจ' }}</div>
                                <div class="tr-num text-xs text-tr-muted">
                                    GP {{ rtrim(rtrim(number_format((float) ($store->package?->commission_rate ?? $store->commission_rate ?? 0), 2), '0'), '.') }}%
                                </div>
                            </td>
                            <td data-label="สินค้า / ออเดอร์" class="num whitespace-nowrap">
                                <a class="text-tr-ink no-underline" href="{{ route('admin.ecommerce.products.index', ['store_id' => $store->id]) }}">{{ number_format((int) $store->products_count) }}</a>
                                <span class="text-tr-muted"> / {{ number_format((int) $store->orders_count) }}</span>
                            </td>
                            <td data-label="สถานะ">
                                <span class="tr-pill" style="{{ $pill($sColor) }}">{{ $sLabel }}</span>
                                @if($store->status === 'closed')
                                    <div class="text-xs text-tr-muted mt-[2px]">{{ $closedLabel($store) }}</div>
                                @endif
                                @if($store->suspension_reason && in_array($store->status, ['suspended', 'closed'], true))
                                    <div class="text-xs text-tr-muted max-w-[160px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" title="{{ $store->suspension_reason }}">{{ $store->suspension_reason }}</div>
                                @endif
                            </td>
                            <td class="text-center" data-label="เปิดขาย">
                                @if(! $store->is_active && in_array($store->status, $switchLocked, true))
                                    {{-- ถูกระงับ/ปิดถาวร/รออนุมัติ: เปิดขายจากสวิตช์ไม่ได้ → ไปจัดการที่หน้ารายละเอียด --}}
                                    <a href="{{ route('admin.storefront.vendor-stores.show', $store) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![margin:auto] !text-tr-muted"
                                       title="{{ $store->status === 'pending' ? 'รออนุมัติ — อนุมัติที่หน้ารายละเอียด' : ($store->status === 'suspended' ? 'ถูกระงับ — เปิดร้านคืนที่หน้ารายละเอียด' : 'ปิดถาวร — เปิดขายไม่ได้') }}">
                                        <i class="fas fa-lock text-[14px]"></i>
                                    </a>
                                @else
                                    <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![margin:auto]" style="color:{{ $store->is_active ? $c['ok'] : $c['mute'] }};"
                                            title="{{ $store->is_active ? 'ปิดการขายชั่วคราว' : 'เปิดการขาย' }}"
                                            @click="trAsk(@js(($store->is_active ? 'ปิด' : 'เปิด').'การขายของร้าน "'.$store->store_name.'" ?'), () => flip('status', {{ $store->id }}))" :disabled="busy[{{ $store->id }}]">
                                        <i class="fas {{ $store->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }} text-[18px]"></i>
                                    </button>
                                @endif
                            </td>
                            <td class="text-center" data-label="แนะนำ">
                                <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![margin:auto]" style="color:{{ $store->is_featured_home ? 'var(--accent1)' : $c['mute'] }};"
                                        title="{{ $store->is_featured_home ? 'เอาออกจากร้านแนะนำ' : 'ตั้งเป็นร้านแนะนำ' }}"
                                        @click="flip('featured', {{ $store->id }})" :disabled="busy[{{ $store->id }}]">
                                    <i class="{{ $store->is_featured_home ? 'fas' : 'far' }} fa-star"></i>
                                </button>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex gap-[6px]">
                                    <a href="{{ route('admin.storefront.vendor-stores.show', $store) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="ดูรายละเอียด"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('admin.storefront.vendor-stores.edit', $store) }}" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" title="แก้ไข"><i class="fas fa-pen"></i></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty title="ไม่พบร้านค้าตามเงื่อนไขนี้" icon="fa-store-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($stores->hasPages())
        <div>{{ $stores->links('components.royal.pagination') }}</div>
    @endif
</div>
<script>
    // ถามยืนยันด้วยหน้าต่างกลาง (data-confirm) ก่อนทำรายการที่สั่งจาก JS
    function trAsk(text, run) {
        const f = document.createElement('form');
        f.dataset.confirm = text;
        f.hidden = true;
        f.addEventListener('submit', (e) => { e.preventDefault(); f.remove(); run(); });
        document.body.appendChild(f);
        f.requestSubmit();
    }
</script>
@endsection
