@extends('layouts.admin-royal')

@section('title', 'จัดการเหรียญ/สกุลเงินดิจิทัล')

@section('content')
@php($coin = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v)
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการเหรียญ/สกุลเงินดิจิทัล" icon="fa-coins" sub="ตั้งค่าสกุลเงินที่รองรับในระบบ" :back="route('admin.crypto.dashboard')" class="!mb-0" />

    <div class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4 md:gap-5">
        @forelse($currencies as $currency)
            @php($iconFile = 'icons/cryptocurrency/'.strtolower($currency->code).'.svg')
            <section class="tr-card">
                <div class="tr-card-body">
                    <div class="flex items-center gap-3 mb-4">
                        @if(file_exists(public_path($iconFile)))
                            <img src="{{ asset($iconFile) }}" alt="" class="w-11 h-11">
                        @else
                            <span class="w-11 h-11 grid place-items-center rounded-full border border-tr-gold-line text-tr-gold-ink font-bold">{{ $currency->symbol ?? substr($currency->code, 0, 1) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 class="m-0 text-lg font-bold">{{ $currency->code }}</h2>
                            <span class="tr-hint block truncate">{{ $currency->name }}@if($currency->network) · เครือข่าย {{ $currency->network }}@endif</span>
                        </div>
                        <div class="text-right">
                            <x-royal.status :value="$currency->is_active ? 'active' : 'inactive'" />
                            <span class="tr-hint block">{{ number_format($currency->transactions_count ?? 0) }} ธุรกรรม</span>
                        </div>
                    </div>

                    <form action="{{ route('admin.crypto.currencies.update', $currency->id) }}" method="POST" data-once>
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-3 gap-2 p-3 mb-4 rounded-[10px] bg-tr-sunken">
                            @foreach(['is_active' => 'เปิดใช้งาน', 'deposit_enabled' => 'ฝากได้', 'withdrawal_enabled' => 'ถอนได้'] as $field => $label)
                                <label class="flex flex-col sm:flex-row items-center gap-2 cursor-pointer text-[13px] font-semibold text-center">
                                    {{-- ส่ง 0 เมื่อปิดสวิตช์ ไม่อย่างนั้นค่าจะไม่เปลี่ยน --}}
                                    <input type="hidden" name="{{ $field }}" value="0">
                                    <input type="checkbox" name="{{ $field }}" value="1" class="tr-switch" @checked($currency->{$field})>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            @foreach([
                                'min_deposit' => ['ฝากขั้นต่ำ', $currency->code, 'fa-circle-down'],
                                'withdrawal_fee' => ['ค่าธรรมเนียมถอน', $currency->withdrawal_fee_type === 'percentage' ? '%' : $currency->code, 'fa-percent'],
                                'min_withdrawal' => ['ถอนขั้นต่ำ', $currency->code, 'fa-arrow-down-short-wide'],
                                'max_withdrawal' => ['ถอนสูงสุด', $currency->code, 'fa-arrow-up-wide-short'],
                            ] as $field => $meta)
                                <div>
                                    <label class="tr-label" for="{{ $field }}-{{ $currency->id }}"><i class="fas {{ $meta[2] }} text-tr-gold-ink" aria-hidden="true"></i> {{ $meta[0] }} ({{ $meta[1] }})</label>
                                    <input id="{{ $field }}-{{ $currency->id }}" type="number" step="0.00000001" min="0" name="{{ $field }}" value="{{ $coin($currency->{$field} ?? 0) }}" class="tr-input tr-num">
                                </div>
                            @endforeach
                        </div>

                        <div class="flex justify-end mt-4">
                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
                        </div>
                    </form>
                </div>
            </section>
        @empty
            <div class="col-span-full">
                <x-royal.card><x-royal.empty icon="fa-coins" title="ไม่พบสกุลเงินดิจิทัล" text="กรุณาเพิ่มสกุลเงินใหม่ในระบบ" /></x-royal.card>
            </div>
        @endforelse
    </div>
</div>
@endsection
