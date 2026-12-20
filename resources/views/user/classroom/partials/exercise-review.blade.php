{{--
    เฉลยแบบฝึกหัดรายข้อ — เรนเดอร์ "หลังส่งคำตอบแล้วเท่านั้น" (ClassroomController@exercise ส่งกลับเป็น html)
    ตัวแปร: results (ClassroomExerciseService::submit()['results'])
--}}
@foreach($results as $n => $row)
    @php
        $erChosen = $row['chosen'] === null ? [] : array_map('intval', (array) $row['chosen']);
        $erRight = array_map('intval', (array) ($row['correct_indexes'] ?? []));
    @endphp
    <article class="nvm-card nvm-box">
        <div class="nvm-cv-row nvm-cv-row--between">
            <p class="nvm-cv-q__t"><span class="nvm-cv-q__n nvm-num">{{ $n + 1 }}.</span> {{ $row['question'] }}</p>
            @if($row['correct'])
                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ถูก</span>
            @elseif($erChosen === [])
                <span class="nvm-chip">ไม่ได้ตอบ</span>
            @else
                <span class="nvm-chip nvm-chip--bad"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ผิด</span>
            @endif
        </div>
        @if(($row['type'] ?? 'single') === 'multiple')
            <p class="nvm-help">ข้อนี้มีคำตอบที่ถูกมากกว่า 1 ข้อ ต้องเลือกให้ครบและไม่เกิน</p>
        @endif
        @foreach($row['choices'] as $ci => $choice)
            @php
                $erIsRight = in_array($ci, $erRight, true);
                $erIsChosen = in_array($ci, $erChosen, true);
            @endphp
            <div class="nvm-cv-choice is-static {{ $erIsRight ? 'is-correct' : ($erIsChosen ? 'is-wrong' : '') }}">
                @if($erIsRight)
                    <svg class="nvm-ico"><use href="#nvm-i-check"/></svg>
                @elseif($erIsChosen)
                    <svg class="nvm-ico"><use href="#nvm-i-x"/></svg>
                @else
                    <svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
                @endif
                <span>{{ $choice }}@if($erIsChosen) <small class="nvm-cv-muted">(คำตอบของคุณ)</small>@endif</span>
            </div>
        @endforeach
        @if($row['explanation'])
            <p class="nvm-cv-explain"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $row['explanation'] }}</span></p>
        @endif
    </article>
@endforeach
