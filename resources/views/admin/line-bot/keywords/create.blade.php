@extends('layouts.admin-v3')

@section('title', 'สร้าง Keyword ใหม่')

@section('content')
<div class="container-fluid">
    {{-- Header --}}
    <div class="mb-8">
        <a href="{{ route('admin.line-bot.keywords.index') }}" class="text-tr-gold-ink hover:text-tr-gold-ink mb-4 inline-block">
            <i class="fas fa-arrow-left mr-2"></i>กลับไปยังรายการ Keywords
        </a>
        <h1 class="text-2xl font-bold text-tr-ink">สร้าง Keyword ใหม่</h1>
        <p class="text-tr-muted mt-2">เพิ่ม Keyword ใหม่ให้กับระบบ Hybrid Bot</p>
    </div>

    {{-- Form --}}
    <form method="POST" action="{{ route('admin.line-bot.keywords.store') }}" class="space-y-8">
        @csrf

        {{-- Basic Information --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-info-circle mr-2 text-tr-gold-ink"></i>ข้อมูลพื้นฐาน
            </h2>

            <div class="space-y-6">
                {{-- Keyword Name --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        Keyword Name <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" name="keyword" placeholder="เช่น refund, shipping, payment"
                        class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line @error('keyword') border-tr-danger @enderror"
                        value="{{ old('keyword') }}" required>
                    @error('keyword')
                        <p class="text-tr-danger text-sm mt-2"><i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}</p>
                    @enderror
                    <p class="text-tr-muted text-sm mt-2">ชื่อเฉพาะตัวที่ไม่ซ้ำกัน</p>
                </div>

                {{-- Description --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        คำอธิบาย
                    </label>
                    <textarea name="description" placeholder="คำอธิบายสำหรับ Keyword นี้"
                        class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line"
                        rows="2">{{ old('description') }}</textarea>
                    <p class="text-tr-muted text-sm mt-2">ไม่จำเป็น - ใช้เพื่อบันทึก</p>
                </div>

                {{-- Category --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        หมวดหมู่ <span class="text-tr-danger">*</span>
                    </label>
                    <select name="category" class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line @error('category') border-tr-danger @enderror" required>
                        <option value="">-- เลือกหมวดหมู่ --</option>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')
                        <p class="text-tr-danger text-sm mt-2"><i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}</p>
                    @enderror
                </div>

                {{-- Priority --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        Priority (1-100) <span class="text-tr-danger">*</span>
                    </label>
                    <div class="flex items-center gap-4">
                        <input type="range" name="priority" min="1" max="100" value="{{ old('priority', 50) }}"
                            class="flex-1 h-2 rounded-lg appearance-none cursor-pointer bg-tr-border"
                            oninput="document.getElementById('priorityValue').textContent = this.value">
                        <span class="text-lg font-bold text-tr-ink min-w-[50px] text-right" id="priorityValue">{{ old('priority', 50) }}</span>
                    </div>
                    <p class="text-tr-muted text-sm mt-2">ตัวเลขสูงกว่า = ตรวจสอบก่อน (1 = ต่ำสุด, 100 = สูงสุด)</p>
                </div>

                {{-- Active Status --}}
                <div>
                    <label class="flex items-center gap-3">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="w-5 h-5">
                        <span class="text-tr-ink font-semibold">เปิดใช้งาน Keyword นี้</span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Trigger Words --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-2">
                <i class="fas fa-tag mr-2 text-tr-gold-ink"></i>Trigger Words
            </h2>
            <p class="text-tr-muted mb-6">คำที่จะสร้างความตรงกับ Keyword นี้ (คั่นด้วยเครื่องหมายจุลภาค)</p>

            <textarea name="trigger_words" placeholder="refund, คืนเงิน, return, การคืนเงิน"
                class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line @error('trigger_words') border-tr-danger @enderror"
                rows="4" required>{{ old('trigger_words') }}</textarea>
            @error('trigger_words')
                <p class="text-tr-danger text-sm mt-2"><i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}</p>
            @enderror
            <p class="text-tr-muted text-sm mt-2">🔍 ใช้ทั้งภาษาอังกฤษและไทย เพื่อให้มีการจับคู่ที่ดีขึ้น</p>
        </div>

        {{-- Response Type Selection --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-reply mr-2 text-tr-info"></i>ประเภทคำตอบ
            </h2>

            <div class="space-y-4 mb-6">
                <label class="flex items-center p-4 border-2 border-tr-border rounded-lg cursor-pointer hover:bg-tr-sunken transition @if(old('response_type') === 'text' || !old('response_type')) border-tr-gold-line bg-tr-raised @endif">
                    <input type="radio" name="response_type" value="text" class="w-4 h-4" onchange="switchResponseType()" @checked(!old('response_type') || old('response_type') === 'text')>
                    <span class="ml-3">
                        <span class="text-lg font-bold text-tr-ink">📝 ข้อความธรรมชาติ</span>
                        <p class="text-tr-muted text-sm">ตอบด้วยข้อความธรรมชาติ</p>
                    </span>
                </label>

                <label class="flex items-center p-4 border-2 border-tr-border rounded-lg cursor-pointer hover:bg-tr-sunken transition @if(old('response_type') === 'quick_reply') border-tr-gold-line bg-tr-raised @endif">
                    <input type="radio" name="response_type" value="quick_reply" class="w-4 h-4" onchange="switchResponseType()">
                    <span class="ml-3">
                        <span class="text-lg font-bold text-tr-ink">⚡ Quick Reply</span>
                        <p class="text-tr-muted text-sm">ตอบพร้อมปุ่มตัวเลือก</p>
                    </span>
                </label>

                <label class="flex items-center p-4 border-2 border-tr-border rounded-lg cursor-pointer hover:bg-tr-sunken transition @if(old('response_type') === 'flex_message') border-tr-gold-line bg-tr-raised @endif">
                    <input type="radio" name="response_type" value="flex_message" class="w-4 h-4" onchange="switchResponseType()">
                    <span class="ml-3">
                        <span class="text-lg font-bold text-tr-ink">🎨 Flex Message</span>
                        <p class="text-tr-muted text-sm">ตอบด้วยการออกแบบ Rich Message</p>
                    </span>
                </label>
            </div>

            @error('response_type')
                <p class="text-tr-danger text-sm mt-2"><i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}</p>
            @enderror
        </div>

        {{-- Response Content (Dynamic) --}}
        <div id="responseContent" class="p-8 tr-card">
            {{-- Text/Quick Reply Response --}}
            <div id="textResponseSection" class="space-y-6">
                <h2 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-quote-left mr-2 text-tr-info"></i>ข้อความตอบกลับ
                </h2>

                <textarea name="response_text" placeholder="ตอบได้อย่างนี้..."
                    class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line"
                    rows="5">{{ old('response_text') }}</textarea>
                <p class="text-tr-muted text-sm">💡 ใช้ emojis และการจัดรูปแบบเพื่อให้ข้อความดูดีขึ้น</p>
            </div>

            {{-- Flex Message Response (Hidden) --}}
            <div id="flexResponseSection" class="hidden space-y-6">
                <h2 class="text-xl font-bold text-tr-ink">
                    <i class="fas fa-code mr-2 text-tr-info"></i>Flex Message JSON
                </h2>

                <textarea name="response_flex_json" placeholder='{"type":"bubble","body":{"type":"box","layout":"vertical","contents":[]}}'
                    class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line font-mono text-sm"
                    rows="10">{{ old('response_flex_json') }}</textarea>
                <p class="text-tr-muted text-sm">📖 <a href="https://developers.line.biz/en/docs/messaging-api/using-flex-messages/" target="_blank" class="text-tr-gold-ink hover:underline">ดู Flex Message Documentation</a></p>
            </div>
        </div>

        {{-- Additional Notes --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-sticky-note mr-2 text-tr-warning"></i>หมายเหตุเพิ่มเติม
            </h2>

            <textarea name="notes" placeholder="หมายเหตุสำหรับทีมหรือบันทึกการปรับแต่ง"
                class="w-full px-4 py-3 rounded-lg border border-tr-field focus:outline-none focus:ring-2 focus:ring-tr-gold-line"
                rows="3">{{ old('notes') }}</textarea>
        </div>

        {{-- Form Actions --}}
        <div class="flex gap-4">
            <button type="submit" class="flex-1 px-6 py-4 font-bold rounded-lg transition bg-tr-primary text-tr-on-primary">
                <i class="fas fa-save mr-2"></i>สร้าง Keyword
            </button>
            <a href="{{ route('admin.line-bot.keywords.index') }}" class="flex-1 px-6 py-4 text-tr-ink font-bold rounded-lg hover:bg-tr-sunken transition text-center bg-tr-sunken">
                <i class="fas fa-times mr-2"></i>ยกเลิก
            </a>
        </div>
    </form>
</div>

<script>
function switchResponseType() {
    const type = document.querySelector('input[name="response_type"]:checked').value;
    const textSection = document.getElementById('textResponseSection');
    const flexSection = document.getElementById('flexResponseSection');

    if (type === 'flex_message') {
        textSection.classList.add('hidden');
        flexSection.classList.remove('hidden');
    } else {
        textSection.classList.remove('hidden');
        flexSection.classList.add('hidden');
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', switchResponseType);
</script>
@endsection
