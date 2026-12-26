@extends('layouts.admin-royal')

@section('title', 'Cloudflare Cache Management')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="cacheManager()">
    <x-royal.page-header title="จัดการ Cache" icon="fa-trash" sub="ล้าง cache ของ Cloudflare" :back="route('admin.cloudflare.index')" />

    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-royal.card title="ล้าง Cache ทั้งหมด" icon="fa-trash">
            <div class="tr-alert is-danger mb-4">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                <div><strong>คำเตือน:</strong> การ purge cache ทั้งหมดจะทำให้ทุก request ต้องไปที่ origin server จนกว่าจะ cache ใหม่ อาจส่งผลต่อ performance ชั่วคราว</div>
            </div>
            <form @submit.prevent="purgeAll()" data-confirm="คุณต้องการล้าง cache ทั้งหมดใช่หรือไม่?" data-confirm-title="ล้าง Cache" data-confirm-ok="ล้างทั้งหมด" data-confirm-tone="danger">
                <button type="submit" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i><span x-text="loading ? 'กำลังดำเนินการ...' : 'ล้าง Cache ทั้งหมด'"></span></button>
            </form>
        </x-royal.card>

        <x-royal.card title="Quick Purge" icon="fa-bolt">
            <p class="text-sm text-tr-muted mb-4">ล้างตามกลุ่มไฟล์ที่ใช้บ่อย</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <button type="button" @click="quickPurge('/')" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn">หน้าแรก</button>
                <button type="button" @click="quickPurge('/css/', '/js/')" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn">CSS & JS</button>
                <button type="button" @click="quickPurge('/images/', '/icons/')" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn">Images</button>
                <button type="button" @click="quickPurge('/api/')" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn">API</button>
            </div>
        </x-royal.card>

        <x-royal.card title="ล้างตาม URL" icon="fa-link">
            <p class="text-sm text-tr-muted mb-2">สูงสุด 30 URLs ต่อครั้ง</p>
            <label class="tr-label">ใส่ URL บรรทัดละ 1 รายการ</label>
            <textarea x-model="urls"
                          rows="5"
                          class="tr-textarea font-mono"
                          placeholder="https://example.com/page1&#10;https://example.com/page2"></textarea>
            <div class="mt-3"><button type="button" @click="purgeUrls()" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }} || !urls.trim()" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i>ล้าง URL ที่ระบุ</button></div>
        </x-royal.card>

        <x-royal.card title="ล้างตาม Prefix" icon="fa-folder">
            <p class="text-sm text-tr-muted mb-2">ใช้ได้เฉพาะแพ็กเกจ Enterprise ของ Cloudflare เท่านั้น</p>
            <label class="tr-label">ใส่ prefix บรรทัดละ 1 รายการ</label>
            <textarea x-model="prefixes"
                          rows="5"
                          class="tr-textarea font-mono"
                          placeholder="https://example.com/api/&#10;https://example.com/images/"></textarea>
            <div class="mt-3"><button type="button" @click="purgePrefixes()" :disabled="loading || !{{ $isConfigured ? 'true' : 'false' }} || !prefixes.trim()" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i>ล้าง Prefix ที่ระบุ</button></div>
        </x-royal.card>
    </div>
</div>
@push('scripts')
<script>
function cacheManager() {
    return {
        loading: false,
        urls: '',
        prefixes: '',
        message: '',
        messageType: 'success',

        showMessage(msg, type = 'success') {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message: msg } }));
        },

        async purgeAll() {
            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.purge-all") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();
                this.showMessage(data.message || (data.success ? 'สำเร็จ' : 'เกิดข้อผิดพลาด'), data.success ? 'success' : 'error');
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async purgeUrls() {
            const urlList = this.urls.split('\n').map(u => u.trim()).filter(u => u);
            if (urlList.length === 0) return;

            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.purge-urls") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ urls: urlList })
                });
                const data = await response.json();
                this.showMessage(data.message || (data.success ? 'สำเร็จ' : 'เกิดข้อผิดพลาด'), data.success ? 'success' : 'error');
                if (data.success) this.urls = '';
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async purgePrefixes() {
            const prefixList = this.prefixes.split('\n').map(p => p.trim()).filter(p => p);
            if (prefixList.length === 0) return;

            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.purge-prefixes") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ prefixes: prefixList })
                });
                const data = await response.json();
                this.showMessage(data.message || (data.success ? 'สำเร็จ' : 'เกิดข้อผิดพลาด'), data.success ? 'success' : 'error');
                if (data.success) this.prefixes = '';
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async quickPurge(...paths) {
            const baseUrl = '{{ config("app.url") }}';
            const urls = paths.map(p => baseUrl + p);

            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.purge-urls") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ urls: urls })
                });
                const data = await response.json();
                this.showMessage(data.message || (data.success ? 'สำเร็จ' : 'เกิดข้อผิดพลาด'), data.success ? 'success' : 'error');
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        }
    }
}
</script>
@endpush
@endsection
