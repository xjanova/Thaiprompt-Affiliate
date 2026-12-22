@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ของที่ลูกค้าอยากได้')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ของที่ลูกค้าอยากได้ (คิวคำขอจากน้อง Eve)
     Eve ค้น Lazada สดไม่ได้ (ต้องใช้คุกกี้เบราว์เซอร์) จึง "จดไว้" แทน
     หน้านี้ให้เจ้าของระบบเลือกว่าจะเติมอะไรเข้าคลัง ตอนที่พร้อม
     ════════════════════════════════════════════════════════════ --}}
<div class="space-y-5">

    {{-- หัวเรื่อง --}}
    <x-royal.page-header title="ของที่ลูกค้าอยากได้" icon="fa-heart" sub="น้อง Eve จดคำขอไว้เมื่อค้นในคลังเราแล้วไม่เจอ — เลือกคำที่ถูกขอบ่อย แล้วค่อยเติมสินค้าเข้าคลังรอบถัดไป">
        <a href="{{ route('admin.lazada-hub.wishes.export') }}" class="tr-btn">
                <i class="fas fa-file-csv" aria-hidden="true"></i> ดาวน์โหลด CSV
            </a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'คำขอทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-inbox', 'note' => 'ไม่ซ้ำ '.number_format($stats['unique_queries'])],
        ['label' => 'รอดำเนินการ', 'value' => number_format($stats['pending']), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
        ['label' => 'หาไม่เจอเลย', 'value' => number_format($stats['not_found']), 'icon' => 'fa-magnifying-glass-minus', 'tone' => 'danger'],
        ['label' => 'เติมให้แล้ว', 'value' => number_format($stats['fulfilled']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => '7 วันล่าสุด', 'value' => number_format($stats['last_7d']), 'icon' => 'fa-calendar-week'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.lazada-hub.wishes.index')" search="q" placeholder="ค้นคำที่ลูกค้าขอ..." :keep="['mode']">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($statuses as $s)
                    <option value="{{ $s }}" @selected($status === $s)>
                        {{ ['pending'=>'รอดำเนินการ','searching'=>'กำลังหา','fulfilled'=>'เติมให้แล้ว','none'=>'ไม่เติม'][$s] ?? $s }}
                    </option>
                @endforeach
            </select>
            <x-slot:actions>
                <a href="{{ route('admin.lazada-hub.wishes.index', ['mode' => $mode === 'grouped' ? 'raw' : 'grouped']) }}" class="tr-btn">
                    <i class="fas {{ $mode === 'grouped' ? 'fa-list' : 'fa-layer-group' }}" aria-hidden="true"></i> {{ $mode === 'grouped' ? 'ดูรายครั้ง' : 'ดูแบบจัดกลุ่ม' }}
                </a>
            </x-slot:actions>
        </x-royal.toolbar>
        @if($rows->count() === 0)
            <div class="text-center [padding:44px_20px]">
                <i class="fas fa-comments text-[2.2rem] [opacity:.3]"></i>
                <p class="[margin:14px_0_0] font-semibold">ยังไม่มีคำขอจากลูกค้า</p>
                <p class="text-tr-muted [margin:6px_0_0] text-[.85rem]">
                    เมื่อลูกค้าถามหาสินค้าที่คลังเรายังไม่มี น้อง Eve จะจดไว้ที่นี่อัตโนมัติ
                </p>
            </div>
        @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @if($mode === 'grouped')
                            <th>คำที่ลูกค้าขอ</th>
                            <th class="text-center">ถูกขอ</th>
                            <th class="text-center">จำนวนคน</th>
                            <th class="text-center">หาไม่เจอ</th>
                            <th class="num">งบ</th>
                            <th>ขอล่าสุด</th>
                            <th class="act text-center">จัดการ</th>
                        @else
                            <th>คำที่ลูกค้าขอ</th>
                            <th>ลูกค้า</th>
                            <th class="text-center">ผลค้น</th>
                            <th class="num">งบ</th>
                            <th class="text-center">สถานะ</th>
                            <th>เมื่อ</th>
                            <th class="act text-center">จัดการ</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                @foreach($rows as $r)
                    <tr class="[border-top:1px_solid_var(--line)]">
                        @if($mode === 'grouped')
                            <td class="font-semibold" data-label="คำที่ลูกค้าขอ">{{ $r->sample_query }}</td>
                            <td class="text-center" data-label="ถูกขอ">
                                <span class="tr-pill">{{ number_format($r->times_asked) }} ครั้ง</span>
                            </td>
                            <td class="text-center" data-label="จำนวนคน">{{ number_format($r->distinct_users) }}</td>
                            <td class="text-center" data-label="หาไม่เจอ">
                                @if($r->times_empty > 0)
                                    <span class="[color:var(--tr-danger)] font-bold">{{ $r->times_empty }}</span>
                                @else
                                    <span class="text-tr-muted">—</span>
                                @endif
                            </td>
                            <td data-label="งบ" class="num">
                                {{ $r->budget_max ? '≤ '.number_format((float) $r->budget_max).'฿' : '—' }}
                            </td>
                            <td data-label="ขอล่าสุด" class="text-tr-muted">
                                {{ \Illuminate\Support\Carbon::parse($r->last_asked_at)->diffForHumans() }}
                            </td>
                            <td class="act text-center">
                                <form class="inline-flex gap-[6px]" method="POST" action="{{ route('admin.lazada-hub.wishes.update') }}"
>
                                    @csrf
                                    <input type="hidden" name="query_key" value="{{ $r->sample_query }}">
                                    <select name="status" class="tr-select ![padding:4px_8px] !text-[.8rem]">
                                        <option value="fulfilled">เติมให้แล้ว</option>
                                        <option value="searching">กำลังหา</option>
                                        <option value="pending">รอดำเนินการ</option>
                                        <option value="none">ไม่เติม</option>
                                    </select>
                                    <button class="tr-btn ![padding:4px_10px] !text-[.8rem]">บันทึก</button>
                                </form>
                            </td>
                        @else
                            <td class="font-semibold" data-label="คำที่ลูกค้าขอ">{{ $r->query }}</td>
                            <td data-label="ลูกค้า">{{ $r->user?->name ?? 'ผู้เยี่ยมชม' }}</td>
                            <td class="text-center" data-label="ผลค้น">
                                @if((int) $r->results_found === 0)
                                    <span class="[color:var(--tr-danger)] font-bold">ไม่เจอ</span>
                                @else
                                    {{ $r->results_found }}
                                @endif
                            </td>
                            <td data-label="งบ" class="num">
                                {{ $r->budget ? '≤ '.number_format((float) $r->budget).'฿' : '—' }}
                            </td>
                            <td class="text-center" data-label="สถานะ">
                                <span class="tr-pill">{{ $r->status }}</span>
                            </td>
                            <td data-label="เมื่อ" class="text-tr-muted">{{ $r->created_at?->diffForHumans() }}</td>
                            <td class="act text-center">
                                <form class="inline-flex gap-[6px]" method="POST" action="{{ route('admin.lazada-hub.wishes.update') }}"
>
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $r->id }}">
                                    <select name="status" class="tr-select ![padding:4px_8px] !text-[.8rem]">
                                        <option value="fulfilled">เติมให้แล้ว</option>
                                        <option value="searching">กำลังหา</option>
                                        <option value="pending">รอดำเนินการ</option>
                                        <option value="none">ไม่เติม</option>
                                    </select>
                                    <button class="tr-btn ![padding:4px_10px] !text-[.8rem]">บันทึก</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="[padding:12px_16px]">{{ $rows->links('components.royal.pagination') }}</div>
        @endif
    </div>

    {{-- คำอธิบายวิธีใช้ --}}
    <div class="tr-card ![padding:16px_18px]">
        <h3 class="text-[.95rem] font-bold [margin:0_0_8px]"><i class="fas fa-thumbtack" aria-hidden="true"></i> เอาไปใช้ต่อยังไง</h3>
        <ol class="text-tr-muted text-[.85rem] [line-height:1.9] m-0 pl-[20px]">
            <li>ดูคำที่ <strong>ถูกขอบ่อย</strong> และ <strong>หาไม่เจอ</strong> — นั่นคือช่องว่างในคลังที่ชัดที่สุด</li>
            <li>กด "ดาวน์โหลด CSV" เอาคำเหล่านั้นไปใช้เป็นคำค้นตอนเก็บสินค้าเข้าคลังรอบถัดไป</li>
            <li>เติมเข้าไฟล์ <code>database/data/lazada-catalog-products.json</code> แล้วรัน
                <code>php artisan lazada:mu-import 2 --file=...</code></li>
            <li>กลับมาเปลี่ยนสถานะเป็น "เติมให้แล้ว" เพื่อไม่ให้ค้างในคิว</li>
        </ol>
        <p class="text-tr-muted text-[.8rem] [margin:10px_0_0] [line-height:1.7]">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> น้อง Eve ค้นสินค้าจาก Lazada สดๆ เองไม่ได้ (ต้องใช้คุกกี้ในเบราว์เซอร์ที่ล็อกอินค้าง
            เซิร์ฟเวอร์ยิงเองไม่ได้) จึงจดคำขอไว้ที่นี่แทน แล้วให้คนเติมเข้าคลังเมื่อพร้อม
        </p>
    </div>

</div>
@endsection
