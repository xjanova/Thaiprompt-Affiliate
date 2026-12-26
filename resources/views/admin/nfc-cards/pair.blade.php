@extends('layouts.admin-royal')

@section('title', 'จับคู่บัตร NFC')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จับคู่บัตร NFC" icon="fa-link" :sub="'เชื่อมโยงบัตร '.$nfcCard->card_number.' กับผู้ใช้ในระบบ'" :back="route('admin.nfc-cards.show', $nfcCard)" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <form action="{{ route('admin.nfc-cards.pair', $nfcCard) }}" method="POST" class="xl:col-span-2" x-data="{
            selectedUser: null,
            searchQuery: '',
            users: {{ $users->map->only(['id', 'name', 'email'])->values()->toJson() }},
            get filteredUsers() {
                const q = this.searchQuery.toLowerCase();
                if (!q) return this.users;
                return this.users.filter(u => (u.name || '').toLowerCase().includes(q) || (u.email || '').toLowerCase().includes(q) || String(u.id).includes(q));
            },
        }">
            @csrf
            <x-royal.card title="เลือกผู้ใช้" icon="fa-user">
                <div class="space-y-3">
                    <input type="text" x-model="searchQuery" @keydown.enter.prevent placeholder="ค้นหาด้วย ชื่อ, อีเมล, หรือรหัสผู้ใช้..." class="tr-input" aria-label="ค้นหาผู้ใช้">
                    <input type="hidden" name="user_id" :value="selectedUser ? selectedUser.id : ''">
                    <div x-show="selectedUser" x-cloak class="flex items-center justify-between gap-3 rounded-xl border border-tr-gold-line bg-tr-raised p-3">
                        <span class="min-w-0"><b class="block truncate" x-text="selectedUser?.name"></b><span class="tr-hint block truncate" x-text="selectedUser?.email"></span></span>
                        <button type="button" class="tr-btn tr-btn-sm" @click="selectedUser = null" aria-label="ยกเลิกการเลือก" title="ยกเลิกการเลือก"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <div class="border border-tr-border rounded-xl max-h-96 overflow-y-auto">
                        <template x-for="user in filteredUsers" :key="user.id">
                            <button type="button" @click="selectedUser = user" :aria-pressed="selectedUser?.id === user.id"
                                    class="flex w-full items-center justify-between gap-3 text-left p-3 border-b border-tr-border hover:bg-tr-sunken" :class="selectedUser?.id === user.id && 'bg-tr-raised'">
                                <span class="min-w-0"><b class="block truncate" x-text="user.name"></b><span class="tr-hint block truncate" x-text="user.email"></span></span>
                                <span class="tr-hint flex-none" x-text="'ID: ' + user.id"></span>
                            </button>
                        </template>
                        <div x-show="filteredUsers.length === 0" x-cloak><x-royal.empty icon="fa-magnifying-glass" title="ไม่พบผู้ใช้ที่ตรงกับคำค้นหา" /></div>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}" class="tr-btn">ยกเลิก</a>
                        <button type="submit" :disabled="!selectedUser" class="tr-btn tr-btn-primary"><i class="fas fa-link" aria-hidden="true"></i> จับคู่บัตร</button>
                    </div>
                </div>
            </x-royal.card>
        </form>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="บัตรที่จะจับคู่" icon="fa-credit-card">
                <dl class="tr-dl">
                    <div><dt>เลขบัตร</dt><dd><span class="tr-code">{{ $nfcCard->card_number }}</span></dd></div>
                    @if($nfcCard->card_name)<div><dt>ชื่อบัตร</dt><dd>{{ $nfcCard->card_name }}</dd></div>@endif
                    <div><dt>ประเภท</dt><dd>{{ ['standard' => 'มาตรฐาน', 'premium' => 'พรีเมียม', 'vip' => 'วีไอพี'][$nfcCard->card_type] ?? $nfcCard->card_type }}</dd></div>
                    <div><dt>ยอดเงินคงเหลือ</dt><dd><b>฿{{ number_format($nfcCard->balance, 2) }}</b></dd></div>
                    <div><dt>ผู้ใช้ที่เลือกได้</dt><dd>{{ number_format($users->count()) }}</dd></div>
                </dl>
            </x-royal.card>
            <x-royal.card title="ข้อมูลการจับคู่" icon="fa-circle-info">
                <ul class="list-disc pl-5 m-0 space-y-1">
                    <li>เมื่อจับคู่แล้ว ผู้ใช้จะสามารถใช้บัตรนี้สำหรับทำธุรกรรมได้</li>
                    <li>บัตร 1 ใบสามารถจับคู่กับผู้ใช้ได้เพียง 1 คนเท่านั้น</li>
                    <li>สามารถยกเลิกการจับคู่และจับคู่ใหม่ได้ภายหลัง</li>
                </ul>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
