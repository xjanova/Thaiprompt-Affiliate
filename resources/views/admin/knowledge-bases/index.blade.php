@extends('layouts.admin-royal')

@section('title', 'คลังความรู้ - ' . $bot->name)

@section('content')
<x-royal.page-header title="คลังความรู้" icon="fa-book" :sub="'ฐานความรู้ของ ' . ($bot->display_name ?: $bot->name)" :back="route('admin.ai-bots.show', $bot->id)">
    <a href="{{ route('admin.knowledge-bases.create', $bot->id) }}" class="tr-btn tr-btn-primary">
        <i class="fas fa-plus" aria-hidden="true"></i> เพิ่มคลังความรู้
    </a>
</x-royal.page-header>

<div class="space-y-4">
    @unless($embeddingReady)
        <x-royal.alert tone="warning" title="ต้องตั้งค่า OpenAI ก่อน">
            การสร้างและค้นหาคลังความรู้ใช้ embedding ของ OpenAI กรุณาเพิ่มหรือเปิดใช้งานผู้ให้บริการ OpenAI ที่
            <a href="{{ route('admin.ai-providers.index') }}" class="text-tr-link underline">หน้า AI Providers</a>
        </x-royal.alert>
    @endunless

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="คลังความรู้ที่พร้อมใช้" :value="number_format($stats['knowledge_bases'])" icon="fa-book" />
        <x-royal.kpi label="ชิ้นส่วนเนื้อหา" :value="number_format($stats['total_chunks'])" icon="fa-file-lines" />
        <x-royal.kpi label="จำนวนครั้งที่ค้น" :value="$stats['total_usage'] === null ? '–' : number_format($stats['total_usage'])" icon="fa-magnifying-glass" />
        <x-royal.kpi label="ความใกล้เคียงเฉลี่ย" :value="$stats['avg_similarity'] === null ? '–' : number_format($stats['avg_similarity'], 2)" icon="fa-bullseye" />
    </div>

    <x-royal.card title="รายการคลังความรู้" icon="fa-list" flush>
        @if($knowledgeBases->isEmpty())
            <x-royal.empty title="ยังไม่มีคลังความรู้" text="เริ่มจากการเพิ่มข้อความ เอกสาร PDF หรือ URL" icon="fa-book-open">
                <a href="{{ route('admin.knowledge-bases.create', $bot->id) }}" class="tr-btn tr-btn-primary">
                    <i class="fas fa-plus" aria-hidden="true"></i> เพิ่มคลังความรู้แรก
                </a>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>ชื่อ</th>
                            <th>ประเภท</th>
                            <th>สถานะ</th>
                            <th class="num">ชิ้นส่วน</th>
                            <th class="num">โทเคน</th>
                            <th class="num">ขนาด</th>
                            <th>สร้างเมื่อ</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($knowledgeBases as $kb)
                        <tr>
                            <td data-label="ชื่อ">
                                <div>
                                    <strong>{{ $kb->name }}</strong>
                                    @if($kb->description)<span class="sub">{{ Str::limit($kb->description, 50) }}</span>@endif
                                </div>
                            </td>
                            <td data-label="ประเภท">{{ strtoupper($kb->type) }}</td>
                            <td data-label="สถานะ">
                                <div>
                                    <x-royal.status :value="$kb->status" :label="$kb->status_label" />
                                    @if($kb->status === 'failed')<span class="sub text-tr-danger">{{ Str::limit($kb->error_message, 30) }}</span>@endif
                                </div>
                            </td>
                            <td data-label="ชิ้นส่วน" class="num">{{ number_format($kb->total_chunks) }}</td>
                            <td data-label="โทเคน" class="num">{{ number_format($kb->total_tokens) }}</td>
                            <td data-label="ขนาด" class="num">{{ $kb->file_size ? $kb->file_size_human : '-' }}</td>
                            <td data-label="สร้างเมื่อ">{{ $kb->created_at->diffForHumans() }}</td>
                            <td class="act">
                                <a href="{{ route('admin.knowledge-bases.show', [$bot->id, $kb->id]) }}" class="tr-btn" title="ดูรายละเอียด">
                                    <i class="fas fa-eye" aria-hidden="true"></i> ดู
                                </a>
                                <form action="{{ route('admin.knowledge-bases.destroy', [$bot->id, $kb->id]) }}" method="POST" class="inline"
                                      data-confirm="ลบคลังความรู้ &quot;{{ $kb->name }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-danger-outline" title="ลบ"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($knowledgeBases->hasPages())
                <div class="p-4">{{ $knowledgeBases->links('components.royal.pagination') }}</div>
            @endif
        @endif
    </x-royal.card>
</div>
@endsection
