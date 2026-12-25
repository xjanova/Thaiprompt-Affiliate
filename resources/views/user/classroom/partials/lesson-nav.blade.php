{{--
    ปุ่มบทก่อน/บทถัดไป ของหน้าบทความ/แบบฝึกหัด (ใช้ภายใน x-data ที่มี completed + quizUnlocked)
    ตัวแปร: lesson (ClassroomPresenter::lessonDetail)
--}}
<div class="nvm-cv-row nvm-cv-row--between nvm-cv-nav" data-tour="learn.lesson.nav">
    @if($lesson['previous_lesson'])
        <a href="{{ route('user.classroom.lesson', $lesson['previous_lesson']['id']) }}" class="nvm-btn nvm-btn--line nvm-cv-back"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>บทก่อนหน้า</a>
    @else
        <span></span>
    @endif

    @if($lesson['next_lesson'])
        <a href="{{ route('user.classroom.lesson', $lesson['next_lesson']['id']) }}" class="nvm-btn" :class="completed ? 'nvm-btn--gold' : 'nvm-btn--line'">
            บทถัดไป<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
        </a>
    @elseif($lesson['course']['has_exam'])
        <a href="{{ route('user.classroom.course', $lesson['course']['id']) }}" class="nvm-btn" :class="quizUnlocked ? 'nvm-btn--gold' : 'nvm-btn--line'">
            <span x-text="quizUnlocked ? 'ไปทำแบบทดสอบ' : 'กลับหน้าคอร์ส'">กลับหน้าคอร์ส</span><svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
        </a>
    @else
        <a href="{{ route('user.classroom.course', $lesson['course']['id']) }}" class="nvm-btn" :class="completed ? 'nvm-btn--gold' : 'nvm-btn--line'">
            กลับหน้าคอร์ส<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
        </a>
    @endif
</div>
