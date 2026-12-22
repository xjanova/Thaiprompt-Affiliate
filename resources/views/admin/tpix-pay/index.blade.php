@extends('layouts.admin-royal')

@section('title', 'รับชำระด้วยเหรียญ TPIX')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: รับชำระด้วยเหรียญ TPIX
     ข้อมูลจาก Admin\TpixPayAdminController@index:
       $settings, $paymentsEnabled, $spot|null, $twap|null, $lastSnapshot, $payments (paginate), $stats, $status, $search, $statuses
     ════════════════════════════════════════════════════════════ --}}
@php
    $tpxFmt = fn ($v, $d = 4) => \App\Services\TpixPay\TpixAmount::display((string) $v, $d);
    // สถานะ: [โทนสี, ไอคอน, ข้อความ]
    $tpxBadge = [
        'pending' => ['warning', 'fa-clock', 'รอโอน'],
        'confirming' => ['info', 'fa-spinner', 'รอยืนยันบนเชน'],
        'paid' => ['success', 'fa-circle-check', 'ชำระแล้ว'],
        'credited_wallet' => ['success', 'fa-wallet', 'เติมเข้ากระเป๋า'],
        'late' => ['warning', 'fa-triangle-exclamation', 'โอนหลังหมดเวลา'],
        'expired' => ['neutral', 'fa-hourglass-end', 'หมดเวลา'],
        'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก'],
        'failed' => ['danger', 'fa-circle-xmark', 'ไม่ผ่าน'],
    ];
@endphp

