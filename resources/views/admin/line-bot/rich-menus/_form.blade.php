{{-- ฟอร์ม Rich Menu (สร้าง/แก้ไข) ชื่อ field ต้องตรงกับ StoreLineRichMenuRequest: name, description, size, chat_bar_text, areas (JSON), image, is_default, is_active --}}
@php($isEdit = isset($richMenu))
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$isEdit ? 'แก้ไข Rich Menu' : 'สร้าง Rich Menu'" icon="fa-table-cells-large" sub="ออกแบบเมนูในห้องแชท LINE" :back="route('admin.line-bot.rich-menu.index')" />

    <form method="POST" action="{{ $isEdit ? route('admin.line-bot.rich-menu.update', $richMenu->id) : route('admin.line-bot.rich-menu.store') }}" enctype="multipart/form-data"
          class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="xl:col-span-2 space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลเมนู" icon="fa-circle-info">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="rm-name">ชื่อเมนู <span class="req">*</span></label>
                        <input id="rm-name" type="text" name="name" value="{{ old('name', $richMenu->name ?? '') }}" required maxlength="255" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="rm-bar">ข้อความบนแถบแชท <span class="req">*</span></label>
                        <input id="rm-bar" type="text" name="chat_bar_text" value="{{ old('chat_bar_text', $richMenu->chat_bar_text ?? 'เมนู') }}" required maxlength="14" class="tr-input">
                        <p class="tr-help">ไม่เกิน 14 ตัวอักษร</p>
                    </div>
                    <div>
                        <label class="tr-label" for="rm-size">ขนาดเมนู</label>
                        <select id="rm-size" name="size" class="tr-select">
                            <option value="full" @selected(old('size', $richMenu->size ?? 'full') === 'full')>เต็ม (2500×1686)</option>
                            <option value="half" @selected(old('size', $richMenu->size ?? '') === 'half')>ครึ่ง (2500×843)</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="rm-desc">คำอธิบาย</label>
                        <input id="rm-desc" type="text" name="description" value="{{ old('description', $richMenu->description ?? '') }}" maxlength="1000" class="tr-input">
                    </div>
                    <div class="md:col-span-2">
                        <label class="tr-label" for="rm-image">รูปเมนู @unless($isEdit)<span class="req">*</span>@endunless</label>
                        <input id="rm-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="tr-input" @required(! $isEdit)>
                        <p class="tr-help">JPG, PNG, WEBP ไม่เกิน 1MB ตามสัดส่วนของขนาดที่เลือก</p>
                        @if($isEdit && $richMenu->image_path)
                            <img src="{{ asset('storage/'.$richMenu->image_path) }}" alt="รูปเมนูปัจจุบัน" class="mt-2 max-w-md w-full rounded-xl border border-tr-border">
                        @endif
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="พื้นที่กด (JSON)" icon="fa-code">
                <label class="tr-label" for="rm-areas">รายการพื้นที่และการทำงาน <span class="req">*</span></label>
                <textarea id="rm-areas" name="areas" rows="14" required class="tr-textarea tr-code"
                          placeholder='[{"bounds":{"x":0,"y":0,"width":1250,"height":843},"action":{"type":"message","text":"สวัสดี"}}]'>{{ old('areas', $isEdit ? json_encode($richMenu->areas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') }}</textarea>
                <p class="tr-help">รูปแบบตาม <a href="https://developers.line.biz/en/docs/messaging-api/using-rich-menus/" target="_blank" rel="noopener" class="tr-link">เอกสาร Rich Menu ของ LINE</a></p>
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="การใช้งาน" icon="fa-toggle-on">
                <label class="flex items-center gap-3 mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="tr-switch" name="is_active" value="1" @checked(old('is_active', $richMenu->is_active ?? false))>
                    เปิดใช้งาน
                </label>
                <label class="flex items-center gap-3">
                    <input type="checkbox" class="tr-switch" name="is_default" value="1" @checked(old('is_default', $richMenu->is_default ?? false))>
                    ตั้งเป็นเมนูหลัก
                </label>
                <div class="grid gap-2 mt-4">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $isEdit ? 'บันทึกการแก้ไข' : 'สร้างเมนู' }}</button>
                    <a href="{{ route('admin.line-bot.rich-menu.index') }}" class="tr-btn tr-btn-block">กลับหน้ารายการ</a>
                </div>
            </x-royal.card>

            <x-royal.card title="คำแนะนำ" icon="fa-lightbulb">
                <dl class="tr-dl">
                    <div><dt>ขนาดรูป</dt><dd>2500×1686 หรือ 2500×843</dd></div>
                    <div><dt>ชนิดการทำงาน</dt><dd class="tr-code">postback · message · uri · richmenuswitch</dd></div>
                </dl>
                <p class="tr-help mb-0">เครื่องมือออกแบบ: <a href="https://www.figma.com/" target="_blank" rel="noopener" class="tr-link">Figma</a> · <a href="https://www.canva.com/" target="_blank" rel="noopener" class="tr-link">Canva</a></p>
            </x-royal.card>
        </div>
    </form>
</div>
