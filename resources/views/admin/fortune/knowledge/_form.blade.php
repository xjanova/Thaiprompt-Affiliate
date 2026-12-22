{{-- ฟอร์มร่วม create/edit องค์ความรู้ ($item = null ตอนสร้าง) · วางใน <section class="tr-card"> (PARTIAL: ห้ามใส่ @extends/@section) --}}
<x-royal.section title="หมวดและหัวข้อ" icon="fa-tags" hint="พิมพ์หมวดใหม่ได้ หรือเลือกจากที่มี">
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label" for="kn-category">หมวด (category) <span class="req">*</span></label>
            <input type="text" id="kn-category" name="category" list="categoryOptions" required value="{{ old('category', $item->category ?? '') }}" class="tr-input w-full" placeholder="health / feng_shui / guardian_spirits / deities / black_magic">
            <datalist id="categoryOptions">
                @foreach($categories as $c)<option value="{{ $c }}">{{ $categoryLabels[$c] ?? $c }}</option>@endforeach
            </datalist>
        </div>
        <div>
            <label class="tr-label" for="kn-card">ชื่อไพ่ (card_name) — เฉพาะความรู้รายไพ่</label>
            <input type="text" id="kn-card" name="card_name" value="{{ old('card_name', $item->card_name ?? '') }}" class="tr-input w-full" placeholder="เช่น The Sun / Two of Cups (เว้นว่างถ้าไม่ใช่รายไพ่)">
        </div>
    </div>

    {{-- การ์ดไพ่ที่ผูกกับความรู้ (โชว์เฉพาะตอนแก้ไขที่มี card_name) --}}
    @if(($card ?? null))
        <div class="flex items-center gap-3 p-3 rounded-xl border border-tr-line bg-tr-raised">
            @if($card->image_url)<img src="{{ $card->image_url }}" alt="{{ $card->name_en }}" class="w-14 rounded-lg flex-none">@endif
            <div>
                <p class="tr-hint">ไพ่ที่ผูกกับความรู้นี้</p>
                <p class="font-semibold text-tr-ink">{{ $card->name_th }}</p>
                <p class="tr-hint">{{ $card->name_en }}</p>
            </div>
        </div>
    @endif

    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label" for="kn-subject">หัวเรื่องย่อย (subject)</label>
            <input type="text" id="kn-subject" name="subject" value="{{ old('subject', $item->subject ?? '') }}" class="tr-input w-full" placeholder="เช่น พระพิฆเนศ / ทิศอาคเนย์ / The Tower">
        </div>
        <div>
            <label class="tr-label" for="kn-title">หัวข้อ (title) <span class="req">*</span></label>
            <input type="text" id="kn-title" name="title" required value="{{ old('title', $item->title ?? '') }}" class="tr-input w-full">
        </div>
    </div>
</x-royal.section>

<x-royal.section title="เนื้อหา" icon="fa-align-left" hint='สุขภาพ: เขียนเป็น "อวัยวะ/ระบบ: ... / ตั้งตรง: ... / กลับหัว: ..." · หัวข้ออื่น: เขียนความรู้ได้อิสระ'>
    <div>
        <label class="tr-label" for="kn-content">เนื้อหาความรู้ (content) <span class="req">*</span></label>
        <textarea id="kn-content" name="content" rows="10" required class="tr-textarea w-full font-mono" placeholder="องค์ความรู้ที่ AI จะดึงไปทำนาย...">{{ old('content', $item->content ?? '') }}</textarea>
    </div>
    <div>
        <label class="tr-label" for="kn-keywords">คำค้น trigger (keywords)</label>
        <input type="text" id="kn-keywords" name="keywords" value="{{ old('keywords', $item->keywords ?? '') }}" class="tr-input w-full" placeholder="คั่นด้วย , เช่น ฮวงจุ้ย,จัดบ้าน,ทิศ">
        <p class="tr-hint mt-1">การ detect หมวดหลักใช้คีย์เวิร์ดในระบบ — ช่องนี้ช่วยให้แอดมินค้นหา/อ้างอิง</p>
    </div>
</x-royal.section>

<x-royal.section title="การใช้งาน" icon="fa-sliders">
    <div class="grid md:grid-cols-3 gap-4">
        <div>
            <label class="tr-label" for="kn-severity">ความรุนแรง (severity)</label>
            @php $sev = old('severity', $item->severity ?? ''); @endphp
            <select id="kn-severity" name="severity" class="tr-select w-full">
                <option value="" @selected($sev === '')>—</option>
                <option value="low" @selected($sev === 'low')>low</option>
                <option value="medium" @selected($sev === 'medium')>medium</option>
                <option value="high" @selected($sev === 'high')>high</option>
            </select>
        </div>
        <div>
            <label class="tr-label" for="kn-priority">ลำดับ (priority)</label>
            <input type="number" id="kn-priority" name="priority" min="0" max="9999" value="{{ old('priority', $item->priority ?? 0) }}" class="tr-input w-full">
        </div>
        <div>
            <label class="tr-label" for="kn-source">อ้างอิง (source)</label>
            <input type="text" id="kn-source" name="source" value="{{ old('source', $item->source ?? '') }}" class="tr-input w-full" placeholder="เช่น Liber 777">
        </div>
    </div>
    <label class="flex items-center gap-3 cursor-pointer">
        <input type="checkbox" name="is_active" value="1" class="tr-switch" @checked(session()->hasOldInput() ? old('is_active') : ($item->is_active ?? true))>
        <span class="text-tr-ink">เปิดใช้งาน (AI จะดึงความรู้นี้ไปใช้)</span>
    </label>
</x-royal.section>
