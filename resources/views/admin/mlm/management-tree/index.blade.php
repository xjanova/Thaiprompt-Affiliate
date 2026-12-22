{{--
    ผังผู้บริหาร (แอดมิน) — Admin\MlmManagementTreeController::index
    หน้าตาเดียวกับหน้าผังผู้บริหารของสมาชิก (user/mlm/management) ใช้ partial ร่วม mg-pyramid / mg-levels / mg-script
    บอสสั่ง 2026-12-18: "ทำให้แอดมินเห็นผัง ui สวยๆ แบบเดียวกันกับผู้ใช้"
    ต่างจากหน้าสมาชิก: เลือกดูผังของนักธุรกิจคนไหนก็ได้ (ค้นหา / คนบนสุด / สายบน / แตะ "ดูผัง" ในรายชื่อ)
    ตัวแปร: $member (?MlmMember), $notFound, $summary, $path, $tops, $rootId, $maxLevels, $gp
--}}
@extends('layouts.admin-v4')

@section('title', 'ผังผู้บริหาร')

@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/nova-member.css') }}?v={{ filemtime(public_path('theme-nova/nova-member.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/mlm.css') }}?v={{ filemtime(public_path('theme-nova/member/mlm.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/trees.css') }}?v={{ filemtime(public_path('theme-nova/member/trees.css')) }}">
@endpush

@php
    $isBiz = (bool) ($summary['is_business'] ?? false);
    $levels = $summary['levels'] ?? array_fill(1, $maxLevels, 0);
    $byLevel = $summary['payouts']['by_level_this_month'] ?? [];
    $filled = count(array_filter($levels, fn ($n) => $n > 0));

    // สัดส่วนต่อชั้นตามค่าตั้งจริง (สูตรเดียวกับหน้าสมาชิก)
    $weights = collect($gp['management_levels'] ?? [])->keyBy('level')->map(fn ($r) => (float) $r['percentage']);
    $wSum = max($weights->sum(), 0.0001);
    $share = fn (int $lv) => round(($weights[$lv] ?? 0) / $wSum * 100, 2);
    $pctTxt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';

    $firstLevel = collect($levels)->filter(fn ($n) => $n > 0)->keys()->first();
    $fmtDate = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->locale('th')->translatedFormat('j M y') : '-';
    $treeUrl = route('admin.mlm.reports.management');
    $name = $member?->user?->name ?: '-';
    $initial = mb_strtoupper(mb_substr(trim((string) $name) ?: 'U', 0, 1));
    $hasPic = $member?->user && ($member->user->profile_picture || $member->user->line_picture_url);
    $statusTh = ['active' => 'ใช้งาน', 'inactive' => 'ไม่ใช้งาน', 'suspended' => 'ระงับ'];
@endphp

@section('content')
<x-nova.member-icons />

<x-royal.page-header title="ผังผู้บริหารแบบพีระมิด" icon="fa-layer-group" sub="หน้าตาเดียวกับผังของสมาชิก — เลือกดูผังของนักธุรกิจคนไหนก็ได้">
    <a href="{{ route('admin.mlm.genealogy.management', $member ? ['member' => $member->id] : []) }}" class="tr-btn"><i class="fas fa-list" aria-hidden="true"></i> ดูแบบรายการ</a>
    <a href="{{ route('admin.mlm.reports.dashboard') }}" class="tr-btn"><i class="fas fa-chart-pie" aria-hidden="true"></i> แดชบอร์ดสายงาน</a>
</x-royal.page-header>