<x-royal.page-header title="รับชำระด้วยเหรียญ TPIX" icon="fa-coins" :sub="'หลังบ้าน · การเงิน · TPIX Chain '.config('tpix_pay.chain_id')">
    <x-royal.status :tone="$paymentsEnabled ? 'success' : 'neutral'" :icon="$paymentsEnabled ? 'fa-circle-check' : 'fa-circle-minus'" :label="$paymentsEnabled ? 'เปิดรับชำระอยู่' : 'ปิดรับชำระ'" />
    <a href="{{ route('admin.tpix-pay.reports') }}" class="tr-btn"><i class="fas fa-chart-column" aria-hidden="true"></i> รายงาน TPIX</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ── ราคาจริงตอนนี้ ── --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ราคา TPIX ตอนนี้ (พูล DEX)" icon="fa-tag" :tone="$spot ? 'gold' : 'danger'"
                     :value="$spot ? \App\Services\TpixPay\TpixPriceService::formatRate($spot['price_thb']) : 'ดึงราคาไม่ได้'">
            @if($spot)
                <span class="tr-kpi-note block tr-num">${{ $tpxFmt($spot['price_usd'], 6) }} × ฿{{ $tpxFmt($spot['usd_thb'], 4) }}/USD · {{ date('H:i:s', $spot['at']) }}</span>
            @else
                <span class="tr-kpi-note block">RPC ล่ม / พูลบางเกิน / ไม่มีอัตราแลกเปลี่ยน — ระบบซ่อนราคาและไม่ออกยอดใหม่</span>
            @endif
        </x-royal.kpi>
        <x-royal.kpi :label="'ค่าเฉลี่ย '.config('tpix_pay.twap_minutes').' นาที (ใช้คิดเงินถ้าต่ำกว่า)'" icon="fa-chart-line"
                     :value="$twap ? \App\Services\TpixPay\TpixPriceService::formatRate($twap) : '—'"
                     note="กันการปั่นพูลบางให้ได้ยอดเหรียญน้อย" />
        <x-royal.kpi label="สภาพคล่องในพูล" icon="fa-water"
                     :value="$spot ? $tpxFmt($spot['reserve_tpix'], 2).' TPIX' : '—'"
                     :note="$spot ? $tpxFmt($spot['reserve_usdt'], 2).' USDT' : null" />
        <x-royal.kpi label="รับแล้ว 30 วัน" icon="fa-sack-dollar" tone="success"
                     :value="'฿'.number_format($stats['paid_thb'], 2)"
                     :note="$stats['paid_count'].' รายการ · '.$tpxFmt($stats['paid_tpix'] ?: '0', 2).' TPIX · เปิดอยู่ '.$stats['open_count']" />
    </div>

    @if($stats['review_count'] > 0)
        <x-royal.alert tone="warning" role="alert">
            <strong>มี {{ $stats['review_count'] }} รายการรอแอดมินอนุมัติ</strong> — เหรียญเข้ามาแล้วแต่ติดเพดานต่อวัน (โอนช้า/โอนซ้ำ) ตรวจแล้วกด "อนุมัติเติมเข้ากระเป๋า" ในตารางด้านล่าง
        </x-royal.alert>
    @endif

    @if($spot && (float) $spot['reserve_usdt'] < 1000)
        <x-royal.alert tone="warning">
            <strong>ความเสี่ยงสภาพคล่อง:</strong> พูล TPIX DEX มีเงินฝั่ง USDT เพียง {{ $tpxFmt($spot['reserve_usdt'], 2) }} USDT —
            เหรียญที่รับชำระมาอาจขายคืนเป็นเงินบาทตามราคานี้ได้ไม่หมด จึงตั้งเพดานต่อรายการ/ต่อวันไว้ ปรับได้ด้านล่าง
        </x-royal.alert>
    @endif

    {{-- ── ตั้งค่า ── --}}
    <x-royal.card title="ตั้งค่า" icon="fa-gear">
        <form method="POST" action="{{ route('admin.tpix-pay.update') }}" class="space-y-4">
            @csrf

            <div class="grid md:grid-cols-2 gap-3">
                <label class="tr-option items-center">
                    <input type="checkbox" class="tr-switch" name="enabled" value="1" @checked(old('enabled', $settings['enabled']))>
                    <span>เปิดรับชำระด้วยเหรียญ TPIX (ร้านค้า · แอป · เติมเงินเข้ากระเป๋า)</span>
                </label>
                <label class="tr-option items-center">
                    <input type="checkbox" class="tr-switch" name="show_prices" value="1" @checked(old('show_prices', $settings['show_prices']))>
                    <span>แสดงราคาเป็น TPIX บนหน้าสินค้าทุกหน้า (เว็บ + แอป)</span>
                </label>
            </div>

            <div>
                <label for="tpx-addr" class="tr-label">กระเป๋ารับเงิน TPIX (บนเชน TPIX {{ config('tpix_pay.chain_id') }})</label>
                <input id="tpx-addr" name="receive_address" type="text" class="tr-input tr-num" maxlength="42"
                       placeholder="0x…" value="{{ old('receive_address', $settings['receive_address']) }}" @error('receive_address') aria-invalid="true" @enderror>
                <p class="tr-help">ใช้กระเป๋าที่คุณถือคีย์เอง (เช่น MetaMask / กระเป๋าคลัง) — ระบบไม่เก็บคีย์ส่วนตัว และไม่โอนออกจากกระเป๋านี้</p>
                @error('receive_address')<p class="tr-error">{{ $message }}</p>@enderror
            </div>

            <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label for="tpx-conf" class="tr-label">จำนวน confirmation</label>
                    <input id="tpx-conf" name="confirmations" type="number" min="1" max="64" class="tr-input tr-num" value="{{ old('confirmations', $settings['confirmations']) }}">
                    <p class="tr-help">บล็อกละ ~2 วินาที · 3 = ~6 วินาที</p>
                </div>
                <div>
                    <label for="tpx-max1" class="tr-label">เพดานต่อรายการ (บาท)</label>
                    <input id="tpx-max1" name="max_per_payment_thb" type="number" min="0" step="0.01" class="tr-input tr-num" value="{{ old('max_per_payment_thb', $settings['max_per_payment_thb']) }}">
                    <p class="tr-help">0 = ไม่จำกัด</p>
                </div>
                <div>
                    <label for="tpx-max2" class="tr-label">เพดานต่อผู้ใช้ต่อ 24 ชม. (บาท)</label>
                    <input id="tpx-max2" name="max_per_user_day_thb" type="number" min="0" step="0.01" class="tr-input tr-num" value="{{ old('max_per_user_day_thb', $settings['max_per_user_day_thb']) }}">
                    <p class="tr-help">0 = ไม่จำกัด</p>
                </div>
                <div>
                    <label for="tpx-pool" class="tr-label">เพดานตามสภาพคล่อง (เท่าของพูล)</label>
                    <input id="tpx-pool" name="max_pool_ratio" type="number" min="0" step="0.1" class="tr-input tr-num" value="{{ old('max_pool_ratio', $settings['max_pool_ratio']) }}">
                    <p class="tr-help">
                        ยอดต่อรายการ ≤ ค่านี้ × มูลค่า USDT ในพูล · 0 = ไม่จำกัด
                        @if($spot && $settings['max_pool_ratio'] > 0)
                            · ตอนนี้สูงสุด ฿{{ number_format((float) $spot['reserve_usdt'] * (float) $spot['usd_thb'] * $settings['max_pool_ratio'], 2) }}
                        @endif
                    </p>
                </div>
            </div>

            <p class="tr-hint m-0">
                ราคา: พูล TPIX DEX (WTPIX/USDT {{ config('tpix_pay.dex.pair') }}) × อัตรา USD/THB · ใบเสนอยอดใช้ราคาที่ต่ำกว่าระหว่างราคาตอนนี้กับค่าเฉลี่ย {{ config('tpix_pay.twap_minutes') }} นาที ·
                ยอดมีเลขท้ายเฉพาะใบ (ทศนิยม 5–8) · หมดเวลา {{ config('tpix_pay.quote_ttl_minutes') }} นาที · ตัวสแกน <code class="tr-code">tpix:pay-scan</code> ทำงานทุกนาที
            </p>

            <div><button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button></div>
        </form>
    </x-royal.card>

    {{-- ── รายการชำระ ── --}}
    <x-royal.card title="รายการชำระด้วย TPIX" icon="fa-receipt" flush>
        <form method="GET" class="flex flex-wrap items-center gap-3 px-4 md:px-5 pb-4">
            <div class="w-full sm:w-52">
                <select name="status" class="tr-select" aria-label="กรองตามสถานะ">
                    <option value="">ทุกสถานะ</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ $tpxBadge[$st][2] ?? $st }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-[240px]">
                <input type="search" name="q" value="{{ $search }}" placeholder="รหัส / tx hash / กระเป๋า / เลขคำสั่งซื้อ" aria-label="ค้นหารายการ" class="tr-input">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary w-full sm:w-auto"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>รายการ</th>
                        <th>ผู้ใช้</th>
                        <th class="num">บาท</th>
                        <th class="num">TPIX</th>
                        <th>สถานะ</th>
                        <th>ธุรกรรม</th>
                        <th>เวลา</th>
                        <th class="act">ดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $p)
                        <tr>
                            <td data-label="รายการ">
                                <span class="block md:min-w-[150px]">
                                    <b class="tr-num">{{ $p->reference }}</b>
                                    <span class="sub">
                                        @if($p->purpose === 'order')
                                            คำสั่งซื้อ #{{ $p->meta['order_number'] ?? $p->payable_id }}
                                        @elseif($p->isCheckoutPurpose())
                                            {{ $p->meta['title'] ?? ($p->purpose === 'fresh_market' ? 'ตลาดสด' : 'จองบริการ') }}
                                            @php($tpxF = $p->fulfilmentStatus())
                                            @if($tpxF === 'placed') · สั่งสำเร็จ {{ $p->meta['fulfilment']['result_number'] ?? '' }}
                                            @elseif($tpxF === 'failed') · สั่งไม่สำเร็จ (เงินอยู่ในกระเป๋า)
                                            @elseif($tpxF) · กำลังสั่ง ({{ $tpxF }})
                                            @endif
                                        @else
                                            เติมเงินเข้ากระเป๋า
                                        @endif
                                        @if(! empty($p->meta['late'])) · โอนช้า @endif
                                        @if(! empty($p->meta['duplicate_of'])) · โอนซ้ำของ {{ $p->meta['duplicate_of'] }} @endif
                                    </span>
                                </span>
                            </td>
                            <td data-label="ผู้ใช้"><span class="block">{{ $p->user?->name ?? '—' }}<span class="sub">#{{ $p->user_id }}</span></span></td>
                            <td data-label="บาท" class="num">฿{{ number_format((float) $p->amount_thb, 2) }}</td>
                            <td data-label="TPIX" class="num"><span class="block">{{ $tpxFmt($p->amount_tpix, 8) }}<span class="sub">{{ '@' }} {{ \App\Services\TpixPay\TpixPriceService::formatRate((string) $p->rate_thb) }}</span></span></td>
                            <td data-label="สถานะ">
                                <span class="block md:max-w-[220px]">
                                    <x-royal.status :tone="$tpxBadge[$p->status][0] ?? 'neutral'" :icon="$tpxBadge[$p->status][1] ?? 'fa-circle'" :label="$tpxBadge[$p->status][2] ?? $p->status" />
                                    @if($p->failure_reason)<span class="sub">{{ $p->failure_reason }}</span>@endif
                                </span>
                            </td>
                            <td data-label="ธุรกรรม">
                                @if($p->tx_hash)
                                    <span class="block md:max-w-[200px]">
                                        <a href="{{ $p->explorerTxUrl() }}" target="_blank" rel="noopener" class="tr-link tr-code break-all">{{ \Illuminate\Support\Str::limit($p->tx_hash, 22) }}</a>
                                        <span class="sub">conf {{ $p->confirmations }} · จาก {{ \Illuminate\Support\Str::limit((string) $p->from_address, 14) }}</span>
                                    </span>
                                @else
                                    <span class="text-tr-muted">—</span>
                                @endif
                            </td>
                            <td data-label="เวลา" class="whitespace-nowrap">
                                <span class="block text-tr-muted">
                                    {{ $p->created_at?->format('d/m H:i') }}
                                    @if($p->paid_at)<span class="sub">จ่าย {{ $p->paid_at->format('d/m H:i') }}</span>@endif
                                </span>
                            </td>
                            <td class="act">
                                @if($p->status === 'late' && ! empty($p->meta['needs_review']))
                                    <form method="POST" action="{{ route('admin.tpix-pay.approve', $p->id) }}" class="md:mb-1.5"
                                          data-confirm-title="อนุมัติรายการ {{ $p->reference }}"
                                          data-confirm-amount="{{ $tpxFmt($p->amount_tpix, 8) }} TPIX"
                                          data-confirm="ยืนยันเติมมูลค่า TPIX ที่ได้รับ (ตามราคาปัจจุบัน) เข้ากระเป๋าผู้ใช้?"
                                          data-confirm-ok="อนุมัติ">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติเติมเข้ากระเป๋า</button>
                                    </form>
                                @endif
                                @if(! $p->isSettled())
                                    <form method="POST" action="{{ route('admin.tpix-pay.recheck', $p->id) }}" class="flex flex-col gap-1.5 md:w-44 md:ml-auto">
                                        @csrf
                                        <input type="text" name="tx_hash" placeholder="tx hash (ถ้ามี)" aria-label="tx hash ของรายการ {{ $p->reference }} (ถ้ามี)" class="tr-input tr-num">
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-rotate" aria-hidden="true"></i> ตรวจบนเชน</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty title="ยังไม่มีรายการ" icon="fa-receipt" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>

    {{ $payments->links('components.royal.pagination') }}
</div>
@endsection
