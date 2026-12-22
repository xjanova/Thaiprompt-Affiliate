{{--
    User Blocks Index - รายการการ Block ระหว่างผู้ใช้
    แสดงรายการการ Block ทั้งหมด
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการการ Block')

@section('content')
<div class="" x-data="blockManager()">
    <x-royal.page-header title="จัดการการ Block" icon="fa-user-slash" sub="รายการการ Block ระหว่างผู้ใช้และผู้ให้บริการ" :back="route('admin.anti-abuse.dashboard')" />

    {{-- Summary Stats (นับทั้งระบบ) --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
        @foreach($blockTypes as $type => $label)
            @php
                [$typeIcon, $typeTone] = [
                    'personal' => ['fa-user-group', 'info'],
                    'safety' => ['fa-shield-halved', 'danger'],
                    'system_auto' => ['fa-robot', 'warning'],
                    'admin' => ['fa-user-shield', 'gold'],
                ][$type] ?? ['fa-ban', 'gold'];
            @endphp
            <x-royal.kpi :label="$label" :value="number_format($typeCounts[$type] ?? 0)" :icon="$typeIcon" :tone="$typeTone"
                         :href="route('admin.anti-abuse.blocks', ['block_type' => $type])" />
        @endforeach
    </div>

    {{-- Filters --}}
    <div class="tr-card tr-card-body mb-5">
        <form method="GET" action="{{ route('admin.anti-abuse.blocks') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Block Type Filter --}}
            <div>
                <label class="tr-label">ประเภท Block</label>
                <select class="tr-select" name="block_type"
                       >
                    <option value="">ทั้งหมด</option>
                    @foreach($blockTypes as $type => $label)
                        <option value="{{ $type }}" {{ request('block_type') === $type ? 'selected' : '' }}>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Blocker Type Filter --}}
            <div>
                <label class="tr-label">ผู้ Block</label>
                <select class="tr-select" name="blocker_type"
                       >
                    <option value="">ทั้งหมด</option>
                    <option value="user" {{ request('blocker_type') === 'user' ? 'selected' : '' }}>ผู้ใช้</option>
                    <option value="provider" {{ request('blocker_type') === 'provider' ? 'selected' : '' }}>ผู้ให้บริการ</option>
                </select>
            </div>

            {{-- Status Filter --}}
            <div>
                <label class="tr-label">สถานะ</label>
                <select class="tr-select" name="status"
                       >
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>ยังมีผล</option>
                    <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>หมดอายุ</option>
                </select>
            </div>

            {{-- Search & Buttons --}}
            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search mr-2"></i>
                    ค้นหา
                </button>
                <a href="{{ route('admin.anti-abuse.blocks') }}"
                   class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <i class="fas fa-times"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Blocks Table --}}
    <div class="tr-card overflow-hidden">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>
                            ผู้ Block
                        </th>
                        <th>
                            <i class="fas fa-arrow-right"></i>
                        </th>
                        <th>
                            ผู้ถูก Block
                        </th>
                        <th>
                            ประเภท
                        </th>
                        <th>
                            เหตุผล
                        </th>
                        <th>
                            สถานะ
                        </th>
                        <th>
                            วันที่
                        </th>
                        <th class="act">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($blocks as $block)
                        <tr>
                            {{-- Blocker --}}
                            <td data-label="ผู้ Block">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        @if($block->blocker_type === 'user' && $block->blockerUser)
                                            {{-- ใช้ profile_picture_url ซึ่งเป็น accessor ที่ถูกต้องของ User model --}}
                                            <x-user-avatar :user="$block->blockerUser" size="md" :ring="false" />
                                        @elseif($block->blocker_type === 'provider' && $block->blockerProvider)
                                            <img class="h-10 w-10 rounded-full object-cover"
                                                 src="{{ $block->blockerProvider->logo_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($block->blockerProvider->name ?? 'P') }}"
                                                 alt="{{ $block->blockerProvider->name ?? 'Provider' }}">
                                        @else
                                            <div class="h-10 w-10 rounded-full flex items-center justify-center bg-tr-border">
                                                <i class="fas fa-user text-tr-muted"></i>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="ml-3">
                                        <div class="text-sm font-medium text-tr-ink">
                                            @if($block->blocker_type === 'user' && $block->blockerUser)
                                                {{ $block->blockerUser->name }}
                                            @elseif($block->blocker_type === 'provider' && $block->blockerProvider)
                                                {{ $block->blockerProvider->name ?? 'Provider #' . $block->blocker_provider_id }}
                                            @else
                                                ไม่พบข้อมูล
                                            @endif
                                        </div>
                                        <span class="text-xs text-tr-muted">
                                            {{ $block->blocker_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Arrow --}}
                            <td>
                                <i class="fas fa-arrow-right-long text-tr-danger"></i>
                            </td>

                            {{-- Blocked --}}
                            <td data-label="ผู้ถูก Block">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        @if($block->blocked_type === 'user' && $block->blockedUser)
                                            {{-- ใช้ profile_picture_url ซึ่งเป็น accessor ที่ถูกต้องของ User model --}}
                                            <x-user-avatar :user="$block->blockedUser" size="md" :ring="false" />
                                        @elseif($block->blocked_type === 'provider' && $block->blockedProvider)
                                            <img class="h-10 w-10 rounded-full object-cover"
                                                 src="{{ $block->blockedProvider->logo_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($block->blockedProvider->name ?? 'P') }}"
                                                 alt="{{ $block->blockedProvider->name ?? 'Provider' }}">
                                        @else
                                            <div class="h-10 w-10 rounded-full flex items-center justify-center bg-tr-border">
                                                <i class="fas fa-user text-tr-muted"></i>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="ml-3">
                                        <div class="text-sm font-medium text-tr-ink">
                                            @if($block->blocked_type === 'user' && $block->blockedUser)
                                                {{ $block->blockedUser->name }}
                                            @elseif($block->blocked_type === 'provider' && $block->blockedProvider)
                                                {{ $block->blockedProvider->name ?? 'Provider #' . $block->blocked_provider_id }}
                                            @else
                                                ไม่พบข้อมูล
                                            @endif
                                        </div>
                                        <span class="text-xs text-tr-muted">
                                            {{ $block->blocked_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Block Type --}}
                            <td data-label="ประเภท">
                                @php
                                    $typeConfig = [
                                        'personal' => ['class' => 'text-tr-info bg-tr-info-soft', 'icon' => 'fa-user-friends'],
                                        'safety' => ['class' => 'text-tr-danger bg-tr-danger-soft', 'icon' => 'fa-shield-alt'],
                                        'system_auto' => ['class' => 'text-tr-warning bg-tr-warning-soft', 'icon' => 'fa-robot'],
                                        'admin' => ['class' => 'text-tr-gold-ink bg-tr-raised', 'icon' => 'fa-user-shield'],
                                    ];
                                    $config = $typeConfig[$block->block_type] ?? ['class' => 'text-tr-ink bg-tr-sunken', 'icon' => 'fa-ban'];
                                @endphp
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium {{ $config['class'] }}">
                                    <i class="fas {{ $config['icon'] }} mr-1"></i>
                                    {{ $blockTypes[$block->block_type] ?? $block->block_type }}
                                </span>
                            </td>

                            {{-- Reason --}}
                            <td data-label="เหตุผล">
                                @if($block->reason)
                                    <p class="text-sm text-tr-ink max-w-xs truncate" title="{{ $block->reason }}">
                                        {{ Str::limit($block->reason, 40) }}
                                    </p>
                                @else
                                    <span class="text-sm text-tr-muted">-</span>
                                @endif
                            </td>

                            {{-- Status --}}
                            <td data-label="สถานะ">
                                @if($block->isActive())
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium text-tr-danger bg-tr-danger-soft">
                                        <i class="fas fa-ban mr-1"></i>
                                        ยังมีผล
                                    </span>
                                    @if($block->expires_at)
                                        <p class="text-xs text-tr-muted mt-1">
                                            หมดอายุ {{ $block->expires_at->format('d/m/Y') }}
                                        </p>
                                    @endif
                                @else
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                        <i class="fas fa-clock mr-1"></i>
                                        หมดอายุแล้ว
                                    </span>
                                @endif
                            </td>

                            {{-- Date --}}
                            <td data-label="วันที่">
                                <div class="text-sm text-tr-ink">
                                    {{ $block->created_at->format('d/m/Y') }}
                                </div>
                                <div class="text-xs text-tr-muted">
                                    {{ $block->created_at->format('H:i') }}
                                </div>
                            </td>

                            {{-- Actions --}}
                            <td class="act">
                                <div class="flex items-center justify-end space-x-2">
                                    {{-- View Details --}}
                                    <button @click="showBlockDetail({{ json_encode([
                                        'blocker_type' => $block->blocker_type,
                                        'blocker_name' => $block->blocker_type === 'user' ? ($block->blockerUser->name ?? 'N/A') : ($block->blockerProvider->name ?? 'N/A'),
                                        'blocked_type' => $block->blocked_type,
                                        'blocked_name' => $block->blocked_type === 'user' ? ($block->blockedUser->name ?? 'N/A') : ($block->blockedProvider->name ?? 'N/A'),
                                        'block_type' => $blockTypes[$block->block_type] ?? $block->block_type,
                                        'reason' => $block->reason,
                                        'expires_at' => $block->expires_at ? $block->expires_at->format('d/m/Y H:i') : 'ถาวร',
                                        'created_at' => $block->created_at->format('d/m/Y H:i'),
                                    ]) }})"
                                            class="text-tr-muted hover:text-tr-ink"
                                            title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </button>

                                    @if($block->isActive())
                                        {{-- Unblock --}}
                                        <form action="{{ route('admin.anti-abuse.blocks.remove', $block) }}" method="POST" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="text-tr-success hover:text-tr-success"
                                                    title="ยกเลิก Block"
                                                    data-confirm="ยืนยันการยกเลิก Block นี้?">
                                                <i class="fas fa-unlock"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="full">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-user-friends text-4xl text-tr-muted mb-4"></i>
                                    <p class="text-tr-muted">ไม่พบรายการ Block</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($blocks->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $blocks->appends(request()->query())->links('components.royal.pagination') }}
            </div>
        @endif
    </div>

    {{-- Detail Modal --}}
    <div x-show="showDetailModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="detail-modal-title"
         role="dialog"
         aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="showDetailModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-black/50 transition-opacity"
                 @click="showDetailModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div x-show="showDetailModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-lg text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">
                <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4 bg-tr-surface">
                    <h3 class="text-lg leading-6 font-medium text-tr-ink mb-6">
                        <i class="fas fa-user-slash text-tr-gold-ink mr-2"></i>
                        รายละเอียดการ Block
                    </h3>

                    <div class="space-y-6">
                        {{-- Visual Block Representation --}}
                        <div class="flex items-center justify-center space-x-4 p-4 rounded-lg bg-tr-sunken">
                            <div class="text-center">
                                <div class="h-16 w-16 rounded-full flex items-center justify-center mx-auto mb-2 bg-tr-info-soft">
                                    <i class="fas fa-user text-2xl text-tr-info"></i>
                                </div>
                                <p class="text-sm font-medium text-tr-ink" x-text="blockDetail.blocker_name"></p>
                                <p class="text-xs text-tr-muted" x-text="blockDetail.blocker_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ'"></p>
                            </div>
                            <div class="flex flex-col items-center">
                                <i class="fas fa-ban text-3xl text-tr-danger mb-1"></i>
                                <span class="text-xs text-tr-danger font-medium">BLOCK</span>
                            </div>
                            <div class="text-center">
                                <div class="h-16 w-16 rounded-full flex items-center justify-center mx-auto mb-2 bg-tr-danger-soft">
                                    <i class="fas fa-user text-2xl text-tr-danger"></i>
                                </div>
                                <p class="text-sm font-medium text-tr-ink" x-text="blockDetail.blocked_name"></p>
                                <p class="text-xs text-tr-muted" x-text="blockDetail.blocked_type === 'user' ? 'ผู้ใช้' : 'ผู้ให้บริการ'"></p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="text-xs text-tr-muted">ประเภท Block</label>
                                <p class="font-medium text-tr-ink" x-text="blockDetail.block_type"></p>
                            </div>
                            <div>
                                <label class="text-xs text-tr-muted">หมดอายุ</label>
                                <p class="font-medium text-tr-ink" x-text="blockDetail.expires_at"></p>
                            </div>
                        </div>

                        <div x-show="blockDetail.reason">
                            <label class="text-xs text-tr-muted">เหตุผล</label>
                            <p class="text-sm text-tr-ink" x-text="blockDetail.reason"></p>
                        </div>

                        <div>
                            <label class="text-xs text-tr-muted">Block เมื่อ</label>
                            <p class="text-sm text-tr-ink" x-text="blockDetail.created_at"></p>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse bg-tr-sunken">
                    <button type="button"
                            @click="showDetailModal = false"
                            class="w-full inline-flex justify-center rounded-md border border-tr-border shadow-sm px-4 py-2 text-base font-medium text-tr-ink hover:bg-tr-sunken focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-tr-gold-line sm:w-auto sm:text-sm bg-tr-surface">
                        ปิด
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function blockManager() {
    return {
        showDetailModal: false,
        blockDetail: {},

        showBlockDetail(data) {
            this.blockDetail = data;
            this.showDetailModal = true;
        }
    }
}
</script>
@endpush
@endsection