<div class="nvm-body">
<div class="nvt nvt--mg"
     @if($member) x-data="nvtManagement(@js(route('admin.mlm.reports.management.level', $member)), @js(route('admin.mlm.reports.management.search', $member)), @js($isBiz ? $firstLevel : null), @js($treeUrl))" @endif>

    {{-- เลือกผัง: ค้นหานักธุรกิจทั้งระบบ + คนบนสุดของผัง --}}
    <section class="nvm-card nvt-box" aria-labelledby="mgt-pick-h"
             x-data="mgtPicker(@js(route('admin.mlm.reports.management-search')), @js($treeUrl))">
        <h2 class="nvt-h" id="mgt-pick-h">
            <span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ผังผู้บริหาร · เลือกดูผังของนักธุรกิจ</span>
        </h2>

        <div class="nvt-tools">
            <label class="nvt-search">
                <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
                <span class="nvm-sr">ค้นหานักธุรกิจทั้งระบบ</span>
                <input type="search" placeholder="ค้นหาชื่อ อีเมล เบอร์ หรือรหัสสมาชิก" x-model="q" @input.debounce.400ms="search()" maxlength="60">
            </label>
        </div>

        <div x-show="q.trim().length >= 2" x-cloak>
            <p class="nvt-muted" x-show="searching">กำลังค้นหา…</p>
            <p class="nvt-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้น</p>
            <table class="nvt-table" x-show="hits.length">
                <thead><tr><th>ชื่อสมาชิก</th><th>รหัสสมาชิก</th><th>อีเมล</th><th>ลูกตรง</th><th><span class="nvm-sr">ดูผัง</span></th></tr></thead>
                <tbody>
                    <template x-for="h in hits" :key="h.id">
                        <tr>
                            <td x-text="h.name"></td><td x-text="h.code"></td><td x-text="h.email || '-'"></td><td x-text="h.children"></td>
                            <td><a class="nvm-btn nvm-btn--line nvm-btn--sm" :href="treeUrl + '?member=' + h.id">ดูผัง</a></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div x-show="q.trim().length < 2">
            @if(count($tops['items']))
                <p class="nvt-muted">คนบนสุดของผัง ({{ number_format($tops['total']) }} คน){{ $rootId ? '' : ' · ยังไม่ได้ตั้งรากกลาง — นักธุรกิจที่ไม่มีนักธุรกิจเหนือขึ้นไปจะลอยเป็นคนบนสุด' }}</p>
                <div class="nvt-tools">
                    @foreach($tops['items'] as $t)
                        <a href="{{ $treeUrl }}?member={{ $t['id'] }}"
                           class="nvm-btn nvm-btn--sm {{ $member && $member->id === $t['id'] ? 'nvm-btn--gold' : 'nvm-btn--line' }}">
                            @if($t['is_root'])<svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>@endif
                            {{ $t['name'] }} · {{ $t['code'] }} · ลูกตรง {{ number_format($t['children']) }}
                        </a>
                    @endforeach
                </div>
                @if($tops['last_page'] > 1)
                    <p class="nvt-muted nvt-mt">แสดง {{ count($tops['items']) }} คนแรก — ค้นหาด้านบนเพื่อหาคนอื่น</p>
                @endif
            @else
                <p class="nvt-empty">ยังไม่มีนักธุรกิจในผังผู้บริหาร — เปลี่ยนสมาชิกเป็นนักธุรกิจได้ที่หน้ารายละเอียดสมาชิก</p>
            @endif
        </div>
    </section>

@if($notFound)
    <div class="nvm-card nvm-alert nvm-alert--bad" role="alert"><b>ไม่พบสมาชิกที่เลือก — อาจถูกลบหรือรหัสไม่ถูกต้อง</b></div>
