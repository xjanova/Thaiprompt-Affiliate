{{--
    หัวเพจ + ตัวสลับผัง (ใช้ร่วม: ผังผู้บริโภค PV / ผังผู้บริหาร / ทีมของฉัน)
    ตัวแปร:
      $tree   'pv' | 'mg' | 'team'  — ผังที่กำลังดู (team = ไม่เลือกผังไหน)
      $member MlmMember ของผู้ใช้ที่ล็อกอิน
      $kpis   array<[ป้าย, ค่า]> ตัวเลขเด่นด้านขวา (ค่าเป็นข้อความที่ format แล้ว)
--}}
@php
    $me = auth()->user();
    $isBiz = $member && method_exists($member, 'isBusiness') && $member->isBusiness();
    $initial = mb_strtoupper(mb_substr(trim((string) $me->name) ?: 'U', 0, 1));
    $hasPic = $me->profile_picture || $me->line_picture_url;
@endphp
<section class="nvm-card nvt-head" aria-label="ข้อมูลสมาชิก" data-tour="network.tree.me">
    {{-- nvm-ml-who: เทสต์ NovaMlmPagesTest ใช้หาส่วนหัว (ห้ามโหลดรูปบุคคลที่สาม) --}}
    <div class="nvt-who nvm-ml-who">
        <span class="nvt-av">
            @if($hasPic)<img src="{{ $me->profile_picture_url }}" alt="" width="64" height="64">@else{{ $initial }}@endif
        </span>
        <div class="nvt-who__txt">
            <h1>{{ $me->name }}</h1>
            <small>รหัสสมาชิก <span class="nvt-num">{{ $member?->member_code ?? '-' }}</span></small>
        </div>
        @if($isBiz)
            <span class="nvt-badge nvt-badge--mg"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>นักธุรกิจ</span>
        @else
            <span class="nvt-badge nvt-badge--pv"><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg>ผู้บริโภค</span>
        @endif
    </div>
    @if(! empty($kpis))
        <dl class="nvt-kpis">
            @foreach($kpis as [$label, $value])
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif
</section>

<nav class="nvt-switch" aria-label="สลับผัง" data-tour="network.tree.switch">
    <a href="{{ route('user.mlm.genealogy') }}" class="is-pv {{ $tree === 'pv' ? 'is-on' : '' }}" @if($tree === 'pv') aria-current="page" @endif>
        <svg class="nvm-ico"><use href="#nvm-i-bag"/></svg>
        <span>ผังผู้บริโภค (PV) <small>คอมจากคะแนน PV</small></span>
    </a>
    <a href="{{ route('user.mlm.management') }}" class="is-mg {{ $tree === 'mg' ? 'is-on' : '' }}" @if($tree === 'mg') aria-current="page" @endif>
        <svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>
        <span>ผังผู้บริหาร <small>ค่าบริหารสายงานจาก GP และค่าเที่ยว</small></span>
    </a>
</nav>

@if($tree === 'pv')
    <p class="nvt-note" role="note">
        <svg class="nvm-ico"><use href="#nvm-i-info"/></svg>
        <b>ผังผู้บริโภค (PV)</b> คิดจากคะแนน PV ของการซื้อสินค้าในทีม 5 ชั้น
        <span class="is-yes"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>นับสมาชิกทุกคน</span>
        <span class="is-no"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ไม่นับค่า GP และค่าเที่ยว</span>
    </p>
@elseif($tree === 'mg')
    <p class="nvt-note" role="note">
        <svg class="nvm-ico"><use href="#nvm-i-info"/></svg>
        <b>ผังผู้บริหาร</b> คิดจากค่า GP ของออเดอร์ที่ส่งสำเร็จและงานบริการที่จ่ายผ่านแพลตฟอร์ม ค่าเที่ยวไรเดอร์ และค่าหิ้ว ลึก 20 ชั้น ตามผู้แนะนำตัวจริง
        <span class="is-yes"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>นับเฉพาะนักธุรกิจ</span>
        <span class="is-no"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ไม่นับคะแนน PV · ไม่ต้องรักษายอด</span>
    </p>
@endif
