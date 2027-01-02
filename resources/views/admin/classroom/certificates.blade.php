@extends('layouts.admin-royal')

@section('title', 'ใบประกาศห้องเรียน')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ใบประกาศเรียนจบหลักสูตรทั้งหมด (หลังบ้านห้องเรียน) — ดูอย่างเดียว ยังไม่มีเพิกถอน
     ข้อมูลจาก Admin\Classroom\ClassroomLearnerController@certificates: $certificates (paginate 30 + user, course), $search, $total
     ชื่อผู้รับผู้เรียนแก้เองได้ (CertificateName) ชื่อหลักสูตรเป็นสำเนา ณ วันออกใบ · รหัสตรวจสอบสาธารณะได้ที่ /classroom/verify/{code}
     ════════════════════════════════════════════════════════════ --}}
@php $tz = config('app.timezone'); @endphp
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-certificate" :back="route('admin.classroom.index')" class="!mb-0" title="ใบประกาศ">
        <x-slot:sub>ออกแล้วทั้งหมด {{ number_format($total) }} ใบ · ชื่อผู้รับผู้เรียนแก้เองได้ที่การ์ดแรกของห้องเรียน</x-slot:sub>
    </x-royal.page-header>

    <form method="GET" class="tr-card tr-card-body flex flex-wrap items-center gap-2.5">
        <input name="q" value="{{ $search }}" class="tr-input flex-1 min-w-[200px]" placeholder="ค้นหารหัสใบประกาศ (TPC-XXXX-XXXX) หรือชื่อผู้รับ">
        <button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
        @if($search !== '')
            <a href="{{ route('admin.classroom.certificates.index') }}" class="tr-btn">ล้าง</a>
        @endif
    </form>

    <div class="tr-card tr-card-body flex flex-col gap-2.5">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>รหัส</th><th>ผู้รับ</th><th>หลักสูตร</th><th>คะแนนสอบ</th><th>ออกเมื่อ</th></tr></thead>
                <tbody>
                    @forelse($certificates as $cert)
                        <tr>
                            <td data-label="รหัส"><a href="{{ route('classroom.verify', $cert->code) }}" target="_blank" rel="noopener" title="เปิดดูใบประกาศ"><code>{{ $cert->code }}</code></a></td>
                            <td data-label="ผู้รับ">
                                <div class="font-bold">{{ $cert->recipient_name }}</div>
                                <div class="text-tr-muted text-xs">
                                    #{{ $cert->user_id }} {{ $cert->user?->email }}
                                    @if($cert->user && $cert->user->name !== $cert->recipient_name) · ชื่อบัญชี {{ $cert->user->name }} @endif
                                </div>
                            </td>
                            <td data-label="หลักสูตร">
                                @if($cert->course)
                                    <a class="text-tr-ink font-semibold" href="{{ route('admin.classroom.learners', $cert->course) }}">{{ $cert->course_title }}</a>
                                @else
                                    {{ $cert->course_title }} <span class="tr-pill">หลักสูตรถูกลบ</span>
                                @endif
                            </td>
                            <td data-label="คะแนนสอบ">{{ $cert->total ? $cert->score.'/'.$cert->total : 'ไม่มีสอบ' }}</td>
                            <td data-label="ออกเมื่อ">{{ $cert->issued_at?->timezone($tz)->format('d/m/Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-tr-muted">{{ $search !== '' ? 'ไม่พบใบประกาศตามคำค้น' : 'ยังไม่มีใบประกาศ' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($certificates->hasPages())
            <div>{{ $certificates->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
