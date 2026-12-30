{{--
    เวลาทำงานรายวัน — ตัวแปร: $workHours (WorkHours::present)
    - ทุกเวลา = ไม่คัดตามเวลา · เลือกวันและเวลา = งานด่วนส่งเฉพาะช่วงที่ตั้ง งานนัดดูเวลานัด
    - เวลาเลิกน้อยกว่าเวลาเริ่ม = ข้ามคืน (บอกใต้แถวทันที)
--}}
@php
    $whOld = old('work_schedule');
    $whOld = is_array($whOld) ? $whOld : null;
    $whMode = $whOld['mode'] ?? ($workHours['confirmed'] ? $workHours['mode'] : 'set');
    $whDays = array_map(function (array $d) use ($whOld) {
        $row = $whOld['days'][$d['day']] ?? null;

        return $whOld === null ? $d : [
            'day' => $d['day'],
            'on' => ! empty($row['on']),
            'start' => is_string($row['start'] ?? null) ? $row['start'] : $d['start'],
            'end' => is_string($row['end'] ?? null) ? $row['end'] : $d['end'],
        ];
    }, $workHours['days']);
    $whUrgent = $whOld !== null ? ! empty($whOld['urgent_anytime']) : $workHours['urgent_anytime'];
    $whNames = \App\Services\ServiceTrades\WorkHours::DAYS;
@endphp
<div class="nvm-form" x-data="{
        mode: @js($whMode),
        days: @js($whDays),
        note(d) {
            if (! d.start || ! d.end) { return ''; }
            if (d.start === d.end) { return 'ทั้งวัน 24 ชั่วโมง'; }
            return d.end < d.start ? 'เลิก ' + d.end + ' น. ของวันถัดไป' : '';
        },
        fill(from, to, list) { this.mode = 'set'; this.days = this.days.map((d) => ({ day: d.day, on: list.includes(d.day), start: from, end: to })); },
        copyFirst() { const f = this.days.find((d) => d.on); if (f) { this.days = this.days.map((d) => d.on ? { ...d, start: f.start, end: f.end } : d); } },
    }">
    @unless($workHours['confirmed'])
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>เวลา 08:00-18:00 เป็นค่าที่ระบบเติมให้ตอนสมัคร ตอนนี้ยังส่งงานให้คุณทุกเวลา ตรวจแล้วกดบันทึกเพื่อเริ่มใช้</p>
    @endunless
    <div class="nvm-opts nvm-opts--2" role="radiogroup" aria-label="เวลาทำงาน">
        <label class="nvm-opt"><input type="radio" name="work_schedule[mode]" value="any" x-model="mode" @checked($whMode === 'any')><span><b>รับได้ทุกเวลา</b><small>ส่งงานให้ทุกครั้งที่คุณเปิดรับงานอยู่</small></span></label>
        <label class="nvm-opt"><input type="radio" name="work_schedule[mode]" value="set" x-model="mode" @checked($whMode === 'set')><span><b>เลือกวันและเวลา</b><small>นอกเวลานี้ระบบไม่ส่งงานด่วนให้</small></span></label>
    </div>
    <div class="nvm-form" x-show="mode === 'set'" @if($whMode !== 'set') x-cloak @endif>
        <div class="nvm-pv-chips" role="group" aria-label="ตั้งเวลาแบบเร็ว">
            <button type="button" class="nvm-pv-chip" x-on:click="fill('08:00', '18:00', [1, 2, 3, 4, 5, 6, 7])"><span>ทุกวัน 08:00-18:00</span></button>
            <button type="button" class="nvm-pv-chip" x-on:click="fill('08:00', '17:00', [1, 2, 3, 4, 5])"><span>จันทร์ถึงศุกร์ 08:00-17:00</span></button>
            <button type="button" class="nvm-pv-chip" x-on:click="fill('18:00', '02:00', [1, 2, 3, 4, 5, 6, 7])"><span>กลางคืน 18:00-02:00</span></button>
        </div>
        <ul class="nvm-pv-hours">
            @foreach($whDays as $i => $d)
                @php $n = $d['day']; @endphp
                <li :class="days[{{ $i }}].on || 'is-off'">
                    <label class="nvm-pv-hours__day">
                        <span class="nvm-sw"><input type="checkbox" name="work_schedule[days][{{ $n }}][on]" value="1" x-model="days[{{ $i }}].on" @checked($d['on'])><i></i></span>
                        <b>{{ $whNames[$n] }}</b>
                    </label>
                    <span class="nvm-pv-hours__time" x-show="days[{{ $i }}].on">
                        <input class="nvm-input nvm-num" type="time" name="work_schedule[days][{{ $n }}][start]" aria-label="เริ่มงานวัน{{ $whNames[$n] }}" x-model="days[{{ $i }}].start" value="{{ $d['start'] }}">
                        <span>ถึง</span>
                        <input class="nvm-input nvm-num" type="time" name="work_schedule[days][{{ $n }}][end]" aria-label="เลิกงานวัน{{ $whNames[$n] }}" x-model="days[{{ $i }}].end" value="{{ $d['end'] }}">
                    </span>
                    <small x-show="! days[{{ $i }}].on" x-cloak>วันหยุด</small>
                    <small class="nvm-pv-hours__note" x-show="days[{{ $i }}].on && note(days[{{ $i }}])" x-text="note(days[{{ $i }}])" x-cloak></small>
                </li>
            @endforeach
        </ul>
        <div><button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-on:click="copyFirst()">ใช้เวลาของวันแรกกับทุกวันที่ทำงาน</button></div>
        <label class="nvm-pref">
            <span class="nvm-pref__ic"><svg class="nvm-ico"><use href="#nvm-i-bell"/></svg></span>
            <span class="nvm-pref__t"><b>รับงานด่วนนอกเวลาด้วย</b><small>ลูกค้าเรียกแบบ "ตอนนี้เลย" แล้วไม่มีคนในเวลาทำงาน ระบบจะถามคุณ คุณต้องกดรับเองเสมอ</small></span>
            <span class="nvm-sw"><input type="checkbox" name="work_schedule[urgent_anytime]" value="1" @checked($whUrgent)><i></i></span>
        </label>
        <span class="nvm-help">งานที่นัดล่วงหน้า ระบบดูว่าเวลานัดอยู่ในช่วงที่คุณทำงานไหม จึงอาจแจ้งเตือนมาก่อนเวลาเข้างานได้</span>
    </div>
    @error('work_schedule')<span class="nvm-err">{{ $message }}</span>@enderror
</div>
