{{--
    รายชื่อนักธุรกิจรายชั้น + ค้นหา (ใช้ร่วม: หน้าผังผู้บริหารของสมาชิก + หน้าผังผู้บริหารของแอดมิน)
    ต้องอยู่ใน x-data="nvtManagement(...)"
    ตัวแปร:
      $levels    array<int,int> จำนวนนักธุรกิจต่อชั้น
      $maxLevels int
      $share     callable(int): float
      $pctTxt    callable(float): string
      $rowLink   bool (ไม่บังคับ) แสดงปุ่ม "ดูผังคนนี้" ต่อแถว — หน้าแอดมิน (ลิงก์มาจาก rowUrl() ใน JS)
--}}
@php $rowLink = $rowLink ?? false; @endphp
<section class="nvm-card nvt-box" aria-labelledby="nvt-acc-h" x-ref="list">
    <h2 class="nvt-h" id="nvt-acc-h"><span><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>รายชื่อนักธุรกิจในสายงาน ({{ $maxLevels }} ชั้น)</span></h2>

    <div class="nvt-tools" data-tour="network.management.search">
        <label class="nvt-search">
            <svg class="nvm-ico"><use href="#nvm-i-search"/></svg>
            <span class="nvm-sr">ค้นหาชื่อหรือรหัสสมาชิกในผังผู้บริหาร</span>
            <input type="search" placeholder="ค้นหาชื่อหรือรหัสสมาชิก" x-model="q" @input.debounce.400ms="search()" maxlength="60">
        </label>
    </div>

    <div x-show="q.trim().length >= 2" x-cloak>
        <p class="nvt-muted" x-show="searching">กำลังค้นหา…</p>
        <p class="nvt-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้นในผังนี้</p>
        <table class="nvt-table" x-show="hits.length">
            <thead><tr><th>ชื่อสมาชิก</th><th>รหัสสมาชิก</th><th>ชั้น</th><th>เป็นนักธุรกิจเมื่อ</th>@if($rowLink)<th><span class="nvm-sr">ดูผัง</span></th>@endif</tr></thead>
            <tbody>
                <template x-for="h in hits" :key="h.member_code">
                    <tr>
                        <td x-text="h.name || '-'"></td><td x-text="h.member_code"></td><td x-text="h.level"></td><td x-text="date(h.business_since)"></td>
                        @if($rowLink)<td><a class="nvm-btn nvm-btn--line nvm-btn--sm" :href="rowUrl(h.member_code)">ดูผัง</a></td>@endif
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="nvt-acc" x-show="q.trim().length < 2">
        @foreach(range(1, $maxLevels) as $lv)
            @php $n = (int) ($levels[$lv] ?? 0); @endphp
            <div class="nvt-acc__row {{ $n === 0 ? 'is-empty' : '' }}" :class="{ 'is-open': open === {{ $lv }} }" id="nvt-lv-{{ $lv }}">
                <button type="button" class="nvt-acc__btn" @if($n > 0) @click="toggle({{ $lv }})" :aria-expanded="open === {{ $lv }}" @else disabled @endif>
                    <b>ชั้น {{ $lv }}</b>
                    <span>{{ number_format($n) }} คน</span>
                    <span class="nvt-muted">อัตรา {{ $pctTxt($share($lv)) }}</span>
                    @if($n > 0)<svg class="nvm-ico"><use href="#nvm-i-down"/></svg>@endif
                </button>
                @if($n > 0)
                    <div x-show="open === {{ $lv }}" x-cloak>
                        <p class="nvt-muted nvt-pad" x-show="loading">กำลังโหลด…</p>
                        <p class="nvt-err nvt-pad" x-show="err" x-text="err"></p>
                        <table class="nvt-table" x-show="! loading && page && page.level === {{ $lv }}">
                            <thead><tr><th>#</th><th>ชื่อสมาชิก</th><th>รหัสสมาชิก</th><th>เป็นนักธุรกิจเมื่อ</th>@if($rowLink)<th><span class="nvm-sr">ดูผัง</span></th>@endif</tr></thead>
                            <tbody>
                                <template x-for="(r, i) in (page ? page.data : [])" :key="r.member_code">
                                    <tr>
                                        <td x-text="(page.page - 1) * page.per_page + i + 1"></td><td x-text="r.name || '-'"></td><td x-text="r.member_code"></td><td x-text="date(r.business_since)"></td>
                                        @if($rowLink)<td><a class="nvm-btn nvm-btn--line nvm-btn--sm" :href="rowUrl(r.member_code)">ดูผัง</a></td>@endif
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <div class="nvt-pager" x-show="page && page.level === {{ $lv }} && page.last_page > 1">
                            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="loading || page.page <= 1" @click="fetchLevel({{ $lv }}, page.page - 1)">ก่อนหน้า</button>
                            <span class="nvt-muted" x-text="page ? ('หน้า ' + page.page + ' / ' + page.last_page) : ''"></span>
                            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="loading || page.page >= page.last_page" @click="fetchLevel({{ $lv }}, page.page + 1)">ถัดไป</button>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
