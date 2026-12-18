{{--
    พีระมิดผังผู้บริหาร 20 ชั้น (ใช้ร่วม: หน้าผังผู้บริหารของสมาชิก + หน้าผังผู้บริหารของแอดมิน)
    ต้องอยู่ใน x-data="nvtManagement(...)" (ปุ่มชั้นเรียก toggle)
    ตัวแปร:
      $levels    array<int,int> จำนวนนักธุรกิจต่อชั้น
      $maxLevels int
      $byLevel   array<int,float> ค่าบริหารที่เจ้าของผังได้จากแต่ละชั้นเดือนนี้
      $share     callable(int): float  % ของก้อนค่าบริหารสายงานต่อชั้น
      $pctTxt    callable(float): string
      $isBiz     bool เจ้าของผังเป็นนักธุรกิจไหม
      $topName   string ชื่อเจ้าของผัง (ใช้ตัวอักษรแรก)
      $topLabel  string ป้ายใต้ยอดพีระมิด
--}}
<div class="nvt-pyr" role="list">
    <div class="nvt-pyr__top">
        <svg class="nvm-ico nvt-pyr__crown"><use href="#nvm-i-crown"/></svg>
        <span class="nvt-me" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $topName) ?: 'U', 0, 1)) }}</span>
        <span class="nvt-badge {{ $isBiz ? 'nvt-badge--mg' : 'nvt-badge--pv' }}">{{ $topLabel }}</span>
    </div>
    @foreach(range(1, $maxLevels) as $lv)
        @php $n = (int) ($levels[$lv] ?? 0); $w = 44 + ($lv - 1) * (56 / max($maxLevels - 1, 1)); @endphp
        @if($n > 0)
            <button type="button" role="listitem" class="nvt-tier" style="--w: {{ round($w, 2) }}%" {{-- ความกว้างแต่ละชั้นต้องคำนวณ --}}
                    :class="{ 'is-on': open === {{ $lv }} }" @click="toggle({{ $lv }}, true)"
                    aria-label="ชั้น {{ $lv }} มีนักธุรกิจ {{ $n }} คน">
                <b>ชั้น {{ $lv }}</b>
                <span>{{ number_format($n) }} คน · {{ $pctTxt($share($lv)) }}</span>
                <span class="nvt-tier__amt">฿{{ number_format($byLevel[$lv] ?? 0, 2) }}</span>
            </button>
        @else
            <div role="listitem" class="nvt-tier is-empty" style="--w: {{ round($w, 2) }}%">
                <b>ชั้น {{ $lv }}</b>
                <span>ยังไม่มีนักธุรกิจ — ส่วนนี้คืนกองกลาง</span>
            </div>
        @endif
    @endforeach
</div>
