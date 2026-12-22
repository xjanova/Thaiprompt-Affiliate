@extends('layouts.admin-v3')

@section('title', 'จัดการผู้ใช้ที่เชื่อมต่อ LINE')

@section('content')
{{--
/**
 * หน้าจัดการผู้ใช้ที่เชื่อมต่อ LINE
 *
 * ฟีเจอร์:
 * - แสดงรายการผู้ใช้ที่เชื่อมต่อ LINE
 * - ค้นหาและฟิลเตอร์
 * - เลือกหลายรายการ (checkbox)
 * - ตัดการเชื่อมต่อ LINE (single/bulk)
 * - Export CSV
 */
--}}
<div x-data="lineConnectionsManager()" x-init="init()">
    {{-- Page Header --}}
    <div class="mb-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-6 h-6 text-tr-gold-ink" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .195-.095.378-.246.498l-3.18 2.323 3.18 2.323c.151.12.246.303.246.498 0 .346-.281.631-.63.631-.178 0-.347-.076-.463-.199l-3.477-2.538-3.477 2.538c-.116.123-.285.199-.463.199-.349 0-.63-.285-.63-.631 0-.195.095-.378.246-.498l3.18-2.323-3.18-2.323c-.151-.12-.246-.303-.246-.498 0-.346.281-.631.63-.631.178 0 .347.076.463.199l3.477 2.538 3.477-2.538c.116-.123.285-.199.463-.199M12 2C6.477 2 2 6.145 2 11.259c0 4.017 2.892 7.445 7.017 8.497l-.244 3.176c-.036.464.464.799.928.599l3.889-1.944c.131-.066.247-.159.336-.271C18.163 20.585 22 16.324 22 11.259 22 6.145 17.523 2 12 2"/>
                        </svg>
                    </div>
                    จัดการผู้ใช้ที่เชื่อมต่อ LINE
                </h1>
                <p class="mt-1 text-tr-muted">
                    ดูและจัดการผู้ใช้ที่เชื่อมต่อบัญชี LINE กับระบบ
                </p>
            </div>

            {{-- Export Button --}}
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.line-connections.export', request()->query()) }}"
                   class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg shadow transition bg-tr-success-fill">
                    <i class="fas fa-file-export mr-2"></i>
                    Export CSV
                </a>
            </div>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="rounded-xl shadow p-4 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-success-soft">
                    <i class="fas fa-link text-tr-success text-xl"></i>
                </div>
                <div>
                    <p class="text-sm text-tr-muted">เชื่อมต่อทั้งหมด</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['total_connected']) }}</p>
                </div>
            </div>
        </div>

        <div class="rounded-xl shadow p-4 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-info-soft">
                    <i class="fas fa-check-circle text-tr-info text-xl"></i>
                </div>
                <div>
                    <p class="text-sm text-tr-muted">Verified</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['verified']) }}</p>
                </div>
            </div>
        </div>

        <div class="rounded-xl shadow p-4 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-raised">
                    <i class="fas fa-calendar-day text-tr-gold-ink text-xl"></i>
                </div>
                <div>
                    <p class="text-sm text-tr-muted">วันนี้</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['today']) }}</p>
                </div>
            </div>
        </div>

        <div class="rounded-xl shadow p-4 border border-tr-border bg-tr-surface">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                    <i class="fas fa-calendar-week text-tr-warning text-xl"></i>
                </div>
                <div>
                    <p class="text-sm text-tr-muted">สัปดาห์นี้</p>
                    <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['this_week']) }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl shadow mb-6 border border-tr-border bg-tr-surface">
        <div class="p-4 border-b border-tr-border">
            <h2 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                <i class="fas fa-filter text-tr-muted"></i>
                ค้นหาและกรอง
            </h2>
        </div>
        <div class="p-4">
            <form method="GET" action="{{ route('admin.line-connections.index') }}" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                {{-- Search --}}
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-tr-ink mb-1">ค้นหา</label>
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="ชื่อ, อีเมล, LINE Display Name..."
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>

                {{-- Verified Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">สถานะ Verified</label>
                    <select name="verified"
                            class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="">ทั้งหมด</option>
                        <option value="1" {{ request('verified') === '1' ? 'selected' : '' }}>Verified</option>
                        <option value="0" {{ request('verified') === '0' ? 'selected' : '' }}>Not Verified</option>
                    </select>
                </div>

                {{-- Date From --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">วันที่เชื่อมต่อ (จาก)</label>
                    <input type="date"
                           name="date_from"
                           value="{{ request('date_from') }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>

                {{-- Date To --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-1">ถึงวันที่</label>
                    <input type="date"
                           name="date_to"
                           value="{{ request('date_to') }}"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>

                {{-- Actions --}}
                <div class="lg:col-span-5 flex items-center gap-3">
                    <button type="submit"
                            class="inline-flex items-center px-6 py-2 hover:opacity-90 text-white font-semibold rounded-lg shadow transition bg-tr-success-fill">
                        <i class="fas fa-search mr-2"></i>
                        ค้นหา
                    </button>
                    <a href="{{ route('admin.line-connections.index') }}"
                       class="inline-flex items-center px-6 py-2 hover:bg-tr-sunken text-tr-ink font-semibold rounded-lg transition bg-tr-sunken">
                        <i class="fas fa-times mr-2"></i>
                        ล้าง
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Bulk Actions (แสดงเมื่อเลือกรายการ) --}}
    <div x-show="selectedIds.length > 0"
         x-transition
         class="border border-tr-warning rounded-xl p-4 mb-6 bg-tr-warning-soft">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-3">
                <i class="fas fa-check-square text-tr-warning text-xl"></i>
                <span class="text-tr-warning font-semibold">
                    เลือก <span x-text="selectedIds.length"></span> รายการ
                </span>
            </div>
            <div class="flex items-center gap-3">
                <button type="button"
                        @click="bulkDisconnect()"
                        class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-semibold rounded-lg shadow transition bg-tr-danger-fill">
                    <i class="fas fa-unlink mr-2"></i>
                    ตัดการเชื่อมต่อที่เลือก
                </button>
                <button type="button"
                        @click="clearSelection()"
                        class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken text-tr-ink font-semibold rounded-lg transition bg-tr-sunken">
                    <i class="fas fa-times mr-2"></i>
                    ยกเลิกการเลือก
                </button>
            </div>
        </div>
    </div>

    {{-- Data Table --}}
    <div class="rounded-xl shadow overflow-hidden border border-tr-border bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-4 py-3 text-left">
                            <input type="checkbox"
                                   @change="toggleSelectAll($event)"
                                   :checked="isAllSelected"
                                   class="w-4 h-4 text-tr-success rounded border-tr-field focus:ring-tr-gold-line">
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">
                            ผู้ใช้
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">
                            LINE Account
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">
                            วันที่เชื่อมต่อ
                        </th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-tr-muted uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($users as $user)
                        <tr class="hover:bg-tr-sunken transition"
                            :class="{ 'bg-tr-success-soft': selectedIds.includes({{ $user->id }}) }">
                            <td class="px-4 py-3">
                                <input type="checkbox"
                                       value="{{ $user->id }}"
                                       @change="toggleSelect({{ $user->id }})"
                                       :checked="selectedIds.includes({{ $user->id }})"
                                       class="w-4 h-4 text-tr-success rounded border-tr-field focus:ring-tr-gold-line">
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $user->line_picture_url ?? 'https://ui-avatars.com/api/?name=' . urlencode(substr($user->name, 0, 1)) . '&background=10b981&color=fff' }}"
                                         alt="{{ $user->name }}"
                                         class="w-10 h-10 rounded-full object-cover"
                                         onerror="this.onerror=null; this.src='https://ui-avatars.com/api/?name={{ urlencode(substr($user->name, 0, 1)) }}&background=10b981&color=fff';">
                                    <div>
                                        <p class="font-semibold text-tr-ink">{{ $user->name }}</p>
                                        <p class="text-sm text-tr-muted">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div>
                                    <p class="font-medium text-tr-ink flex items-center gap-2">
                                        <svg class="w-4 h-4 text-tr-success" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .195-.095.378-.246.498l-3.18 2.323 3.18 2.323c.151.12.246.303.246.498 0 .346-.281.631-.63.631-.178 0-.347-.076-.463-.199l-3.477-2.538-3.477 2.538c-.116.123-.285.199-.463.199-.349 0-.63-.285-.63-.631 0-.195.095-.378.246-.498l3.18-2.323-3.18-2.323c-.151-.12-.246-.303-.246-.498 0-.346.281-.631.63-.631.178 0 .347.076.463.199l3.477 2.538 3.477-2.538c.116-.123.285-.199.463-.199M12 2C6.477 2 2 6.145 2 11.259c0 4.017 2.892 7.445 7.017 8.497l-.244 3.176c-.036.464.464.799.928.599l3.889-1.944c.131-.066.247-.159.336-.271C18.163 20.585 22 16.324 22 11.259 22 6.145 17.523 2 12 2"/>
                                        </svg>
                                        {{ $user->line_display_name ?? 'N/A' }}
                                    </p>
                                    <p class="text-xs text-tr-muted font-mono">{{ Str::limit($user->line_user_id, 20) }}</p>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if($user->line_verified)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                        <i class="fas fa-check-circle mr-1"></i>
                                        Verified
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                        <i class="fas fa-minus-circle mr-1"></i>
                                        Not Verified
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-tr-muted">
                                @if($user->line_linked_at)
                                    <div>
                                        <p>{{ $user->line_linked_at->format('d/m/Y') }}</p>
                                        <p class="text-xs text-tr-muted">{{ $user->line_linked_at->format('H:i') }}</p>
                                    </div>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button"
                                            @click="showUserDetail({{ $user->id }})"
                                            class="p-2 text-tr-info hover:bg-tr-info-soft rounded-lg transition"
                                            title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button type="button"
                                            @click="confirmDisconnect({{ $user->id }}, '{{ addslashes($user->name) }}')"
                                            class="p-2 text-tr-danger hover:bg-tr-danger-soft rounded-lg transition"
                                            title="ตัดการเชื่อมต่อ">
                                        <i class="fas fa-unlink"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center">
                                <div class="flex flex-col items-center">
                                    <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                        <i class="fas fa-users-slash text-tr-muted text-2xl"></i>
                                    </div>
                                    <p class="text-tr-muted font-medium">ไม่พบผู้ใช้ที่เชื่อมต่อ LINE</p>
                                    <p class="text-sm text-tr-muted">ลองปรับเงื่อนไขการค้นหา</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($users->hasPages())
            <div class="px-4 py-3 border-t border-tr-border">
                {{ $users->links('components.royal.pagination') }}
            </div>
        @endif
    </div>

    {{-- User Detail Modal --}}
    <div x-show="showDetailModal"
         x-transition
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div class="bg-black/50 fixed inset-0" @click="showDetailModal = false"></div>
            <div class="relative rounded-xl max-w-lg w-full mx-auto bg-tr-surface">
                <div class="p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-xl font-bold text-tr-ink">รายละเอียดผู้ใช้</h3>
                        <button @click="showDetailModal = false"
                                class="p-2 text-tr-muted hover:text-tr-ink rounded-lg transition">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div x-show="detailLoading" class="text-center py-8">
                        <i class="fas fa-spinner fa-spin text-3xl text-tr-success"></i>
                    </div>

                    <div x-show="!detailLoading && userDetail" class="space-y-4">
                        {{-- User Avatar & Name --}}
                        <div class="text-center">
                            <img :src="userDetail?.line_picture_url || 'https://ui-avatars.com/api/?name=U&background=10b981&color=fff'"
                                 class="w-20 h-20 rounded-full mx-auto mb-3 object-cover">
                            <h4 class="text-lg font-bold text-tr-ink" x-text="userDetail?.name"></h4>
                            <p class="text-tr-muted" x-text="userDetail?.email"></p>
                        </div>

                        {{-- Info Grid --}}
                        <div class="grid grid-cols-2 gap-4 pt-4 border-t border-tr-border">
                            <div>
                                <p class="text-sm text-tr-muted">LINE Display Name</p>
                                <p class="font-medium text-tr-ink" x-text="userDetail?.line_display_name || '-'"></p>
                            </div>
                            <div>
                                <p class="text-sm text-tr-muted">เบอร์โทร</p>
                                <p class="font-medium text-tr-ink" x-text="userDetail?.phone || '-'"></p>
                            </div>
                            <div>
                                <p class="text-sm text-tr-muted">Verified</p>
                                <p class="font-medium" :class="userDetail?.line_verified ? 'text-tr-success' : 'text-tr-muted'"
                                   x-text="userDetail?.line_verified ? 'Yes' : 'No'"></p>
                            </div>
                            <div>
                                <p class="text-sm text-tr-muted">วันที่เชื่อมต่อ</p>
                                <p class="font-medium text-tr-ink" x-text="userDetail?.line_linked_at || '-'"></p>
                            </div>
                            <div class="col-span-2">
                                <p class="text-sm text-tr-muted">LINE User ID</p>
                                <p class="font-mono text-sm text-tr-ink break-all" x-text="userDetail?.line_user_id"></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Confirm Disconnect Modal --}}
    <div x-show="showConfirmModal"
         x-transition
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div class="bg-black/50 fixed inset-0" @click="showConfirmModal = false"></div>
            <div class="relative rounded-xl max-w-md w-full mx-auto bg-tr-surface">
                <div class="p-6 text-center">
                    <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 bg-tr-danger-soft">
                        <i class="fas fa-unlink text-tr-danger text-2xl"></i>
                    </div>
                    <h3 class="text-xl font-bold text-tr-ink mb-2">ยืนยันการตัดการเชื่อมต่อ</h3>
                    <p class="text-tr-muted mb-6">
                        คุณต้องการตัดการเชื่อมต่อ LINE ของ
                        <span class="font-semibold text-tr-ink" x-text="confirmUserName"></span>
                        ใช่หรือไม่?
                    </p>
                    <div class="flex items-center justify-center gap-3">
                        <button @click="showConfirmModal = false"
                                class="px-6 py-2 hover:bg-tr-sunken text-tr-ink font-semibold rounded-lg transition bg-tr-sunken">
                            ยกเลิก
                        </button>
                        <button @click="executeDisconnect()"
                                :disabled="disconnecting"
                                class="px-6 py-2 hover:opacity-90 text-white font-semibold rounded-lg transition flex items-center gap-2 bg-tr-danger-fill">
                            <i class="fas fa-spinner fa-spin" x-show="disconnecting"></i>
                            <span x-text="disconnecting ? 'กำลังดำเนินการ...' : 'ตัดการเชื่อมต่อ'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
