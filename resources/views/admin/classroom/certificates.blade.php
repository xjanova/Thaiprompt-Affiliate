@extends('layouts.admin-v4')

@section('title', 'ใบประกาศห้องเรียน')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ใบประกาศเรียนจบหลักสูตรทั้งหมด (หลังบ้านห้องเรียน) — ดูอย่างเดียว ยังไม่มีเพิกถอน
     ข้อมูลจาก Admin\Classroom\ClassroomLearnerController@certificates: $certificates (paginate 30 + user, course), $search, $total
     ชื่อผู้รับ/ชื่อหลักสูตรเป็นสำเนา ณ วันออกใบ · รหัสตรวจสอบสาธารณะได้ที่ /classroom/verify/{code}
     ════════════════════════════════════════════════════════════ --}}
@php $tz = config('app.timezone'); @endphp
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน</div>
            <h1 class="ac-h1">📜 ใบประกาศ</h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">ออกแล้วทั้งหมด {{ number_format($total) }} ใบ · ชื่อผู้รับและชื่อหลักสูตรเป็นสำเนา ณ วันออกใบ</p>
        </div>
        <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
    </div>

    <form method="GET" class="tp-card ac-row">
        <input name="q" value="{{ $search }}" class="tp-input" style="flex:1; min-width:200px;" placeholder="ค้นหารหัสใบประกาศ (TPC-XXXX-XXXX) หรือชื่อผู้รับ">
        <button type="submit" class="tp-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
        @if($search !== '')
            <a href="{{ route('admin.classroom.certificates.index') }}" class="tp-btn">ล้าง</a>
        @endif
    </form>

    <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;">
        <div class="ac-scroll">
            <table class="ac-table">
                <thead><tr><th>รหัส</th><th>ผู้รับ</th><th>หลักสูตร</th><th>คะแนนสอบ</th><th>ออกเมื่อ</th></tr></thead>
                <tbody>
                    @forelse($certificates as $cert)
                        <tr>
                            <td><code>{{ $cert->code }}</code></td>
                            <td>
                                <div style="font-weight:700;">{{ $cert->recipient_name }}</div>
                                <div class="tp-muted" style="font-size:.75rem;">
                                    #{{ $cert->user_id }} {{ $cert->user?->email }}
                                    @if($cert->user && $cert->user->name !== $cert->recipient_name) · ชื่อปัจจุบัน {{ $cert->user->name }} @endif
                                </div>
                            </td>
                            <td>
                                @if($cert->course)
                                    <a href="{{ route('admin.classroom.learners', $cert->course) }}" style="color:var(--ink); font-weight:600;">{{ $cert->course_title }}</a>
                                @else
                                    {{ $cert->course_title }} <span class="tp-pill ac-pill-off">หลักสูตรถูกลบ</span>
                                @endif
                            </td>
                            <td>{{ $cert->total ? $cert->score.'/'.$cert->total : 'ไม่มีสอบ' }}</td>
                            <td>{{ $cert->issued_at?->timezone($tz)->format('d/m/Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="tp-muted">{{ $search !== '' ? 'ไม่พบใบประกาศตามคำค้น' : 'ยังไม่มีใบประกาศ' }}</td></tr>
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
