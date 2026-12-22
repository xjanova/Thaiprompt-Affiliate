{{-- ติดตั้ง Rich Menu ไป LINE — คง Alpine richMenuDeploy() + AJAX preview/deploy/re-set/check เดิม --}}
@extends('layouts.admin-royal')

@section('title', 'ติดตั้ง Rich Menu')

@section('content')
<div x-data="richMenuDeploy()">
    <x-royal.page-header title="ติดตั้ง Rich Menu" icon="fa-cloud-arrow-up" sub="สร้างและ deploy Rich Menu ของบอทดูดวงบน LINE" />

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
            <x-royal.card title="Rich Menu ที่ใช้อยู่" icon="fa-thumbtack">
                @if($activeMenu)
                    <dl class="tr-dl">
                        <div><dt>สถานะ</dt><dd><x-royal.status value="active" /></dd></div>
                        <div><dt>Rich Menu ID</dt><dd class="tr-code">{{ $activeMenu->rich_menu_id }}</dd></div>
                        <div><dt>Deploy เมื่อ</dt><dd>{{ $activeMenu->created_at->format('d/m/Y H:i') }} น.</dd></div>
                        <div><dt>Deploy โดย</dt><dd>{{ $activeMenu->creator->name ?? 'System' }}</dd></div>
                    </dl>
                    @if($activeMenu->image_path)
                        <img src="{{ asset('storage/'.$activeMenu->image_path) }}" alt="Rich Menu ที่ใช้อยู่" class="w-full rounded-lg border border-tr-border mt-3">
                    @endif
                @else
                    <x-royal.empty title="ยังไม่มี Rich Menu ที่ active" text='กดปุ่ม "Deploy Rich Menu" เพื่อสร้างและ deploy Rich Menu ใหม่' />
                @endif
            </x-royal.card>

            <x-royal.card title="ตัวอย่างภาพใหม่" icon="fa-image" x-show="previewUrl" x-cloak>
                <img :src="previewUrl" alt="ตัวอย่าง Rich Menu" class="w-full rounded-lg border border-tr-border">
            </x-royal.card>

            @if($deployHistory->isNotEmpty())
                <section class="tr-card">
                    <div class="tr-card-h pb-3"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i><h2>ประวัติ Deploy</h2></div>
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead><tr><th>Rich Menu ID</th><th>สถานะ</th><th>วันที่ Deploy</th></tr></thead>
                            <tbody>
                                @foreach($deployHistory as $menu)
                                    <tr>
                                        <td data-label="Rich Menu ID"><span class="tr-code">{{ $menu->rich_menu_id }}</span></td>
                                        <td data-label="สถานะ"><x-royal.status :value="$menu->is_active ? 'active' : 'inactive'" :label="$menu->is_active ? 'ใช้อยู่' : 'เก่า'" /></td>
                                        <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $menu->created_at->format('d/m/Y') }}<span class="sub">{{ $menu->created_at->format('H:i') }} น.</span></span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <x-royal.card title="การทำงาน" icon="fa-rocket" class="min-w-0">
            <div class="space-y-3">
                <div>
                    <button type="button" class="tr-btn tr-btn-block" @click="previewRichMenu()" :disabled="loading">
                        <i class="fas" :class="previewLoading ? 'fa-spinner fa-spin' : 'fa-image'" aria-hidden="true"></i> Preview ภาพ
                    </button>
                    <p class="tr-help">สร้างภาพดูตัวอย่าง (ไม่ deploy)</p>
                </div>
                <form @submit.prevent="deployRichMenu()" data-confirm="ยืนยันการ Deploy Rich Menu?&#10;&#10;Rich Menu เดิมจะถูกแทนที่ด้วย Rich Menu ใหม่" data-confirm-ok="Deploy">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block" :disabled="loading">
                        <i class="fas" :class="deployLoading ? 'fa-spinner fa-spin' : 'fa-rocket'" aria-hidden="true"></i> Deploy Rich Menu
                    </button>
                    <p class="tr-help">สร้างใหม่ทั้งหมดแล้ว deploy ไป LINE</p>
                </form>
                @if($activeMenu)
                    <div>
                        <button type="button" class="tr-btn tr-btn-block" @click="reSetDefault()" :disabled="loading">
                            <i class="fas" :class="reSetLoading ? 'fa-spinner fa-spin' : 'fa-rotate'" aria-hidden="true"></i> Re-set Default
                        </button>
                        <p class="tr-help">ใช้เมื่อ Rich Menu ไม่ขึ้น ส่งคำสั่ง set default อีกครั้ง (ไม่สร้างภาพใหม่)</p>
                    </div>
                @endif
                <div>
                    <button type="button" class="tr-btn tr-btn-block" @click="checkLineStatus()" :disabled="loading">
                        <i class="fas" :class="checkLoading ? 'fa-spinner fa-spin' : 'fa-circle-check'" aria-hidden="true"></i> เช็คสถานะบน LINE
                    </button>
                    <p class="tr-help">ตรวจว่า default Rich Menu บน LINE ตรงกับ DB หรือไม่</p>
                </div>

                <div class="tr-alert is-success" x-show="successMessage" x-cloak><i class="fas fa-circle-check" aria-hidden="true"></i><div x-text="successMessage"></div></div>
                <div class="tr-alert is-danger" x-show="errorMessage" x-cloak><i class="fas fa-circle-xmark" aria-hidden="true"></i><div x-text="errorMessage"></div></div>

                <div x-show="lineStatus" x-cloak>
                    <hr class="tr-divider">
                    <p class="tr-label"><i class="fab fa-line text-tr-gold-ink" aria-hidden="true"></i> สถานะบน LINE Platform</p>
                    <dl class="tr-dl">
                        <div><dt>DB ↔ LINE</dt><dd :class="lineStatus?.is_matched ? 'text-tr-success' : 'text-tr-danger'" x-text="lineStatus?.is_matched ? 'ตรงกัน' : 'ไม่ตรงกัน'"></dd></div>
                        <div><dt>Default บน LINE</dt><dd class="tr-code" x-text="lineStatus?.line_default_rich_menu_id || '—'"></dd></div>
                        <div><dt>Active ใน DB</dt><dd class="tr-code" x-text="lineStatus?.db_active_rich_menu_id || '—'"></dd></div>
                        <div><dt>Rich Menu ทั้งหมดบน LINE</dt><dd class="tr-num" x-text="lineStatus?.total_rich_menus_on_line || 0"></dd></div>
                    </dl>
                </div>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script>
