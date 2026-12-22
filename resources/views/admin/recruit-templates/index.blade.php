{{--
    แม่แบบหน้ารับสมัคร (Recruit templates) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RecruitTemplateController::index ส่ง $templates (หน้าละ 15) · $stats นับทั้งตาราง
    ปุ่มแต่ละแถว: ดูตัวอย่าง (แท็บใหม่) · รายละเอียด · แก้ไข · ตั้งเป็นแม่แบบหลัก · เปิด/ปิด · ลบ
      - ลบได้เฉพาะแม่แบบที่ไม่ใช่แม่แบบหลักและไม่มีแม่ทีมใช้ (controller กันซ้ำอีกชั้น)
      - ปิดแม่แบบ → หน้ารับสมัครของแม่ทีมที่ใช้แม่แบบนี้จะใช้แม่แบบหลักแทน (RecruitController) จึงถาม confirm
      - ทุกปุ่มที่ส่งฟอร์มใช้ data-confirm / data-once ของ layout กันกดซ้ำ
    รายการเป็นการ์ด (mld-item) แทนตาราง+การ์ดมือถือสองชุดแบบเดิม
--}}
@extends('layouts.admin-royal')

@section('title', 'แม่แบบหน้ารับสมัคร')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $thDate = fn ($d, string $fmt = 'j M y') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
@endphp

@section('content')
<x-royal.page-header title="แม่แบบรับสมัคร" icon="fa-file-lines" sub="แม่ทีมใช้แม่แบบนี้ทำหน้ารับสมัครของตัวเอง แม่แบบที่ปิดอยู่จะถูกแทนด้วยแม่แบบหลัก">
    <a href="{{ route('admin.recruit-templates.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแม่แบบใหม่</a>
</x-royal.page-header>

<div class="mld">
    <x-royal.stats :items="[
        ['label' => 'แม่แบบทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-toggle-on', 'tone' => 'success'],
        ['label' => 'แม่ทีมที่ใช้แม่แบบ', 'value' => number_format($stats['leaders']), 'icon' => 'fa-users', 'tone' => 'info'],
        ['label' => 'แม่แบบหลัก', 'value' => $stats['default'] ?: 'ยังไม่ได้ตั้ง', 'icon' => 'fa-star', 'tone' => 'warning'],
    ]" />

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
                        <span class="mld-item__ic" aria-hidden="true"><i class="fas {{ $template->is_default ? 'fa-star' : 'fa-file-lines' }}"></i></span>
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
                        <div class="mld-item__act" style="flex:0 1 auto; max-width:100%;">
                            <a href="{{ route('admin.recruit-templates.preview', $template) }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm"><i class="fas fa-eye"></i> ตัวอย่าง</a>
                            <a href="{{ route('admin.recruit-templates.show', $template) }}" class="tp-btn tp-btn-sm"><i class="fas fa-circle-info"></i> รายละเอียด</a>
                            <a href="{{ route('admin.recruit-templates.edit', $template) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>

                            @unless($template->is_default)
                                <form method="POST" action="{{ route('admin.recruit-templates.set-default', $template) }}"
                                      data-confirm="ตั้ง “{{ $template->title }}” เป็นแม่แบบหลัก ?&#10;&#10;แม่ทีมใหม่จะเริ่มด้วยแม่แบบนี้ และใช้แทนแม่แบบที่ถูกปิด" data-once>
                                    @csrf
                                    <button type="submit" class="tp-btn tp-btn-sm"><i class="fas fa-star"></i> ตั้งเป็นหลัก</button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('admin.recruit-templates.toggle-active', $template) }}"
                                  @if($toggleConfirm) data-confirm="{{ $toggleConfirm }}" @endif data-once>
                                @csrf
                                <button type="submit" class="tp-btn tp-btn-sm">
                                    <i class="fas {{ $template->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                                    {{ $template->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}
                                </button>
                            </form>

                            @if($canDelete)
                                <form method="POST" action="{{ route('admin.recruit-templates.destroy', $template) }}"
                                      data-confirm="ลบแม่แบบ “{{ $template->title }}” ?" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn tp-btn-sm"><i class="fas fa-trash"></i> ลบ</button>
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
