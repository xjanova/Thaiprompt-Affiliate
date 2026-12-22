@extends('layouts.admin-royal')

@section('title', 'จัดการไอคอน')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="iconManager()">
    <x-royal.page-header title="จัดการไอคอน" icon="fa-icons" sub="ไอคอนของระบบและไอคอนที่อัปโหลดเอง">
        <input type="text" x-model="customName" placeholder="ชื่อไอคอน (ไม่บังคับ)" maxlength="100" class="tr-input" style="width:14rem" aria-label="ชื่อไอคอน">
        <button type="button" @click="$refs.uploadFile.click()" :disabled="uploading" class="tr-btn tr-btn-primary"><i class="fas fa-upload" aria-hidden="true"></i><span x-text="uploading ? 'กำลังอัปโหลด...' : 'อัปโหลดไอคอน'">อัปโหลดไอคอน</span></button>
    </x-royal.page-header>

    <nav class="tr-tabs" aria-label="หมวดไอคอน">
        @foreach($categories as $key => $label)
            <a href="{{ route('admin.icons.index', ['category' => $key]) }}" class="tr-tab {{ $category === $key ? 'is-active' : '' }}" @if($category === $key) aria-current="page" @endif>
                {{ ['system' => 'ระบบ', 'theme' => 'ธีม', 'custom' => 'อัปโหลดเอง', 'social' => 'โซเชียล', 'flags' => 'ธงชาติ'][$key] ?? $label }}
                <span class="text-tr-muted text-xs">({{ count(\App\Helpers\IconHelper::list($key)) }})</span>
            </a>
        @endforeach
    </nav>

    <div class="tr-card p-4">
        @if(empty($icons))
            <x-royal.empty icon="fa-image" title="ยังไม่มีไอคอนในหมวดนี้" text="กดอัปโหลดไอคอนเพื่อเริ่มใช้งาน" />
        @else
            <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-12 gap-3">
                @foreach($icons as $icon)
                    <div class="border border-tr-border rounded-lg p-3 bg-tr-sunken min-w-0">
                        <div class="aspect-square flex items-center justify-center mb-2">
                            @if($icon['extension'] === 'svg')
                                <x-icon :name="$icon['name']" :category="$category" type="inline" size="2xl" />
                            @else
                                <img src="{{ $icon['url'] }}" alt="{{ $icon['name'] }}" class="max-w-full max-h-full object-contain">
                            @endif
                        </div>
                        <div class="text-xs text-center text-tr-ink font-medium truncate" title="{{ $icon['name'] }}">{{ $icon['name'] }}</div>
                        <div class="text-center text-xs text-tr-muted">{{ strtoupper($icon['extension']) }}</div>
                        <div class="flex justify-center gap-1 mt-2">
                            <button type="button" @click="copyUrl(@js($icon['url']))" class="tr-btn" title="คัดลอก URL" aria-label="คัดลอก URL"><i class="fas fa-copy" aria-hidden="true"></i></button>
                            @if($category === 'custom' || auth()->user()->hasRole('super-admin'))
                                <form data-confirm="ลบไอคอน {{ $icon['filename'] }} ? หน้าที่ใช้ไอคอนนี้จะไม่แสดงรูป" data-confirm-tone="danger" data-confirm-ok="ลบ" @submit.prevent="deleteIcon(@js($icon['filename']))">
                                    <button type="submit" class="tr-btn text-tr-danger" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <x-royal.card title="วิธีใช้ไอคอน" icon="fa-circle-info">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 text-sm text-tr-ink">
            <div class="min-w-0">
                <p class="font-semibold mb-1">ใน Blade</p>
                <pre class="p-2 rounded-lg text-xs bg-tr-sunken whitespace-pre-wrap break-all"><code>&lt;x-icon name="icon-name" category="system" size="md" /&gt;</code></pre>
            </div>
            <div class="min-w-0">
                <p class="font-semibold mb-1">ใช้ Helper</p>
                <pre class="p-2 rounded-lg text-xs bg-tr-sunken whitespace-pre-wrap break-all"><code>&lt;img src="@{{ App\Helpers\IconHelper::url('icon-name', 'system') }}" /&gt;</code></pre>
            </div>
            <div class="min-w-0">
                <p class="font-semibold mb-1">SVG แบบ inline</p>
                <pre class="p-2 rounded-lg text-xs bg-tr-sunken whitespace-pre-wrap break-all"><code>@{!! App\Helpers\IconHelper::inline('icon-name', 'system') !!}</code></pre>
            </div>
        </div>
        <p class="text-sm text-tr-muted mt-3">รองรับ SVG, PNG, JPG, WebP ขนาดไม่เกิน 2MB</p>
    </x-royal.card>

    <input type="file" x-ref="uploadFile" @change="uploadIcon($event)" accept=".svg,.png,.jpg,.jpeg,.webp" class="hidden">
</div>

@push('scripts')
<script>
function iconManager() {
    const notify = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    return {
        customName: '',
        uploading: false,

        uploadIcon(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('icon', file);
            formData.append('category', @js($category));
            if (this.customName) formData.append('name', this.customName);

            this.uploading = true;
            fetch('/admin/icons/upload', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) window.location.reload();
                else notify('error', data.message || 'อัปโหลดไอคอนไม่สำเร็จ');
            })
            .catch(() => notify('error', 'เกิดข้อผิดพลาด กรุณาลองใหม่'))
            .finally(() => { this.uploading = false; });

            event.target.value = '';
        },

        copyUrl(url) {
            navigator.clipboard.writeText(url)
                .then(() => notify('success', 'คัดลอก URL แล้ว'))
                .catch(() => notify('error', 'คัดลอกไม่สำเร็จ'));
        },

        deleteIcon(filename) {
            fetch('/admin/icons', {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ name: filename, category: @js($category) })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) window.location.reload();
                else notify('error', data.message || 'ลบไอคอนไม่สำเร็จ');
            })
            .catch(() => notify('error', 'เกิดข้อผิดพลาด กรุณาลองใหม่'));
        }
    }
}
</script>
@endpush
@endsection
