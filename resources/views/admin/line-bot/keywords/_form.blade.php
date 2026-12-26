{{-- ฟอร์ม Keyword (สร้าง/แก้ไข) ชื่อ field ตรงกับ LineBotKeywordController@store/update --}}
@php
    $isEdit = isset($keyword);
    $type = old('response_type', $keyword->response_type ?? 'text');
    $json = fn ($v) => $v ? json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '';
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$isEdit ? 'แก้ไข Keyword: '.$keyword->keyword : 'สร้าง Keyword ใหม่'" icon="fa-tags" sub="Keyword สำหรับบอทตอบอัตโนมัติ (Hybrid Bot)" :back="route('admin.line-bot.keywords.index')" />

    <form method="POST" action="{{ $isEdit ? route('admin.line-bot.keywords.update', $keyword) : route('admin.line-bot.keywords.store') }}"
          class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start" x-data="{ type: @js($type), priority: @js((int) old('priority', $keyword->priority ?? 50)) }" data-once>
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="xl:col-span-2 space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="kw-name">ชื่อ Keyword <span class="req">*</span></label>
                        <input id="kw-name" type="text" name="keyword" value="{{ old('keyword', $keyword->keyword ?? '') }}" required maxlength="100" class="tr-input" placeholder="เช่น refund, shipping">
                        <p class="tr-help">ต้องไม่ซ้ำกัน</p>
                    </div>
                    <div>
                        <label class="tr-label" for="kw-cat">หมวดหมู่ <span class="req">*</span></label>
                        <select id="kw-cat" name="category" required class="tr-select">
                            <option value="">-- เลือกหมวดหมู่ --</option>
                            @foreach($categories as $key => $label)
                                <option value="{{ $key }}" @selected(old('category', $keyword->category ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="tr-label" for="kw-desc">คำอธิบาย</label>
                        <textarea id="kw-desc" name="description" rows="2" maxlength="500" class="tr-textarea" placeholder="ใช้บันทึกภายใน">{{ old('description', $keyword->description ?? '') }}</textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="tr-label" for="kw-triggers">คำที่ใช้จับคู่ <span class="req">*</span></label>
                        <textarea id="kw-triggers" name="trigger_words" rows="3" required class="tr-textarea" placeholder="refund, คืนเงิน, return">{{ old('trigger_words', $triggerWordsText ?? '') }}</textarea>
                        <p class="tr-help">คั่นด้วยจุลภาค ใส่ได้ทั้งไทยและอังกฤษ</p>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="คำตอบของบอท" icon="fa-comment-dots">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2 mb-4">
                    @foreach(['text' => ['fa-keyboard', 'ข้อความ'], 'quick_reply' => ['fa-bolt', 'Quick Reply'], 'flex_message' => ['fa-shapes', 'Flex Message']] as $value => [$icon, $label])
                        <label class="tr-option">
                            <input type="radio" class="tr-check" name="response_type" value="{{ $value }}" x-model="type">
                            <span><i class="fas {{ $icon }} text-tr-gold-ink" aria-hidden="true"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                <div x-show="type !== 'flex_message'">
                    <label class="tr-label" for="kw-text">ข้อความตอบกลับ <span class="req">*</span></label>
                    <textarea id="kw-text" name="response_text" rows="5" class="tr-textarea" :required="type !== 'flex_message'">{{ old('response_text', $keyword->response_text ?? '') }}</textarea>
                </div>
                <div x-show="type === 'quick_reply'" x-cloak class="mt-4">
                    <label class="tr-label" for="kw-qr">ปุ่มตัวเลือก (JSON) <span class="req">*</span></label>
                    <textarea id="kw-qr" name="quick_reply_options" rows="4" class="tr-textarea tr-code" :required="type === 'quick_reply'" :disabled="type !== 'quick_reply'"
                              placeholder='[{"label":"สอบถามราคา","text":"ราคา"}]'>{{ old('quick_reply_options', $json($keyword->quick_reply_options ?? null)) }}</textarea>
                    <div class="tr-alert is-warning mt-2"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ตอนนี้บอทส่งเฉพาะข้อความ ยังไม่แสดงปุ่มตัวเลือกให้ลูกค้า</div></div>
                </div>
                <div x-show="type === 'flex_message'" x-cloak>
                    <label class="tr-label" for="kw-flex">Flex Message JSON <span class="req">*</span></label>
                    <textarea id="kw-flex" name="response_flex_json" rows="10" class="tr-textarea tr-code" :required="type === 'flex_message'"
                              placeholder='{"type":"bubble","body":{"type":"box","layout":"vertical","contents":[]}}'>{{ old('response_flex_json', $json($keyword->response_flex_json ?? null)) }}</textarea>
                    <p class="tr-help"><a href="https://developers.line.biz/en/docs/messaging-api/using-flex-messages/" target="_blank" rel="noopener" class="tr-link">เอกสาร Flex Message ของ LINE</a></p>
                </div>
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="การใช้งาน" icon="fa-toggle-on">
                <label class="flex items-center gap-3 mb-4">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="tr-switch" name="is_active" value="1" @checked(old('is_active', $keyword->is_active ?? true))>
                    เปิดใช้งาน Keyword นี้
                </label>
                <label class="tr-label" for="kw-priority">ลำดับความสำคัญ: <b class="tr-num" x-text="priority"></b></label>
                <input id="kw-priority" type="range" name="priority" min="1" max="100" x-model="priority" value="{{ old('priority', $keyword->priority ?? 50) }}" class="w-full accent-tr-primary">
                <p class="tr-help">ค่าสูงกว่าถูกตรวจก่อน (1–100)</p>

                <label class="tr-label mt-4" for="kw-notes">หมายเหตุ</label>
                <textarea id="kw-notes" name="notes" rows="3" maxlength="1000" class="tr-textarea">{{ old('notes', $keyword->notes ?? '') }}</textarea>

                <div class="grid gap-2 mt-4">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $isEdit ? 'บันทึกการแก้ไข' : 'สร้าง Keyword' }}</button>
                    <a href="{{ route('admin.line-bot.keywords.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
                </div>
            </x-royal.card>

            @if($isEdit)
                <x-royal.card title="ประวัติ" icon="fa-clock-rotate-left">
                    <dl class="tr-dl">
                        <div><dt>รหัส</dt><dd class="tr-num">#{{ $keyword->id }}</dd></div>
                        <div><dt>สร้างเมื่อ</dt><dd>{{ $keyword->created_at->format('d/m/Y H:i') }}</dd></div>
                        <div><dt>แก้ไขล่าสุด</dt><dd>{{ $keyword->updated_at->format('d/m/Y H:i') }}</dd></div>
                    </dl>
                </x-royal.card>
            @endif
        </div>
    </form>
</div>
