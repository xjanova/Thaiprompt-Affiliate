@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- หน้าฟอร์มเทมเพลตตอบกลับ (ใช้ร่วมทั้งสร้างและแก้ไข) --}}
@php $hadOld = session()->hasOldInput(); @endphp
<x-royal.page-header :title="$pageTitle" icon="fa-reply" sub="ข้อความที่ใช้ตอบกลับผ่าน Messenger / LINE" :back="route('admin.fortune.response-templates.index')" />

<div x-data="templateForm()">
    <form method="POST"
          action="{{ $template ? route('admin.fortune.response-templates.update', $template) : route('admin.fortune.response-templates.store') }}">
        @csrf
        @if($template)
            @method('PUT')
        @endif

        <section class="tr-card">

            {{-- ข้อมูลพื้นฐาน --}}
            <x-royal.section title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
                <div class="grid md:grid-cols-2 gap-4">
                    {{-- ชื่อเทมเพลต --}}
                    <div>
                        <label class="tr-label">ชื่อเทมเพลต *</label>
                        <input type="text" name="name" value="{{ old('name', $template->name ?? '') }}"
                                   required placeholder="เช่น คำทำนายพื้นฐาน - มาตรฐาน" class="tr-input w-full">
                    </div>

                    {{-- Slug --}}
                    <div>
                        <label class="tr-label">Slug (อัตโนมัติ)</label>
                        <input type="text" name="slug" value="{{ old('slug', $template->slug ?? '') }}"
                                   placeholder="auto-generated-from-name" class="tr-input w-full">
                    </div>

                    {{-- ประเภท --}}
                    <div>
                        <label class="tr-label">ประเภท *</label>
                        <select name="type" required class="tr-select w-full">
                                <option value="basic" {{ old('type', $template->type ?? '') === 'basic' ? 'selected' : '' }}>คำทำนายพื้นฐาน</option>
                                <option value="deep" {{ old('type', $template->type ?? '') === 'deep' ? 'selected' : '' }}>คำทำนายเชิงลึก</option>
                                <option value="welcome" {{ old('type', $template->type ?? '') === 'welcome' ? 'selected' : '' }}>ข้อความต้อนรับ</option>
                                <option value="payment" {{ old('type', $template->type ?? '') === 'payment' ? 'selected' : '' }}>แจ้งชำระเงิน</option>
                                <option value="limit_exceeded" {{ old('type', $template->type ?? '') === 'limit_exceeded' ? 'selected' : '' }}>หมดโควต้าฟรี</option>
                                <option value="error" {{ old('type', $template->type ?? '') === 'error' ? 'selected' : '' }}>ข้อผิดพลาด</option>
                            </select>
                    </div>

                    {{-- ลำดับ --}}
                    <div>
                        <label class="tr-label">ลำดับ</label>
                        <input type="number" name="sort_order" value="{{ old('sort_order', $template->sort_order ?? 0) }}" min="0" class="tr-input w-full">
                    </div>
                </div>

                {{-- ตัวเลือกเปิดใช้งาน --}}
                <div class="flex flex-wrap gap-6">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1"
                               class="tr-check" @checked($hadOld ? old('is_active') : ($template->is_active ?? true))>
                        เปิดใช้งาน
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_default" value="1"
                               class="tr-check" @checked($hadOld ? old('is_default') : ($template->is_default ?? false))>
                        เป็นเทมเพลตเริ่มต้น
                    </label>
                </div>
            </x-royal.section>

            {{-- เนื้อหาเทมเพลต --}}
            <x-royal.section title="เนื้อหาเทมเพลต" icon="fa-pen-nib">
                {{-- Placeholders ที่ใช้ได้ --}}
                <div>
                    <p class="tr-label">
                        <i class="fas fa-tags" aria-hidden="true"></i> Placeholders ที่ใช้ได้ (คลิกเพื่อเพิ่ม)
                    </p>
                    <div class="flex flex-wrap gap-2 mt-2">
                        @foreach([
                            '{response}' => 'คำทำนายจาก AI',
                            '{user_name}' => 'ชื่อผู้ใช้',
                            '{date}' => 'วันที่ (dd/mm/yyyy)',
                            '{date_thai}' => 'วันที่ภาษาไทย',
                            '{questions}' => 'คำถาม',
                            '{reading_type}' => 'ประเภท',
                            '{reading_id}' => 'เลขที่',
                            '{rate_url}' => 'URL ให้คะแนน',
                            '{register_url}' => 'URL สมัครสมาชิก',
                            '{payment_url}' => 'URL ชำระเงิน',
                            '{remaining_free}' => 'ครั้งฟรีที่เหลือ',
                            '{max_free}' => 'ครั้งฟรีสูงสุด',
                            '{price}' => 'ราคา',
                            '{birth_date}' => 'วันเดือนปีเกิด',
                            '{zodiac}' => 'ราศี',
                        ] as $placeholder => $desc)
                            <button type="button"
                                    @click="insertPlaceholder('{{ $placeholder }}')"
                                    class="tr-btn tr-btn-sm font-mono"
                                    title="{{ $desc }}">
                                {{ $placeholder }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- ข้อความส่วนหัว --}}
                <div>
                    <label class="tr-label">ข้อความส่วนหัว (ก่อนคำทำนาย)</label>
                    <input type="text" name="header_text" value="{{ old('header_text', $template->header_text ?? '') }}"
                               placeholder="เว้นว่างถ้าไม่ต้องการ" class="tr-input w-full">
                </div>

                {{-- เนื้อหาหลัก --}}
                <div>
                    <label class="tr-label">เนื้อหาหลัก *</label>
                    <textarea name="body" id="templateBody" rows="12" required
                                  placeholder="ใส่เนื้อหาเทมเพลต รองรับ placeholders เช่น {response}, {user_name}" class="tr-textarea w-full font-mono">{{ old('body', $template->body ?? '') }}</textarea>
                </div>

                {{-- ข้อความส่วนท้าย --}}
                <div>
                    <label class="tr-label">ข้อความส่วนท้าย (หลังคำทำนาย)</label>
                    <input type="text" name="footer_text" value="{{ old('footer_text', $template->footer_text ?? '') }}"
                               placeholder="เว้นว่างถ้าไม่ต้องการ" class="tr-input w-full">
                </div>
            </x-royal.section>

            {{-- รูปภาพ --}}
            <x-royal.section title="รูปภาพ (ส่งผ่าน Messenger)" icon="fa-image" hint="ระบุ URL รูปภาพ (HTTPS) ที่จะส่งพร้อมข้อความ เช่น QR Code ชำระเงิน, รูปบัญชีธนาคาร">
                <div class="grid md:grid-cols-2 gap-4">
                    {{-- รูปส่วนหัว --}}
                    <div>
                        <label class="tr-label">
                            รูปส่วนหัว (ส่งก่อนข้อความ)
                        </label>
                        <input type="url" name="header_image_url" value="{{ old('header_image_url', $template->header_image_url ?? '') }}"
                                   placeholder="https://example.com/header.jpg"
                                   x-model="headerImageUrl" class="tr-input w-full">
                        <template x-if="headerImageUrl">
                            <img :src="headerImageUrl" alt="ตัวอย่างรูปส่วนหัว"
                                 class="mt-3 max-h-32 rounded-tr border border-tr-border p-1 object-contain"
                                 x-on:error="$el.style.display='none'">
                        </template>
                    </div>

                    {{-- รูปส่วนท้าย (QR Code) --}}
                    <div>
                        <label class="tr-label">
                            รูปส่วนท้าย (เช่น QR Code / บัญชีธนาคาร)
                        </label>
                        <input type="url" name="footer_image_url" value="{{ old('footer_image_url', $template->footer_image_url ?? '') }}"
                                   placeholder="https://example.com/qr-code.jpg"
                                   x-model="footerImageUrl" class="tr-input w-full">
                        <template x-if="footerImageUrl">
                            <img :src="footerImageUrl" alt="ตัวอย่างรูปส่วนท้าย"
                                 class="mt-3 max-h-32 rounded-tr border border-tr-border p-1 object-contain"
                                 x-on:error="$el.style.display='none'">
                        </template>
                    </div>
                </div>
            </x-royal.section>

            {{-- ดูตัวอย่าง --}}
            <x-royal.section title="ดูตัวอย่าง" icon="fa-eye">
                <button type="button" @click="loadPreview()" class="tr-btn tr-btn-sm self-start"><i class="fas fa-rotate" aria-hidden="true"></i> โหลดตัวอย่าง</button>
                <div x-show="previewText" x-cloak class="rounded-tr border border-tr-border p-4">
                    <pre class="m-0 whitespace-pre-wrap font-mono text-sm leading-relaxed text-tr-ink" x-text="previewText"></pre>
                </div>
                <p x-show="!previewText" class="tr-hint">กดปุ่ม "โหลดตัวอย่าง" เพื่อดูผลลัพธ์</p>
            </x-royal.section>

        </section>

        <x-royal.savebar :label="$template ? 'บันทึกการแก้ไข' : 'สร้างเทมเพลต'" :cancel="route('admin.fortune.response-templates.index')" />
    </form>
