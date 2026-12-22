@extends('layouts.admin-royal')

@section('title', 'เทมเพลตตอบกลับ')

@section('content')
{{-- เทมเพลตข้อความที่ใช้ตอบกลับผ่าน Facebook Messenger / LINE — ตั้งเทมเพลตเริ่มต้นของแต่ละประเภทได้ --}}
@php
    $typeIcons = [
        'basic' => 'fa-wand-magic-sparkles', 'deep' => 'fa-star', 'welcome' => 'fa-hand',
        'payment' => 'fa-money-bill-wave', 'limit_exceeded' => 'fa-hourglass-end', 'error' => 'fa-circle-xmark',
    ];
@endphp

<x-royal.page-header title="เทมเพลตตอบกลับ" icon="fa-reply" sub="ข้อความที่ใช้ตอบกลับผ่าน Facebook Messenger และ LINE — ตั้งเทมเพลตเริ่มต้นของแต่ละประเภทได้">
    <a href="{{ route('admin.fortune.response-templates.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างเทมเพลตใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'เทมเพลตทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'จำนวนประเภท', 'value' => number_format($stats['types']), 'icon' => 'fa-shapes'],
    ]" />

    @forelse($groupedTemplates as $type => $typeTemplates)
        <x-royal.card :title="$typeTemplates->first()->getTypeLabel().' ('.$typeTemplates->count().')'" :icon="$typeIcons[$type] ?? 'fa-file-lines'">
            <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach($typeTemplates as $template)
                    <div class="flex flex-col gap-3 rounded-tr border {{ $template->is_default ? 'border-tr-gold' : 'border-tr-border' }} p-4">
                        <div class="space-y-2">
                            <h3 class="font-semibold text-tr-ink break-words">{{ $template->name }}</h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <code class="text-xs text-tr-muted break-all">{{ $template->slug }}</code>
                                @if($template->is_default)<x-royal.status tone="warning" icon="fa-star" label="เริ่มต้น" />@endif
                                <x-royal.status :tone="$template->is_active ? 'success' : 'neutral'" :icon="$template->is_active ? 'fa-circle-check' : 'fa-circle-minus'" :label="$template->is_active ? 'เปิดใช้' : 'ปิดใช้'" />
                                @if($template->hasHeaderImage())<x-royal.status tone="info" icon="fa-image" label="รูปส่วนหัว" />@endif
                                @if($template->hasFooterImage())<x-royal.status tone="info" icon="fa-qrcode" label="รูปส่วนท้าย (QR/บัญชี)" />@endif
                            </div>
                        </div>

                        <pre class="m-0 max-h-40 overflow-y-auto whitespace-pre-wrap break-words rounded-tr border border-tr-border p-3 text-xs leading-relaxed text-tr-muted" style="font-family:inherit;">{{ Str::limit($template->body, 300) }}</pre>

                        @if(!empty($template->available_placeholders))
                            <div class="flex flex-wrap gap-1">
                                @foreach($template->available_placeholders as $placeholder)
                                    <code class="text-xs text-tr-muted">{{ $placeholder }}</code>
                                @endforeach
                            </div>
                        @endif

                        <div class="mt-auto flex flex-wrap items-center gap-2 pt-3 border-t border-tr-border">
                            <a href="{{ route('admin.fortune.response-templates.edit', $template) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                            @if(!$template->is_default)
                                <form method="POST" action="{{ route('admin.fortune.response-templates.set-default', $template) }}" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-star" aria-hidden="true"></i> ตั้งเป็นเริ่มต้น</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.fortune.response-templates.destroy', $template) }}" class="ml-auto"
                                  data-confirm="ยืนยันลบเทมเพลต &quot;{{ $template->name }}&quot;?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash-can" aria-hidden="true"></i> ลบ</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-royal.card>
    @empty
        <div class="tr-card">
            <x-royal.empty title="ยังไม่มีเทมเพลต" text="สร้างเทมเพลตแรกเพื่อเริ่มตอบกลับคำทำนายอัตโนมัติ" icon="fa-reply">
                <a href="{{ route('admin.fortune.response-templates.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างเทมเพลตแรก</a>
            </x-royal.empty>
        </div>
    @endforelse
</div>
@endsection
