{{--
    แม่แบบหน้ารับสมัคร (Recruit templates) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RecruitTemplateController::index ส่ง $templates (หน้าละ 15) · $stats นับทั้งตาราง
    ปุ่มแต่ละแถว: ดูตัวอย่าง (แท็บใหม่) · รายละเอียด · แก้ไข · ตั้งเป็นแม่แบบหลัก · เปิด/ปิด · ลบ
      - ลบได้เฉพาะแม่แบบที่ไม่ใช่แม่แบบหลักและไม่มีแม่ทีมใช้ (controller กันซ้ำอีกชั้น)
      - ปิดแม่แบบ → หน้ารับสมัครของแม่ทีมที่ใช้แม่แบบนี้จะใช้แม่แบบหลักแทน (RecruitController) จึงถาม confirm
      - ทุกปุ่มที่ส่งฟอร์มมี busy กันกดซ้ำ
    รายการเป็นการ์ด (mld-item) แทนตาราง+การ์ดมือถือสองชุดแบบเดิม
--}}
@extends('layouts.admin-v4')

@section('title', 'แม่แบบหน้ารับสมัคร')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $thDate = fn ($d, string $fmt = 'j M y') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · แม่แบบหน้ารับสมัคร</div>
            <h1 class="mld-title">แม่แบบหน้ารับสมัคร 📄</h1>
            <p class="mld-sub">แม่ทีมใช้แม่แบบนี้ทำหน้ารับสมัครของตัวเอง แล้วเติมชื่อ รูป และคำชวนเอง · แม่ทีมใหม่เริ่มด้วยแม่แบบหลัก · แม่แบบที่ปิดอยู่ แม่ทีมที่ใช้จะเห็นแม่แบบหลักแทน</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.recruit-templates.create') }}" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> สร้างแม่แบบใหม่</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['แม่แบบทั้งหมด', number_format($stats['total']), 'fa-layer-group', 'mld-tc-info', false],
            ['เปิดใช้งาน', number_format($stats['active']), 'fa-toggle-on', 'mld-tree-pv', false],
            ['แม่ทีมที่ใช้แม่แบบ', number_format($stats['leaders']), 'fa-users', 'mld-tree-mg', false],
            ['แม่แบบหลัก', $stats['default'] ?: 'ยังไม่ได้ตั้ง', 'fa-star', 'mld-tc-warn', true],
        ] as [$label, $val, $icon, $tone, $isText])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div class="mld-grow"><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val {{ $isText ? 'is-text' : '' }}">{{ $val }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        <div class="mld-h">
            <span><i class="fas fa-layer-group"></i> แม่แบบทั้งหมด</span>
            <small>{{ number_format($templates->total()) }} แม่แบบ · ใหม่สุดก่อน</small>
        </div>

        @if($templates->isEmpty())
            <p class="mld-empty">ยังไม่มีแม่แบบ — <a class="mld-link" href="{{ route('admin.recruit-templates.create') }}">สร้างแม่แบบแรก</a></p>
        @else
            <div class="mld-items">
                @foreach($templates as $template)
                    @php
                        $used = (int) $template->customizations_count;
                        $canDelete = $used === 0 && ! $template->is_default;
                        // ปิดแม่แบบ = แม่ทีมที่ใช้อยู่จะเห็นแม่แบบหลักแทน → ถามก่อน · เปิดกลับไม่ต้องถาม
                        $toggleConfirm = $template->is_active
                            ? 'ปิดแม่แบบ “'.$template->title.'” ?'.($used > 0 ? "\n\nแม่ทีม ".number_format($used).' คนที่ใช้อยู่จะเห็นแม่แบบหลักแทนจนกว่าจะเปิดใหม่' : '')
                            : null;
                    @endphp
                    <div class="mld-item">
                        <span class="mld-item__ic" aria-hidden="true">{{ $template->is_default ? '⭐' : '📄' }}</span>
                        <div class="mld-item__txt">
                            <b>{{ $template->title }}</b>
                            @if($template->description)
                                <small>{{ \Illuminate\Support\Str::limit($template->description, 140) }}</small>
                            @endif
                            <div class="mld-chips">
                                @if($template->is_default)
                                    <span class="mld-tag mld-tag--warn"><i class="fas fa-star"></i> แม่แบบหลัก</span>
                                @endif
                                <span class="mld-tag {{ $template->is_active ? 'mld-tag--ok' : 'mld-tag--off' }}">
                                    <i class="fas {{ $template->is_active ? 'fa-circle-check' : 'fa-circle-pause' }}"></i> {{ $template->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}
                                </span>
                                <span class="mld-tag mld-tag--pv"><i class="fas fa-users"></i> แม่ทีมใช้ {{ number_format($used) }} คน</span>
                                <span class="mld-tag mld-tag--off"><i class="fas fa-calendar"></i> สร้าง {{ $thDate($template->created_at) }}</span>
                            </div>
                        </div>
                        <div class="mld-item__act">
                            <a href="{{ route('admin.recruit-templates.preview', $template) }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm"><i class="fas fa-eye"></i> ตัวอย่าง</a>
                            <a href="{{ route('admin.recruit-templates.show', $template) }}" class="tp-btn tp-btn-sm"><i class="fas fa-circle-info"></i> รายละเอียด</a>
                            <a href="{{ route('admin.recruit-templates.edit', $template) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>

                            @unless($template->is_default)
                                <form method="POST" action="{{ route('admin.recruit-templates.set-default', $template) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      @submit="if (busy || !confirm(@js('ตั้ง “'.$template->title.'” เป็นแม่แบบหลัก ?'."\n\n".'แม่ทีมใหม่จะเริ่มด้วยแม่แบบนี้ และใช้แทนแม่แบบที่ถูกปิด'))) { $event.preventDefault(); return; } busy = true">
                                    @csrf
                                    <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-star'"></i> ตั้งเป็นหลัก</button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('admin.recruit-templates.toggle-active', $template) }}"
                                  x-data="{ busy: false, ask: @js($toggleConfirm) }" @pageshow.window="busy = false"
                                  @submit="if (busy || (ask && !confirm(ask))) { $event.preventDefault(); return; } busy = true">
                                @csrf
                                <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy">
                                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : '{{ $template->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}'"></i>
                                    {{ $template->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}
                                </button>
                            </form>

                            @if($canDelete)
                                <form method="POST" action="{{ route('admin.recruit-templates.destroy', $template) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      @submit="if (busy || !confirm(@js('ลบแม่แบบ “'.$template->title.'” ?'))) { $event.preventDefault(); return; } busy = true">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if($templates->hasPages())
            <div class="mld-gap-t">{{ $templates->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
