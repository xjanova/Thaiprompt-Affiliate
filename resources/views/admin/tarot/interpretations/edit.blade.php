@extends('layouts.admin-royal')

@section('title', 'แก้ไขคำทำนาย - ' . $card->name_th)

@section('content')
<x-royal.page-header title="แก้ไขคำทำนาย" icon="fa-book-open" :sub="$card->name_th.' ('.$card->name_en.') · '.($card->type == 'major_arcana' ? 'Major Arcana' : 'Minor Arcana').($card->suit ? ' · '.ucfirst($card->suit) : '')" :back="route('admin.tarot.interpretations.index')">
    <form action="{{ route('admin.tarot.interpretations.copy-defaults', $card->id) }}" method="POST"
          data-confirm="คัดลอกคำทำนายพื้นฐานไปทุกหมวด? คำทำนายเดิมของไพ่นี้จะถูกเขียนทับ" data-confirm-tone="danger" data-confirm-ok="เขียนทับ">
        @csrf
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอกค่าเริ่มต้น</button>
    </form>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<x-royal.card title="คำทำนายพื้นฐาน (อ้างอิง)" icon="fa-circle-info" class="mb-4">
    <div class="flex flex-col sm:flex-row gap-4">
        <img src="{{ $card->image_url }}" alt="{{ $card->name_th }}" class="h-32 w-20 object-contain rounded-lg flex-none">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm flex-1">
            <div class="p-3 rounded-lg border border-tr-success bg-tr-success-soft">
                <p class="text-tr-success font-medium mb-1"><i class="fas fa-arrow-up" aria-hidden="true"></i> หัวตั้ง</p>
                <p class="text-tr-ink">{{ Str::limit($card->upright_meaning_th, 150) ?: 'ยังไม่มีข้อมูล' }}</p>
            </div>
            <div class="p-3 rounded-lg border border-tr-danger bg-tr-danger-soft">
                <p class="text-tr-danger font-medium mb-1"><i class="fas fa-arrow-down" aria-hidden="true"></i> กลับหัว</p>
                <p class="text-tr-ink">{{ Str::limit($card->reversed_meaning_th, 150) ?: 'ยังไม่มีข้อมูล' }}</p>
            </div>
        </div>
    </div>
</x-royal.card>

@if($categories->isEmpty())
    <div class="tr-card">
        <x-royal.empty title="ยังไม่มีหมวดหมู่ที่เปิดใช้งาน" icon="fa-folder-open">
            <a href="{{ route('admin.tarot.categories.index') }}" class="tr-btn tr-btn-primary">จัดการหมวดหมู่</a>
        </x-royal.empty>
    </div>
@else
    <form action="{{ route('admin.tarot.interpretations.update', $card->id) }}" method="POST" x-data="{ activeTab: '{{ $categories->first()->id }}' }">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap gap-2 mb-4" role="group" aria-label="เลือกหมวดหมู่">
            @foreach($categories as $category)
                @php($hasContent = ($interpretations[$category->id] ?? null)?->hasCustomInterpretation())
                <button type="button" @click="activeTab = '{{ $category->id }}'" class="tr-btn"
                        :class="{ 'tr-btn-primary': activeTab === '{{ $category->id }}' }" :aria-pressed="activeTab === '{{ $category->id }}'">
                    <i class="fas {{ str_starts_with((string) $category->icon, 'fa-') ? $category->icon : 'fa-star' }}" aria-hidden="true"></i>
                    {{ $category->name_th }}
                    @if($hasContent)<i class="fas fa-circle-check" title="มีคำทำนายแล้ว" aria-label="มีคำทำนายแล้ว"></i>@endif
                </button>
            @endforeach
        </div>

        @foreach($categories as $category)
            @php($interpretation = $interpretations[$category->id])
            <div x-show="activeTab === '{{ $category->id }}'" @unless($loop->first) x-cloak @endunless class="space-y-4">
                <input type="hidden" name="interpretations[{{ $category->id }}][category_id]" value="{{ $category->id }}">
                @if($category->description_th)
                    <p class="text-tr-muted">{{ $category->description_th }}</p>
                @endif

                @foreach([
                    ['คำทำนายหัวตั้ง', 'fa-arrow-up', 'upright_interpretation', 6, 'กรอกคำทำนายหัวตั้ง', 'Enter upright interpretation'],
                    ['คำทำนายกลับหัว', 'fa-arrow-down', 'reversed_interpretation', 6, 'กรอกคำทำนายกลับหัว', 'Enter reversed interpretation'],
                    ['คำแนะนำพิเศษ', 'fa-lightbulb', 'advice', 4, 'กรอกคำแนะนำ', 'Enter advice'],
                ] as [$title, $icon, $field, $rows, $phTh, $phEn])
                    <x-royal.card :title="$title.' · '.$category->name_th" :icon="$icon">
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            @foreach(['th' => ['ภาษาไทย', $phTh.'สำหรับหมวด '.$category->name_th.'...'], 'en' => ['ภาษาอังกฤษ (ไม่บังคับ)', $phEn.' for '.($category->name_en ?? $category->name_th).'...']] as $lang => [$label, $ph])
                                @php($name = $field.'_'.$lang)
                                <div>
                                    <label class="tr-label" for="f-{{ $category->id }}-{{ $name }}">{{ $label }}</label>
                                    <textarea id="f-{{ $category->id }}-{{ $name }}" name="interpretations[{{ $category->id }}][{{ $name }}]" rows="{{ $rows }}"
                                              placeholder="{{ $ph }}" class="tr-textarea w-full">{{ old("interpretations.{$category->id}.{$name}", $interpretation->{$name}) }}</textarea>
                                </div>
                            @endforeach
                        </div>
                    </x-royal.card>
                @endforeach
            </div>
        @endforeach

        <div class="flex flex-wrap justify-end gap-2 mt-4">
            <a href="{{ route('admin.tarot.interpretations.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกคำทำนายทั้งหมด</button>
        </div>
    </form>
@endif
</div>
@endsection
