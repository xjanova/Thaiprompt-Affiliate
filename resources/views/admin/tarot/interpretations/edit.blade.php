@extends('layouts.admin-v3')

@section('title', 'แก้ไขคำทำนาย - ' . $card->name_th)

@section('content')
<div class=""
     x-data="{ activeTab: '{{ $categories->first()->id ?? 0 }}' }">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6 gap-4">
        <div class="flex items-center gap-4">
            <img src="{{ $card->image_url }}" alt="{{ $card->name_th }}"
                 class="h-20 w-14 rounded-lg object-contain">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">แก้ไขคำทำนาย</h1>
                <p class="text-tr-muted">{{ $card->name_th }} ({{ $card->name_en }})</p>
                <span class="inline-flex items-center px-2 py-0.5 mt-1 rounded text-xs font-medium {{ $card->type == 'major_arcana' ? 'text-tr-gold-ink bg-tr-raised' : 'text-tr-info bg-tr-info-soft' }}">
                    {{ $card->type == 'major_arcana' ? 'Major Arcana' : 'Minor Arcana' }}
                    @if($card->suit) - {{ ucfirst($card->suit) }}@endif
                </span>
            </div>
        </div>
        <div class="flex gap-3">
            <form action="{{ route('admin.tarot.interpretations.copy-defaults', $card->id) }}" method="POST"
                  onsubmit="return confirm('คัดลอกคำทำนายพื้นฐานจากไพ่ไปทุกหมวด?')">
                @csrf
                <button type="submit"
                        class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white rounded-xl transition bg-tr-warning-fill">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                    คัดลอกค่าเริ่มต้น
                </button>
            </form>
            <a href="{{ route('admin.tarot.interpretations.index') }}"
               class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken text-tr-ink rounded-xl transition bg-tr-sunken">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                กลับ
            </a>
        </div>
    </div>

    {{-- Default Meanings Reference --}}
    <div class="shadow p-4 mb-6 tr-card">
        <h3 class="text-sm font-medium text-tr-ink mb-3">คำทำนายพื้นฐาน (อ้างอิง):</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="p-3 rounded-lg border border-tr-success bg-tr-success-soft">
                <div class="flex items-center text-tr-success font-medium mb-1">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                    </svg>
                    หัวตั้ง
                </div>
                <p class="text-tr-ink">{{ Str::limit($card->upright_meaning_th, 150) ?: 'ยังไม่มีข้อมูล' }}</p>
            </div>
            <div class="p-3 rounded-lg border border-tr-danger bg-tr-danger-soft">
                <div class="flex items-center text-tr-danger font-medium mb-1">
                    <svg class="w-4 h-4 mr-1 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                    </svg>
                    กลับหัว
                </div>
                <p class="text-tr-ink">{{ Str::limit($card->reversed_meaning_th, 150) ?: 'ยังไม่มีข้อมูล' }}</p>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.tarot.interpretations.update', $card->id) }}" method="POST">
        @csrf
        @method('PUT')

        {{-- Category Tabs --}}
        <div class="mb-6">
            <div class="flex flex-wrap gap-2 border-b border-tr-border pb-2">
                @foreach($categories as $category)
                    @php
                        $interpretation = $interpretations[$category->id] ?? null;
                        $hasContent = $interpretation && $interpretation->hasCustomInterpretation();
                    @endphp
                    <button type="button"
                            @click="activeTab = '{{ $category->id }}'"
                            :class="activeTab === '{{ $category->id }}'
                                ? 'text-white bg-tr-navy'
                                : 'text-tr-ink hover:bg-tr-sunken bg-tr-sunken'"
                            class="inline-flex items-center px-4 py-2 rounded-xl text-sm font-medium transition">
                        <span class="mr-2">{{ $category->icon ?? '📖' }}</span>
                        {{ $category->name_th }}
                        @if($hasContent)
                            <span class="ml-2 w-2 h-2 rounded-full bg-tr-success-fill"></span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Tab Content --}}
        @foreach($categories as $category)
            @php
                $interpretation = $interpretations[$category->id] ?? new \App\Models\TarotCardInterpretation([
                    'card_id' => $card->id,
                    'category_id' => $category->id,
                ]);
            @endphp
            <div x-show="activeTab === '{{ $category->id }}'"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 transform translate-y-2"
                 x-transition:enter-end="opacity-100 transform translate-y-0"
                 class="space-y-6">

                <input type="hidden" name="interpretations[{{ $category->id }}][category_id]" value="{{ $category->id }}">

                {{-- Category Header --}}
                <div class="shadow p-4 tr-card"
                     style="border-left: 4px solid {{ $category->color }};">
                    <div class="flex items-center">
                        <span class="text-2xl mr-3">{{ $category->icon ?? '📖' }}</span>
                        <div>
                            <h2 class="text-lg font-semibold text-tr-ink">{{ $category->name_th }}</h2>
                            <p class="text-sm text-tr-muted">{{ $category->description_th }}</p>
                        </div>
                    </div>
                </div>

                {{-- Upright Interpretation --}}
                <div class="shadow p-6 border-tr-success tr-card">
                    <h3 class="text-lg font-semibold text-tr-success mb-4 flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                        </svg>
                        คำทำนายหัวตั้ง (Upright) - {{ $category->name_th }}
                    </h3>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาไทย</label>
                            <textarea name="interpretations[{{ $category->id }}][upright_interpretation_th]"
                                      rows="6"
                                      class="w-full rounded-xl border-tr-gold-line focus:ring-tr-gold-line focus:border-tr-gold-line"
                                      placeholder="กรอกคำทำนายหัวตั้งสำหรับหมวด {{ $category->name_th }}...">{{ $interpretation->upright_interpretation_th }}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาอังกฤษ (ไม่บังคับ)</label>
                            <textarea name="interpretations[{{ $category->id }}][upright_interpretation_en]"
                                      rows="6"
                                      class="w-full rounded-xl border-tr-gold-line focus:ring-tr-gold-line focus:border-tr-gold-line"
                                      placeholder="Enter upright interpretation for {{ $category->name_en ?? $category->name_th }}...">{{ $interpretation->upright_interpretation_en }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Reversed Interpretation --}}
                <div class="shadow p-6 border-tr-danger tr-card">
                    <h3 class="text-lg font-semibold text-tr-danger mb-4 flex items-center">
                        <svg class="w-5 h-5 mr-2 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                        </svg>
                        คำทำนายกลับหัว (Reversed) - {{ $category->name_th }}
                    </h3>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาไทย</label>
                            <textarea name="interpretations[{{ $category->id }}][reversed_interpretation_th]"
                                      rows="6"
                                      class="w-full rounded-xl border-tr-danger focus:ring-tr-gold-line focus:border-tr-danger"
                                      placeholder="กรอกคำทำนายกลับหัวสำหรับหมวด {{ $category->name_th }}...">{{ $interpretation->reversed_interpretation_th }}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาอังกฤษ (ไม่บังคับ)</label>
                            <textarea name="interpretations[{{ $category->id }}][reversed_interpretation_en]"
                                      rows="6"
                                      class="w-full rounded-xl border-tr-danger focus:ring-tr-gold-line focus:border-tr-danger"
                                      placeholder="Enter reversed interpretation for {{ $category->name_en ?? $category->name_th }}...">{{ $interpretation->reversed_interpretation_en }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Advice --}}
                <div class="shadow p-6 border-tr-info tr-card">
                    <h3 class="text-lg font-semibold text-tr-info mb-4 flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                        </svg>
                        คำแนะนำพิเศษ - {{ $category->name_th }}
                    </h3>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาไทย</label>
                            <textarea name="interpretations[{{ $category->id }}][advice_th]"
                                      rows="4"
                                      class="w-full rounded-xl border-tr-gold-line focus:ring-tr-gold-line focus:border-tr-gold-line"
                                      placeholder="กรอกคำแนะนำสำหรับหมวด {{ $category->name_th }}...">{{ $interpretation->advice_th }}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">ภาษาอังกฤษ (ไม่บังคับ)</label>
                            <textarea name="interpretations[{{ $category->id }}][advice_en]"
                                      rows="4"
                                      class="w-full rounded-xl border-tr-gold-line focus:ring-tr-gold-line focus:border-tr-gold-line"
                                      placeholder="Enter advice for {{ $category->name_en ?? $category->name_th }}...">{{ $interpretation->advice_en }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        {{-- Submit --}}
        <div class="flex justify-end gap-4 mt-8 pt-6 border-t border-tr-border">
            <a href="{{ route('admin.tarot.interpretations.index') }}"
               class="px-6 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl transition bg-tr-sunken">
                ยกเลิก
            </a>
            <button type="submit"
                    class="px-6 py-3 rounded-xl transition transform bg-tr-primary text-tr-on-primary">
                <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                บันทึกคำทำนายทั้งหมด
            </button>
        </div>
    </form>
</div>
@endsection
