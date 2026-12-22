@extends('layouts.admin-v3')

@section('title', isset($broadcast) ? 'แก้ไข Broadcast' : 'สร้าง Broadcast ใหม่')

@section('own-errors', '1')

@section('content')
<div class="container-fluid" x-data="{
    scheduleType: '{{ old('schedule_type', isset($broadcast) && $broadcast->scheduled_at ? 'scheduled' : 'now') }}',
    messageType: '{{ old('message_type', $broadcast->message_type ?? 'text') }}',
    targetType: '{{ old('target_type', $broadcast->target_type ?? 'all') }}'
}">
    {{-- Header --}}
    <div class="mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.line-bot.broadcast.index') }}"
               class="flex items-center justify-center w-10 h-10 rounded-xl text-tr-muted hover:text-tr-ink transition-all transform bg-tr-surface">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    @isset($broadcast)
                        📝 แก้ไข Broadcast
                    @else
                        ✨ สร้าง Broadcast ใหม่
                    @endisset
                </h1>
                <p class="text-sm text-tr-muted mt-1">ส่งข้อความไปยังผู้ใช้หลายคนพร้อมกัน</p>
            </div>
        </div>
    </div>

    {{-- Error Messages --}}
    @if($errors->any())
        <div class="mb-6 p-4 rounded-xl border-2 border-tr-danger bg-tr-danger-soft">
            <div class="flex items-start gap-3">
                <i class="fas fa-exclamation-circle text-tr-danger text-xl mt-0.5"></i>
                <div class="flex-1">
                    <h4 class="font-bold text-tr-danger mb-2">พบข้อผิดพลาด:</h4>
                    <ul class="list-disc list-inside text-sm text-tr-danger space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- Form --}}
    <form method="POST" action="{{ route('admin.line-bot.broadcast.store') }}">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Main Content --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Basic Information --}}
                <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
                    <div class="absolute inset-0 bg-[url('/images/patterns/topography.svg')] opacity-10"></div>
                    <div class="relative rounded-xl p-6 border border-white/20 bg-white/15">
                        <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-2">
                            <i class="fas fa-info-circle"></i>
                            ข้อมูลพื้นฐาน
                        </h3>

                        <div class="space-y-5">
                            {{-- Broadcast Name --}}
                            <div>
                                <label class="block text-sm font-semibold text-white mb-2">
                                    <i class="fas fa-tag mr-1"></i> ชื่อแคมเปญ *
                                </label>
                                <input type="text"
                                       name="name"
                                       value="{{ old('name', $broadcast->name ?? '') }}"
                                       required
                                       placeholder="เช่น: โปรโมชั่นพิเศษ, ข่าวสารใหม่"
                                       class="w-full px-4 py-3 rounded-xl text-tr-ink border-0 focus:ring-2 focus:ring-tr-gold-line placeholder-tr-muted bg-tr-surface">
                            </div>

                            {{-- Target Audience --}}
                            <div>
                                <label class="block text-sm font-semibold text-white mb-2">
                                    <i class="fas fa-users mr-1"></i> กลุ่มเป้าหมาย *
                                </label>
                                <select name="target_type"
                                        x-model="targetType"
                                        required
                                        class="w-full px-4 py-3 rounded-xl text-tr-ink border-0 focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    <option value="all">👥 ผู้ใช้ทั้งหมด</option>
                                    <option value="users">🧑 สมาชิกทั่วไป</option>
                                    <option value="sellers">🏪 ผู้ขายเท่านั้น</option>
                                    <option value="custom">🎯 กำหนดเอง</option>
                                </select>
                            </div>

                            {{-- Message Type --}}
                            <div>
                                <label class="block text-sm font-semibold text-white mb-2">
                                    <i class="fas fa-comment-alt mr-1"></i> ประเภทข้อความ *
                                </label>
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                    <button type="button"
                                            @click="messageType = 'text'"
                                            :class="messageType === 'text' ? 'text-tr-gold-ink scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                            class="px-4 py-3 rounded-xl font-semibold transition-all transform">
                                        💬 Text
                                    </button>
                                    <button type="button"
                                            @click="messageType = 'flex'"
                                            :class="messageType === 'flex' ? 'text-tr-gold-ink scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                            class="px-4 py-3 rounded-xl font-semibold transition-all transform">
                                        🎨 Flex
                                    </button>
                                    <button type="button"
                                            @click="messageType = 'image'"
                                            :class="messageType === 'image' ? 'text-tr-gold-ink scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                            class="px-4 py-3 rounded-xl font-semibold transition-all transform">
                                        🖼️ Image
                                    </button>
                                    <button type="button"
                                            @click="messageType = 'video'"
                                            :class="messageType === 'video' ? 'text-tr-gold-ink scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                            class="px-4 py-3 rounded-xl font-semibold transition-all transform">
                                        🎥 Video
                                    </button>
                                </div>
                                <input type="hidden" name="message_type" x-model="messageType">
                            </div>

                            {{-- Text Message Content --}}
                            <div x-show="messageType === 'text'" x-transition>
                                <label class="block text-sm font-semibold text-white mb-2">
                                    <i class="fas fa-edit mr-1"></i> เนื้อหาข้อความ *
                                </label>
                                <textarea name="content"
                                          rows="6"
                                          x-bind:required="messageType === 'text'"
                                          placeholder="พิมพ์ข้อความที่ต้องการส่ง... (รองรับ Emoji 😊)"
                                          class="w-full px-4 py-3 rounded-xl text-tr-ink border-0 focus:ring-2 focus:ring-tr-gold-line placeholder-tr-muted font-thai bg-tr-surface">{{ old('content', $broadcast->content ?? '') }}</textarea>
                                <p class="text-xs text-white/70 mt-1">
                                    <i class="fas fa-lightbulb mr-1"></i>
                                    คำแนะนำ: ใช้ข้อความสั้นๆ กระชับ และเพิ่ม emoji เพื่อดึงดูดความสนใจ
                                </p>
                            </div>

                            {{-- Flex Template Selection --}}
                            <div x-show="messageType === 'flex'" x-transition>
                                <label class="block text-sm font-semibold text-white mb-2">
                                    <i class="fas fa-palette mr-1"></i> เลือก Flex Template *
                                </label>
                                <select name="flex_template_id"
                                        x-bind:required="messageType === 'flex'"
                                        class="w-full px-4 py-3 rounded-xl text-tr-ink border-0 focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                                    <option value="">-- เลือก Template --</option>
                                    @foreach($flexTemplates ?? [] as $template)
                                        <option value="{{ $template->id }}" {{ old('flex_template_id', $broadcast->flex_template_id ?? '') == $template->id ? 'selected' : '' }}>
                                            {{ $template->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Scheduling --}}
                <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
                    <div class="absolute inset-0 bg-[url('/images/patterns/circuit-board.svg')] opacity-10"></div>
                    <div class="relative rounded-xl p-6 border border-white/20 bg-white/15">
                        <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-2">
                            <i class="fas fa-clock"></i>
                            📅 ตั้งเวลาส่ง
                        </h3>

                        {{-- Schedule Type Selection --}}
                        <div class="grid grid-cols-2 gap-4 mb-6">
                            <button type="button"
                                    @click="scheduleType = 'now'"
                                    :class="scheduleType === 'now' ? 'text-tr-info scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                    class="px-6 py-4 rounded-xl font-semibold transition-all transform">
                                <div class="text-3xl mb-2">🚀</div>
                                <div>ส่งทันที</div>
                                <div class="text-xs opacity-75 mt-1">ส่งเมื่อกด Submit</div>
                            </button>
                            <button type="button"
                                    @click="scheduleType = 'scheduled'"
                                    :class="scheduleType === 'scheduled' ? 'text-tr-info scale-105 bg-tr-surface' : 'text-white hover:bg-white/20 bg-white/15'"
                                    class="px-6 py-4 rounded-xl font-semibold transition-all transform">
                                <div class="text-3xl mb-2">⏰</div>
                                <div>ตั้งเวลา</div>
                                <div class="text-xs opacity-75 mt-1">กำหนดวัน-เวลาส่ง</div>
                            </button>
                        </div>

                        {{-- Datetime Picker --}}
                        <div x-show="scheduleType === 'scheduled'"
                             x-transition
                             class="rounded-xl p-5 border border-white/30 bg-white/15">
                            <label class="block text-sm font-semibold text-white mb-3">
                                <i class="fas fa-calendar-alt mr-1"></i> เลือกวันและเวลา
                            </label>
                            <input type="datetime-local"
                                   name="scheduled_at"
                                   value="{{ old('scheduled_at', isset($broadcast) && $broadcast->scheduled_at ? $broadcast->scheduled_at->format('Y-m-d\TH:i') : '') }}"
                                   min="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}"
                                   x-bind:required="scheduleType === 'scheduled'"
                                   class="w-full px-4 py-3 rounded-lg text-tr-ink border-0 focus:ring-2 focus:ring-tr-gold-line text-lg bg-tr-surface">
                            <p class="text-xs text-white/80 mt-2">
                                <i class="fas fa-info-circle mr-1"></i>
                                ระบบจะส่งข้อความอัตโนมัติในเวลาที่กำหนด
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sidebar: Tips & Stats --}}
            <div class="lg:col-span-1">
                <div class="sticky top-6 space-y-6">
                    {{-- Tips --}}
                    <div class="relative overflow-hidden rounded-xl p-6 bg-tr-navy">
                        <div class="absolute inset-0 bg-[url('/images/patterns/wiggle.svg')] opacity-10"></div>
                        <div class="relative">
                            <h3 class="font-bold text-white mb-4 flex items-center gap-2">
                                <i class="fas fa-lightbulb text-white/85 text-xl"></i>
                                เคล็ดลับ Broadcast
                            </h3>

                            <div class="space-y-3 text-sm">
                                <div class="rounded-xl p-4 border border-white/30 bg-white/15">
                                    <p class="font-semibold text-white mb-2">✨ Best Practices:</p>
                                    <ul class="text-xs text-white/90 space-y-1">
                                        <li class="flex items-start gap-2">
                                            <span class="text-white/85">•</span>
                                            <span>ใช้ข้อความสั้นๆ ได้ใจความ</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-white/85">•</span>
                                            <span>เพิ่ม emoji เพื่อดึงดูดสายตา</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-white/85">•</span>
                                            <span>ใส่ Call-to-Action ที่ชัดเจน</span>
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-white/85">•</span>
                                            <span>ทดสอบส่งก่อนส่งจริง</span>
                                        </li>
                                    </ul>
                                </div>

                                <div class="rounded-xl p-4 border border-white/30 bg-white/15">
                                    <p class="font-semibold text-white mb-2">⏰ เวลาที่เหมาะสม:</p>
                                    <p class="text-xs text-white/90">ส่งในช่วง 9:00 - 21:00 น. เพื่อ engagement ที่ดีกว่า</p>
                                </div>

                                <div class="rounded-xl p-4 border border-white/30 bg-white/15">
                                    <p class="font-semibold text-white mb-2">🎯 เลือกกลุ่มเป้าหมาย:</p>
                                    <p class="text-xs text-white/90">แบ่งกลุ่มผู้รับเพื่อส่งข้อความที่ตรงใจมากขึ้น</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Stats (if editing) --}}
                    @isset($broadcast)
                        <div class="relative overflow-hidden rounded-xl p-6 bg-tr-navy">
                            <h3 class="font-bold text-white mb-4">📊 สถิติ</h3>
                            <div class="space-y-3">
                                <div class="flex justify-between items-center text-white">
                                    <span class="text-sm">ผู้รับทั้งหมด:</span>
                                    <span class="font-bold text-lg">{{ number_format($broadcast->total_recipients) }}</span>
                                </div>
                                <div class="flex justify-between items-center text-white">
                                    <span class="text-sm">ส่งสำเร็จ:</span>
                                    <span class="font-bold text-lg text-white/85">{{ number_format($broadcast->sent_count) }}</span>
                                </div>
                                <div class="flex justify-between items-center text-white">
                                    <span class="text-sm">ล้มเหลว:</span>
                                    <span class="font-bold text-lg text-white/85">{{ number_format($broadcast->failed_count) }}</span>
                                </div>
                            </div>
                        </div>
                    @endisset
                </div>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="mt-8 sticky bottom-0 rounded-xl p-6 border-2 border-tr-gold-line bg-tr-surface">
            <div class="flex items-center justify-between">
                <a href="{{ route('admin.line-bot.broadcast.index') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 text-tr-muted hover:text-tr-ink transition">
                    <i class="fas fa-arrow-left"></i>
                    <span class="font-semibold">กลับ</span>
                </a>
                <div class="flex gap-3">
                    <button type="submit" name="action" value="draft"
                            class="px-8 py-3 rounded-xl transition-all font-bold transform bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-save mr-2"></i>
                        บันทึกแบบร่าง
                    </button>
                    <button type="submit" name="action" value="send"
                            class="px-8 py-3 rounded-xl transition-all font-bold transform animate-pulse-slow bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-paper-plane mr-2"></i>
                        <span x-text="scheduleType === 'now' ? 'ส่งทันที' : 'ตั้งเวลาส่ง'"></span>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
// เพิ่ม character counter (optional)
document.addEventListener('alpine:init', () => {
    // Future enhancements can go here
});
</script>
@endpush
@endsection
