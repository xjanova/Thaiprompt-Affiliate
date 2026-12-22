@extends('layouts.admin-royal')

@section('title', 'เทมเพลตอีเมล')

@section('content')
<x-royal.page-header title="เทมเพลตอีเมล" icon="fa-file-lines" sub="เทมเพลตสำหรับส่งอีเมลอัตโนมัติ" :back="route('admin.email.index')">
    <a href="{{ route('admin.email.templates.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างเทมเพลต</a>
</x-royal.page-header>

<div x-data="emailPreview()" @keydown.escape.window="close()">
    @if($templates->isEmpty())
        <x-royal.card>
            <x-royal.empty title="ยังไม่มีเทมเพลตอีเมล">
                <a href="{{ route('admin.email.templates.create') }}" class="tr-btn tr-btn-primary">สร้างเทมเพลตแรก</a>
            </x-royal.empty>
        </x-royal.card>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
            @foreach($templates as $template)
                <x-royal.card :title="$template->name" icon="fa-envelope">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-royal.status :value="$template->is_active ? 'active' : 'inactive'" />
                            <span class="text-sm text-tr-muted">{{ $template->category }} · {{ strtoupper($template->language) }}</span>
                        </div>
                        <p class="text-sm text-tr-ink"><span class="text-tr-muted">เรื่อง:</span> {{ Str::limit($template->subject, 60) }}</p>
                        @if($template->variables && count($template->variables) > 0)
                            <div class="flex flex-wrap gap-1">
                                @foreach($template->variables as $variable)
                                    <span class="tr-pill font-mono">&#123;&#123;{{ $variable }}&#125;&#125;</span>
                                @endforeach
                            </div>
                        @endif
                        @if($template->description)
                            <p class="text-sm text-tr-muted">{{ Str::limit($template->description, 100) }}</p>
                        @endif
                        <div class="flex gap-2 pt-1">
                            <a href="{{ route('admin.email.templates.edit', $template) }}" class="tr-btn tr-btn-sm tr-btn-primary">แก้ไข</a>
                            <button type="button" class="tr-btn tr-btn-sm" @click="open(@js(route('admin.email.templates.preview', $template)))"><i class="fas fa-eye" aria-hidden="true"></i> ดูตัวอย่าง</button>
                        </div>
                    </div>
                </x-royal.card>
            @endforeach
        </div>
    @endif

    <dialog x-ref="dlg" class="tr-dialog" style="width:min(900px, 94vw); max-width:94vw;" @click.self="close()" aria-label="ตัวอย่างเทมเพลตอีเมล">
        <div class="tr-modal-h"><i class="fas fa-envelope-open-text" aria-hidden="true"></i><h2>ตัวอย่างเทมเพลต</h2></div>
        <div class="tr-modal-b space-y-3" style="max-height:70vh; overflow:auto;">
            <p x-show="loading" class="text-center text-tr-muted py-8"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังโหลดตัวอย่าง...</p>
            <div x-show="error" class="tr-alert is-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div x-text="error"></div></div>
            <div x-show="data" class="space-y-3">
                <p class="text-tr-ink"><span class="text-tr-muted">เรื่อง:</span> <span x-text="data?.subject"></span></p>
                <dl class="tr-dl" x-show="data?.variables?.length">
                    <template x-for="name in (data?.variables || [])" :key="name">
                        <div><dt class="font-mono" x-text="name"></dt><dd x-text="data.sample_data[name] || '—'"></dd></div>
                    </template>
                </dl>
                <div class="flex gap-2">
                    <button type="button" class="tr-btn tr-btn-sm" :class="tab === 'html' && 'tr-btn-primary'" @click="tab = 'html'">HTML</button>
                    <button type="button" class="tr-btn tr-btn-sm" :class="tab === 'text' && 'tr-btn-primary'" @click="tab = 'text'">ข้อความล้วน</button>
                </div>
                {{-- sandbox ว่าง = สคริปต์ในเทมเพลตไม่ทำงาน --}}
                <iframe x-show="tab === 'html'" sandbox="" :srcdoc="data?.body_html || ''" title="ตัวอย่าง HTML" class="w-full border border-tr-border rounded-lg" style="height:420px; background:#fff;"></iframe>
                <pre x-show="tab === 'text'" class="whitespace-pre-wrap text-sm text-tr-ink bg-tr-sunken rounded-lg p-4" x-text="data?.body_text || 'ไม่มีข้อความแบบ Plain Text'"></pre>
            </div>
        </div>
        <div class="tr-modal-f"><button type="button" class="tr-btn" @click="close()">ปิด</button></div>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
function emailPreview() {
    return {
        loading: false, error: '', data: null, tab: 'html', request: 0,
        async open(url) {
            const id = ++this.request; // กันผลของคำขอเก่ามาทับ เมื่อเปิดเทมเพลตอื่นระหว่างโหลด
            this.loading = true; this.error = ''; this.data = null; this.tab = 'html';
            this.$refs.dlg.showModal();
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                if (id !== this.request) return;
                if (!res.ok || !data.success) throw new Error(data.message || '');
                this.data = data;
            } catch (e) {
                if (id === this.request) this.error = 'ไม่สามารถโหลดตัวอย่างได้';
            } finally {
                if (id === this.request) this.loading = false;
            }
        },
        close() { this.request++; if (this.$refs.dlg.open) this.$refs.dlg.close(); },
    };
}
</script>
@endpush
