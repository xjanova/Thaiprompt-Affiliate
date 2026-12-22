@extends('layouts.admin-royal')

@section('title', 'ฐานความรู้')

@section('content')
{{-- ฐานความรู้ — คง route toggle/edit/destroy เดิม 100% --}}
<div class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="ฐานความรู้" icon="fa-book" sub="บทความช่วยเหลือที่ผู้ใช้ค้นหาได้เอง ลดจำนวน Ticket">
        <a href="{{ route('admin.tickets.kb-articles.create') }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plus"></i> เขียนบทความ
        </a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'บทความทั้งหมด', 'value' => number_format($articles->total()), 'icon' => 'fa-file-lines'],
        ['label' => 'สาธารณะ (หน้านี้)', 'value' => number_format($articles->where('is_public', true)->count()), 'icon' => 'fa-globe', 'tone' => 'success'],
        ['label' => 'ยอดเข้าชม', 'value' => number_format($totals['views']), 'icon' => 'fa-eye', 'tone' => 'info'],
        ['label' => 'โหวตว่ามีประโยชน์', 'value' => number_format($totals['helpful']), 'icon' => 'fa-thumbs-up', 'tone' => 'warning'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'kb'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['หัวข้อ','หมวดหมู่','ผู้เขียน','เข้าชม','มีประโยชน์','การมองเห็น','แก้ไขล่าสุด'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($articles as $article)
                        @php $tags = is_array($article->tags) ? $article->tags : []; @endphp
                        <tr
                           >
                            {{-- หัวข้อ + แท็ก --}}
                            <td data-label="หัวข้อ">
                                <div class="text-sm font-bold text-tr-ink">{{ Str::limit($article->title, 50) }}</div>
                                @if(count($tags) > 0)
                                    <div class="flex flex-wrap gap-1 mt-1.5">
                                        @foreach(array_slice($tags, 0, 3) as $tag)
                                            <span class="tr-pill"><i class="fas fa-tag"></i> {{ $tag }}</span>
                                        @endforeach
                                        @if(count($tags) > 3)
                                            <span class="tr-pill">+{{ count($tags) - 3 }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            {{-- หมวดหมู่ --}}
                            <td data-label="หมวดหมู่">
                                <span class="tr-pill"><i class="fas fa-folder"></i> {{ $article->category->name ?? 'ไม่มีหมวดหมู่' }}</span>
                            </td>
                            {{-- ผู้เขียน --}}
                            <td data-label="ผู้เขียน">
                                <div class="flex items-center gap-2">
                                    <span class="border border-tr-border bg-tr-surface w-7 h-7 rounded-full text-xs font-bold flex items-center justify-center shrink-0" style="background:#4fa3a3">
                                        {{ mb_strtoupper(mb_substr($article->author?->name ?: '?', 0, 1)) }}
                                    </span>
                                    <span class="text-sm text-tr-ink">{{ $article->author?->name ?: '—' }}</span>
                                </div>
                            </td>
                            {{-- เข้าชม --}}
                            <td class="text-sm font-bold text-tr-ink" data-label="เข้าชม">
                                <i class="fas fa-eye text-tr-muted mr-1"></i>{{ number_format($article->view_count) }}
                            </td>
                            {{-- มีประโยชน์ --}}
                            <td data-label="มีประโยชน์">
                                @if($article->helpful_count > 0)
                                    <span class="tr-pill bg-tr-warning-soft text-tr-warning">
                                        <i class="fas fa-thumbs-up"></i> {{ number_format($article->helpful_count) }}
                                    </span>
                                @else
                                    <span class="text-tr-muted text-xs">—</span>
                                @endif
                            </td>
                            {{-- การมองเห็น (ปุ่ม toggle) --}}
                            <td data-label="การมองเห็น">
                                <form class="inline" action="{{ route('admin.tickets.kb-articles.toggle', $article->id) }}" method="POST">
                                    @csrf
                                    @if($article->is_public)
                                        <button type="submit" class="tr-pill is-success border-0 cursor-pointer" title="กดเพื่อเปลี่ยนเป็นส่วนตัว">
                                            <i class="fas fa-globe"></i> สาธารณะ
                                        </button>
                                    @else
                                        <button type="submit" class="tr-pill border-0 cursor-pointer" title="กดเพื่อเปลี่ยนเป็นสาธารณะ">
                                            <i class="fas fa-lock"></i> ส่วนตัว
                                        </button>
                                    @endif
                                </form>
                            </td>
                            {{-- แก้ไขล่าสุด --}}
                            <td data-label="แก้ไขล่าสุด">
                                <div class="text-sm text-tr-ink">{{ $article->updated_at->format('d/m/Y') }}</div>
                                <div class="text-xs text-tr-muted">{{ $article->updated_at->format('H:i') }} น.</div>
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div class="inline-flex gap-1.5">
                                    <a href="{{ route('admin.tickets.kb-articles.edit', $article->id) }}" class="tr-btn tr-btn-sm" title="แก้ไข">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <form class="inline" action="{{ route('admin.tickets.kb-articles.destroy', $article->id) }}" method="POST"
                                          data-confirm="ลบบทความ &quot;{{ Str::limit($article->title, 40) }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm text-tr-danger" title="ลบ">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="8">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-book text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีบทความ</div>
                                    <div class="text-xs mt-1">เขียนบทความแรกเพื่อช่วยให้ผู้ใช้แก้ปัญหาได้เอง</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===== Pagination ===== --}}
    @if($articles->hasPages())
        <div>{{ $articles->appends(request()->query())->links('components.royal.pagination') }}</div>
    @endif

</div>
@endsection
