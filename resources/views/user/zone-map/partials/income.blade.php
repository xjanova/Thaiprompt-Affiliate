{{--
 | ส่วนแบ่งจากออเดอร์ในเขตของฉัน (เจ้าของสั่ง 2026-12-23) — เห็นเฉพาะคนที่จองเขตได้
 | $income (KeymanZoneReport::forMonth ของผู้ใช้นี้) · $incomeMonth 'YYYY-MM' · $incomeMonths [YYYY-MM => ชื่อเดือน]
 | $incomePercent % กองคีย์แมน · $incomeFeePercent คิดเป็นกี่ % ของค่าเที่ยว/ค่าหิ้วเต็มจำนวน · $incomeApproved แอดมินอนุมัติแล้วหรือยัง · $glass คลาสกล่องกระจกของหน้า
 --}}
<section id="zone-income" class="{{ $glass }} mt-4 p-4 md:p-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="text-lg font-extrabold text-amber-300">💰 ส่วนแบ่งจากออเดอร์ในเขตของฉัน</h2>
            <p class="mt-1 text-sm text-indigo-100/80">ร้านในอำเภอที่คุณดูแลขายได้ คุณได้ {{ $incomePercent }}% ของ GP ออเดอร์นั้น และเมื่อไรเดอร์มารับของในอำเภอของคุณ ได้อีก {{ $incomeFeePercent }}% ของค่าเที่ยวและค่าหิ้ว งานช่างที่ทำในอำเภอและลูกค้าจ่ายผ่านแพลตฟอร์ม ได้ {{ $incomePercent }}% ของ GP เช่นกัน ออเดอร์ในเขตมากได้มาก ไม่หารกับคีย์แมนคนอื่น</p>
        </div>
        @if (count($incomeMonths) > 1)
            <form method="GET" action="{{ route('user.zone-map.index') }}#zone-income" class="flex shrink-0 gap-2">
                <select name="month" aria-label="เดือน" class="min-h-[44px] rounded-xl border-0 bg-[#1d1145] text-sm text-white ring-1 ring-fuchsia-300/25 focus:ring-2 focus:ring-fuchsia-400">
                    @foreach ($incomeMonths as $value => $label)
                        <option value="{{ $value }}" @selected($incomeMonth === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="min-h-[44px] rounded-xl bg-white/10 px-4 text-sm font-semibold ring-1 ring-fuchsia-300/40 transition hover:bg-white/15">ดู</button>
            </form>
        @endif
    </div>

    @unless ($incomeApproved)
        <p class="mt-3 rounded-xl bg-amber-400/10 px-3 py-2 text-sm text-amber-200 ring-1 ring-amber-300/40">บริษัทยังไม่ได้อนุมัติคุณเป็นคีย์แมนหรือผู้จัดการเขต จองเขตไว้อย่างเดียวจึงยังไม่ได้ส่วนแบ่ง เริ่มนับออเดอร์ตั้งแต่วันที่อนุมัติ
            @if (\App\Services\ZoneManagerQualification::enabled())
                <a href="{{ route('user.zone-map.qualification') }}" class="inline-flex min-h-[44px] items-center font-bold text-amber-300 underline">ดูว่าขาดคุณสมบัติข้อไหน</a>
            @endif
        </p>
    @endunless

    <div class="mt-4 grid grid-cols-2 gap-2 lg:grid-cols-4" data-tour="network.zone-map.income">
        <div class="rounded-xl bg-white/5 p-3 ring-1 ring-white/10"><div class="text-xs text-indigo-100/70">ออเดอร์ที่แบ่งแล้ว</div><div class="text-xl font-bold">{{ number_format($income['orders']) }}</div></div>
        <div class="rounded-xl bg-white/5 p-3 ring-1 ring-white/10"><div class="text-xs text-indigo-100/70">GP ที่นำมาแบ่ง</div><div class="text-xl font-bold">฿{{ number_format($income['gp'], 2) }}</div></div>
        <div class="rounded-xl bg-white/5 p-3 ring-1 ring-white/10"><div class="text-xs text-indigo-100/70">เที่ยวส่ง งานหิ้ว และงานบริการ</div><div class="text-xl font-bold">{{ number_format($income['jobs']) }}</div></div>
        <div class="rounded-xl bg-amber-400/10 p-3 ring-1 ring-amber-300/40"><div class="text-xs text-amber-200">คุณได้</div><div class="text-xl font-bold text-amber-300">฿{{ number_format($income['paid'], 2) }}</div></div>
    </div>

    @if ($income['rows'] !== [])
        <ul class="mt-4 divide-y divide-white/10 text-sm">
            @foreach ($income['rows'] as $row)
                <li class="flex items-center justify-between gap-3 py-2.5">
                    <span class="min-w-0"><span class="font-semibold">{{ $row['label'] }}</span> <span class="block text-xs text-indigo-100/70">{{ number_format($row['orders']) }} ออเดอร์ · GP ฿{{ number_format($row['gp'], 2) }} · {{ number_format($row['jobs']) }} เที่ยว/งานหิ้ว/งานบริการ</span></span>
                    <b class="shrink-0 text-amber-300">฿{{ number_format($row['amount'], 2) }}</b>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-4 text-sm text-indigo-100/70">{{ $incomeMonths[$incomeMonth] ?? 'เดือนนี้' }} ยังไม่มีออเดอร์ในเขตของคุณที่แบ่งเงินแล้ว</p>
    @endif
    <p class="mt-3 text-xs text-indigo-100/60">GP นับเมื่อออเดอร์พ้นระยะคืนสินค้า ค่าเที่ยวและค่าหิ้วนับเมื่องานส่งสำเร็จ งานช่างนับเมื่อค่างานจ่ายออกแล้ว และเงินเข้ากระเป๋าคุณแล้ว · ร้านเปิดใหม่ที่ยังได้ GP 0% ไม่มีส่วนแบ่งจาก GP แต่ยังได้จากค่าเที่ยว · ยังไม่หักค่าถอนและภาษี</p>
</section>
