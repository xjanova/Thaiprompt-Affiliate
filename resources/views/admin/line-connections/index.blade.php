@extends('layouts.admin-royal')

@section('title', 'จัดการผู้ใช้ที่เชื่อมต่อ LINE')

@section('content')
{{-- ค้นหา/กรอง · เลือกหลายรายการ · ดูรายละเอียด · ตัดการเชื่อมต่อ (เดี่ยว/กลุ่ม) · ส่งออก CSV --}}
<div class="space-y-4 md:space-y-5" x-data="lineConnectionsManager()">
    <x-royal.page-header title="ผู้ใช้ที่เชื่อมต่อ LINE" icon="fa-link" sub="ดูและจัดการผู้ใช้ที่เชื่อมต่อบัญชี LINE กับระบบ">
        <a href="{{ route('admin.line-connections.export', request()->query()) }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออก CSV</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="เชื่อมต่อทั้งหมด" :value="number_format($stats['total_connected'])" icon="fa-link" />
        <x-royal.kpi label="ยืนยันแล้ว" :value="number_format($stats['verified'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="เชื่อมต่อวันนี้" :value="number_format($stats['today'])" icon="fa-calendar-day" tone="info" />
        <x-royal.kpi label="เชื่อมต่อสัปดาห์นี้" :value="number_format($stats['this_week'])" icon="fa-calendar-week" tone="warning" />
    </div>

    <x-royal.card title="ค้นหาและกรอง" icon="fa-filter">
        <form method="GET" action="{{ route('admin.line-connections.index') }}" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto] gap-3 items-end">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" placeholder="ชื่อ, อีเมล, เบอร์โทร, ชื่อ LINE, LINE User ID" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-verified">สถานะการยืนยัน</label>
                <select id="f-verified" name="verified" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="1" @selected(request('verified') === '1')>ยืนยันแล้ว</option>
                    <option value="0" @selected(request('verified') === '0')>ยังไม่ยืนยัน</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-from">เชื่อมต่อตั้งแต่วันที่</label>
                <input id="f-from" type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-to">ถึงวันที่</label>
                <input id="f-to" type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <a href="{{ route('admin.line-connections.index') }}" class="tr-btn"><i class="fas fa-rotate-left" aria-hidden="true"></i> ล้าง</a>
            </div>
        </form>
    </x-royal.card>

    <section class="tr-card">
        @if($users->count())
            <label class="md:hidden flex items-center gap-3 px-4 py-3 border-b border-tr-border">
                <input type="checkbox" class="tr-check" :checked="isAllSelected" @change="toggleSelectAll($event.target.checked)"> เลือกทั้งหมดในหน้านี้
            </label>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" class="tr-check" aria-label="เลือกทั้งหมดในหน้านี้" :checked="isAllSelected" @change="toggleSelectAll($event.target.checked)"></th>
                            <th>ผู้ใช้</th><th>บัญชี LINE</th><th>สถานะ</th><th>วันที่เชื่อมต่อ</th><th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                            <tr>
                                <td><input type="checkbox" class="tr-check" value="{{ $user->id }}" x-model.number="selectedIds" aria-label="เลือก {{ $user->name }}"></td>
                                <td data-label="ผู้ใช้">
                                    <span class="flex items-center gap-3 min-w-0">
                                        @if($user->line_picture_url)
                                            <img src="{{ $user->line_picture_url }}" alt="" class="w-10 h-10 rounded-full object-cover shrink-0" referrerpolicy="no-referrer">
                                        @else
                                            <span class="w-10 h-10 rounded-full shrink-0 grid place-items-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink font-semibold" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                                        @endif
                                        <span class="min-w-0"><b class="block">{{ $user->name }}</b><span class="sub break-all">{{ $user->email }}</span></span>
                                    </span>
                                </td>
                                <td data-label="บัญชี LINE">
                                    <span><span class="whitespace-nowrap"><i class="fab fa-line text-tr-success" aria-hidden="true"></i> {{ $user->line_display_name ?? 'ไม่มีชื่อ' }}</span>
                                    <span class="sub tr-code">{{ Str::limit($user->line_user_id, 20) }}</span></span>
                                </td>
                                <td data-label="สถานะ">
                                    @if($user->line_verified)
                                        <x-royal.status value="verified" />
                                    @else
                                        <x-royal.status tone="neutral" icon="fa-circle-minus" label="ยังไม่ยืนยัน" />
                                    @endif
                                </td>
                                <td data-label="วันที่เชื่อมต่อ">{{ $user->line_linked_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="act">
                                    <button type="button" class="tr-btn tr-btn-sm" @click="showUserDetail({{ $user->id }})"><i class="fas fa-eye" aria-hidden="true"></i> รายละเอียด</button>
                                    <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" @click="confirmDisconnect({{ $user->id }}, @js($user->name))"><i class="fas fa-link-slash" aria-hidden="true"></i> ตัดการเชื่อมต่อ</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-link-slash" title="ไม่พบผู้ใช้ที่เชื่อมต่อ LINE" text="ลองปรับเงื่อนไขการค้นหา" />
        @endif
    </section>

    {{ $users->links('components.royal.pagination') }}

    {{-- แถบทำรายการหลายคน --}}
    <div class="tr-bulk" x-show="selectedIds.length > 0" x-cloak>
        <span class="flex-1 min-w-[160px]">เลือก <b x-text="selectedIds.length"></b> รายการ</span>
        <button type="button" class="tr-btn" style="background:transparent; color:#fff; border-color:#ffffff59;" @click="selectedIds = []">ล้าง</button>
        <button type="button" class="tr-btn tr-btn-danger" @click="openBulkConfirm()"><i class="fas fa-link-slash" aria-hidden="true"></i> ตัดการเชื่อมต่อที่เลือก</button>
    </div>

    {{-- รายละเอียดผู้ใช้ --}}
    <div class="tr-modal" x-show="showDetailModal" x-cloak x-transition.opacity @click.self="showDetailModal = false" @keydown.escape.window="showDetailModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="detail-title">
            <div class="tr-modal-h"><i class="fas fa-user" aria-hidden="true"></i><h2 id="detail-title">รายละเอียดผู้ใช้</h2></div>
            <div class="tr-modal-b">
                <div x-show="detailLoading" class="text-center py-6 text-tr-muted"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังโหลด</div>
                <p x-show="!detailLoading && detailError" x-text="detailError" class="text-tr-danger m-0"></p>
                <template x-if="!detailLoading && userDetail">
                    <div>
                        <p class="mt-0"><b x-text="userDetail.name"></b><br><span class="text-tr-muted break-all" x-text="userDetail.email"></span></p>
                        <dl class="tr-dl">
                            <div><dt>ชื่อใน LINE</dt><dd x-text="userDetail.line_display_name || '-'"></dd></div>
                            <div><dt>เบอร์โทร</dt><dd x-text="userDetail.phone || '-'"></dd></div>
                            <div><dt>การยืนยัน</dt><dd x-text="userDetail.line_verified ? 'ยืนยันแล้ว' : 'ยังไม่ยืนยัน'"></dd></div>
                            <div><dt>วันที่เชื่อมต่อ</dt><dd x-text="userDetail.line_linked_at || '-'"></dd></div>
                            <div><dt>LINE User ID</dt><dd class="tr-code break-all" x-text="userDetail.line_user_id"></dd></div>
                        </dl>
                    </div>
                </template>
            </div>
            <div class="tr-modal-f"><button type="button" class="tr-btn" @click="showDetailModal = false">ปิด</button></div>
        </div>
    </div>

    {{-- ยืนยันการตัดการเชื่อมต่อ --}}
    <div class="tr-modal" x-show="showConfirmModal" x-cloak x-transition.opacity @click.self="showConfirmModal = false" @keydown.escape.window="showConfirmModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="disc-title">
            <div class="tr-modal-h is-danger"><i class="fas fa-link-slash" aria-hidden="true"></i><h2 id="disc-title">ยืนยันการตัดการเชื่อมต่อ</h2></div>
            <div class="tr-modal-b"><p class="m-0" x-text="confirmText"></p></div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="showConfirmModal = false">ยกเลิก</button>
                <button type="button" class="tr-btn tr-btn-danger" @click="executeDisconnect()" :disabled="disconnecting">
                    <i class="fas" :class="disconnecting ? 'fa-spinner fa-spin' : 'fa-link-slash'" aria-hidden="true"></i>
                    <span x-text="disconnecting ? 'กำลังดำเนินการ...' : 'ตัดการเชื่อมต่อ'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function lineConnectionsManager() {
    // 0 = ตัวแทน id ไว้แทนค่าใน URL
    const showUrl = @js(route('admin.line-connections.show', 0));
    const disconnectUrl = @js(route('admin.line-connections.disconnect', 0));
    const bulkUrl = @js(route('admin.line-connections.bulk-disconnect'));
    const notify = (message, type = 'error') => window.dispatchEvent(new CustomEvent('notify', { detail: { message, type } }));
    const headers = () => ({
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        'X-Requested-With': 'XMLHttpRequest',
    });

    return {
        selectedIds: [],
        allUserIds: @js($users->pluck('id')->values()),
        showDetailModal: false,
        showConfirmModal: false,
        detailLoading: false,
        detailError: '',
        disconnecting: false,
        userDetail: null,
        confirmUserId: null,
        confirmText: '',

        get isAllSelected() {
            return this.allUserIds.length > 0 && this.selectedIds.length === this.allUserIds.length;
        },
        toggleSelectAll(on) {
            this.selectedIds = on ? [...this.allUserIds] : [];
        },

        async showUserDetail(userId) {
            this.showDetailModal = true;
            this.detailLoading = true;
            this.detailError = '';
            this.userDetail = null;
            try {
                const data = await (await fetch(showUrl.replace(/0$/, userId), { headers: headers() })).json();
                if (data.success) this.userDetail = data.user;
                else this.detailError = data.message || 'โหลดข้อมูลไม่สำเร็จ';
            } catch (e) {
                this.detailError = 'โหลดข้อมูลไม่สำเร็จ กรุณาลองใหม่';
            } finally {
                this.detailLoading = false;
            }
        },

        confirmDisconnect(userId, userName) {
            this.confirmUserId = userId;
            this.confirmText = `ต้องการตัดการเชื่อมต่อ LINE ของ ${userName} ใช่หรือไม่?`;
            this.showConfirmModal = true;
        },
        openBulkConfirm() {
            this.confirmUserId = null;
            this.confirmText = `ต้องการตัดการเชื่อมต่อ LINE ของ ${this.selectedIds.length} รายการใช่หรือไม่?`;
            this.showConfirmModal = true;
        },

        async executeDisconnect() {
            if (this.disconnecting) return;
            const bulk = this.confirmUserId === null;
            this.disconnecting = true;
            try {
                const res = await fetch(bulk ? bulkUrl : disconnectUrl.replace('/0/', `/${this.confirmUserId}/`), {
                    method: 'POST',
                    headers: headers(),
                    body: bulk ? JSON.stringify({ user_ids: this.selectedIds }) : null,
                });
                const data = await res.json();
                if (data.success) {
                    notify(data.message, 'success');
                    setTimeout(() => window.location.reload(), 900);
                    return;
                }
                notify(data.message || 'เกิดข้อผิดพลาด');
            } catch (e) {
                notify('เกิดข้อผิดพลาดในการตัดการเชื่อมต่อ');
            }
            this.disconnecting = false;
            this.showConfirmModal = false;
        },
    };
}
</script>
@endpush
