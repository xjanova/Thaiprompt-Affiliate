@extends('layouts.admin-royal')

@section('title', 'จัดการคำทำนายตามหมวดหมู่')

@section('content')
<x-royal.page-header title="คำทำนายตามหมวดหมู่" icon="fa-book-open" sub="แก้ไขคำทำนายของไพ่แต่ละใบ แยกตามหมวด">
    <form action="{{ route('admin.tarot.interpretations.copy-all-defaults') }}" method="POST"
          data-confirm="คัดลอกคำทำนายพื้นฐานของไพ่ทุกใบไปทุกหมวด? คำทำนายที่เคยแก้ไว้จะถูกเขียนทับทั้งหมด" data-confirm-tone="danger" data-confirm-ok="เขียนทับ">
        @csrf
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอกค่าเริ่มต้นทั้งหมด</button>
    </form>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<x-royal.card title="ไพ่และความครบของคำทำนาย" icon="fa-clone" flush>
    @if($cards->isEmpty())
        <x-royal.empty title="ยังไม่มีไพ่" />
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>ไพ่</th><th>ประเภท</th><th>หมวดที่มีคำทำนาย</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @foreach($cards as $card)
                        @php
                            $filled = $card->interpretations->filter(fn ($i) => ! empty($i->upright_interpretation_th) || ! empty($i->reversed_interpretation_th))->pluck('category_id');
                            $done = $categories->pluck('id')->intersect($filled)->count();
                            $total = $categories->count();
                            $missing = $categories->whereNotIn('id', $filled)->pluck('name_th')->implode(', ');
                        @endphp
                        <tr>
                            <td data-label="ไพ่">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $card->image_url }}" alt="" loading="lazy" class="h-12 w-8 rounded object-contain">
                                    <div>
                                        <span class="font-medium text-tr-ink">{{ $card->name_th }}</span>
                                        <span class="sub">{{ $card->name_en }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="ประเภท">{{ $card->type == 'major_arcana' ? 'Major Arcana' : 'Minor Arcana' }}@if($card->suit) · {{ ucfirst($card->suit) }}@endif</td>
                            <td data-label="คำทำนาย">
                                <x-royal.status :tone="$total > 0 && $done >= $total ? 'success' : ($done > 0 ? 'warning' : 'danger')"
                                                :icon="$total > 0 && $done >= $total ? 'fa-circle-check' : 'fa-triangle-exclamation'"
                                                :label="$done.'/'.$total.' หมวด'" />
                                @if($missing !== '')
                                    <span class="sub">ยังขาด: {{ $missing }}</span>
                                @endif
                            </td>
                            <td data-label="จัดการ" class="act">
                                <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไขคำทำนาย</a>
                                <form action="{{ route('admin.tarot.interpretations.copy-defaults', $card->id) }}" method="POST" class="inline"
                                      data-confirm="คัดลอกคำทำนายพื้นฐานของ {{ $card->name_th }} ไปทุกหมวด? คำทำนายเดิมของไพ่นี้จะถูกเขียนทับ" data-confirm-tone="danger" data-confirm-ok="เขียนทับ">
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm" aria-label="คัดลอกค่าเริ่มต้นไปทุกหมวด" title="คัดลอกค่าเริ่มต้นไปทุกหมวด"><i class="fas fa-copy" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-royal.card>

@if($cards->hasPages())
    {{ $cards->links('components.royal.pagination') }}
@endif
</div>
@endsection
