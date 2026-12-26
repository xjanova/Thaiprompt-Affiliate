@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'การเชื่อมต่อ Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — การเชื่อมต่อ (รายการ credential)
     ════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col gap-[18px]" x-data="lazadaConnections()">

    {{-- ── Header ── --}}
    <x-royal.page-header title="การเชื่อมต่อ API" icon="fa-plug" sub="กรอกคีย์ของ Lazada — ได้อันไหนมาก่อนกรอกอันนั้น แล้วกดทดสอบ">
        <a href="{{ route('admin.lazada-hub.connections.create') }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plus" aria-hidden="true"></i> <span>เพิ่มการเชื่อมต่อ</span>
        </a>
    </x-royal.page-header>

    {{-- ── Flash ── --}}

    {{-- ── คำแนะนำชนิดโปรแกรม ── --}}
    <div class="tr-card ![border-left:4px_solid_var(--accent1)] p-5">
        <div class="font-bold text-tr-ink mb-[6px]"><i class="fas fa-circle-info [color:var(--deep1)]"></i> Lazada มี 2 โปรแกรม</div>
        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(240px,1fr))] gap-[12px] text-[.84rem] text-tr-muted [line-height:1.6]">
            <div>
                <b class="text-tr-ink"><i class="fas fa-store" aria-hidden="true"></i> Seller (Open Platform)</b><br>
                จัดการร้านตัวเอง — ดึงสินค้า/ราคา/สต็อก/ออเดอร์ · เหมาะกับ "ขายเองบวกกำไร"<br>
                <a class="[color:var(--deep1)] text-[.78rem]" href="{{ $docLinks['seller'] }}" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> เอกสาร API</a>
            </div>
            <div>
                <b class="text-tr-ink"><i class="fas fa-handshake" aria-hidden="true"></i> Affiliate (Involve Asia)</b><br>
                สร้างลิงก์ได้ค่าคอม ~6.5% · เหมาะกับโหมด "affiliate"<br>
                <a class="[color:var(--deep1)] text-[.78rem]" href="{{ $docLinks['affiliate'] }}" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> เอกสาร Involve Asia</a>
            </div>
        </div>
    </div>

    {{-- ── Callback URL (เอาไปกรอกในแอป Lazada ตอนลงทะเบียน OAuth) ── --}}
    <div class="tr-card ![border-left:4px_solid_var(--accent2)] p-5">
        <div class="font-bold text-tr-ink mb-[6px]"><i class="fas fa-link [color:var(--deep1)]"></i> Callback URL (สำหรับลงทะเบียนแอปบน Lazada)</div>
        <p class="text-tr-muted [margin:0_0_8px] text-[.82rem] [line-height:1.6]">
            นำลิงก์นี้ไปวางช่อง <b>Callback URL</b> ตอนสร้างแอปบน open.lazada.com — เมื่อกด “เชื่อมต่อ” Lazada จะเด้งกลับมาที่นี่พร้อม code เพื่อแลก Access Token ให้อัตโนมัติ
        </p>
        <div class="flex gap-[8px] items-center flex-wrap">
            <code class="rounded-lg border border-tr-border bg-tr-sunken tr-num ![padding:9px_12px] !rounded-[10px] !text-[.8rem] !text-tr-ink ![word-break:break-all] !flex-1 !min-w-[240px]">{{ $callbackUrl }}</code>
            <button type="button" class="tr-btn tr-btn-sm" @click="copyCallback()">
                <i class="fas" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                <span x-text="copied ? 'คัดลอกแล้ว' : 'คัดลอก'"></span>
            </button>
        </div>
        <p class="text-tr-muted [margin:8px_0_0] text-xs">* ถ้ายังไม่มี OAuth จะวาง Access Token เองในหน้าแก้ไขก็ได้ (2 ทางเลือก)</p>
    </div>

    {{-- ── รายการการเชื่อมต่อ ── --}}
    @if($accounts->isEmpty())
        <div class="tr-card !text-center ![padding:40px_20px] !text-tr-muted">
            <i class="fas fa-plug text-[2rem] text-tr-muted [opacity:.4]"></i>
            <p class="[margin:12px_0_0]">ยังไม่มีการเชื่อมต่อ — กด "เพิ่มการเชื่อมต่อ" เพื่อเริ่ม</p>
        </div>
    @else
        <div class="flex flex-col gap-[12px]">
            @foreach($accounts as $acc)
                @php
                    $statusMap = [
                        'active' => ['สีพร้อมใช้', 'var(--tr-success)', 'พร้อมใช้งาน'],
                        'inactive' => ['', 'var(--ink2)', 'ยังไม่ทดสอบ'],
                        'error' => ['', 'var(--tr-danger)', 'มีปัญหา'],
                        'expired' => ['', 'var(--tr-warning)', 'token หมดอายุ'],
                    ];
                    $st = $statusMap[$acc->status] ?? ['', 'var(--ink2)', $acc->status];
                    $isInvolve = $acc->program_type === 'affiliate';
                    $isNativeAff = $acc->program_type === 'affiliate_native';
                    $isAff = $isInvolve || $isNativeAff;            // ทั้งคู่ = affiliate (ไอคอน/สี)
                    $typeLabel = $isNativeAff ? 'Lazada Affiliate' : ($isInvolve ? 'Affiliate' : 'Seller');
                    $typeColor = $isNativeAff ? 'var(--tr-success)' : ($isInvolve ? 'var(--tr-info)' : 'var(--tr-info)');
                @endphp
                <div class="tr-card flex !flex-wrap !items-center !gap-[14px] p-5">
                    {{-- ไอคอนชนิด --}}
                    <div class="rounded-lg border border-tr-border bg-tr-sunken w-[46px] h-[46px] rounded-[12px] flex items-center justify-center shrink-0">
                        <i class="fas {{ $isAff ? 'fa-link' : 'fa-store' }} text-[1.15rem]" style="color:{{ $typeColor }};"></i>
                    </div>

                    {{-- ชื่อ + ป้าย --}}
                    <div class="flex-1 min-w-[180px]">
                        <div class="font-bold text-tr-ink text-[.95rem]">{{ $acc->account_name }}</div>
                        <div class="flex flex-wrap gap-[6px] mt-[5px] items-center">
                            <span class="tr-pill ![color:var(--tr-surface)] !text-xs !font-bold" style="background:{{ $typeColor }};">{{ $typeLabel }}</span>
                            <span class="tr-pill ![color:var(--tr-surface)] !text-xs !font-bold" style="background:{{ $st[1] }};">{{ $st[2] }}</span>
                            @if($acc->shop_id)
                                <span class="text-tr-muted tr-num !text-xs">ร้าน: {{ $acc->shop_id }}</span>
                            @endif
                            @if($acc->last_sync_at)
                                <span class="text-tr-muted text-xs">sync ล่าสุด: {{ $acc->last_sync_at->diffForHumans() }}</span>
                            @endif
                        </div>
                        @if($acc->status === 'error' && $acc->last_error)
                            <div class="[color:var(--tr-danger)] text-xs mt-[5px] [word-break:break-word]">{{ \Illuminate\Support\Str::limit($acc->last_error, 140) }}</div>
                        @endif
                    </div>

                    {{-- ปุ่ม --}}
                    <div class="flex items-center gap-[8px] flex-wrap">
                        @unless($isInvolve)
                        <a href="{{ route('admin.lazada-hub.connections.connect', $acc) }}" class="tr-btn tr-btn-sm ![color:var(--tr-info)]">
                            <i class="fas fa-link"></i> <span>{{ $isNativeAff ? 'เชื่อมต่อ (รับ token)' : 'เชื่อมต่อ' }}</span>
                        </a>
                        @endunless
                        <button type="button" class="tr-btn tr-btn-sm" @click="test({{ $acc->id }})" :disabled="testing === {{ $acc->id }}">
                            <i class="fas" :class="testing === {{ $acc->id }} ? 'fa-spinner fa-spin' : 'fa-vial'"></i>
                            <span>ทดสอบ</span>
                        </button>
                        <a href="{{ route('admin.lazada-hub.connections.edit', $acc) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen"></i> <span>แก้ไข</span></a>
                        <form class="inline" method="POST" action="{{ route('admin.lazada-hub.connections.destroy', $acc) }}"
                              data-confirm="ลบการเชื่อมต่อนี้?" data-confirm-tone="danger">
                            @csrf @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm ![color:var(--tr-danger)]"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>

                    {{-- ผลทดสอบ (inline) --}}
                    <div class="hidden [flex-basis:100%] text-[.82rem]" x-show="result[{{ $acc->id }}]" x-cloak
                         :style="result[{{ $acc->id }}]?.success ? 'color:var(--tr-success);' : 'color:var(--tr-danger);'">
                        <i class="fas" :class="result[{{ $acc->id }}]?.success ? 'fa-circle-check' : 'fa-circle-xmark'"></i>
                        <span x-text="result[{{ $acc->id }}]?.message"></span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function lazadaConnections() {
    return {
        testing: null,
        result: {},
        callbackUrl: @json($callbackUrl),
        copied: false,
        csrf: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),

        copyCallback() {
            const done = () => { this.copied = true; setTimeout(() => this.copied = false, 1500); };
            if (navigator.clipboard) {
                navigator.clipboard.writeText(this.callbackUrl).then(done).catch(done);
            } else {
                done();
            }
        },

        async test(id) {
            this.testing = id;
            this.result[id] = null;
            try {
                const res = await fetch(`{{ url('admin/lazada-hub/connections') }}/${id}/test`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                });
                this.result[id] = await res.json();
            } catch (e) {
                this.result[id] = { success: false, message: 'เกิดข้อผิดพลาด: ' + e.message };
            } finally {
                this.testing = null;
            }
        }
    };
}
</script>
@endpush
