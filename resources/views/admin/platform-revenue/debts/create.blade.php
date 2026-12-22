@extends('layouts.admin-royal')

@section('title', 'สร้างหนี้ใหม่')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="สร้างหนี้ใหม่" icon="fa-plus" :back="route('admin.platform-revenue.debts.index')" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <x-royal.card class="xl:col-span-2" title="ข้อมูลหนี้" icon="fa-file-invoice-dollar">
            <form method="POST" action="{{ route('admin.platform-revenue.debts.store') }}" data-once
                  class="grid grid-cols-1 md:grid-cols-2 gap-4"
                  x-data="debtUserPicker(@js(route('admin.platform-revenue.debts.api.search-users')), @js(old('user_id')))">
                @csrf
                <div class="md:col-span-2">
                    <label class="tr-label" for="user-search">ผู้ใช้ <span class="req">*</span></label>
                    <input type="hidden" name="user_id" :value="userId">
                    <input id="user-search" type="search" class="tr-input" x-model="search" x-on:input.debounce.300ms="find()"
                           placeholder="ค้นหาชื่อ อีเมล หรือรหัสผู้ใช้ (อย่างน้อย 2 ตัวอักษร)" autocomplete="off">
                    <div x-show="users.length" x-cloak class="mt-2 border border-tr-border rounded-lg max-h-60 overflow-y-auto">
                        <template x-for="user in users" :key="user.id">
                            <button type="button" class="block w-full text-left px-4 py-2.5 text-tr-ink hover:bg-tr-raised border-b border-tr-line last:border-0" x-on:click="pick(user)" x-text="user.text"></button>
                        </template>
                    </div>
                    <p class="tr-help" x-show="userId" x-cloak><i class="fas fa-circle-check text-tr-success mr-1" aria-hidden="true"></i>เลือกผู้ใช้แล้ว (ID <span x-text="userId"></span>)</p>
                    @error('user_id')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="amount">จำนวนเงิน (บาท) <span class="req">*</span></label>
                    <input id="amount" type="number" name="amount" step="0.01" min="0.01" required value="{{ old('amount') }}" class="tr-input" placeholder="0.00">
                    @error('amount')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="priority">ลำดับความสำคัญ</label>
                    <select id="priority" name="priority" class="tr-select">
                        @foreach([1 => '1 - สูงสุด', 2 => '2', 3 => '3', 4 => '4', 5 => '5 - ปกติ'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('priority', 5) == $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    <p class="tr-help">หนี้ที่มีลำดับต่ำกว่าจะถูกหักก่อน</p>
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="reason">เหตุผล <span class="req">*</span></label>
                    <textarea id="reason" name="reason" rows="3" required maxlength="500" class="tr-textarea" placeholder="ระบุเหตุผลในการสร้างหนี้...">{{ old('reason') }}</textarea>
                    @error('reason')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2 flex justify-end gap-3">
                    <a href="{{ route('admin.platform-revenue.debts.index') }}" class="tr-btn">ยกเลิก</a>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i>สร้างหนี้</button>
                </div>
            </form>
        </x-royal.card>

        <x-royal.alert tone="warning" title="ก่อนสร้างหนี้">หนี้ที่ค้างชำระจะถูกหักจากรายได้ของผู้ใช้ ตรวจชื่อผู้ใช้และยอดให้ถูกก่อนบันทึก</x-royal.alert>
    </div>
</div>
@endsection

@push('scripts')
<script>
function debtUserPicker(url, oldId) {
    return {
        search: '', users: [], userId: oldId || '',
        async find() {
            this.userId = '';
            if (this.search.trim().length < 2) { this.users = []; return; }
            try {
                const res = await fetch(url + '?q=' + encodeURIComponent(this.search.trim()), { headers: { Accept: 'application/json' } });
                this.users = (await res.json()).data || [];
            } catch (e) {
                this.users = [];
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'ค้นหาผู้ใช้ไม่สำเร็จ' } }));
            }
        },
        pick(user) { this.userId = user.id; this.search = user.text; this.users = []; },
    };
}
</script>
@endpush
