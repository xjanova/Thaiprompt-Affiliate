@extends('layouts.admin-v3')

@section('title', 'แก้ไขคำขวัญ')

@section('content')
<div class="" x-data="sloganForm()">
    <!-- Header Section -->
    <div class="p-6 mb-6 tr-card">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.slogans.index') }}"
                   class="p-2 rounded-lg text-tr-muted hover:bg-tr-sunken transition bg-tr-sunken">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>
                <div>
                    <h2 class="text-2xl font-bold text-tr-ink">
                        ✏️ แก้ไขคำขวัญ
                    </h2>
                    <p class="text-sm text-tr-muted mt-1">
                        แก้ไขเนื้อหาและการตั้งค่าคำขวัญ
                    </p>
                </div>
            </div>

            <!-- Delete Button -->
            <form action="{{ route('admin.slogans.destroy', $slogan) }}" method="POST" class="inline-block"
                  onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบคำขวัญนี้?');">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="px-4 py-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition flex items-center gap-2 bg-tr-danger-soft">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                    </svg>
                    ลบ
                </button>
            </form>
        </div>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="p-4 text-center tr-card">
            <p class="text-2xl font-bold text-tr-ink">{{ number_format($slogan->display_count) }}</p>
            <p class="text-xs text-tr-muted">แสดงแล้ว</p>
        </div>
        <div class="p-4 text-center tr-card">
            <p class="text-2xl font-bold text-tr-ink">{{ $slogan->priority }}/10</p>
            <p class="text-xs text-tr-muted">Priority</p>
        </div>
        <div class="p-4 text-center tr-card">
            <p class="text-2xl font-bold {{ $slogan->is_active ? 'text-tr-success' : 'text-tr-muted' }}">
                {{ $slogan->is_active ? 'เปิด' : 'ปิด' }}
            </p>
            <p class="text-xs text-tr-muted">สถานะ</p>
        </div>
    </div>

    <!-- Preview Card -->
    <div class="p-6 mb-6 tr-card">
        <h3 class="text-sm font-medium text-tr-muted mb-4">ตัวอย่างการแสดงผล</h3>
        <div class="rounded-xl p-6 border border-tr-gold-line bg-tr-raised">
            <div class="flex items-start gap-4">
                <span class="text-4xl" x-text="formData.icon">{{ $slogan->icon }}</span>
                <div class="flex-1">
                    <p class="text-lg text-tr-ink font-medium leading-relaxed"
                       x-text="formData.content || 'เนื้อหาคำขวัญจะแสดงที่นี่...'">
                    </p>
                    <p class="text-sm text-tr-muted mt-2"
                       x-show="formData.author"
                       x-text="'— ' + formData.author">
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Form -->
    <form action="{{ route('admin.slogans.update', $slogan) }}" method="POST" class="space-y-6">
        @csrf
        @method('PUT')

        <!-- Content -->
        <div class="p-6 tr-card">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">📝 เนื้อหาคำขวัญ</h3>

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        เนื้อหา <span class="text-tr-danger">*</span>
                    </label>
                    <textarea name="content" rows="3" required
                              x-model="formData.content"
                              placeholder="กรอกคำขวัญหรือคำคมที่ต้องการ..."
                              class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent resize-none bg-tr-surface"
                              >{{ old('content', $slogan->content) }}</textarea>
                    @error('content')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ผู้แต่ง/แหล่งที่มา
                    </label>
                    <input type="text" name="author" value="{{ old('author', $slogan->author) }}"
                           x-model="formData.author"
                           placeholder="ระบุผู้แต่งหรือแหล่งที่มา (ถ้ามี)"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                    @error('author')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Settings -->
        <div class="p-6 tr-card">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">⚙️ การตั้งค่า</h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Category -->
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        หมวดหมู่ <span class="text-tr-danger">*</span>
                    </label>
                    <select name="category" required
                            class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                        @foreach($categories as $key => $name)
                            <option value="{{ $key }}" {{ old('category', $slogan->category) == $key ? 'selected' : '' }}>
                                {{ $name }}
                            </option>
                        @endforeach
                    </select>
                    @error('category')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Priority -->
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ลำดับความสำคัญ <span class="text-tr-danger">*</span>
                    </label>
                    <div class="flex items-center gap-4">
                        <input type="range" name="priority" min="1" max="10" value="{{ old('priority', $slogan->priority) }}"
                               x-model="formData.priority"
                               class="flex-1 h-2 rounded-lg appearance-none cursor-pointer accent-tr-gold-ink bg-tr-sunken">
                        <span class="w-12 text-center text-lg font-bold text-tr-gold-ink"
                              x-text="formData.priority">{{ $slogan->priority }}</span>
                    </div>
                    <p class="text-xs text-tr-muted mt-1">
                        ยิ่งสูงยิ่งมีโอกาสแสดงมากขึ้น
                    </p>
                    @error('priority')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Icon -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ไอคอน <span class="text-tr-danger">*</span>
                    </label>
                    <div class="flex flex-wrap gap-2">
                        @foreach($icons as $icon)
                            <label class="cursor-pointer">
                                <input type="radio" name="icon" value="{{ $icon }}"
                                       x-model="formData.icon"
                                       {{ old('icon', $slogan->icon) == $icon ? 'checked' : '' }}
                                       class="hidden peer">
                                <span class="block w-12 h-12 text-2xl flex items-center justify-center rounded-lg border-2 border-tr-border peer-checked:border-tr-gold-line peer-checked:bg-tr-raised transition-all">
                                    {{ $icon }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('icon')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Is Active -->
                <div class="md:col-span-2">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1"
                               {{ old('is_active', $slogan->is_active) ? 'checked' : '' }}
                               class="w-5 h-5 rounded border-tr-field text-tr-gold-ink focus:ring-tr-gold-line">
                        <span class="text-sm font-medium text-tr-ink">
                            เปิดใช้งาน
                        </span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="flex items-center justify-end gap-4">
            <a href="{{ route('admin.slogans.index') }}"
               class="px-6 py-2 border border-tr-border text-tr-ink rounded-lg hover:bg-tr-sunken transition">
                ยกเลิก
            </a>
            <button type="submit"
                    class="px-6 py-2 rounded-lg transition-all duration-200 bg-tr-primary text-tr-on-primary">
                บันทึกการแก้ไข
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function sloganForm() {
    return {
        formData: {
            content: @json(old('content', $slogan->content)),
            author: @json(old('author', $slogan->author) ?? ''),
            icon: @json(old('icon', $slogan->icon)),
            priority: {{ old('priority', $slogan->priority) }},
        }
    }
}
</script>
@endpush
