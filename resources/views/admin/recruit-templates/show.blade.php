{{--
    รายละเอียดแม่แบบหน้ารับสมัคร — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RecruitTemplateController::show ส่ง $template (มี customizations_count)
    ปุ่มจัดการ: ตั้งเป็นแม่แบบหลัก · เปิด/ปิด · ลบ (เฉพาะเมื่อไม่ใช่แม่แบบหลักและไม่มีแม่ทีมใช้) — มี data-confirm + data-once
    ขั้นตอนการสมัคร (instructions) อ่านได้ทั้งแบบ [step, icon, title, description] และแบบข้อความล้วน
--}}
@extends('layouts.admin-royal')

@section('title', 'แม่แบบ · '.$template->title)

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-file-lines" :back="route('admin.recruit-templates.index')" class="!mb-0" title="">
        <x-slot:title>{{ $template->title }}</x-slot:title>
        <x-slot:sub>@if($template->description)
                {{ $template->description }}
            @endif</x-slot:sub>
            <a href="{{ route('admin.recruit-templates.preview', $template) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-eye"></i> ดูตัวอย่าง</a>
            <a href="{{ route('admin.recruit-templates.edit', $template) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen"></i> แก้ไข</a>
    </x-royal.page-header>


    <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== ข้อความ ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-comment-dots"></i> ข้อความบนหน้ารับสมัคร</span></div>
                <p class="text-xs font-bold text-tr-muted">ข้อความต้อนรับ</p>
                <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $template->welcome_message }}</p>
                <p class="text-xs font-bold text-tr-muted mt-3">ข้อความชักชวน</p>
                @if($template->pitch_message)
                    <p class="whitespace-pre-line p-3 rounded-lg bg-tr-sunken leading-7">{{ $template->pitch_message }}</p>
                @else
                    <p class="text-xs text-tr-muted">ไม่ได้ใส่ข้อความชักชวน</p>
                @endif
            </div>

            {{-- ===== ประโยชน์ / ฟีเจอร์ ===== --}}
            <div class="grid gap-4 lg:grid-cols-2 items-start">
                @foreach([['ประโยชน์ที่ได้รับ', 'fa-gift', $benefits, 'ไม่ได้ใส่ประโยชน์'], ['ฟีเจอร์ที่ได้รับ', 'fa-wand-magic-sparkles', $features, 'ไม่ได้ใส่ฟีเจอร์']] as [$listTitle, $listIcon, $listItems, $listEmpty])
                    <div class="tr-card tr-card-body">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas {{ $listIcon }}"></i> {{ $listTitle }}</span><small>{{ count($listItems) }} ข้อ</small></div>
                        @if(count($listItems))
                            <ul class="space-y-2 [&>li]:flex [&>li]:gap-2 [&>li]:items-start [&>li>i]:mt-1 [&>li>i]:text-tr-success">
                                @foreach($listItems as $text)
                                    <li><i class="fas fa-circle-check"></i><span>{{ $text }}</span></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-center text-tr-muted py-4 px-2">{{ $listEmpty }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- ===== ขั้นตอนการสมัคร ===== --}}
            @if(count($steps))
                <div class="tr-card tr-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-list-ol"></i> ขั้นตอนการสมัคร</span><small>{{ count($steps) }} ขั้น</small></div>
                    <div class="flex flex-col gap-2.5">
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
                            <div class="flex flex-wrap items-start gap-3 p-3 rounded-lg border border-tr-border [&>form]:basis-full">
                                <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true">{{ $stepIcon }}</span>
                                <div class="flex-1 min-w-[180px] [&>b]:block [&>small]:block [&>small]:text-xs [&>small]:text-tr-muted">
                                    <b>{{ $stepTitle }}</b>
                                    @if($stepDesc)<small>{{ $stepDesc }}</small>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== สถานะ ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-toggle-on"></i> สถานะ</span></div>
                <div class="flex flex-wrap gap-2 mt-2.5">
                    @if($template->is_default)
                        <span class="tr-pill is-warning"><i class="fas fa-star"></i> แม่แบบหลัก</span>
                    @endif
                    <span class="tr-pill {{ $template->is_active ? 'is-success' : '' }}">
                        <i class="fas {{ $template->is_active ? 'fa-circle-check' : 'fa-circle-pause' }}"></i> {{ $template->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}
                    </span>
                </div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                    <li><span>แม่ทีมที่ใช้</span><span class="amt">{{ number_format($used) }} คน</span></li>
                    <li><span>สร้างเมื่อ</span><span class="amt">{{ $thDate($template->created_at) }}</span></li>
                    <li><span>แก้ไขล่าสุด</span><span class="amt">{{ $thDate($template->updated_at) }}</span></li>
                </ul>
            </div>

            {{-- ===== การตั้งค่าหน้า ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-sliders"></i> การตั้งค่าหน้า</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    @foreach([
                        'require_line_friend' => 'บังคับเพิ่มเพื่อน LINE OA ก่อนสมัคร',
                        'show_team_leader_info' => 'แสดงข้อมูลแม่ทีม',
                        'show_statistics' => 'แสดงสถิติ',
                    ] as $field => $fieldLabel)
                        <li>
                            <span>{{ $fieldLabel }}</span>
                            <span class="tr-pill {{ $template->{$field} ? 'is-success' : '' }}">{{ $template->{$field} ? 'เปิด' : 'ปิด' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- ===== จัดการ ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-gear"></i> จัดการ</span></div>
                <div class="flex flex-wrap gap-2">
                    @unless($template->is_default)
                        <form method="POST" action="{{ route('admin.recruit-templates.set-default', $template) }}"
                              data-confirm="ตั้ง “{{ $template->title }}” เป็นแม่แบบหลัก ?&#10;&#10;แม่ทีมใหม่จะเริ่มด้วยแม่แบบนี้ และใช้แทนแม่แบบที่ถูกปิด" data-once>
                            @csrf
                            <button type="submit" class="tr-btn"><i class="fas fa-star"></i> ตั้งเป็นแม่แบบหลัก</button>
                        </form>
                    @endunless

                    <form method="POST" action="{{ route('admin.recruit-templates.toggle-active', $template) }}"
                          @if($toggleConfirm) data-confirm="{{ $toggleConfirm }}" @endif data-once>
                        @csrf
                        <button type="submit" class="tr-btn">
                            <i class="fas {{ $template->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                            {{ $template->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}
                        </button>
                    </form>

                    @if($canDelete)
                        <form method="POST" action="{{ route('admin.recruit-templates.destroy', $template) }}"
                              data-confirm="ลบแม่แบบ “{{ $template->title }}” ?" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn"><i class="fas fa-trash"></i> ลบแม่แบบ</button>
                        </form>
                    @endif
                </div>
                @unless($canDelete)
                    <p class="text-xs text-tr-muted mt-3">
                        ลบไม่ได้ — {{ $template->is_default ? 'เป็นแม่แบบหลัก (ตั้งแม่แบบอื่นเป็นหลักก่อน)' : 'มีแม่ทีมใช้อยู่ '.number_format($used).' คน · ปิดใช้งานแทนได้' }}
                    </p>
                @endunless
            </div>
        </div>
    </div>
</div>
@endsection