function richMenuDeploy() {
    return {
        loading: false,
        previewLoading: false,
        deployLoading: false,
        reSetLoading: false,
        checkLoading: false,
        previewUrl: null,
        successMessage: null,
        errorMessage: null,
        lineStatus: null,

        async previewRichMenu() {
            this.previewLoading = true;
            this.loading = true;
            this.successMessage = null;
            this.errorMessage = null;

            try {
                const response = await fetch('{{ route("admin.fortune.rich-menu.preview") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();

                if (data.success) {
                    this.previewUrl = data.preview_url;
                    this.successMessage = 'สร้างภาพ Preview สำเร็จ!';
                } else {
                    this.errorMessage = data.error || 'ไม่สามารถสร้าง Preview ได้';
                }
            } catch (e) {
                this.errorMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            } finally {
                this.previewLoading = false;
                this.loading = false;
            }
        },

        async reSetDefault() {
            this.reSetLoading = true;
            this.loading = true;
            this.successMessage = null;
            this.errorMessage = null;

            try {
                const response = await fetch('{{ route("admin.fortune.rich-menu.re-set-default") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();

                if (data.success) {
                    this.successMessage = data.message || 'Re-set default สำเร็จ!';
                } else {
                    this.errorMessage = data.error || 'Re-set default ไม่สำเร็จ';
                }
            } catch (e) {
                this.errorMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            } finally {
                this.reSetLoading = false;
                this.loading = false;
            }
        },

        async deployRichMenu() {

            this.deployLoading = true;
            this.loading = true;
            this.successMessage = null;
            this.errorMessage = null;

            try {
                const response = await fetch('{{ route("admin.fortune.rich-menu.deploy") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();

                if (data.success) {
                    this.successMessage = 'Deploy สำเร็จ! Rich Menu ID: ' + data.rich_menu_id;
                    setTimeout(() => window.location.reload(), 2000);
                } else {
                    this.errorMessage = data.error || 'Deploy ไม่สำเร็จ';
                }
            } catch (e) {
                this.errorMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            } finally {
                this.deployLoading = false;
                this.loading = false;
            }
        },

@if(Route::has('admin.fortune.rich-menu.check-line-status'))
        async checkLineStatus() {
            this.checkLoading = true;
            this.loading = true;
            this.successMessage = null;
            this.errorMessage = null;

            try {
                const response = await fetch('{{ route("admin.fortune.rich-menu.check-line-status") }}', {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();

                if (data.success) {
                    this.lineStatus = data;
                    this.successMessage = data.is_matched
                        ? 'Rich Menu บน LINE ตรงกับ DB'
                        : 'Rich Menu บน LINE ไม่ตรงกับ DB — ลอง Re-set Default';
                } else {
                    this.errorMessage = data.error || 'เช็คสถานะ LINE ไม่สำเร็จ';
                }
            } catch (e) {
                this.errorMessage = 'เกิดข้อผิดพลาด: ' + e.message;
            } finally {
                this.checkLoading = false;
                this.loading = false;
            }
        },
@endif
    };
}
</script>
@endpush