/**
 * Alpine.js Component สำหรับจัดการ LINE Connections
 */
function lineConnectionsManager() {
    return {
        // Selection
        selectedIds: [],
        allUserIds: @json($users->pluck('id')->toArray()),

        // Modals
        showDetailModal: false,
        showConfirmModal: false,
        detailLoading: false,
        disconnecting: false,

        // Data
        userDetail: null,
        confirmUserId: null,
        confirmUserName: '',

        // Computed
        get isAllSelected() {
            return this.allUserIds.length > 0 && this.selectedIds.length === this.allUserIds.length;
        },

        init() {
            // Initialize
        },

        /**
         * Toggle เลือก/ยกเลิกเลือก single item
         */
        toggleSelect(id) {
            const index = this.selectedIds.indexOf(id);
            if (index === -1) {
                this.selectedIds.push(id);
            } else {
                this.selectedIds.splice(index, 1);
            }
        },

        /**
         * Toggle เลือกทั้งหมด
         */
        toggleSelectAll(event) {
            if (event.target.checked) {
                this.selectedIds = [...this.allUserIds];
            } else {
                this.selectedIds = [];
            }
        },

        /**
         * ล้างการเลือก
         */
        clearSelection() {
            this.selectedIds = [];
        },

        /**
         * แสดง User Detail Modal
         */
        async showUserDetail(userId) {
            this.showDetailModal = true;
            this.detailLoading = true;
            this.userDetail = null;

            try {
                const response = await fetch(`/admin/line-membership-signup/connections/${userId}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    }
                });
                const data = await response.json();

                if (data.success) {
                    this.userDetail = data.user;
                }
            } catch (error) {
                console.error('Error fetching user detail:', error);
            } finally {
                this.detailLoading = false;
            }
        },

        /**
         * แสดง Confirm Modal สำหรับ disconnect
         */
        confirmDisconnect(userId, userName) {
            this.confirmUserId = userId;
            this.confirmUserName = userName;
            this.showConfirmModal = true;
        },

        /**
         * Execute disconnect single user
         */
        async executeDisconnect() {
            if (!this.confirmUserId || this.disconnecting) return;

            this.disconnecting = true;

            try {
                const response = await fetch(`/admin/line-membership-signup/connections/${this.confirmUserId}/disconnect`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                    }
                });
                const data = await response.json();

                if (data.success) {
                    // Reload page
                    window.location.reload();
                } else {
                    alert(data.message || 'เกิดข้อผิดพลาด');
                }
            } catch (error) {
                console.error('Error disconnecting:', error);
                alert('เกิดข้อผิดพลาดในการตัดการเชื่อมต่อ');
            } finally {
                this.disconnecting = false;
                this.showConfirmModal = false;
            }
        },

        /**
         * Bulk disconnect
         */
        async bulkDisconnect() {
            if (this.selectedIds.length === 0) return;

            if (!confirm(`คุณต้องการตัดการเชื่อมต่อ LINE ของ ${this.selectedIds.length} รายการใช่หรือไม่?`)) {
                return;
            }

            try {
                const response = await fetch('/admin/line-membership-signup/connections/bulk-disconnect', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ user_ids: this.selectedIds })
                });
                const data = await response.json();

                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert(data.message || 'เกิดข้อผิดพลาด');
                }
            } catch (error) {
                console.error('Error bulk disconnecting:', error);
                alert('เกิดข้อผิดพลาดในการตัดการเชื่อมต่อ');
            }
        }
    };
}
</script>
@endpush
@endsection