</div>
@endsection

@push('scripts')
<script>
// ฟังก์ชัน Alpine สำหรับฟอร์มเทมเพลต — แทรก placeholder, ตัวอย่างรูป, โหลดตัวอย่างผ่าน AJAX
function templateForm() {
    return {
        headerImageUrl: @js(old('header_image_url', $template->header_image_url ?? '') ?? ''),
        footerImageUrl: @js(old('footer_image_url', $template->footer_image_url ?? '') ?? ''),
        previewText: '',

        // แทรก placeholder ลงในตำแหน่ง cursor ของช่องเนื้อหาหลัก
        insertPlaceholder(placeholder) {
            const textarea = document.getElementById('templateBody');
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const text = textarea.value;
            textarea.value = text.substring(0, start) + placeholder + text.substring(end);
            textarea.selectionStart = textarea.selectionEnd = start + placeholder.length;
            textarea.focus();
        },

        // โหลดตัวอย่างผลลัพธ์จากเซิร์ฟเวอร์ (AJAX)
        async loadPreview() {
            try {
                const body = document.getElementById('templateBody').value;
                const headerText = document.querySelector('[name="header_text"]').value;
                const footerText = document.querySelector('[name="footer_text"]').value;

                const response = await fetch('{{ route("admin.fortune.response-templates.preview") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({ body, header_text: headerText, footer_text: footerText }),
                });

                const data = await response.json();
                if (data.success) {
                    this.previewText = data.preview;
                }
            } catch (e) {
                this.previewText = 'เกิดข้อผิดพลาดในการโหลดตัวอย่าง';
            }
        }
    }
}
</script>
@endpush
