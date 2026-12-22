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
                                <div style="font-size:13.5px; font-weight:700; color:var(--ink);">{{ Str::limit($article->title, 50) }}</div>
                                @if(count($tags) > 0)
                                    <div style="display:flex; flex-wrap:wrap; gap:4px; margin-top:6px;">
                                        @foreach(array_slice($tags, 0, 3) as $tag)
                                            <span class="tp-pill tp-pill-soft"><i class="fas fa-tag"></i> {{ $tag }}</span>
                                        @endforeach
                                        @if(count($tags) > 3)
                                            <span class="tp-pill tp-pill-soft">+{{ count($tags) - 3 }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            {{-- หมวดหมู่ --}}
                            <td data-label="หมวดหมู่">
                                <span class="tp-pill tp-pill-soft"><i class="fas fa-folder"></i> {{ $article->category->name ?? 'ไม่มีหมวดหมู่' }}</span>
                            </td>
                            {{-- ผู้เขียน --}}
                            <td data-label="ผู้เขียน">
                                <div style="display:flex; align-items:center; gap:9px;">
                                    <span class="tp-tile" style="width:28px; height:28px; border-radius:50%; font-size:11px; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:#4fa3a3;">
                                        {{ mb_strtoupper(mb_substr($article->author?->name ?: '?', 0, 1)) }}
                                    </span>
                                    <span style="font-size:13px; color:var(--ink);">{{ $article->author?->name ?: '—' }}</span>
                                </div>
                            </td>
                            {{-- เข้าชม --}}
                            <td data-label="เข้าชม" style="font-size:13.5px; font-weight:700; color:var(--ink);">
                                <i class="fas fa-eye" style="color:var(--ink2); margin-right:5px;"></i>{{ number_format($article->view_count) }}
                            </td>
                            {{-- มีประโยชน์ --}}
                            <td data-label="มีประโยชน์">
                                @if($article->helpful_count > 0)
                                    <span class="tp-pill" style="background:rgba(224,165,46,.18); color:var(--tr-warning);">
                                        <i class="fas fa-thumbs-up"></i> {{ number_format($article->helpful_count) }}
                                    </span>
                                @else
                                    <span style="color:var(--ink2); font-size:12px;">—</span>
                                @endif
                            </td>
                            {{-- การมองเห็น (ปุ่ม toggle) --}}
                            <td data-label="การมองเห็น">
                                <form action="{{ route('admin.tickets.kb-articles.toggle', $article->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @if($article->is_public)
                                        <button type="submit" class="tr-pill is-success" title="กดเพื่อเปลี่ยนเป็นส่วนตัว" style="border:none; cursor:pointer;">
                                            <i class="fas fa-globe"></i> สาธารณะ
                                        </button>
                                    @else
                                        <button type="submit" class="tr-pill" title="กดเพื่อเปลี่ยนเป็นสาธารณะ" style="border:none; cursor:pointer;">
                                            <i class="fas fa-lock"></i> ส่วนตัว
                                        </button>
                                    @endif
                                </form>
                            </td>
                            {{-- แก้ไขล่าสุด --}}
                            <td data-label="แก้ไขล่าสุด">
                                <div style="font-size:13px; color:var(--ink);">{{ $article->updated_at->format('d/m/Y') }}</div>
                                <div style="font-size:11.5px; color:var(--ink2);">{{ $article->updated_at->format('H:i') }} น.</div>
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div style="display:inline-flex; gap:7px;">
                                    <a href="{{ route('admin.tickets.kb-articles.edit', $article->id) }}" class="tp-btn tp-btn-sm" title="แก้ไข">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <form action="{{ route('admin.tickets.kb-articles.destroy', $article->id) }}" method="POST" style="display:inline;"
                                          data-confirm="ลบบทความ &quot;{{ Str::limit($article->title, 40) }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tp-btn tp-btn-sm" title="ลบ" style="color:var(--tr-danger);">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="8">
                                <div style="text-align:center; color:var(--ink2); padding:44px 0;">
                                    <i class="fas fa-book" style="font-size:34px; display:block; margin-bottom:10px; opacity:.5;"></i>
                                    <div style="font-size:14px; font-weight:600;">ยังไม่มีบทความ</div>
                                    <div style="font-size:12px; margin-top:4px;">เขียนบทความแรกเพื่อช่วยให้ผู้ใช้แก้ปัญหาได้เอง</div>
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
