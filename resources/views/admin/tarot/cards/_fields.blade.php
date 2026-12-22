{{-- ฟอร์มข้อมูลไพ่ ใช้ร่วมกันหน้าเพิ่ม/แก้ไข · $card = null ตอนเพิ่มใหม่ --}}
@php
    $suits = ['wands' => 'Wands (ไม้เท้า)', 'cups' => 'Cups (ถ้วย)', 'swords' => 'Swords (ดาบ)', 'pentacles' => 'Pentacles (เหรียญ)'];
    $words = fn ($v) => is_array($v) ? implode(', ', $v) : $v;
@endphp
<x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div>
            <label class="tr-label" for="name_th">ชื่อภาษาไทย <span class="req">*</span></label>
            <input type="text" id="name_th" name="name_th" required value="{{ old('name_th', $card?->name_th) }}" placeholder="เช่น คนโง่" class="tr-input w-full">
        </div>
        <div>
            <label class="tr-label" for="name_en">ชื่อภาษาอังกฤษ <span class="req">*</span></label>
            <input type="text" id="name_en" name="name_en" required value="{{ old('name_en', $card?->name_en) }}" placeholder="e.g. The Fool" class="tr-input w-full">
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
        <div>
            <label class="tr-label" for="type">ประเภท <span class="req">*</span></label>
            <select id="type" name="type" required class="tr-select w-full">
                <option value="major_arcana" @selected(old('type', $card?->type) == 'major_arcana')>Major Arcana</option>
                <option value="minor_arcana" @selected(old('type', $card?->type) == 'minor_arcana')>Minor Arcana</option>
            </select>
        </div>
        <div>
            <label class="tr-label" for="suit">ชุด (Suit)</label>
            <select id="suit" name="suit" class="tr-select w-full">
                <option value="">-- ไม่มี --</option>
                @foreach($suits as $v => $label)
                    <option value="{{ $v }}" @selected(old('suit', $card?->suit) == $v)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label" for="number">หมายเลข</label>
            <input type="number" id="number" name="number" value="{{ old('number', $card?->number) }}" @unless($card) min="0" max="21" placeholder="0-21" @endunless class="tr-input w-full">
        </div>
    </div>
    <label class="flex items-center gap-2 cursor-pointer">
        {{-- หลังส่งฟอร์มไม่ผ่าน ต้องจำสถานะที่ผู้ใช้เลือกไว้ --}}
        <input type="checkbox" name="is_active" value="1" class="tr-check" @checked(session()->hasOldInput() ? old('is_active') : ($card?->is_active ?? true))>
        <span class="text-tr-ink">เปิดใช้งานไพ่ใบนี้</span>
    </label>
</x-royal.card>

<x-royal.card title="คำสำคัญ" icon="fa-tags" hint="คั่นด้วยจุลภาค (,)">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label" for="keywords_th">ภาษาไทย</label>
            <input type="text" id="keywords_th" name="keywords_th" value="{{ old('keywords_th', $words($card?->keywords_th)) }}" placeholder="ความรัก, ความสุข, โอกาสใหม่" class="tr-input w-full">
        </div>
        <div>
            <label class="tr-label" for="keywords_en">ภาษาอังกฤษ</label>
            <input type="text" id="keywords_en" name="keywords_en" value="{{ old('keywords_en', $words($card?->keywords_en)) }}" placeholder="love, happiness, new beginnings" class="tr-input w-full">
        </div>
    </div>
</x-royal.card>

@foreach([
    ['คำอธิบาย', 'fa-align-left', 'description', 4, 'อธิบายลักษณะและความหมายของไพ่...', 'Describe the card\'s imagery and meaning...'],
    ['ความหมายหัวตั้ง (Upright)', 'fa-arrow-up', 'upright_meaning', 5, 'ความหมายเมื่อไพ่หัวตั้ง...', 'Upright meaning...'],
    ['ความหมายกลับหัว (Reversed)', 'fa-arrow-down', 'reversed_meaning', 5, 'ความหมายเมื่อไพ่กลับหัว...', 'Reversed meaning...'],
] as [$title, $icon, $field, $rows, $phTh, $phEn])
    <x-royal.card :title="$title" :icon="$icon">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="{{ $field }}_th">ภาษาไทย</label>
                <textarea id="{{ $field }}_th" name="{{ $field }}_th" rows="{{ $rows }}" placeholder="{{ $phTh }}" class="tr-textarea w-full">{{ old($field.'_th', $card?->{$field.'_th'}) }}</textarea>
            </div>
            <div>
                <label class="tr-label" for="{{ $field }}_en">ภาษาอังกฤษ</label>
                <textarea id="{{ $field }}_en" name="{{ $field }}_en" rows="{{ $rows }}" placeholder="{{ $phEn }}" class="tr-textarea w-full">{{ old($field.'_en', $card?->{$field.'_en'}) }}</textarea>
            </div>
        </div>
    </x-royal.card>
@endforeach