@elseif($member)


    {{-- หัว: สมาชิกที่กำลังดู --}}
    <section class="nvm-card nvt-head" aria-label="สมาชิกที่กำลังดู">
        <div class="nvt-who">
            <span class="nvt-av">
                @if($hasPic)<img src="{{ $member->user->profile_picture_url }}" alt="" width="64" height="64">@else{{ $initial }}@endif
            </span>
            <div class="nvt-who__txt">
                <h1>{{ $name }}</h1>
                <small>รหัสสมาชิก <span class="nvt-num">{{ $member->member_code ?? '-' }}</span> · {{ $statusTh[$member->status] ?? $member->status }}{{ $member->user?->email ? ' · '.$member->user->email : '' }}</small>
            </div>
            @if($isBiz)
                <span class="nvt-badge nvt-badge--mg"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>นักธุรกิจ{{ $rootId === $member->id ? ' · รากกลาง' : '' }}</span>
            @else
                <span class="nvt-badge nvt-badge--pv"><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg>ผู้บริโภค</span>
            @endif
        </div>
        <dl class="nvt-kpis">
            <div><dt>ค่าบริหารเดือนนี้</dt><dd>฿{{ number_format($summary['payouts']['this_month'], 2) }}</dd></div>
            <div><dt>ค่าบริหารสะสม</dt><dd>฿{{ number_format($summary['payouts']['all_time'], 2) }}</dd></div>
        </dl>
        <a href="{{ route('admin.mlm.members.show', $member) }}" class="nvm-btn nvm-btn--line nvm-btn--sm">
            <svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>รายละเอียดสมาชิก · ย้ายผัง
        </a>
    </section>

    {{-- สายบน: บนสุด → แม่ → คนที่กำลังดู --}}
    @if($isBiz)
        <nav class="nvm-card nvt-box" aria-label="สายบนในผังผู้บริหาร">
            <h2 class="nvt-h"><span><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>สายบนในผังผู้บริหาร</span><small>แตะชื่อเพื่อดูผังของคนนั้น</small></h2>
            <div class="nvt-tools">
                @forelse($path as $p)
                    <a href="{{ $treeUrl }}?member={{ $p['id'] }}" class="nvm-btn nvm-btn--line nvm-btn--sm">{{ $p['name'] }} · {{ $p['code'] }}</a>
                    <span class="nvt-muted" aria-hidden="true">›</span>
                @empty
                    <span class="nvt-muted">อยู่บนสุดของผังผู้บริหาร ·</span>
                @endforelse
                <span class="nvm-btn nvm-btn--gold nvm-btn--sm" aria-current="page">{{ $name }} · {{ $member->member_code }}</span>
            </div>
        </nav>
    @endif

    <div class="nvt-grid">
        {{-- ซ้าย: ตัวเลข · อัตราต่อชั้น --}}
        <div class="nvt-col nvt-col--left">
            <section class="nvm-card nvt-box" aria-labelledby="nvt-mgs-h">
                <h2 class="nvt-h" id="nvt-mgs-h"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ภาพรวมผังนี้</span></h2>
                <ul class="nvt-list">
                    <li><span>นักธุรกิจในสายล่าง</span><span class="amt">{{ number_format($summary['total_downline']) }} คน</span></li>
                    <li><span>ชั้นที่มีนักธุรกิจ</span><span class="amt">{{ $filled }} / {{ $maxLevels }}</span></li>
                    @if($isBiz)
                        <li><span>เป็นนักธุรกิจตั้งแต่</span><span class="amt">{{ $fmtDate($summary['business_since']) }}</span></li>
                    @endif
                </ul>
            </section>

            <section class="nvm-card nvt-box" aria-labelledby="nvt-mgr-h">
                <h2 class="nvt-h" id="nvt-mgr-h"><span><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>อัตราค่าบริหาร</span><small>% ของก้อนค่าบริหารสายงาน</small></h2>
                @if($weights->isEmpty())
                    <p class="nvt-muted">ยังไม่ได้ตั้งอัตรารายชั้น</p>
                @else
                    <table class="nvt-rates">
                        @foreach(range(1, $maxLevels) as $lv)
                            @continue(! isset($weights[$lv]))
                            <tr><td>ชั้น {{ $lv }}</td><td>{{ $pctTxt($share($lv)) }}</td></tr>
                        @endforeach
                    </table>
                @endif
            </section>
        </div>

        {{-- กลาง: พีระมิด 20 ชั้น --}}
        <section class="nvm-card nvt-stage" aria-labelledby="nvt-pyr-h">
            <h2 class="nvt-h" id="nvt-pyr-h"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>พีระมิดผู้บริหาร {{ $maxLevels }} ชั้น</span><small>แตะชั้นเพื่อดูรายชื่อ</small></h2>

            @unless($isBiz)
                <p class="nvt-empty">สมาชิกนี้ยังเป็น <b>ผู้บริโภค</b> จึงไม่มีผังผู้บริหาร — เปลี่ยนเป็นนักธุรกิจได้ที่หน้ารายละเอียดสมาชิก</p>
            @endunless

            @include('user.mlm.partials.mg-pyramid', [
                'topName' => $name,
                'topLabel' => $name.' ('.($isBiz ? 'นักธุรกิจ' : 'ผู้บริโภค').')',
            ])
            <p class="nvt-muted nvt-stage__hint">ยอดบาทในแต่ละชั้น = ค่าบริหารที่สมาชิกนี้ได้รับจากชั้นนั้นเดือนนี้</p>
        </section>

        {{-- ขวา: แม่ในผัง · รายการค่าบริหารล่าสุด --}}
        <div class="nvt-col">
            <section class="nvm-card nvt-box" aria-labelledby="nvt-up-h">
                <h2 class="nvt-h" id="nvt-up-h"><span><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>ผู้แนะนำในผังผู้บริหาร</span></h2>
                @if($summary['management_parent'])
                    <div class="nvt-person">
                        <span class="nvt-av">{{ mb_strtoupper(mb_substr(trim((string) ($summary['management_parent']['name'] ?? '')) ?: 'U', 0, 1)) }}</span>
                        <div>
                            <b>{{ $summary['management_parent']['name'] ?? '-' }}</b><br>
                            <a class="nvt-muted" href="{{ $treeUrl }}?code={{ urlencode((string) $summary['management_parent']['member_code']) }}">รหัสสมาชิก {{ $summary['management_parent']['member_code'] }} · ดูผัง</a>
                        </div>
                    </div>
                @elseif($isBiz)
                    <p class="nvt-muted">อยู่บนสุดของผังผู้บริหาร</p>
                @else
                    <p class="nvt-muted">ผู้บริโภคไม่มีแม่ในผังผู้บริหาร</p>
                @endif
            </section>

            @if($isBiz)
                <section class="nvm-card nvt-box" aria-labelledby="nvt-pay-h">
                    <h2 class="nvt-h" id="nvt-pay-h"><span><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>รายการค่าบริหารล่าสุด</span></h2>
                    @if(count($summary['payouts']['latest']))
                        <ul class="nvt-list">
                            @foreach(array_slice($summary['payouts']['latest'], 0, 8) as $row)
                                <li>
                                    <span>ออเดอร์ #{{ $row['order_id'] }} <small>· ชั้น {{ $row['level'] }}</small><br><small>{{ $fmtDate($row['created_at']) }}</small></span>
                                    <span class="amt">฿{{ number_format($row['amount'], 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="nvt-empty">ยังไม่มีค่าบริหาร — จะเกิดเมื่อออเดอร์ในสายนี้ส่งสำเร็จ</p>
                    @endif
                </section>
            @endif
        </div>
    </div>

    @if($isBiz)
        @include('user.mlm.partials.mg-levels', ['rowLink' => true])
    @endif
@endif

</div>
</div>
@endsection

@push('scripts')
@include('user.mlm.partials.mg-script')
<script>
/**
 * ตัวเลือกผัง (แอดมิน) — ค้นหานักธุรกิจทั้งระบบผ่าน admin.mlm.reports.management-search · คำตอบเก่าถูกทิ้ง (seq)
 */
function mgtPicker(searchUrl, treeUrl) {
    return {
        q: '', hits: [], searching: false, seq: 0, treeUrl,

        async search() {
            const q = this.q.trim();
            const my = ++this.seq;
            if (q.length < 2) { this.hits = []; this.searching = false; return; }
            this.searching = true;
            try {
                const res = await fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my === this.seq) { this.hits = (res.ok && json.success) ? json.data : []; }
            } catch (e) {
                if (my === this.seq) { this.hits = []; }
            } finally {
                if (my === this.seq) { this.searching = false; }
            }
        },
    };
}
</script>
@endpush
