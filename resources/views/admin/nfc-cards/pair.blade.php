@extends('layouts.admin-v3')

@section('title', 'จับคู่บัตร NFC กับผู้ใช้')

@section('own-errors', '1')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
           class="text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left text-xl"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-link text-tr-gold-ink"></i>
                จับคู่บัตร NFC กับผู้ใช้
            </h1>
            <p class="text-sm text-tr-muted mt-1">
                เชื่อมโยงบัตร <span class="font-mono font-semibold">{{ $nfcCard->card_number }}</span> กับผู้ใช้ในระบบ
            </p>
        </div>
    </div>

    {{-- Error Messages --}}
    @if($errors->any())
        <div class="border-l-4 border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft">
            <div class="flex items-start gap-3">
                <i class="fas fa-exclamation-circle text-xl mt-0.5"></i>
                <div class="flex-1">
                    <h3 class="font-semibold mb-2">พบข้อผิดพลาด:</h3>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Form --}}
        <div class="lg:col-span-2">
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <form action="{{ route('admin.nfc-cards.pair', $nfcCard) }}" method="POST" x-data="{
                    selectedUser: null,
                    searchQuery: '',
                    users: {{ $users->toJson() }},
                    get filteredUsers() {
                        if (!this.searchQuery) return this.users;
                        const query = this.searchQuery.toLowerCase();
                        return this.users.filter(user =>
                            user.name.toLowerCase().includes(query) ||
                            user.email.toLowerCase().includes(query) ||
                            (user.id + '').includes(query)
                        );
                    },
                    selectUser(user) {
                        this.selectedUser = user;
                    }
                }">
                    @csrf

                    <div class="p-6 space-y-6">
                        {{-- Search Box --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-search mr-1"></i>
                                ค้นหาผู้ใช้
                            </label>
                            <input type="text"
                                   x-model="searchQuery"
                                   placeholder="ค้นหาด้วย ชื่อ, อีเมล, หรือรหัสผู้ใช้..."
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        {{-- Selected User Display --}}
                        <div x-show="selectedUser" x-transition class="p-4 rounded-lg border border-tr-gold-line bg-tr-raised">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                        <span x-text="selectedUser ? selectedUser.name.substring(0, 2).toUpperCase() : ''"></span>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-tr-ink" x-text="selectedUser ? selectedUser.name : ''"></div>
                                        <div class="text-sm text-tr-muted" x-text="selectedUser ? selectedUser.email : ''"></div>
                                    </div>
                                </div>
                                <button type="button"
                                        @click="selectedUser = null"
                                        class="text-tr-danger hover:text-tr-danger">
                                    <i class="fas fa-times-circle"></i>
                                </button>
                            </div>
                            <input type="hidden" name="user_id" x-bind:value="selectedUser ? selectedUser.id : ''">
                        </div>

                        {{-- Users List --}}
                        <div class="border border-tr-border rounded-lg overflow-hidden max-h-96 overflow-y-auto">
                            <template x-for="user in filteredUsers" :key="user.id">
                                <div @click="selectUser(user)"
                                     :class="selectedUser && selectedUser.id === user.id ? 'border-l-4 border-tr-gold-line bg-tr-raised' : 'hover:bg-tr-sunken'"
                                     class="p-4 border-b border-tr-border cursor-pointer transition-colors">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-sm bg-tr-raised border border-tr-gold-line">
                                            <span x-text="user.name.substring(0, 2).toUpperCase()"></span>
                                        </div>
                                        <div class="flex-1">
                                            <div class="font-medium text-tr-ink" x-text="user.name"></div>
                                            <div class="text-sm text-tr-muted" x-text="user.email"></div>
                                        </div>
                                        <div class="text-xs text-tr-muted">
                                            ID: <span x-text="user.id"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            {{-- No Results --}}
                            <div x-show="filteredUsers.length === 0"
                                 class="p-12 text-center text-tr-muted">
                                <i class="fas fa-search text-4xl mb-3 text-tr-muted"></i>
                                <p>ไม่พบผู้ใช้ที่ตรงกับคำค้นหา</p>
                            </div>
                        </div>
                    </div>

                    {{-- Form Actions --}}
                    <div class="px-6 py-4 rounded-b-xl flex justify-between items-center gap-4 bg-tr-sunken">
                        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
                           class="px-6 py-3 border border-tr-border text-tr-ink rounded-lg font-semibold hover:bg-tr-sunken transition-colors flex items-center gap-2 bg-tr-surface">
                            <i class="fas fa-times"></i>
                            ยกเลิก
                        </a>

                        <button type="submit"
                                x-bind:disabled="!selectedUser"
                                class="px-8 py-3 rounded-lg font-semibold transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-link"></i>
                            จับคู่บัตร
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Card Info Sidebar --}}
        <div class="space-y-6">
            {{-- Card Preview --}}
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="font-semibold text-white/85 mb-4">บัตรที่จะจับคู่</h3>

                <div class="space-y-3">
                    <div>
                        <div class="text-xs text-white/85 mb-1">เลขบัตร</div>
                        <div class="font-mono font-bold text-lg">{{ $nfcCard->card_number }}</div>
                    </div>

                    @if($nfcCard->card_name)
                        <div>
                            <div class="text-xs text-white/85 mb-1">ชื่อบัตร</div>
                            <div class="font-semibold">{{ $nfcCard->card_name }}</div>
                        </div>
                    @endif

                    <div>
                        <div class="text-xs text-white/85 mb-1">ประเภท</div>
                        <div class="font-semibold">
                            @if($nfcCard->card_type === 'standard')
                                มาตรฐาน
                            @elseif($nfcCard->card_type === 'premium')
                                พรีเมียม
                            @elseif($nfcCard->card_type === 'vip')
                                วีไอพี
                            @endif
                        </div>
                    </div>

                    <div>
                        <div class="text-xs text-white/85 mb-1">ยอดเงินคงเหลือ</div>
                        <div class="text-2xl font-bold">฿{{ number_format($nfcCard->balance, 2) }}</div>
                    </div>
                </div>
            </div>

            {{-- Info Card --}}
            <div class="rounded-xl p-6 border border-tr-info bg-tr-info-soft">
                <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                    <i class="fas fa-lightbulb text-tr-warning"></i>
                    ข้อมูลการจับคู่
                </h3>
                <ul class="space-y-2 text-sm text-tr-ink">
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>เมื่อจับคู่แล้ว ผู้ใช้จะสามารถใช้บัตรนี้สำหรับทำธุรกรรมได้</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>บัตร 1 ใบสามารถจับคู่กับผู้ใช้ได้เพียง 1 คนเท่านั้น</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>สามารถยกเลิกการจับคู่และจับคู่ใหม่ได้ภายหลัง</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>ผู้ใช้จะได้รับการแจ้งเตือนเมื่อบัตรถูกจับคู่</span>
                    </li>
                </ul>
            </div>

            {{-- Statistics --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-users text-tr-info"></i>
                    สถิติผู้ใช้
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ผู้ใช้ทั้งหมด:</span>
                        <span class="font-bold text-tr-ink">{{ $users->count() }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-tr-muted">ผู้ใช้ที่ใช้งานอยู่:</span>
                        <span class="font-bold text-tr-success">
                            {{ $users->whereNull('blocked_at')->count() }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    /* Custom scrollbar for users list */
    .overflow-y-auto::-webkit-scrollbar {
        width: 8px;
    }

    .overflow-y-auto::-webkit-scrollbar-track {
        background: #f1f1f1;
    }

    .dark .overflow-y-auto::-webkit-scrollbar-track {
        background: #1f2937;
    }

    .overflow-y-auto::-webkit-scrollbar-thumb {
        background: #9ca3af;
        border-radius: 4px;
    }

    .overflow-y-auto::-webkit-scrollbar-thumb:hover {
        background: #6b7280;
    }
</style>
@endpush
