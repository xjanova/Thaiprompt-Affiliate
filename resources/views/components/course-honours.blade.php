{{--
    🏆 ถ้วยเกียรติยศท้ายชื่อ (คนที่เรียนผ่านคอร์สในห้องเรียน) — ไม่มี = ไม่แสดงอะไรเลย
      <x-course-honours :user="$row['user_id']" />            ← ขนาดปกติ 24px
      <x-course-honours :user="$id" :size="30" />
    รายการหลายคน: เรียก \App\Services\Classroom\CourseHonours::prime($ids) ก่อนวน (query เดียวทั้งรายการ)
    เลขมุมถ้วย = จำนวนคอร์สที่ผ่านในสายนั้น (แสดงเมื่อมากกว่า 1)
--}}
@props(['user' => null, 'size' => 24])
@php $honours = \App\Services\Classroom\CourseHonours::for($user === null ? null : (int) $user); @endphp
@if($honours !== [])
    @once
        <style>
            .ch-row { display:inline-flex; flex-wrap:wrap; align-items:center; gap:3px; vertical-align:middle; line-height:1; }
            .ch-row--c { justify-content:center; }
            .ch-cup { position:relative; display:inline-block; flex:none; width:var(--ch); height:var(--ch); }
            .ch-cup img { display:block; width:100%; height:100%; object-fit:contain; filter:drop-shadow(0 1px 2px rgba(4,12,40,.35)); }
            .ch-cup b { position:absolute; right:-3px; bottom:-3px; min-width:13px; height:13px; padding:0 3px; border-radius:7px; font-size:9px; line-height:13px; font-weight:800; text-align:center; color:#fbe3a8; background:#0b1838; box-shadow:0 0 0 1px #d9a441; }
        </style>
    @endonce
    <span {{ $attributes->merge(['class' => 'ch-row']) }} style="--ch: {{ max(16, (int) $size) }}px">
        @foreach($honours as $cup)
            @php $cupText = $cup['label'].': ผ่าน '.implode(', ', $cup['courses']); @endphp
            <span class="ch-cup" role="img" aria-label="{{ $cupText }}" title="{{ $cupText }}" data-course-honour="{{ $cup['field'] }}"><img src="{{ $cup['image'] }}" alt="" width="96" height="96" loading="lazy">@if($cup['count'] > 1)<b aria-hidden="true">{{ $cup['count'] }}</b>@endif</span>
        @endforeach
    </span>
@endif
