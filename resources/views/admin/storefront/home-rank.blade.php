@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $pageTitle)

@php
    use App\Support\HomeRankSettings as S;
    $views = (int) $days->sum('views');
    $clicks = (int) $days->sum('clicks');
    $rate = fn ($c, $v) => $v > 0 ? number_format($c / $v * 100, 1).'%' : '-';
    // น้ำหนักที่ใช้จริงกับมุมที่กำลังดู: ด้านที่ไม่มีข้อมูลถูกตัดออก
    $used = [];
    foreach (S::SIGNALS as $key => $text) {
        $used[$key] = ($key === 'near' && ! $located) || ($key === 'interest' && ! $interests) ? 0 : $set[$key];
    }
    $sum = max(1, array_sum($used));
    $num = fn (string $key) => old($key, $set[$key]);
@endphp

@section('content')
<x-royal.page-header title="สินค้าแนะนำหน้าแรก" icon="fa-ranking-star" sub="ดูว่าแต่ละชิ้นขึ้นหน้าแรกเพราะอะไร มีคนกดเท่าไร และปรับน้ำหนักได้ที่นี่">
    <form method="POST" action="{{ route('admin.storefront.home-rank.refresh') }}" data-once>
        @csrf
        <button type="submit" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> คำนวณใหม่</button>
    </form>
    <a href="{{ route('home') }}#hm-shop" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> ดูหน้าแรก</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif
    @unless($set['enabled'])
        <x-royal.alert tone="warning">ปิดการจัดอันดับอยู่ หน้าแรกเรียงตามยอดขายอย่างเดียว ตารางด้านล่างคือผลถ้าเปิดใช้</x-royal.alert>
    @endunless

    <x-royal.stats :items="[
        ['label' => 'สินค้าที่นำมาจัด', 'value' => number_format($facts['total']), 'icon' => 'fa-box', 'note' => 'คำนวณเมื่อ '.$builtAt->timezone('Asia/Bangkok')->format('H:i').' น.'],
        ['label' => 'สินค้าถูกเห็น', 'value' => number_format($views), 'icon' => 'fa-eye', 'note' => $rangeDays.' วันล่าสุด'],
        ['label' => 'กดเข้าดู', 'value' => number_format($clicks), 'icon' => 'fa-hand-pointer', 'note' => $rangeDays.' วันล่าสุด'],
        ['label' => 'อัตรากด', 'value' => $rate($clicks, $views), 'icon' => 'fa-percent', 'note' => 'กด ÷ เห็น'],
    ]" />

    <x-royal.card title="ข้อมูลที่มีให้คำนวณ" icon="fa-database">
        <p class="tr-hint">
            จาก {{ number_format($facts['total']) }} ชิ้น: มีผู้ซื้อ {{ number_format($facts['bought']) }} · มีผู้เปิดดู {{ number_format($facts['viewed']) }} (นับใน {{ $set['window_days'] }} วัน) · มีรีวิว {{ number_format($facts['reviewed']) }} · รู้ที่ตั้งร้าน {{ number_format($facts['placed']) }}
            ด้านไหนมีข้อมูลน้อย ด้านนั้นยังช่วยแยกอันดับได้น้อย สินค้าลิงก์ Lazada และสินค้าดิจิทัลไม่มีที่ตั้งร้าน จึงไม่ได้คะแนนใกล้ลูกค้า
        </p>
    </x-royal.card>

    <x-royal.card flush>
        <x-royal.toolbar :action="route('admin.storefront.home-rank.index')" search="member" placeholder="ดูในมุมสมาชิก: ไอดีหรืออีเมล">
            <select name="province" class="tr-select" aria-label="ลูกค้าอยู่จังหวัด">
                <option value="">ตำแหน่งลูกค้า: ไม่ระบุ</option>
                @foreach($provinces as $name)
                    <option value="{{ $name }}" @selected($province === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
        <p class="tr-hint px-5 py-3">
            @if($memberText !== '' && ! $member)
                ไม่พบสมาชิก “{{ $memberText }}” กำลังแสดงมุมผู้เยี่ยมชมใหม่
            @elseif($member)
                มุมของสมาชิก #{{ $member->id }}
            @else
                มุมผู้เยี่ยมชมใหม่
            @endif
            · {{ $located ? 'รู้ตำแหน่งลูกค้า' : 'ไม่รู้ตำแหน่ง จึงไม่คิดด้านใกล้ลูกค้า' }}
            · {{ $interests ? 'สนใจ: '.implode(', ', array_keys($interests)) : 'ไม่มีประวัติ จึงไม่คิดด้านตรงความต้องการ' }}
            · {{ \App\Services\Shop\HomeProductRanker::RAIL }} อันดับแรกขึ้นหน้าแรก
        </p>
        @if($rows)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th class="num">อันดับ</th>
                            <th>สินค้า</th>
                            <th class="num">คะแนนรวม</th>
                            @foreach(S::SIGNALS as $key => [$label])
                                <th class="num">{{ $label }}<span class="sub">น้ำหนัก {{ round($used[$key] / $sum * 100) }}%</span></th>
                            @endforeach
                            <th>ป้ายบนการ์ด</th>
                            <th class="num">เห็น / กด<span class="sub">{{ $rangeDays }} วัน</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $i => $row)
                            @php
                                $p = $products->get($row['id']);
                                $s = $perProduct->get($row['id']);
                                $raw = [
                                    'popular' => 'ซื้อ '.number_format($row['buyers']).' ดู '.number_format($row['viewers']).' คน',
                                    'rating' => $row['review_count'] > 0 ? number_format($row['stars'], 1).' ดาว' : 'ยังไม่มีรีวิว',
                                    'reviews' => number_format($row['review_count']).' รีวิว',
                                    'near' => $row['km'] !== null ? number_format($row['km'], 1).' กม.' : '',
                                    'interest' => '',
                                ];
                            @endphp
                            <tr>
                                <td class="num">{{ $i + 1 }}@if($i < \App\Services\Shop\HomeProductRanker::RAIL)<span class="sub">หน้าแรก</span>@endif</td>
                                <td class="min-w-[220px]">
                                    @if($p)<a href="{{ route('shop.show', $p->slug ?: $p->id) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($p->name, 60) }}</a>@else #{{ $row['id'] }} @endif
                                    <span class="sub">{{ $p?->category?->name }}</span>
                                </td>
                                <td class="num"><b>{{ number_format($row['score'] * 100, 1) }}</b></td>
                                @foreach(S::SIGNALS as $key => $text)
                                    <td class="num">{{ $used[$key] ? number_format($row['parts'][$key] * $used[$key] / $sum * 100, 1) : '-' }}<span class="sub">{{ $raw[$key] }}</span></td>
                                @endforeach
                                <td>
                                    @if($row['reason'])<span class="tr-pill">{{ $row['reason'] }}</span>@endif
                                    @if($row['slot'])<span class="sub">ที่ว่างของสินค้าใหม่</span>@endif
                                </td>
                                <td class="num">{{ number_format($s->views ?? 0) }} / {{ number_format($s->clicks ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีสินค้าให้จัดอันดับ" text="ต้องเป็นสินค้าที่เปิดขาย มีของ และมีรูปจริง" icon="fa-box-open" />
        @endif
    </x-royal.card>

    <form method="POST" action="{{ route('admin.storefront.home-rank.update') }}" data-once>
        @csrf @method('PUT')
        <section class="tr-card">
            <x-royal.section title="การทำงาน" icon="fa-power-off" hint="ปิดแล้วหน้าแรกกลับไปเรียงตามยอดขายทันที">
                <label class="flex items-center gap-3">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" class="tr-switch" @checked(old('enabled', $set['enabled']))>
                    <span>จัดอันดับสินค้าหน้าแรกอัตโนมัติ</span>
                </label>
            </x-royal.section>
            <x-royal.section title="น้ำหนักแต่ละด้าน" icon="fa-scale-balanced" hint="0-100 ยิ่งมากยิ่งมีผล ไม่ต้องรวมกันได้ 100 ระบบเทียบสัดส่วนให้เอง">
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach(S::SIGNALS as $key => [$label, $hint])
                        <label><span class="tr-label">{{ $label }}</span>
                            <input type="number" name="{{ $key }}" value="{{ $num($key) }}" min="0" max="100" step="1" required class="tr-input tr-num w-full">
                            <span class="tr-hint">{{ $hint }}</span>
                        </label>
                    @endforeach
                </div>
            </x-royal.section>
            <x-royal.section title="กติกาเพิ่มเติม" icon="fa-sliders" hint="ให้หลายร้านได้ขึ้น และสินค้าใหม่มีโอกาสถูกเห็น">
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach([
                        'window_days' => ['นับความฮิตย้อนหลัง (วัน)', '7 วันล่าสุดนับสองเท่า'],
                        'near_km' => ['ระยะที่ถือว่าใกล้ (กม.)', 'ไกลกว่านี้คะแนนลดลงเรื่อย ๆ และไม่ขึ้นป้ายร้านใกล้คุณ'],
                        'per_shop' => ['ร้านหนึ่งขึ้นได้ไม่เกิน (ชิ้น)', 'สินค้าลิงก์ Lazada นับต่อหมวด ถ้าร้านอื่นมีไม่พอ ระบบเติมให้เต็มแถว'],
                        'new_slots' => ['ที่ว่างของสินค้าใหม่ (ชิ้น)', 'หมุนเวียนทุกวัน 0 คือไม่กันที่ไว้'],
                        'new_days' => ['นับเป็นสินค้าใหม่ภายใน (วัน)', 'นับจากวันที่เผยแพร่'],
                    ] as $key => [$label, $hint])
                        <label><span class="tr-label">{{ $label }}</span>
                            <input type="number" name="{{ $key }}" value="{{ $num($key) }}" min="{{ S::LIMITS[$key][1] }}" max="{{ S::LIMITS[$key][2] }}" step="1" required class="tr-input tr-num w-full">
                            <span class="tr-hint">{{ $hint }}</span>
                        </label>
                    @endforeach
                </div>
            </x-royal.section>
        </section>
        <x-royal.savebar hint="มีผลกับหน้าแรกทันทีหลังบันทึก" />
    </form>

    <x-royal.card title="ผลรายวัน" icon="fa-calendar-days" flush>
        @if($days->isNotEmpty())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th class="num">สินค้าถูกเห็น</th><th class="num">กดเข้าดู</th><th class="num">อัตรากด</th></tr></thead>
                    <tbody>
                        @foreach($days as $d)
                            <tr><td>{{ \Illuminate\Support\Carbon::parse($d->day)->format('d/m/Y') }}</td><td class="num">{{ number_format($d->views) }}</td><td class="num">{{ number_format($d->clicks) }}</td><td class="num">{{ $rate($d->clicks, $d->views) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีสถิติ" text="ตัวเลขเริ่มขึ้นเมื่อมีคนเลื่อนถึงแถวสินค้าแนะนำบนหน้าแรก" icon="fa-chart-simple" />
        @endif
    </x-royal.card>
</div>
@endsection
