@extends('layouts.admin-royal')

@section('title', 'ข้อความสำเร็จรูป')

@section('content')
{{--
    ข้อความสำเร็จรูป

    ปรับปรุงเพิ่มจากของเดิม:
    - ปุ่มแก้ไขเดิมแค่ alert("coming soon") ทั้งที่ route PUT มีอยู่จริง
      → ต่อสายให้ใช้งานได้จริง (เติมค่าเดิมลงฟอร์ม + ส่ง PUT ไป /{id})
    - รวมโมดัลสร้าง/แก้ไข/ดูเนื้อหา มาคุมด้วย Alpine ตัวเดียว แทน raw JS 3 ก้อน
--}}
@php
    $respList = collect($responses ?? []);
    // ส่งข้อมูลให้ Alpine ใช้เติมฟอร์มตอนกดแก้ไข / กดดู
    $respPayload = $respList->map(fn ($r) => [
        'id' => $r->id,
        'title' => $r->title,
        'shortcode' => $r->shortcode,
        'content' => $r->content,
        'category_id' => $r->category_id,
        'is_public' => (bool) $r->is_public,
        'is_active' => (bool) ($r->is_active ?? true),
    ])->values();
@endphp

<div x-data="cannedResponses()" class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="ข้อความสำเร็จรูป" icon="fa-comment-dots" sub="จัดการข้อความสำเร็จรูปสำหรับตอบกลับอย่างรวดเร็ว">
        <button type="button" class="tr-btn tr-btn-primary" @click="openCreate()">
            <i class="fas fa-plus"></i> เพิ่มข้อความ
        </button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'ข้อความทั้งหมด', 'value' => number_format($respList->count()), 'icon' => 'fa-comments'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($respList->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'สาธารณะ', 'value' => number_format($respList->where('is_public', true)->count()), 'icon' => 'fa-globe', 'tone' => 'info'],
        ['label' => 'หมวดหมู่ที่ใช้', 'value' => number_format($respList->pluck('category_id')->filter()->unique()->count()), 'icon' => 'fa-folder'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'canned'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['หัวข้อ','ชอร์ตโค้ด','หมวดหมู่','แท็ก','สาธารณะ','สถานะ'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($respList as $response)
                        <tr
                           >
                            {{-- หัวข้อ --}}
                            <td data-label="หัวข้อ">
                                <div class="text-sm font-bold text-tr-ink">{{ $response->title }}</div>
                                <div class="text-xs text-tr-muted mt-0.5">{{ $response->created_at?->format('d/m/Y') }}</div>
                            </td>
                            {{-- ชอร์ตโค้ด --}}
                            <td data-label="ชอร์ตโค้ด">
                                <span class="tr-pill is-warning font-mono">{{ $response->shortcode }}</span>
                            </td>
                            {{-- หมวดหมู่ --}}
                            <td data-label="หมวดหมู่">
                                @if($response->category)
                                    <span class="tr-pill">{{ $response->category->name }}</span>
                                @else
                                    <span class="text-tr-muted text-xs">ทุกหมวด</span>
                                @endif
                            </td>
                            {{-- แท็ก --}}
                            <td class="text-xs text-tr-muted" data-label="แท็ก">
                                @php $tags = is_array($response->tags) ? $response->tags : array_filter(explode(',', (string) $response->tags)); @endphp
                                @forelse(array_slice($tags, 0, 3) as $tag)
                                    <span class="tr-pill mr-0.5">{{ trim($tag) }}</span>
                                @empty
                                    <span class="text-tr-muted">—</span>
                                @endforelse
                            </td>
                            {{-- สาธารณะ --}}
                            <td data-label="สาธารณะ">
                                @if($response->is_public)
                                    <span class="tr-pill bg-tr-success-soft text-tr-success"><i class="fas fa-globe"></i> ใช่</span>
                                @else
                                    <span class="tr-pill bg-tr-warning-soft text-tr-warning"><i class="fas fa-lock"></i> ไม่</span>
                                @endif
                            </td>
                            {{-- สถานะ --}}
                            <td data-label="สถานะ">
                                @if($response->is_active ?? true)
                                    <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                                @else
                                    <span class="tr-pill is-neutral"><i class="fas fa-circle-pause" aria-hidden="true"></i> ปิดใช้งาน</span>
                                @endif
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div class="inline-flex gap-1.5">
                                    <button type="button" class="tr-btn tr-btn-sm" title="ดูเนื้อหา" @click="openView({{ $response->id }})">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    @component('admin.users._row-menu')
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="แก้ไข" @click="openEdit({{ $response->id }})">
                                        <i class="fas fa-pen"></i> แก้ไข
                                    </button>
                                        <form action="{{ route('admin.tickets.canned-responses.destroy', $response->id) }}" method="POST"
                                          data-confirm="ลบข้อความ &quot;{{ $response->title }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger">
                                            <i class="fas fa-trash"></i> ลบ
                                        </button>
                                    </form>
                                    @endcomponent
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="7">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-inbox text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีข้อความสำเร็จรูป</div>
                                    <div class="text-xs mt-1">สร้างเทมเพลตตอบกลับอันแรกของคุณ</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===== โมดัลสร้าง/แก้ไข ===== --}}
    <div class="tr-modal" x-show="open" x-cloak @click.self="open = false">
        <div class="tr-modal-box w-[min(640px,100%)]" role="dialog" aria-modal="true">
                <form :action="formAction" method="POST">
                    @csrf
                    <template x-if="editingId">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="tr-modal-h"><i class="fas fa-comment-dots" aria-hidden="true"></i><h2 x-text="editingId ? 'แก้ไขข้อความสำเร็จรูป' : 'เพิ่มข้อความสำเร็จรูป'"></h2><button type="button" class="tr-btn tr-btn-sm" @click="open = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>

                    <div class="tr-modal-b space-y-4">
                        <div>
                            <label class="tr-label">
                                หัวข้อ <span class="req">*</span>
                            </label>
                            <input class="tr-input" type="text" name="title" x-model="form.title" required>
                        </div>

                        <div>
                            <label class="tr-label">
                                ชอร์ตโค้ด <span class="req">*</span>
                            </label>
                            <input class="tr-input" type="text" name="shortcode" x-model="form.shortcode" required placeholder="/greeting">
                            <p class="tr-help">รูปแบบ: /shortcode (เช่น /greeting, /thanks)</p>
                        </div>

                        <div>
                            <label class="tr-label">
                                เนื้อหา <span class="req">*</span>
                            </label>
                            <textarea class="tr-textarea" name="content" x-model="form.content" rows="6" required></textarea>
                            <p class="tr-help">ตัวแปรที่ใช้ได้: {user_name}, {ticket_number}, {agent_name}</p>
                        </div>

                        <div>
                            <label class="tr-label">หมวดหมู่ (ไม่บังคับ)</label>
                            <select class="tr-select" name="category_id" x-model="form.category_id">
                                    <option value="">ทุกหมวดหมู่</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                                    @endforeach
                                </select>
                        </div>

                        <label class="flex items-center gap-2.5 p-3 rounded-lg border border-tr-border cursor-pointer">
                            {{-- ส่งค่า 0 เมื่อไม่ติ๊ก ไม่งั้นปิดตัวเลือกนี้ไม่ได้ --}}
                            <input type="hidden" name="is_public" value="0">
                            <input type="checkbox" name="is_public" value="1" x-model="form.is_public" class="tr-check">
                            <span class="font-semibold">
                                <i class="fas fa-globe"></i>สาธารณะ (เจ้าหน้าที่ทุกคนเห็น)
                            </span>
                        </label>
                    </div>

                    <div class="tr-modal-f">
                        <button type="button" class="tr-btn" @click="open = false">ยกเลิก</button>
                        <button type="submit" class="tr-btn tr-btn-primary">
                            <i class="fas fa-save"></i> บันทึก
                        </button>
                    </div>
                </form>
        </div>
    </div>

    {{-- ===== โมดัลดูเนื้อหา ===== --}}
    <div class="tr-modal" x-show="viewOpen" x-cloak @click.self="viewOpen = false">
        <div class="tr-modal-box w-[min(640px,100%)]" role="dialog" aria-modal="true">
                <div class="tr-modal-h"><i class="fas fa-eye" aria-hidden="true"></i><h2 x-text="viewTitle"></h2><button type="button" class="tr-btn tr-btn-sm" @click="viewOpen = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
                <div class="tr-modal-b space-y-4">
                    <div class="rounded-lg border border-tr-border bg-tr-sunken p-3.5">
                        <pre class="m-0 text-sm text-tr-ink whitespace-pre-wrap font-mono leading-relaxed" x-text="viewContent"></pre>
                    </div>
                </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function cannedResponses() {
    return {
        open: false,
        viewOpen: false,
        editingId: null,
        viewTitle: '',
        viewContent: '',
        responses: @js($respPayload),
        storeUrl: @js(route('admin.tickets.canned-responses.store')),
        form: { title: '', shortcode: '', content: '', category_id: '', is_public: true },

        get formAction() {
            return this.editingId ? (this.storeUrl + '/' + this.editingId) : this.storeUrl;
        },

        find(id) {
            return this.responses.find(x => x.id === id);
        },

        openCreate() {
            this.editingId = null;
            this.form = { title: '', shortcode: '', content: '', category_id: '', is_public: true };
            this.open = true;
        },

        openEdit(id) {
            const r = this.find(id);
            if (!r) return;
            this.editingId = id;
            this.form = {
                title: r.title || '',
                shortcode: r.shortcode || '',
                content: r.content || '',
                category_id: r.category_id || '',
                is_public: !!r.is_public,
            };
            this.open = true;
        },

        openView(id) {
            const r = this.find(id);
            if (!r) return;
            this.viewTitle = r.title || '';
            this.viewContent = r.content || '';
            this.viewOpen = true;
        },

        init() {
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') { this.open = false; this.viewOpen = false; }
            });
        },
    };
}
</script>
@endpush
@endsection
