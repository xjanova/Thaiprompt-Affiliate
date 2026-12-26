{{--
 | การ์ดตัวเลขสรุป (KPI) แบบ V4
 | ตัวแปร: $kpiIcon (fa-*), $kpiValue (ข้อความที่จัดรูปแล้ว), $kpiLabel, $kpiTone (ok|warn|bad|info|violet|null=ทอง),
 |         $kpiHref (ไม่บังคับ — ทั้งการ์ดเป็นลิงก์), $kpiHint (ไม่บังคับ — บรรทัดเล็กใต้ชื่อ), $kpiPulse (bool — จุดกะพริบเตือน)
--}}
@php
    $kpiVar = [
        'ok' => '--w-ok',
        'warn' => '--w-warn',
        'bad' => '--w-bad',
        'info' => '--w-info',
        'violet' => '--w-violet',
    ][$kpiTone ?? ''] ?? null;
    $kpiTileStyle = $kpiVar
        ? 'background:var('.$kpiVar.');'
        : '';
    $kpiTag = ! empty($kpiHref) ? 'a' : 'div';
@endphp
<{{ $kpiTag }} @if(! empty($kpiHref)) href="{{ $kpiHref }}" @endif class="tp-card {{ ! empty($kpiHref) ? 'tp-card-hover' : '' }}"
     style="padding:16px; display:flex; align-items:center; gap:12px; text-decoration:none; color:var(--ink); position:relative; min-width:0;">
    <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[42px] h-[42px] text-base" style="{{ $kpiTileStyle }}">
        <i class="fas {{ $kpiIcon ?? 'fa-chart-simple' }}"></i>
    </span>
    <span class="min-w-0">
        <span class="text-2xl tr-num block font-bold leading-tight" style="overflow-wrap:anywhere">{{ $kpiValue ?? '0' }}</span>
        <span class="block text-xs text-tr-muted mt-0.5">{{ $kpiLabel ?? '' }}</span>
        @if (! empty($kpiHint))
            <span class="block text-xs text-tr-muted opacity-85">{{ $kpiHint }}</span>
        @endif
    </span>
    @if (! empty($kpiPulse))
        <span class="absolute w-[9px] h-[9px] rounded-full" style="top:12px; right:12px; background:var({{ $kpiVar ?? '--w-warn' }}); animation:tpPulse 1.4s ease-in-out infinite"></span>
    @endif
</{{ $kpiTag }}>
