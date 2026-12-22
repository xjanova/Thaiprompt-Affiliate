{{-- ฟอร์มคำขวัญ ใช้ร่วมกันหน้าเพิ่ม/แก้ไข · รับ: $slogan (null = เพิ่มใหม่), $categories, $icons, $action --}}
<form action="{{ $action }}" method="POST" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start"
      x-data="{ formData: {
          content: @js((string) old('content', $slogan?->content)),
          author: @js((string) old('author', $slogan?->author)),
          icon: @js(old('icon', $slogan?->icon ?? '💡')),
          priority: @js((int) old('priority', $slogan?->priority ?? 5)),
      } }">
    @csrf
    @if($slogan) @method('PUT') @endif

    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        <x-royal.card title="เนื้อหาคำขวัญ" icon="fa-quote-left">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="content">เนื้อหา <span class="req">*</span></label>
                    <textarea name="content" id="content" rows="3" required maxlength="500" x-model="formData.content"
                              placeholder="กรอกคำขวัญหรือคำคมที่ต้องการ..." class="tr-textarea">{{ old('content', $slogan?->content) }}</textarea>
                    @error('content')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="author"><i class="fas fa-user-pen" aria-hidden="true"></i> ผู้แต่ง/แหล่งที่มา</label>
                    <input type="text" name="author" id="author" maxlength="100" value="{{ old('author', $slogan?->author) }}" x-model="formData.author"
                           placeholder="ระบุผู้แต่งหรือแหล่งที่มา (ถ้ามี)" class="tr-input">
                    @error('author')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การตั้งค่า" icon="fa-gear">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="category">หมวดหมู่ <span class="req">*</span></label>
                    <select name="category" id="category" required class="tr-select">
                        @foreach($categories as $key => $name)
                            <option value="{{ $key }}" {{ old('category', $slogan?->category) == $key ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="priority">ลำดับความสำคัญ <span class="req">*</span></label>
                    <div class="flex items-center gap-4 min-h-[44px]">
                        <input type="range" name="priority" id="priority" min="1" max="10" value="{{ old('priority', $slogan?->priority ?? 5) }}" x-model="formData.priority"
                               class="flex-1 h-2 rounded-lg appearance-none cursor-pointer accent-tr-gold-ink bg-tr-sunken">
                        <span class="w-10 text-center text-lg font-bold text-tr-gold-ink tr-num" x-text="formData.priority"></span>
                    </div>
                    <p class="tr-help">ยิ่งสูงยิ่งมีโอกาสแสดงมากขึ้น</p>
                    @error('priority')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <span class="tr-label">ไอคอนที่แสดงคู่คำขวัญ <span class="req">*</span></span>
                    <div class="flex flex-wrap gap-2">
                        @foreach($icons as $icon)
                            <label class="cursor-pointer">
                                <input type="radio" name="icon" value="{{ $icon }}" x-model="formData.icon"
                                       {{ old('icon', $slogan?->icon ?? '💡') == $icon ? 'checked' : '' }} class="sr-only peer">
                                <span class="w-12 h-12 text-2xl flex items-center justify-center rounded-lg border-2 border-tr-border peer-checked:border-tr-gold-line peer-checked:bg-tr-raised peer-focus-visible:ring-2 peer-focus-visible:ring-tr-gold-line">{{ $icon }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('icon')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label class="tr-option">
                        <input type="checkbox" name="is_active" value="1" class="tr-switch" {{ old('is_active', $slogan ? $slogan->is_active : true) ? 'checked' : '' }}>
                        <span class="font-semibold">{{ $slogan ? 'เปิดใช้งาน' : 'เปิดใช้งานทันที' }}</span>
                    </label>
                </div>
            </div>
        </x-royal.card>
    </div>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="ตัวอย่างการแสดงผล" icon="fa-eye">
            <div class="tr-total">
                <div class="flex items-start gap-4">
                    <span class="text-3xl" x-text="formData.icon"></span>
                    <div class="flex-1 min-w-0">
                        <p class="text-lg font-medium leading-relaxed break-words" x-text="formData.content || 'เนื้อหาคำขวัญจะแสดงที่นี่...'"></p>
                        <p class="tr-hint mt-2" x-show="formData.author" x-text="'— ' + formData.author"></p>
                    </div>
                </div>
            </div>
            <div class="mt-4 space-y-2">
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $slogan ? 'บันทึกการแก้ไข' : 'บันทึกคำขวัญ' }}</button>
                <a href="{{ route('admin.slogans.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
            </div>
        </x-royal.card>
    </div>
</form>
