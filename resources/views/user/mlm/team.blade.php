{{--
    ทีมของฉัน (ธีมโนวาเต็ม) — MlmDashboardController::team
    ดีไซน์ที่บอสเลือก 2026-12-17 (docs/design/member-trees/ ภาพ A7/B8): รายชื่อทีม + กรองประเภท + เส้นทางสายงานสองผัง
    ตัวแปร: $member|null, $teamStats|null (แนะนำตรง), $notMlmMember?, $rows (paginator ทีม 5 ชั้น), $levelOf [id => ชั้น],
            $referrers (ผู้แนะนำตัวจริง keyBy id), $teamTotal, $typeCounts, $type, $q, $referralUrl
    - ไม่แสดงอีเมล/เบอร์/รายได้ของลูกทีม
--}}
@extends('layouts.user-nova')

@section('title', 'ทีมของฉัน')

@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/member/mlm.css') }}?v={{ filemtime(public_path('theme-nova/member/mlm.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/trees.css') }}?v={{ filemtime(public_path('theme-nova/member/trees.css')) }}">
@endpush

@php
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $notMember = ! empty($notMlmMember);
@endphp

@section('content')

@if($notMember)
<div class="nvm-stack nvm-ml-page">
    <section class="nvm-card nvm-box">
        <div class="nvm-empty">
            <img src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>คุณยังไม่ได้เป็นสมาชิกสายงาน</b>
            เมื่อเข้าร่วมแผนสายงานแล้ว รายชื่อทีมที่คุณแนะนำจะแสดงที่นี่
            @if($nvR('user.dashboard'))
                <div><a class="nvm-btn nvm-btn--gold" href="{{ route('user.dashboard') }}"><svg class="nvm-ico"><use href="#nvm-i-home"/></svg>กลับหน้าหลัก</a></div>
            @endif
        </div>
    </section>
</div>
@else
@php
    $kpis = [
        ['ทีมผู้บริโภค 5 ชั้น', number_format($teamTotal).' คน'],
        ['นักธุรกิจ', number_format($typeCounts['business']).' คน'],
        ['ผู้บริโภค', number_format($typeCounts['consumer']).' คน'],
    ];
    $filters = [
        ['all', 'ทั้งหมด', $teamTotal, ''],
        ['consumer', 'ผู้บริโภค', $typeCounts['consumer'], 'is-pv'],
        ['business', 'นักธุรกิจ', $typeCounts['business'], 'is-mg'],
    ];
@endphp
<div class="nvt" x-data="nvtTeam(@js(route('user.mlm.team.path', ['code' => 'CODE0'])))">

@include('user.mlm.partials.tree-head', ['tree' => 'team', 'member' => $member, 'kpis' => $kpis])

<p class="nvt-note" role="note">
    <svg class="nvm-ico"><use href="#nvm-i-info"/></svg>
    แตะชื่อสมาชิกเพื่อดู <b>เส้นทางสายงาน</b> ของเขาในทั้งสองผัง — ผังผู้บริโภคนับทุกคน · ผังผู้บริหารนับเฉพาะนักธุรกิจ ต่อตามผู้แนะนำตัวจริง
</p>

