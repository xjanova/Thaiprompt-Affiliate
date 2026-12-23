{{--
    คลังสื่อการตลาด (แอดมิน) — Admin\MarketingLibraryController::index
    ตัวแปร: $kind (file|clip) · $items (หน้าละ 40) · $counts · $hidden · $downloads · $library
--}}
@extends('layouts.admin-royal')

@section('title', 'คลังสื่อการตลาด')

@section('content')
<x-royal.page-header title="คลังสื่อการตลาด" icon="fa-folder-open" sub="สมาชิกเห็นในเมนูเครื่องมือการตลาด เฉพาะรายการที่ติ๊กกลุ่มของเขาไว้">
    <a href="{{ route('user.marketing.library.index') }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูหน้าสมาชิก</a>
    <a href="{{ route('admin.marketing-library.create', ['kind' => $kind]) }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> {{ $kind === 'clip' ? 'เพิ่มคลิป' : 'เพิ่มเอกสาร' }}</a>
</x-royal.page-header>

<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'เอกสารและรูป', 'value' => number_format($counts['file'] ?? 0), 'icon' => 'fa-file-lines'],
        ['label' => 'คลิป', 'value' => number_format($counts['clip'] ?? 0), 'icon' => 'fa-film', 'tone' => 'info'],
        ['label' => 'โหลดไปแล้ว (ครั้ง)', 'value' => number_format($downloads), 'icon' => 'fa-download', 'tone' => 'success'],
        ['label' => 'ซ่อนอยู่', 'value' => number_format($hidden), 'icon' => 'fa-eye-slash', 'tone' => 'warning'],
    ]" />

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.marketing-library.index', ['kind' => 'file']) }}" class="tr-btn {{ $kind === 'file' ? 'tr-btn-primary' : '' }}" @if($kind === 'file') aria-current="page" @endif><i class="fas fa-file-lines" aria-hidden="true"></i> เอกสารและรูป</a>
        <a href="{{ route('admin.marketing-library.index', ['kind' => 'clip']) }}" class="tr-btn {{ $kind === 'clip' ? 'tr-btn-primary' : '' }}" @if($kind === 'clip') aria-current="page" @endif><i class="fas fa-film" aria-hidden="true"></i> คลิป</a>
    </div>

    <div class="tr-card tr-card-body">
        @if($items->isEmpty())
            <p class="text-center text-tr-muted py-4 px-2">ยังไม่มีรายการ — <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.marketing-library.create', ['kind' => $kind]) }}">{{ $kind === 'clip' ? 'เพิ่มคลิปแรก' : 'เพิ่มเอกสารแรก' }}</a></p>
        @else
            <div class="flex flex-col gap-2.5">
                @foreach($items as $item)
                    <div class="flex flex-wrap items-start gap-3 p-3 rounded-lg border border-tr-border">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true"><i class="fas {{ $item->isClip() ? 'fa-film' : 'fa-file-lines' }}"></i></span>
                        <div class="flex-1 min-w-[180px]">
                            <b class="block">{{ $item->title }}</b>
                            <small class="block text-xs text-tr-muted">
                                {{ config('marketing_library.'.$item->kind.'_categories.'.$item->category, $item->category) }}
                                @if($item->isClip())
                                    @if($item->durationLabel()) · {{ $item->durationLabel() }} นาที @endif
                                @else
                                    · {{ count($item->files ?? []) }} ไฟล์ · โหลด {{ number_format($item->download_count) }} ครั้ง
                                @endif
                            </small>
                            <div class="flex flex-wrap gap-2 mt-2.5">
                                @unless($item->is_active)<span class="tr-pill"><i class="fas fa-eye-slash"></i> ซ่อนอยู่</span>@endunless
                                @foreach($library->audienceLabels($item->audiences ?? []) as $label)
                                    <span class="tr-pill is-success"><i class="fas fa-users"></i> {{ $label }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex-none flex flex-wrap items-center gap-1.5">
                            @if($item->isClip())
                                <a href="{{ $item->youtubeUrl() }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm"><i class="fas fa-play"></i> ดูคลิป</a>
                            @endif
                            <a href="{{ route('admin.marketing-library.edit', $item) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                            @component('admin.users._row-menu')
                                <form method="POST" action="{{ route('admin.marketing-library.toggle', $item) }}" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas {{ $item->is_active ? 'fa-eye-slash' : 'fa-eye' }}"></i> {{ $item->is_active ? 'ซ่อนจากสมาชิก' : 'ให้สมาชิกเห็น' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.marketing-library.destroy', $item) }}"
                                      data-confirm="ลบ “{{ $item->title }}” ?&#10;&#10;{{ $item->isClip() ? 'ลบออกจากคลังเท่านั้น คลิปบน YouTube ยังอยู่' : 'ไฟล์จะถูกลบถาวร กู้คืนไม่ได้ ถ้าแค่ไม่อยากให้เห็น ใช้ “ซ่อนจากสมาชิก” แทน' }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-trash"></i> ลบ</button>
                                </form>
                            @endcomponent
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
        @if($items->hasPages())
            <div class="mt-3">{{ $items->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
