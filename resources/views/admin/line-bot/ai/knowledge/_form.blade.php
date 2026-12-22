{{-- ฟอร์มเพิ่มฐานความรู้ ใช้ร่วมกันระหว่าง modal ในหน้า knowledge-base และหน้า knowledge/create
     ชื่อ field ต้องตรงกับ LineBotAiController@knowledgeStore: name, type, source, content, file, priority, is_active --}}
<div class="space-y-4" x-data="{ type: @js(old('type', 'text')) }">
    <fieldset>
        <legend class="tr-label">ประเภทแหล่งข้อมูล <span class="req">*</span></legend>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
            @foreach(['text' => ['fa-keyboard', 'ข้อความ'], 'url' => ['fa-link', 'ลิงก์ URL'], 'file' => ['fa-file-arrow-up', 'ไฟล์'], 'internal' => ['fa-database', 'ข้อมูลภายใน']] as $value => [$icon, $label])
                <label class="tr-option">
                    <input type="radio" class="tr-check" name="type" value="{{ $value }}" x-model="type">
                    <span><i class="fas {{ $icon }} text-tr-gold-ink" aria-hidden="true"></i> {{ $label }}</span>
                </label>
            @endforeach
        </div>
    </fieldset>

    <div>
        <label class="tr-label" for="kb-name">ชื่อฐานความรู้ <span class="req">*</span></label>
        <input id="kb-name" type="text" name="name" value="{{ old('name') }}" maxlength="255" required class="tr-input" placeholder="เช่น คู่มือสินค้า, คำถามที่พบบ่อย">
    </div>

    {{-- ปิดช่องที่ไม่ได้ใช้ด้วย :disabled ไม่งั้นค่าว่างของช่องที่ซ่อนจะทับ source --}}
    <div x-show="type === 'url'" x-cloak>
        <label class="tr-label" for="kb-url">URL <span class="req">*</span></label>
        <input id="kb-url" type="url" name="source" value="{{ old('type') === 'url' ? old('source') : '' }}" class="tr-input" placeholder="https://example.com/faq" :disabled="type !== 'url'" :required="type === 'url'">
    </div>
    <div x-show="type === 'internal'" x-cloak>
        <label class="tr-label" for="kb-internal">แหล่งข้อมูลภายใน <span class="req">*</span></label>
        <input id="kb-internal" type="text" name="source" value="{{ old('type') === 'internal' ? old('source') : '' }}" class="tr-input" placeholder="เช่น /faq, products" :disabled="type !== 'internal'" :required="type === 'internal'">
    </div>
    <div x-show="type === 'file'" x-cloak>
        <label class="tr-label" for="kb-file">ไฟล์เอกสาร <span class="req">*</span></label>
        <input id="kb-file" type="file" name="file" accept=".pdf,.txt,.doc,.docx,.csv" class="tr-input" :disabled="type !== 'file'" :required="type === 'file'">
        <p class="tr-help">PDF, TXT, DOC, DOCX, CSV ไม่เกิน 10MB</p>
    </div>
    <div x-show="type === 'text'">
        <label class="tr-label" for="kb-content">เนื้อหาความรู้ <span class="req">*</span></label>
        <textarea id="kb-content" name="content" rows="8" class="tr-textarea" placeholder="ข้อมูลที่ต้องการให้ AI รู้" :disabled="type !== 'text'" :required="type === 'text'">{{ old('content') }}</textarea>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
        <div>
            <label class="tr-label" for="kb-priority">ลำดับความสำคัญ</label>
            <input id="kb-priority" type="number" name="priority" value="{{ old('priority', 5) }}" min="0" max="10" class="tr-input">
            <p class="tr-help">ค่ามากถูกใช้ก่อน (0–10)</p>
        </div>
        <label class="flex items-center gap-3 pb-6">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="tr-check" name="is_active" value="1" @checked(old('is_active', 1))>
            เปิดใช้งานทันที
        </label>
    </div>
</div>