<div class="nvt-grid nvt-grid--team">
    {{-- ซ้าย: รายชื่อทีม --}}
    <section class="nvm-card nvt-box" aria-labelledby="nvt-tl-h">
        <h2 class="nvt-h" id="nvt-tl-h" data-tour="network.team.count"><span><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>รายชื่อทีมของฉัน</span>
            <small>แนะนำตรง {{ number_format($teamStats['total']) }} คน · ใช้งาน {{ number_format($teamStats['active']) }} · สมัครเดือนนี้ {{ number_format($teamStats['this_month']) }}</small>
        </h2>

        <form method="GET" action="{{ route('user.mlm.team') }}" class="nvt-tools" data-tour="network.team.search">
            <input type="hidden" name="type" value="{{ $type === 'all' ? '' : $type }}">
            <label class="nvt-search">
                <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
                <span class="nvm-sr">ค้นหาชื่อหรือรหัสสมาชิก</span>
                <input type="search" name="q" value="{{ $q }}" placeholder="ค้นหาชื่อหรือรหัสสมาชิก" maxlength="60">
            </label>
        </form>

        <div class="nvt-filter" role="group" aria-label="กรองประเภทสมาชิก" data-tour="network.team.filter">
            @foreach($filters as [$key, $label, $n, $cls])
                <a href="{{ route('user.mlm.team', array_filter(['type' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}"
                   class="nvt-filter__a {{ $cls }} {{ $type === $key ? 'is-on' : '' }}">{{ $label }} ({{ number_format($n) }})</a>
            @endforeach
        </div>

        @if($rows->count() > 0)
            <div class="nvm-table-wrap">
                <table class="nvt-table nvt-team">
                    <thead><tr><th>ชื่อสมาชิก / รหัส</th><th>ประเภท</th><th>ผู้แนะนำ</th><th>ชั้น</th><th class="r">วันที่สมัคร</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php
                                $refId = $row->original_sponsor_id ?: $row->unilevel_sponsor_id;
                                $ref = $refId ? $referrers->get($refId) : null;
                                $refName = $refId === $member->id ? 'คุณ' : ($ref?->user?->name ?? '-');
                                $biz = $row->isBusiness();
                            @endphp
                            <tr tabindex="0" data-tour="network.team.row" :class="{ 'is-sel': sel === @js($row->member_code) }"
                                @click="show(@js($row->member_code))" @keydown.enter="show(@js($row->member_code))">
                                <td><b>{{ $row->user?->name ?? 'สมาชิก' }}</b><br><small class="nvt-muted nvt-num">{{ $row->member_code }}</small></td>
                                <td>
                                    @if($biz)
                                        <span class="nvt-tag nvt-tag--mg"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>นักธุรกิจ</span>
                                    @else
                                        <span class="nvt-tag nvt-tag--pv"><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg>ผู้บริโภค</span>
                                    @endif
                                </td>
                                <td>{{ $refName }}</td>
                                <td class="nvt-num">{{ $levelOf[$row->id] ?? '-' }}</td>
                                <td class="r nvt-num">{{ $row->created_at?->locale('th')->translatedFormat('j M y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())
                <div class="nvm-pager nvm-gap-t">{{ $rows->links() }}</div>
            @endif
        @else
            <div class="nvm-empty">
                <img src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>{{ $q !== '' || $type !== 'all' ? 'ไม่พบสมาชิกตามเงื่อนไข' : 'ยังไม่มีสมาชิกในทีม' }}</b>
                แชร์ลิงก์แนะนำให้เพื่อน แล้วรายชื่อจะแสดงที่นี่
            </div>
        @endif
    </section>

    {{-- ขวา: เส้นทางสายงาน · ลิงก์เชิญ --}}
    <div class="nvt-col">
        <section class="nvm-card nvt-box" aria-labelledby="nvt-path-h" aria-live="polite" data-tour="network.team.path">
            <h2 class="nvt-h" id="nvt-path-h"><span><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>เส้นทางสายงาน</span><small x-text="data ? data.target.name + ' (' + data.target.code + ')' : ''"></small></h2>

            <p class="nvt-empty" x-show="! data && ! loading && ! err">แตะชื่อสมาชิกในรายการเพื่อดูว่าเขาต่อสายกับคุณอย่างไรในแต่ละผัง</p>
            <p class="nvt-muted" x-show="loading" x-cloak>กำลังโหลด…</p>
            <p class="nvt-err" x-show="err" x-text="err" x-cloak></p>

            <template x-if="data && ! loading">
                <div class="nvt-col">
                    <div class="nvt-path nvt-path--pv">
                        <h3><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg>ในผังผู้บริโภค (PV)</h3>
                        <div class="nvt-chain">
                            <div class="nvt-node"><i>คุณ</i><b>คุณ</b></div>
                            <template x-for="n in data.consumer" :key="'c' + n.code">
                                <div class="nvt-chain__step">
                                    <svg class="nvm-ico nvt-arrow"><use href="#nvm-i-chev"/></svg>
                                    <div class="nvt-node"><i x-text="initial(n.name)"></i><b x-text="n.name"></b><small x-text="n.type === 'business' ? 'นักธุรกิจ' : 'ผู้บริโภค'"></small><em x-text="'ชั้น ' + n.level"></em></div>
                                </div>
                            </template>
                        </div>
                        <span class="nvt-result" x-text="'= ชั้น ' + data.consumer.length + ' ของคุณ'"></span>
                    </div>

                    <div class="nvt-path nvt-path--mg">
                        <h3><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ในผังผู้บริหาร</h3>
                        <template x-if="data.management.nodes.length">
                            <div class="nvt-chain">
                                <div class="nvt-node"><i>คุณ</i><b>คุณ</b></div>
                                <template x-for="n in data.management.nodes" :key="'m' + n.code">
                                    <div class="nvt-chain__step">
                                        <svg class="nvm-ico nvt-arrow"><use href="#nvm-i-chev"/></svg>
                                        <div class="nvt-node" :class="{ 'is-skip': n.skipped }">
                                            <i x-text="n.skipped ? '–' : initial(n.name)"></i><b x-text="n.name"></b>
                                            <small x-text="n.skipped ? 'ข้าม — ผู้บริโภค' : 'นักธุรกิจ'"></small>
                                            <em x-show="! n.skipped" x-text="'ชั้น ' + n.mgmt_level"></em>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <span class="nvt-result" x-show="data.management.in_tree" x-text="'ออเดอร์ของเขาจ่ายค่าบริหารให้คุณ = ชั้น ' + data.management.level"></span>
                        <p class="nvt-muted" x-show="! data.management.in_tree" x-text="mgNote()"></p>
                    </div>
                </div>
            </template>
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-tref-h" data-tour="network.team.link">
            <h2 class="nvt-h" id="nvt-tref-h"><span><svg class="nvm-ico"><use href="#nvm-i-gift"/></svg>ลิงก์แนะนำของฉัน</span></h2>
            <p class="nvt-muted">คนที่สมัครผ่านลิงก์นี้เลือกได้ว่าจะเป็น <b>ผู้บริโภค</b> (ค่าเริ่มต้น) หรือ <b>นักธุรกิจ</b> ที่ต่อเข้าผังผู้บริหารด้วย</p>
            <div class="nvm-copy nvm-copy--box">
                <code>{{ $referralUrl }}</code>
                <button type="button" @click="nvmCopy(@js($referralUrl), 'คัดลอกลิงก์เชิญแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอก</button>
            </div>
        </section>
    </div>
</div>

</div>
@endif
@endsection

@push('scripts')
<script>
/**
 * หน้าทีมของฉัน — แตะแถวเพื่อโหลดเส้นทางสายงานสองผัง (คำขอเก่าที่ตอบช้ากว่าถูกทิ้ง)
 */
function nvtTeam(pathUrl) {
    return {
        sel: null, data: null, loading: false, err: '', seq: 0, meBiz: null,

        async show(code) {
            const my = ++this.seq;
            this.sel = code; this.loading = true; this.err = '';
            try {
                const res = await fetch(pathUrl.replace('CODE0', encodeURIComponent(code)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my !== this.seq) { return; }
                if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดเส้นทางไม่สำเร็จ ลองใหม่อีกครั้ง'); }
                this.data = json.data;
            } catch (e) {
                if (my === this.seq) { this.err = e.message; this.data = null; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        mgNote() {
            const m = this.data && this.data.management;
            if (! m) { return ''; }
            if (! m.me_business) { return 'คุณเป็นผู้บริโภค จึงยังไม่ได้รับค่าบริหารจากสายนี้ — อัปเกรดเป็นนักธุรกิจได้ที่หน้าผังผู้บริหาร'; }
            return 'คุณไม่อยู่ในสายผู้บริหารเหนือสมาชิกคนนี้ (หรือลึกเกิน 20 ชั้น) จึงไม่ได้ค่าบริหารจากออเดอร์ของเขา';
        },

        initial(name) { return ((name || 'U').trim().charAt(0) || 'U').toUpperCase(); },
    };
}
</script>
@endpush
