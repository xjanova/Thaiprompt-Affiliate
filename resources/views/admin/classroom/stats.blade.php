@extends('layouts.admin-royal')

@section('title', 'สถิติห้องเรียน'.($course->isRoleTraining() ? $course->roleLabel() : ': '.$course->title))

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: สถิติคอร์ส (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@stats:
       $course (+ lessons), $enrolled, $finishedAll, $perLesson (lesson_id → started/completed), $submitted, $passed,
       $passRate, $avgScore, $certified (paginate ใบรับรอง + user), $certifiedTotal, $needsRefresh
     ════════════════════════════════════════════════════════════ --}}
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.index')" class="!mb-0" title="">
        <x-slot:title>สถิติ: {{ $course->title }}</x-slot:title>
        <x-slot:sub>{{ $course->isRoleTraining() ? 'คอร์ส'.$course->roleLabel().' · กติการุ่น '.$course->rules_version : 'หลักสูตรทั่วไป' }}</x-slot:sub>
            <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tr-btn"><i class="fas fa-pen"></i> คอร์ส &amp; บทเรียน</a>
            <a href="{{ route('admin.classroom.learners', $course) }}" class="tr-btn"><i class="fas fa-users"></i> ผู้เรียน</a>
    </x-royal.page-header>

    <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,170px),1fr))]">
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ผู้เรียนทั้งหมด</div><div class="tr-num text-2xl font-bold">{{ number_format($enrolled) }}</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ดูครบทุกบท</div><div class="tr-num text-2xl font-bold">{{ number_format($finishedAll) }}</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ส่งข้อสอบ</div><div class="tr-num text-2xl font-bold">{{ number_format($submitted) }}</div><div class="text-tr-muted text-xs">คะแนนเฉลี่ย {{ $avgScore }}</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">อัตราสอบผ่าน</div><div class="tr-num text-2xl font-bold">{{ $passRate }}%</div><div class="text-tr-muted text-xs">ผ่าน {{ number_format($passed) }} ครั้ง</div></div>
        @if($course->isRoleTraining())
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ผ่านการอบรม</div><div class="tr-num text-2xl font-bold">{{ number_format($certifiedTotal) }}</div><div class="text-tr-muted text-xs">ควรทบทวน {{ number_format($needsRefresh) }} คน</div></div>
        @endif
    </div>

    <div class="tr-card tr-card-body flex flex-col gap-2.5">
        <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-circle-play text-tr-gold-ink"></i> รายบทเรียน</h2>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>#</th><th>บทเรียน</th><th>ความยาว</th><th>เริ่มดู</th><th>ดูจบ</th><th class="min-w-[140px]">อัตราดูจบ</th></tr></thead>
                <tbody>
                    @forelse($course->lessons as $i => $lesson)
                        @php
                            $row = $perLesson->get($lesson->id);
                            $started = (int) ($row->started ?? 0);
                            $completed = (int) ($row->completed ?? 0);
                            $rate = $started > 0 ? round($completed * 100 / $started) : 0;
                        @endphp
                        <tr class="{{ $lesson->is_active ? '' : 'opacity-60' }}">
                            <td data-label="#">{{ $i + 1 }}</td>
                            <td data-label="บทเรียน">{{ $lesson->title }} @unless($lesson->is_active) <span class="tr-pill">ปิด</span> @endunless</td>
                            <td data-label="ความยาว">{{ $lesson->isVideo() ? $lesson->durationLabel() : $lesson->typeLabel() }}</td>
                            <td data-label="เริ่มดู">{{ number_format($started) }}</td>
                            <td data-label="ดูจบ">{{ number_format($completed) }}</td>
                            <td data-label="อัตราดูจบ"><div class="h-2 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:bg-tr-navy"><span style="width: {{ $rate }}%;"></span></div><span class="text-tr-muted text-xs">{{ $rate }}%</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-tr-muted">ยังไม่มีบทเรียน</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($flagged->isNotEmpty())
    <div class="tr-card tr-card-body flex flex-col gap-2.5">
        <h2 class="flex items-center gap-2 text-base font-bold"><i class="fas fa-shield-halved text-tr-gold-ink"></i> การสอบที่ควรตรวจดู</h2>
        <p class="text-tr-muted text-sm">เป็นสัญญาณให้ดูเพิ่ม ไม่ใช่ข้อสรุปว่าลอก เช่น คนในบ้านใช้ไวไฟเดียวกัน หรือมีสายเข้าระหว่างสอบ</p>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ใช้</th><th>ส่งเมื่อ</th><th>คะแนน</th><th>ใช้เวลา</th><th>ออกจากหน้า</th><th>สัญญาณ</th></tr></thead>
                <tbody>
                    @foreach($flagged as $row)
                        <tr>
                            <td data-label="ผู้ใช้">{{ $row->user?->name ?? 'ผู้ใช้ถูกลบ' }} <span class="text-tr-muted text-xs">#{{ $row->user_id }}</span></td>
                            <td data-label="ส่งเมื่อ">{{ $row->submitted_at?->format('d/m/Y H:i') }}</td>
                            <td data-label="คะแนน">{{ $row->score }}/{{ $row->total }} {{ $row->passed ? 'ผ่าน' : 'ไม่ผ่าน' }}</td>
                            <td data-label="ใช้เวลา">{{ gmdate('i:s', (int) ($row->integrity['seconds'] ?? 0)) }} นาที</td>
                            <td data-label="ออกจากหน้า">{{ (int) ($row->integrity['leaves'] ?? 0) }} ครั้ง</td>
                            <td data-label="สัญญาณ">@foreach($row->integrity['flags'] ?? [] as $flag)<span class="tr-pill is-warning">{{ \App\Services\Classroom\ExamIntegrity::FLAGS[$flag] ?? $flag }}</span> @endforeach</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($course->isRoleTraining())
    <div class="tr-card tr-card-body flex flex-col gap-2.5">
        <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-award text-tr-gold-ink"></i> ผู้ผ่านการอบรม{{ $course->roleLabel() }}</h2>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ใช้</th><th>ผ่านเมื่อ</th><th>รุ่นกติกา</th><th>คะแนนที่ได้</th><th>สถานะ</th></tr></thead>
                <tbody>
                    @forelse($certified as $cert)
                        @php $stale = (string) $cert->rules_version !== (string) $course->rules_version; @endphp
                        <tr>
                            <td data-label="ผู้ใช้">
                                <div class="font-bold">{{ $cert->user?->name ?? 'ผู้ใช้ถูกลบ' }}</div>
                                <div class="text-tr-muted text-xs">#{{ $cert->user_id }} {{ $cert->user?->email }}</div>
                            </td>
                            <td data-label="ผ่านเมื่อ">{{ $cert->certified_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '—' }}</td>
                            <td data-label="รุ่นกติกา"><code>{{ $cert->rules_version }}</code></td>
                            <td data-label="คะแนนที่ได้">+{{ (int) $cert->points_awarded }}</td>
                            <td data-label="สถานะ">
                                @if($stale)
                                    <span class="tr-pill is-warning">ควรทบทวน</span>
                                @else
                                    <span class="tr-pill is-info">ผ่านรุ่นปัจจุบัน</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-tr-muted">ยังไม่มีผู้ผ่านการอบรม</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($certified->hasPages())
            <div>{{ $certified->links('components.royal.pagination') }}</div>
        @endif
    </div>
    @endif
</div>
@endsection
