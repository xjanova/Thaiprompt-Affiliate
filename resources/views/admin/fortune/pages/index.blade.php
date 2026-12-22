@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- 1 แถว = 1 เพจ Facebook · ค่าที่เว้นว่าง = ใช้ค่ากลางจากหน้า "ตั้งค่าระบบดูดวง" --}}
<x-royal.page-header title="สาขา / เพจแม่หมอ" icon="fa-store" sub="เพิ่มเพจใหม่ที่นี่ — บิลและลูกค้าจะถูกติดป้ายสาขาให้อัตโนมัติ">
    <a href="{{ route('admin.fortune.pages.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มแบบกรอกเอง</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    {{-- โหมดง่าย: ใส่แค่ไอดีเพจ --}}
    <x-royal.card :title="$hasUserToken ? 'เพิ่มเพจใหม่ — ใส่แค่ไอดีเพจ' : 'เชื่อมบัญชีก่อน (ทำครั้งเดียว)'" :icon="$hasUserToken ? 'fa-bolt' : 'fa-link'">
        <div class="space-y-3">
        @if($hasUserToken)
            <p class="text-sm text-tr-muted">
                <i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i>
                เชื่อมบัญชีไว้แล้ว {{ $userTokenCheckedAt ? '(ตรวจล่าสุด '.$userTokenCheckedAt->format('d/m/Y H:i').')' : '' }}
                — ระบบจะไปดึงชื่อเพจและกุญแจของเพจมาให้เอง
            </p>

            {{-- ⏳ นาฬิกา 2 เรือนของ token — หมดคนละเวลา พังคนละแบบ
                 ต้องเห็นตรงนี้ก่อน ไม่ใช่ไปรู้ตอนบอทเงียบแล้ว --}}
            @php
                // ⚠️ ว่างทั้งคู่ = "ยังไม่เคยตรวจ" ไม่ใช่ "ไม่มีวันหมด"
                //    (เชื่อมบัญชีไว้ก่อนที่ระบบจะตรวจอายุเป็น) — ห้ามโชว์ว่าปลอดภัยทั้งที่ไม่รู้
                $tpTokenKnown = $tokenHealth['expiresAt'] !== null || $tokenHealth['dataAccessAt'] !== null;

                // สีตามความเร่งด่วน: หมดแล้ว=แดง / เหลือ ≤7 วัน=ส้ม / ที่เหลือ=สีปกติ
                $tpTokenTone = function (?int $days) {
                    if ($days === null) { return 'text-tr-muted'; }
                    if ($days < 0) { return 'text-tr-danger'; }
                    if ($days <= 7) { return 'text-tr-warning'; }
                    return 'text-tr-muted';
                };
                $tpTokenWhen = function (?int $days) {
                    if ($days === null) { return 'ไม่มีวันหมดอายุ'; }
                    if ($days < 0) { return 'หมดอายุแล้ว '.abs($days).' วัน'; }
                    return 'อีก '.$days.' วัน';
                };
            @endphp
            @if($tpTokenKnown)
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                    <span class="{{ $tpTokenTone($tokenHealth['expiresInDays']) }}">
                        <i class="fas fa-key" aria-hidden="true"></i> กุญแจบัญชี: {{ $tpTokenWhen($tokenHealth['expiresInDays']) }}
                        @if($tokenHealth['expiresAt'])<span class="text-tr-muted">({{ $tokenHealth['expiresAt']->format('d/m/Y') }})</span>@endif
                    </span>
                    <span class="{{ $tpTokenTone($tokenHealth['dataAccessInDays']) }}">
                        <i class="fas fa-user" aria-hidden="true"></i> สิทธิ์อ่านข้อมูลผู้ใช้: {{ $tpTokenWhen($tokenHealth['dataAccessInDays']) }}
                        @if($tokenHealth['dataAccessAt'])<span class="text-tr-muted">({{ $tokenHealth['dataAccessAt']->format('d/m/Y') }})</span>@endif
                    </span>
                </div>
            @else
                <p class="tr-hint">ยังไม่ทราบอายุ token — เปิด “เปลี่ยนบัญชีที่เชื่อมไว้” ด้านล่างแล้ววาง token ใหม่ ระบบจะต่ออายุให้เป็นแบบยาวและตรวจวันหมดอายุให้ในคราวเดียว</p>
            @endif

            @if($tokenHealth['dataAccessInDays'] !== null && $tokenHealth['dataAccessInDays'] < 0)
                <p class="text-sm text-tr-danger">
                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                    สิทธิ์อ่านข้อมูลผู้ใช้หมดแล้ว — บอทยังส่งข้อความได้ปกติ แต่<strong>อ่านชื่อลูกค้าไม่ได้</strong>
                    และการจับคู่บัญชีตอนลูกค้าล็อกอินด้วย Facebook จะพัง (error_subcode 33) → วาง token ใหม่เพื่อรีเซ็ตนาฬิกา 90 วัน
                </p>
            @endif

            <form method="POST" action="{{ route('admin.fortune.pages.quick-add') }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <input type="text" name="external_page_id" required placeholder="วางไอดีเพจที่นี่ (ตัวเลขล้วน)" aria-label="ไอดีเพจ" class="tr-input flex-1 min-w-[240px] font-mono">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเพจ</button>
            </form>

            <div class="flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('admin.fortune.pages.discover') }}">
                    @csrf
                    <button type="submit" class="tr-btn"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> ดึงเพจทั้งหมดของฉันมาเพิ่มทีเดียว</button>
                </form>
                <span class="tr-hint">ปุ่มนี้รีเฟรชกุญแจของเพจเดิมให้ด้วย — ใช้ตอนบอทเงียบเพราะ token หมดอายุ</span>
            </div>

            <details>
                <summary class="cursor-pointer text-sm text-tr-muted">เปลี่ยนบัญชีที่เชื่อมไว้</summary>
                @include('admin.fortune.pages._connect-form')
            </details>
        @else
            <p class="text-sm text-tr-muted leading-relaxed">
                Facebook บังคับว่า <strong>แต่ละเพจต้องมีกุญแจของตัวเอง</strong> — กุญแจของเพจ A ส่งข้อความในเพจ B ไม่ได้<br>
                เชื่อมบัญชีเจ้าของไว้ครั้งเดียว แล้วหลังจากนั้น <strong>เพิ่มเพจใหม่ใส่แค่ไอดีเพจ</strong> ระบบไปเอากุญแจมาเอง
            </p>
            @include('admin.fortune.pages._connect-form')
        @endif
        </div>
    </x-royal.card>

    @if($orphanBills > 0)
        <div class="tr-card p-4 text-sm">
            <i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i>
            มีบิล <strong>{{ number_format($orphanBills) }}</strong> ใบที่ยังไม่มีสาขา (บิลเก่าก่อนเปิดระบบสาขา หรือถูกสร้างจากคำสั่ง artisan)
            — ดูได้ที่ <a href="{{ route('admin.fortune.bills.index', ['fortune_page' => 'none']) }}" class="underline text-tr-link">ศูนย์รวมบิล → ไม่ระบุสาขา</a>
        </div>
    @endif
    @if(($webOnlyBills ?? 0) > 0)
        <p class="tr-hint"><i class="fas fa-globe" aria-hidden="true"></i> บิลเว็บจันทราที่ไม่ได้มาจากสาขาใด (ลูกค้าเริ่มบนเว็บเอง): {{ number_format($webOnlyBills) }} ใบ</p>
    @endif

    <section class="tr-card">
        @if($pages->isEmpty())
            <x-royal.empty title="ยังไม่มีสาขา" text="กด “เพิ่มเพจ” หรือ “เพิ่มแบบกรอกเอง” เพื่อเริ่ม" icon="fa-store" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>สาขา</th><th>ช่องทาง</th><th>Page ID</th><th class="num">ลูกค้า</th><th class="num">บิลทั้งหมด</th><th class="num">จ่ายแล้ว</th><th class="num">รายได้</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($pages as $p)
                            @php
                                $s = $stats[$p->id] ?? null;
                                // 📡 true=ต่อสายแล้ว · false=ยังไม่ต่อ · null=ตรวจไม่ได้/ไม่เกี่ยว (สาขาปิด, LINE)
                                $wh = ($webhookStatus ?? [])[$p->id] ?? null;
                            @endphp
                            <tr>
                                <td data-label="สาขา">
                                    <div class="min-w-0">
                                        <span class="font-semibold text-tr-ink">{{ $p->display_label }}</span>
                                        <span class="sub font-mono">{{ $p->code }}</span>
                                        @if($p->is_default)<x-royal.status tone="warning" icon="fa-star" label="สาขาหลัก" />@endif
                                    </div>
                                </td>
                                {{-- ป้ายอย่างเดียว — สาขาสร้างได้แค่ facebook/line (Telegram ตั้งที่หน้า "ช่องทางรับข้อความ") --}}
                                <td data-label="ช่องทาง">{{ $p->platform === 'line' ? 'LINE' : ($p->platform === 'telegram' ? 'Telegram' : 'Facebook') }}</td>
                                <td data-label="Page ID" class="font-mono text-xs">{{ $p->external_page_id }}</td>
                                <td data-label="ลูกค้า" class="num">{{ number_format((int) ($s->customers ?? 0)) }}</td>
                                <td data-label="บิลทั้งหมด" class="num">{{ number_format((int) ($s->total_bills ?? 0)) }}</td>
                                <td data-label="จ่ายแล้ว" class="num">
                                    <div class="min-w-0">
                                        {{ number_format((int) ($s->paid_bills ?? 0)) }}
                                        {{-- บิลเว็บจันทราของลูกค้าที่มาจากสาขานี้ (FB web-only) --}}
                                        @if((int) ($s->juntra_paid_bills ?? 0) > 0)
                                            <span class="sub" title="บิลที่ลูกค้าของสาขานี้จ่ายบนเว็บจันทรา (รวมอยู่ในยอดแล้ว)">เว็บ {{ number_format((int) $s->juntra_paid_bills) }} · ฿{{ number_format((float) ($s->juntra_revenue ?? 0), 0) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="รายได้" class="num">฿{{ number_format((float) ($s->revenue ?? 0), 0) }}</td>
                                <td data-label="สถานะ">
                                    <div class="flex flex-wrap gap-1">
                                        <x-royal.status :tone="$p->is_active ? 'success' : 'neutral'" :icon="$p->is_active ? 'fa-circle-check' : 'fa-circle-minus'" :label="$p->is_active ? 'เปิด' : 'ปิด'" />
                                        @if(empty($p->page_access_token) && $hasGlobalPageToken)
                                            <x-royal.status tone="neutral" icon="fa-key" label="ใช้กุญแจกลาง" title="สาขานี้ไม่ได้ใส่กุญแจของตัวเอง — ใช้กุญแจกลางจากหน้าช่องทางรับข้อความ" />
                                        @elseif(empty($p->page_access_token))
                                            <x-royal.status tone="danger" icon="fa-circle-xmark" label="ไม่มี Token" title="ยังไม่มี Page Access Token ทั้งของสาขาและของกลาง — สาขานี้ตอบลูกค้าไม่ได้" />
                                        @endif
                                        {{-- มีกุญแจ = ส่งออกได้ · ต่อสายเว็บฮุก = รับเข้าได้ — คนละเรื่องกัน
                                             ป้ายนี้มีไว้เพราะ "เปิดสวิตช์แล้วบอทยังเงียบ" ไม่เคยมีอะไรฟ้องเลย --}}
                                        @if($p->is_active && $p->platform === 'facebook')
                                            @if($wh === true)
                                                <x-royal.status tone="success" icon="fa-satellite-dish" label="ต่อสายแล้ว" title="Facebook ส่งข้อความของเพจนี้เข้าระบบเราแล้ว" />
                                            @elseif($wh === false)
                                                <x-royal.status tone="danger" icon="fa-satellite-dish" label="ยังไม่ต่อสาย" title="เปิดสวิตช์ไว้ แต่ Facebook ยังไม่ส่งข้อความของเพจนี้มาให้เลย — บอทจะเงียบสนิท" />
                                            @else
                                                {{-- ตรวจไม่ได้ ≠ ยังไม่ต่อสาย — ห้ามฟ้องว่าพังทั้งที่ไม่รู้ --}}
                                                <x-royal.status tone="neutral" icon="fa-satellite-dish" label="ยังไม่ได้ตรวจ" title="ยังไม่ได้ตรวจรอบนี้ (สาขาเปิดเยอะ ตรวจทีละชุด) หรือ Facebook ไม่ตอบ — ไม่ได้แปลว่าไม่ได้ต่อสาย รีเฟรชอีกครั้งเพื่อดูผล" />
                                            @endif
                                        @endif
                                    </div>
                                </td>
                                <td data-label="จัดการ" class="act">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <a href="{{ route('admin.fortune.bills.index', ['fortune_page' => $p->id]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-receipt" aria-hidden="true"></i> บิล</a>
                                        <a href="{{ route('admin.fortune.pages.edit', $p) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                        <form method="POST" action="{{ route('admin.fortune.pages.test', $p) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบ Token</button>
                                        </form>
                                        {{-- ปุ่มซ่อม — โผล่เฉพาะตอนที่รู้แน่ว่ายังไม่ได้ต่อสาย (ปกติสวิตช์ทำให้เองแล้ว) --}}
                                        @if($wh === false)
                                            <form method="POST" action="{{ route('admin.fortune.pages.subscribe', $p) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-satellite-dish" aria-hidden="true"></i> ต่อสายใหม่</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.fortune.pages.toggle', $p) }}" class="inline"
                                              data-confirm="{{ $p->is_active ? 'ปิด' : 'เปิด' }}สาขา {{ $p->name }} ใช่ไหม?">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-power-off" aria-hidden="true"></i> {{ $p->is_active ? 'ปิด' : 'เปิด' }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <x-royal.card title="ขั้นตอนเพิ่มเพจใหม่" icon="fa-list-check">
        <ol class="list-decimal pl-5 text-sm leading-loose">
            <li>เข้า Meta App เดิม → Messenger → Settings → <strong>เพิ่มเพจใหม่เข้าแอป</strong> (ต้องทำ ไม่งั้น Facebook ไม่ส่ง webhook มา)</li>
            <li>Subscribe webhook fields ของเพจนั้น: <code>messages</code>, <code>messaging_postbacks</code>,
                <code>message_reactions</code>, <code>messaging_referrals</code>, <code>feed</code></li>
            <li>กลับมาหน้านี้ → <strong>วางไอดีเพจในช่องด้านบน → กดเพิ่มเพจ</strong> (ชื่อเพจกับกุญแจ ระบบดึงให้เอง)</li>
            <li>กด “ทดสอบ Token” ที่แถวของเพจนั้น — ต้องขึ้นชื่อเพจที่ถูกต้อง</li>
            <li>ทักเพจใหม่ทดสอบ → เช็คว่าบิลขึ้นชื่อสาขาถูก</li>
        </ol>
        <div class="tr-hint mt-3">
            <i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i> <strong>PSID ของ Facebook เป็นของเพจ ไม่ใช่ของคน</strong> — ลูกค้าคนเดิมที่ทัก 2 เพจจะถูกนับเป็น 2 คน
            โควต้าดูดวงฟรี การแบน และความจำบุคลิก จึงแยกกันรายสาขา (ตั้งใจให้เป็นแบบนี้ในเฟสแรก)
        </div>
    </x-royal.card>
</div>
@endsection
