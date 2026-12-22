@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'นำเข้าอัตโนมัติ')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     Lazada Hub — นำเข้าอัตโนมัติ (คิว URL) + คำขอจากลูกค้า (Eve wishes)
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="นำเข้าอัตโนมัติ" icon="fa-robot" sub="วางลิงก์สินค้า → ระบบค่อยๆ ดึงเข้า catalog ทีละน้อยทุก 5 นาที จนครบ">
        <form method="POST" action="{{ route('admin.lazada-hub.auto-import.toggle') }}">
            @csrf
            <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
            <button class="tr-btn {{ $enabled ? '' : 'tr-btn-primary' }}">
                <i class="fas {{ $enabled ? 'fa-toggle-on' : 'fa-toggle-off' }}" aria-hidden="true"></i>
                <span>{{ $enabled ? 'เปิดอยู่ (กดเพื่อปิด)' : 'ปิดอยู่ (กดเพื่อเปิด)' }}</span>
            </button>
        </form>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">


    {{-- สถิติคิว --}}
    <div class="grid [grid-template-columns:repeat(auto-fill,minmax(150px,1fr))] gap-[12px]">
        @php $stat = [['รอนำเข้า','pending','var(--tr-warning)','fa-hourglass-half'],['สำเร็จ','done','var(--tr-success)','fa-circle-check'],['ข้าม','skipped','var(--ink2)','fa-forward'],['ผิดพลาด','failed','var(--tr-danger)','fa-triangle-exclamation']]; @endphp
        @foreach($stat as [$lbl,$k,$col,$ic])
            <div class="tp-card flex !flex-col !gap-[4px]">
                <span class="tp-muted !text-[.74rem]"><i class="fas {{ $ic }}" style="color:{{ $col }};"></i> {{ $lbl }}</span>
                <span class="tp-num text-[1.4rem] font-extrabold text-tr-ink">{{ number_format($counts[$k] ?? 0) }}</span>
            </div>
        @endforeach
    </div>

    {{-- ฟอร์มเพิ่มลิงก์ --}}
    <div class="tp-card flex !flex-col !gap-[12px]">
        <div class="font-bold text-tr-ink"><i class="fas fa-plus [color:var(--deep1)]"></i> เพิ่มลิงก์เข้าคิว</div>
        <form class="flex flex-col gap-[12px]" method="POST" action="{{ route('admin.lazada-hub.auto-import.enqueue') }}">
            @csrf
            <textarea name="urls" rows="4" class="tp-input tp-num !text-[12.5px] !min-h-[96px]" placeholder="วางลิงก์สินค้า Lazada บรรทัดละ 1 ลิงก์ (สูงสุด 200/ครั้ง)&#10;https://www.lazada.co.th/products/...-i123.html"></textarea>
            <div class="flex flex-wrap gap-[12px] [align-items:end]">
                <div><label class="tp-muted block !text-[.72rem] !font-semibold !mb-[4px]">ราคาต่ำสุด (฿)</label><input type="number" name="price_min" min="0" class="tp-input tp-num !w-[120px]"></div>
                <div><label class="tp-muted block !text-[.72rem] !font-semibold !mb-[4px]">ราคาสูงสุด (฿)</label><input type="number" name="price_max" min="0" class="tp-input tp-num !w-[120px]"></div>
                <div><label class="tp-muted block !text-[.72rem] !font-semibold !mb-[4px]">โหมด</label>
                    <select name="fulfillment_mode" class="tp-input ![width:auto]">
                        <option value="">ค่าเริ่มต้น ({{ $defaultMode==='affiliate' ? 'Affiliate' : 'ขายเอง' }})</option>
                        <option value="affiliate">Affiliate</option>
                        <option value="resell">ขายเอง</option>
                    </select>
                </div>
                <div><label class="tp-muted block !text-[.72rem] !font-semibold !mb-[4px]">ป้ายล็อต (ไม่บังคับ)</label><input type="text" name="batch_label" maxlength="100" class="tp-input !w-[160px]"></div>
                <button class="tp-btn tp-btn-primary !h-[42px]"><i class="fas fa-layer-group"></i> <span>เข้าคิว</span></button>
            </div>
            <p class="tp-muted !text-[.74rem] !m-0">* กรองช่วงราคา: ถ้าราคาจริงไม่อยู่ในช่วง ระบบจะข้าม &nbsp;|&nbsp; รองรับเฉพาะลิงก์หน้าสินค้า lazada.co.th</p>
        </form>
    </div>

    {{-- รายการคิว --}}
    <div class="tp-card !p-0 !overflow-hidden">
        <div class="flex items-center justify-between [padding:12px_16px]">
            <div class="font-bold text-tr-ink">คิวล่าสุด</div>
            <form method="POST" action="{{ route('admin.lazada-hub.auto-import.clear') }}" data-confirm="ล้างรายการที่จบแล้ว (สำเร็จ/ข้าม/ผิดพลาด)?" data-confirm-tone="danger">
                @csrf
                <button class="tp-btn tp-btn-sm"><i class="fas fa-broom"></i> <span>ล้างที่จบแล้ว</span></button>
            </form>
        </div>
        @if($items->isEmpty())
            <div class="p-[28px] text-center text-tr-muted">ยังไม่มีในคิว — วางลิงก์ด้านบนเพื่อเริ่ม</div>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr>
                        <th>ลิงก์</th><th>ช่วงราคา</th><th class="text-center">โหมด</th><th class="text-center">สถานะ</th><th class="act">จัดการ</th>
                    </tr></thead>
                    <tbody>
                    @foreach($items as $it)
                        @php $sm = ['pending'=>['รอ','var(--tr-warning)'],'done'=>['สำเร็จ','var(--tr-success)'],'skipped'=>['ข้าม','var(--ink2)'],'failed'=>['ผิดพลาด','var(--tr-danger)']][$it->status] ?? [$it->status,'var(--ink2)']; @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td class="max-w-[320px]" data-label="ลิงก์">
                                <a href="{{ $it->url }}" target="_blank" rel="noopener" class="tp-num [color:var(--deep1)] no-underline text-[.74rem] [word-break:break-all]">{{ \Illuminate\Support\Str::limit($it->url, 70) }}</a>
                                @if($it->error)<div class="[color:var(--tr-danger)] text-[.7rem]">{{ \Illuminate\Support\Str::limit($it->error, 80) }}</div>@endif
                                @if($it->batch_label)<span class="tp-pill ![background:var(--surf)] !text-tr-muted !text-[9px]">{{ $it->batch_label }}</span>@endif
                            </td>
                            <td class="text-tr-muted text-[.74rem]" data-label="ช่วงราคา">{{ $it->price_min ? number_format($it->price_min) : '–' }} - {{ $it->price_max ? number_format($it->price_max) : '∞' }}</td>
                            <td class="text-center text-tr-muted text-[.74rem]" data-label="โหมด">{{ $it->fulfillment_mode ?: '—' }}</td>
                            <td class="text-center" data-label="สถานะ"><span class="tp-pill ![color:var(--tr-surface)] !text-[10px] !font-bold" style="background:{{ $sm[1] }};">{{ $sm[0] }}</span></td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                @component('admin.users._row-menu')
                                @if($it->status === 'failed')
                                <form class="inline" method="POST" action="{{ route('admin.lazada-hub.auto-import.retry', $it) }}">@csrf<button class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-rotate"></i> ลองใหม่</button></form>
                                @endif
                                @if($it->marketplace_product_id)
                                <a href="{{ route('admin.lazada-hub.catalog.index') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-layer-group"></i> ดูในแคตตาล็อก</a>
                                @endif
                                <form class="inline" method="POST" action="{{ route('admin.lazada-hub.auto-import.destroy', $it) }}" data-confirm="ลบรายการนี้?" data-confirm-tone="danger">@csrf @method('DELETE')<button class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button></form>
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- ── คำขอจากลูกค้า (Eve wishes) ── --}}
    <div class="tp-card ![border-left:4px_solid_var(--tr-violet)]">
        <div class="font-bold text-tr-ink mb-[4px]"><i class="fas fa-lightbulb [color:var(--tr-violet)]"></i> ของที่ลูกค้าอยากได้ (น้อง Eve เก็บมา)</div>
        <p class="tp-muted !text-[.8rem] ![margin:0_0_12px]">ตอนลูกค้าถาม Eve แล้วค้นในร้านไม่เจอ ระบบเก็บคำขอไว้ตรงนี้ — เอาไปหาสินค้ามาเติมได้</p>

        @if($topWishes->isNotEmpty())
            <div class="flex flex-wrap gap-[8px] mb-[14px]">
                @foreach($topWishes as $w)
                    <span class="tp-pill ![background:var(--surf)] !text-tr-ink !text-[.78rem] ![padding:5px_11px]">
                        {{ $w->query }} <b class="[color:var(--tr-violet)]">×{{ $w->cnt }}</b>
                    </span>
                @endforeach
            </div>
        @endif

        @if($recentWishes->isEmpty())
            <div class="text-center text-tr-muted p-[14px]">ยังไม่มีคำขอจากลูกค้า</div>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr>
                        <th>คำขอ</th><th>งบ</th><th>เมื่อ</th><th class="text-center">สถานะ</th><th class="act">จัดการ</th>
                    </tr></thead>
                    <tbody>
                    @foreach($recentWishes as $w)
                        @php $ws = ['pending'=>['รอ','var(--tr-warning)'],'fulfilled'=>['หาให้แล้ว','var(--tr-success)'],'none'=>['ไม่ทำ','var(--ink2)']][$w->status] ?? [$w->status,'var(--ink2)']; @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td class="text-tr-ink" data-label="คำขอ">{{ $w->query }}</td>
                            <td class="text-tr-muted" data-label="งบ">{{ $w->budget ? '≤ '.number_format($w->budget).' ฿' : '–' }}</td>
                            <td data-label="เมื่อ" class="tp-muted !text-[.74rem]">{{ $w->created_at?->diffForHumans() }}</td>
                            <td class="text-center" data-label="สถานะ"><span class="tp-pill ![color:var(--tr-surface)] !text-[10px]" style="background:{{ $ws[1] }};">{{ $ws[0] }}</span></td>
                            <td class="act whitespace-nowrap">
                                <form class="inline" method="POST" action="{{ route('admin.lazada-hub.wishes.status', $w) }}">@csrf
                                    <input type="hidden" name="status" value="fulfilled"><button class="tp-btn tp-btn-sm" title="หาให้แล้ว"><i class="fas fa-check [color:var(--tr-success)]"></i></button>
                                </form>
                                <form class="inline" method="POST" action="{{ route('admin.lazada-hub.wishes.status', $w) }}">@csrf
                                    <input type="hidden" name="status" value="none"><button class="tp-btn tp-btn-sm" title="ไม่ทำ"><i class="fas fa-xmark text-tr-muted"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
