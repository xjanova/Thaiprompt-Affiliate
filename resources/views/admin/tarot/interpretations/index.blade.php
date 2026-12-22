@extends('layouts.admin-v3')

@section('title', 'จัดการคำทำนายตามหมวดหมู่')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6 gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">จัดการคำทำนายตามหมวดหมู่</h1>
            <p class="text-tr-muted mt-1">แก้ไขคำทำนายของแต่ละไพ่สำหรับทุกหมวดหมู่</p>
        </div>
        <div class="flex gap-3">
            <form action="{{ route('admin.tarot.interpretations.copy-all-defaults') }}" method="POST"
                  onsubmit="return confirm('คัดลอกคำทำนายพื้นฐานจากไพ่ไปทุกหมวด? การดำเนินการนี้จะแทนที่คำทำนายที่มีอยู่')">
                @csrf
                <button type="submit"
                        class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white rounded-xl transition bg-tr-warning-fill">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                    คัดลอกค่าเริ่มต้นทั้งหมด
                </button>
            </form>
            <a href="{{ route('admin.tarot.index') }}"
               class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken text-tr-ink rounded-xl transition bg-tr-sunken">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                กลับ
            </a>
        </div>
    </div>

    {{-- Categories Legend --}}
    <div class="shadow p-4 mb-6 tr-card">
        <h3 class="text-sm font-medium text-tr-ink mb-3">หมวดหมู่:</h3>
        <div class="flex flex-wrap gap-2">
            @foreach($categories as $category)
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium"
                      style="background-color: {{ $category->color }}20; color: {{ $category->color }};">
                    <span class="mr-1">{{ $category->icon ?? '📖' }}</span>
                    {{ $category->name_th }}
                </span>
            @endforeach
        </div>
    </div>

    {{-- Cards Table --}}
    <div class="shadow overflow-hidden tr-card">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th scope="col" class="px-6 py-4 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ไพ่
                        </th>
                        <th scope="col" class="px-6 py-4 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ประเภท
                        </th>
                        <th scope="col" class="px-6 py-4 text-center text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สถานะคำทำนาย
                        </th>
                        <th scope="col" class="px-6 py-4 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @foreach($cards as $card)
                        @php
                            $interpretationCount = $card->interpretations->filter(function($i) {
                                return !empty($i->upright_interpretation_th) || !empty($i->reversed_interpretation_th);
                            })->count();
                            $totalCategories = $categories->count();
                            $percentage = $totalCategories > 0 ? round(($interpretationCount / $totalCategories) * 100) : 0;
                        @endphp
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-12 w-8">
                                        <img src="{{ $card->image_url }}" alt="{{ $card->name_th }}"
                                             class="h-12 w-8 rounded object-contain shadow">
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-tr-ink">
                                            {{ $card->name_th }}
                                        </div>
                                        <div class="text-xs text-tr-muted">
                                            {{ $card->name_en }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium {{ $card->type == 'major_arcana' ? 'text-tr-gold-ink bg-tr-raised' : 'text-tr-info bg-tr-info-soft' }}">
                                    {{ $card->type == 'major_arcana' ? 'Major Arcana' : 'Minor Arcana' }}
                                </span>
                                @if($card->suit)
                                    <span class="ml-1 inline-flex items-center px-2 py-1 rounded text-xs font-medium text-tr-ink bg-tr-sunken">
                                        {{ ucfirst($card->suit) }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex flex-col items-center">
                                    <div class="flex items-center gap-1 mb-1">
                                        @foreach($categories as $category)
                                            @php
                                                $hasInterpretation = $card->interpretations->first(function($i) use ($category) {
                                                    return $i->category_id == $category->id
                                                        && (!empty($i->upright_interpretation_th) || !empty($i->reversed_interpretation_th));
                                                });
                                            @endphp
                                            <span class="w-4 h-4 rounded-full flex items-center justify-center text-[8px] {{ $hasInterpretation ? 'text-white bg-tr-success-fill' : 'text-tr-muted bg-tr-sunken' }}"
                                                  title="{{ $category->name_th }}: {{ $hasInterpretation ? 'มีคำทำนาย' : 'ยังไม่มี' }}">
                                                {{ $hasInterpretation ? '✓' : '·' }}
                                            </span>
                                        @endforeach
                                    </div>
                                    <div class="w-full max-w-[100px] rounded-full h-1.5 bg-tr-sunken">
                                        <div class="h-1.5 rounded-full transition-all {{ $percentage >= 100 ? 'bg-tr-success-fill' : ($percentage >= 50 ? 'bg-tr-warning-fill' : 'bg-tr-danger-fill') }}"
                                             style="width: {{ $percentage }}%"></div>
                                    </div>
                                    <span class="text-xs text-tr-muted mt-1">
                                        {{ $interpretationCount }}/{{ $totalCategories }} หมวด
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}"
                                       class="inline-flex items-center px-3 py-1.5 hover:bg-tr-primary-hover rounded-lg text-xs transition bg-tr-primary text-tr-on-primary">
                                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        แก้ไขคำทำนาย
                                    </a>
                                    <form action="{{ route('admin.tarot.interpretations.copy-defaults', $card->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center px-3 py-1.5 hover:bg-tr-sunken text-tr-ink rounded-lg text-xs transition bg-tr-sunken"
                                                title="คัดลอกค่าเริ่มต้นจากไพ่ไปทุกหมวด">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $cards->links('components.royal.pagination') }}
    </div>
</div>
@endsection
