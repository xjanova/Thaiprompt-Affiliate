{{--
    รายละเอียดแม่แบบหน้ารับสมัคร — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RecruitTemplateController::show ส่ง $template (มี customizations_count)
    ปุ่มจัดการ: ตั้งเป็นแม่แบบหลัก · เปิด/ปิด · ลบ (เฉพาะเมื่อไม่ใช่แม่แบบหลักและไม่มีแม่ทีมใช้) — มี confirm + กันกดซ้ำ
    ขั้นตอนการสมัคร (instructions) อ่านได้ทั้งแบบ [step, icon, title, description] และแบบข้อความล้วน
--}}
@extends('layouts.admin-v4')

@section('title', 'แม่แบบ · '.$template->title)

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $thDate = fn ($d, string $fmt = 'j M Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $used = (int) $template->customizations_count;
    $canDelete = $used === 0 && ! $template->is_default;
    $benefits = array_values(array_filter((array) ($template->benefits ?? []), fn ($v) => is_scalar($v) && trim((string) $v) !== ''));
    $features = array_values(array_filter((array) ($template->features ?? []), fn ($v) => is_scalar($v) && trim((string) $v) !== ''));
    $steps = array_values((array) ($template->instructions ?? []));
    $toggleConfirm = $template->is_active
        ? 'ปิดแม่แบบ “'.$template->title.'” ?'.($used > 0 ? "\n\nแม่ทีม ".number_format($used).' คนที่ใช้อยู่จะเห็นแม่แบบหลักแทนจนกว่าจะเปิดใหม่' : '')
        : null;
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · แม่แบบหน้ารับสมัคร · รายละเอียด</div>
            <h1 class="mld-title">{{ $template->title }}</h1>
            @if($template->description)
                <p class="mld-sub">{{ $template->description }}</p>
            @endif
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.recruit-templates.preview', $template) }}" target="_blank" rel="noopener" class="tp-btn"><i class="fas fa-eye"></i> ดูตัวอย่าง</a>
            <a href="{{ route('admin.recruit-templates.edit', $template) }}" class="tp-btn tp-btn-primary"><i class="fas fa-pen"></i> แก้ไข</a>
            <a href="{{ route('admin.recruit-templates.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-gp">
        <div class="mld-col">
            {{-- ===== ข้อความ ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-comment-dots"></i> ข้อความบนหน้ารับสมัคร</span></div>
                <p class="mld-sublbl">ข้อความต้อนรับ</p>
                <p class="mld-prose">{{ $template->welcome_message }}</p>
                <p class="mld-sublbl mld-gap-t">ข้อความชักชวน</p>
                @if($template->pitch_message)
                    <p class="mld-prose">{{ $template->pitch_message }}</p>
                @else
                    <p class="mld-muted">ไม่ได้ใส่ข้อความชักชวน</p>
                @endif
            </div>

            {{-- ===== ประโยชน์ / ฟีเจอร์ ===== --}}
            <div class="mld-two">
                @foreach([['ประโยชน์ที่ได้รับ', 'fa-gift', $benefits, 'ไม่ได้ใส่ประโยชน์'], ['ฟีเจอร์ที่ได้รับ', 'fa-wand-magic-sparkles', $features, 'ไม่ได้ใส่ฟีเจอร์']] as [$listTitle, $listIcon, $listItems, $listEmpty])
                    <div class="tp-card mld-card">
                        <div class="mld-h"><span><i class="fas {{ $listIcon }}"></i> {{ $listTitle }}</span><small>{{ count($listItems) }} ข้อ</small></div>
                        @if(count($listItems))
                            <ul class="mld-list">
                                @foreach($listItems as $text)
                                    <li><i class="fas fa-circle-check"></i><span>{{ $text }}</span></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mld-empty">{{ $listEmpty }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- ===== ขั้นตอนการสมัคร ===== --}}
            @if(count($steps))
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-list-ol"></i> ขั้นตอนการสมัคร</span><small>{{ count($steps) }} ขั้น</small></div>
                    <div class="mld-items">
                        @foreach($steps as $i => $step)
                            @php
                                // รับได้ทั้งแถวแบบ [step, icon, title, description] และข้อความล้วน · ค่าที่ไม่ใช่ข้อความใช้ค่าแทน
                                $isRow = is_array($step);
                                $stepIcon = $isRow ? ($step['icon'] ?? $step['step'] ?? null) : null;
                                $stepIcon = is_scalar($stepIcon) && (string) $stepIcon !== '' ? $stepIcon : $i + 1;
                                $stepTitle = $isRow ? ($step['title'] ?? null) : $step;
                                $stepTitle = is_scalar($stepTitle) && (string) $stepTitle !== '' ? $stepTitle : 'ขั้นที่ '.($i + 1);
                                $stepDesc = $isRow && is_scalar($step['description'] ?? null) ? $step['description'] : null;
                            @endphp
                            <div class="mld-item">
                                <span class="mld-item__ic" aria-hidden="true">{{ $stepIcon }}</span>
                                <div class="mld-item__txt">
                                    <b>{{ $stepTitle }}</b>
                                    @if($stepDesc)<small>{{ $stepDesc }}</small>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="mld-col">
            {{-- ===== สถานะ ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-toggle-on"></i> สถานะ</span></div>
                <div class="mld-chips">
                    @if($template->is_default)
                        <span class="mld-tag mld-tag--warn"><i class="fas fa-star"></i> แม่แบบหลัก</span>
                    @endif
                    <span class="mld-tag {{ $template->is_active ? 'mld-tag--ok' : 'mld-tag--off' }}">
                        <i class="fas {{ $template->is_active ? 'fa-circle-check' : 'fa-circle-pause' }}"></i> {{ $template->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}
                    </span>
                </div>
                <ul class="mld-rows mld-gap-t">
                    <li><span>แม่ทีมที่ใช้</span><span class="amt">{{ number_format($used) }} คน</span></li>
                    <li><span>สร้างเมื่อ</span><span class="amt">{{ $thDate($template->created_at) }}</span></li>
                    <li><span>แก้ไขล่าสุด</span><span class="amt">{{ $thDate($template->updated_at) }}</span></li>
                </ul>
            </div>

            {{-- ===== การตั้งค่าหน้า ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-sliders"></i> การตั้งค่าหน้า</span></div>
                <ul class="mld-rows">
                    @foreach([
                        'require_line_friend' => 'บังคับเพิ่มเพื่อน LINE OA ก่อนสมัคร',
                        'show_team_leader_info' => 'แสดงข้อมูลแม่ทีม',
                        'show_statistics' => 'แสดงสถิติ',
                    ] as $field => $fieldLabel)
                        <li>
                            <span>{{ $fieldLabel }}</span>
                            <span class="mld-tag {{ $template->{$field} ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $template->{$field} ? 'เปิด' : 'ปิด' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- ===== จัดการ ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-gear"></i> จัดการ</span></div>
                <div class="mld-actions">
                    @unless($template->is_default)
                        <form method="POST" action="{{ route('admin.recruit-templates.set-default', $template) }}"
                              x-data="{ busy: false }" @pageshow.window="busy = false"
                              @submit="if (busy || !confirm(@js('ตั้ง “'.$template->title.'” เป็นแม่แบบหลัก ?'."\n\n".'แม่ทีมใหม่จะเริ่มด้วยแม่แบบนี้ และใช้แทนแม่แบบที่ถูกปิด'))) { $event.preventDefault(); return; } busy = true">
                            @csrf
                            <button type="submit" class="tp-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-star'"></i> ตั้งเป็นแม่แบบหลัก</button>
                        </form>
                    @endunless

                    <form method="POST" action="{{ route('admin.recruit-templates.toggle-active', $template) }}"
                          x-data="{ busy: false, ask: @js($toggleConfirm) }" @pageshow.window="busy = false"
                          @submit="if (busy || (ask && !confirm(ask))) { $event.preventDefault(); return; } busy = true">
                        @csrf
                        <button type="submit" class="tp-btn" :disabled="busy">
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
                            <button type="submit" class="tp-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบแม่แบบ</button>
                        </form>
                    @endif
                </div>
                @unless($canDelete)
                    <p class="mld-muted mld-gap-t">
                        ลบไม่ได้ — {{ $template->is_default ? 'เป็นแม่แบบหลัก (ตั้งแม่แบบอื่นเป็นหลักก่อน)' : 'มีแม่ทีมใช้อยู่ '.number_format($used).' คน · ปิดใช้งานแทนได้' }}
                    </p>
                @endunless
            </div>
        </div>
    </div>
</div>
@endsection
