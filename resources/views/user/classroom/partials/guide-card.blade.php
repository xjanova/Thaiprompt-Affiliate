{{--
    การ์ดคู่มือ 1 เล่ม (ใช้ในหน้าห้องเรียน + หน้าคอร์ส)
    ตัวแปร: g (ClassroomGuideCatalog::summary) · ต้องโหลด theme-nova/member/classroom-guide.css ในหน้าแม่
--}}
<a href="{{ route('user.classroom.guide', $g['slug']) }}" class="nvm-card nvm-cg-card">
    @if($g['cover_url'])
        <img class="nvm-cg-card__img" src="{{ $g['cover_url'] }}" alt="" width="92" height="150" loading="lazy">
    @else
        <span class="nvm-cv-course__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
    @endif
    <div class="nvm-cg-card__txt">
        @if($g['category_label'] !== '')
            <span class="nvm-cg-card__cat">{{ $g['category_label'] }}</span>
        @endif
        <h3>{{ $g['title'] }}</h3>
        <p>{{ \Illuminate\Support\Str::limit($g['summary'], 150) }}</p>
        <ul class="nvm-cv-meta">
            <li><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>{{ $g['chapter_count'] }} บท · {{ $g['step_count'] }} ภาพ</li>
            <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>มีหมายเลขชี้ทุกปุ่ม</li>
        </ul>
        <span class="nvm-cv-go">เปิดคู่มือ<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
    </div>
</a>
