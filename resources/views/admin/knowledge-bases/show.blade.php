@extends('layouts.admin-royal')

@section('title', $knowledgeBase->name)

@section('content')
<x-royal.page-header :title="$knowledgeBase->name" icon="fa-book" :sub="'บอท: ' . ($bot->display_name ?: $bot->name)" :back="route('admin.knowledge-bases.index', $bot->id)">
    <x-royal.status :value="$knowledgeBase->status" :label="$knowledgeBase->status_label" />
    <form action="{{ route('admin.knowledge-bases.destroy', [$bot->id, $knowledgeBase->id]) }}" method="POST"
          data-confirm="ลบคลังความรู้ &quot;{{ $knowledgeBase->name }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 items-start">
    <div class="xl:col-span-2 space-y-4 min-w-0">
        @if($knowledgeBase->status === 'failed')
            <x-royal.alert tone="danger" title="ประมวลผลไม่สำเร็จ">{{ $knowledgeBase->error_message }}</x-royal.alert>
        @endif
        @if($knowledgeBase->status === 'processing')
            <x-royal.alert tone="info" title="กำลังประมวลผล">ระบบกำลังสร้าง chunks และ embeddings โปรดรอสักครู่</x-royal.alert>
        @endif

        {{-- ทดสอบการค้นหา --}}
        @if($knowledgeBase->status === 'completed')
        <x-royal.card title="ทดสอบการค้นหา" icon="fa-magnifying-glass">
            @unless($embeddingReady)
                <x-royal.alert tone="warning" class="mb-3">ต้องตั้งค่าผู้ให้บริการ OpenAI ก่อนจึงจะค้นหาได้</x-royal.alert>
            @endunless
            <div x-data="kbSearch()">
                <div class="flex flex-wrap gap-2">
                    <input type="text" x-model="query" class="tr-input flex-1" style="min-width: 200px;" placeholder="พิมพ์คำถามเพื่อทดสอบการค้นหา..." @keydown.enter.prevent="run()">
                    <button type="button" class="tr-btn tr-btn-primary" @click="run()" :disabled="busy || {{ $embeddingReady ? 'false' : 'true' }}">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'" aria-hidden="true"></i> ค้นหา
                    </button>
                </div>
                <div x-show="done" x-cloak class="mt-4 space-y-3">
                    <p x-show="!chunks.length" class="text-tr-muted">ไม่พบผลลัพธ์ที่เกี่ยวข้อง</p>
                    <p x-show="chunks.length" class="tr-hint" x-text="summary"></p>
                    {{-- ใช้ x-text เสมอ: เนื้อหาเอกสารอาจมี HTML จากไฟล์/เว็บภายนอก --}}
                    <template x-for="chunk in chunks" :key="chunk.id">
                        <div class="border border-tr-border rounded-lg p-3">
                            <div class="flex justify-between gap-2 mb-2">
                                <span class="tr-pill" x-text="'Chunk #' + (chunk.chunk_index + 1)"></span>
                                <span class="tr-pill is-success" x-text="(chunk.similarity_score * 100).toFixed(1) + '% ตรงกัน'"></span>
                            </div>
                            <p class="m-0 whitespace-pre-line break-words" x-text="chunk.content"></p>
                        </div>
                    </template>
                </div>
            </div>
        </x-royal.card>
        @endif

        {{-- ชิ้นส่วนเนื้อหา --}}
        <x-royal.card title="ชิ้นส่วนเนื้อหา" icon="fa-layer-group" :hint="'(' . number_format($chunks->total()) . ')'">
            @forelse($chunks as $chunk)
                <div class="py-3 border-b border-tr-line" x-data="{ open: false }">
                    <div class="flex flex-wrap gap-2 mb-2">
                        <span class="tr-pill">Chunk #{{ $chunk->chunk_index + 1 }}</span>
                        <span class="tr-pill is-info">{{ $chunk->token_count }} โทเคน</span>
                        @if($chunk->embedding_dimension)
                            <x-royal.status tone="success" icon="fa-check" :label="'Embedded (' . $chunk->embedding_dimension . 'D)'" />
                        @endif
                    </div>
                    <p class="m-0 whitespace-pre-line break-words" x-show="!open">{{ Str::limit($chunk->content, 300) }}</p>
                    @if(mb_strlen($chunk->content) > 300)
                        <p class="m-0 whitespace-pre-line break-words" x-show="open" x-cloak>{{ $chunk->content }}</p>
                        <button type="button" class="tr-btn tr-btn-ghost" @click="open = !open" x-text="open ? 'ซ่อน' : 'แสดงทั้งหมด'">แสดงทั้งหมด</button>
                    @endif
                </div>
            @empty
                <x-royal.empty title="ยังไม่มีชิ้นส่วนเนื้อหา" />
            @endforelse
            @if($chunks->hasPages())
                <div class="mt-3">{{ $chunks->links('components.royal.pagination') }}</div>
            @endif
        </x-royal.card>
    </div>

    <x-royal.card title="รายละเอียด" icon="fa-circle-info">
        <dl class="tr-dl">
            <div><dt>ประเภท</dt><dd>{{ strtoupper($knowledgeBase->type) }}</dd></div>
            @if($knowledgeBase->processed_at)
                <div><dt>ประมวลผลเมื่อ</dt><dd>{{ $knowledgeBase->processed_at->diffForHumans() }}</dd></div>
            @endif
            @if($knowledgeBase->description)
                <div><dt>คำอธิบาย</dt><dd>{{ $knowledgeBase->description }}</dd></div>
            @endif
            @if($knowledgeBase->source_url)
                {{-- ลิงก์ได้เฉพาะ http/https กัน javascript: --}}
                <div><dt>URL แหล่งที่มา</dt><dd>
                    @if(Str::startsWith($knowledgeBase->source_url, ['http://', 'https://']))
                        <a href="{{ $knowledgeBase->source_url }}" target="_blank" rel="noopener" class="text-tr-link">{{ $knowledgeBase->source_url }}</a>
                    @else
                        {{ $knowledgeBase->source_url }}
                    @endif
                </dd></div>
            @endif
            @if($knowledgeBase->file_name)
                <div><dt>ชื่อไฟล์</dt><dd>{{ $knowledgeBase->file_name }}</dd></div>
                <div><dt>ขนาดไฟล์</dt><dd>{{ $knowledgeBase->file_size_human }}</dd></div>
            @endif
            <div><dt>จำนวนชิ้นส่วน</dt><dd class="tr-num">{{ number_format($knowledgeBase->total_chunks) }}</dd></div>
            <div><dt>โทเคนรวม</dt><dd class="tr-num">{{ number_format($knowledgeBase->total_tokens) }}</dd></div>
            <div><dt>สร้างเมื่อ</dt><dd>{{ $knowledgeBase->created_at->format('d M Y H:i') }}</dd></div>
        </dl>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
function kbSearch() {
    return {
        query: '', busy: false, done: false, chunks: [], summary: '',
        notify(message) { window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message } })); },
        async run() {
            if (this.busy) return;
            if (this.query.length < 3) { this.notify('กรุณาพิมพ์คำค้นหาอย่างน้อย 3 ตัวอักษร'); return; }
            this.busy = true;
            try {
                const res = await fetch(@js(route('admin.knowledge-bases.test-search', $bot->id)), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ query: this.query, top_k: 5 }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) { this.notify(data.message || 'ค้นหาไม่สำเร็จ'); return; }
                this.chunks = Object.values(data.chunks);
                this.summary = 'พบ ' + this.chunks.length + ' ชิ้น · ความใกล้เคียงเฉลี่ย ' + (data.avg_similarity * 100).toFixed(1) + '% · ใช้เวลา ' + Number(data.search_time_ms).toFixed(0) + 'ms';
                this.done = true;
            } catch (e) {
                this.notify('เกิดข้อผิดพลาดในการค้นหา');
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
