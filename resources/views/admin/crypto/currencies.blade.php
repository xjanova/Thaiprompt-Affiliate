@extends('layouts.admin-v3')

@section('title', 'จัดการเหรียญ/สกุลเงินดิจิทัล')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="relative z-10">
            <h1 class="text-2xl font-bold mb-2">💰 จัดการเหรียญ/สกุลเงินดิจิทัล</h1>
            <p class="text-white/85">ตั้งค่าและจัดการ Cryptocurrency ที่รองรับในระบบ</p>
        </div>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
        <div class="border-l-4 border-tr-success text-tr-success p-4 rounded-lg bg-tr-success-soft" role="alert">
            <div class="flex items-center">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="font-semibold">{{ session('success') }}</p>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="border-l-4 border-tr-danger text-tr-danger p-4 rounded-lg bg-tr-danger-soft" role="alert">
            <div class="flex items-center">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="font-semibold">{{ session('error') }}</p>
            </div>
        </div>
    @endif

    <!-- Currencies Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @forelse($currencies as $currency)
        <div class="rounded-xl overflow-hidden border-2 bg-tr-surface {{ $currency->is_active ? 'border-tr-success' : 'border-tr-border' }}">
            <div class="p-6">
                <!-- Currency Header -->
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center space-x-4">
                        <div class="w-16 h-16 rounded-full from-{{ $currency->color ?? 'blue' }}-400  to-{{ $currency->color ?? 'blue' }}-600 flex items-center justify-center text-tr-ink text-2xl font-bold">
                            {{ $currency->symbol ?? substr($currency->code, 0, 1) }}
                        </div>
                        <div>
                            <h3 class="text-2xl font-bold text-tr-ink">{{ $currency->code }}</h3>
                            <p class="text-sm text-tr-muted">{{ $currency->name }}</p>
                            @if($currency->network)
                                <p class="text-xs text-tr-muted mt-1">
                                    🌐 {{ $currency->network }}
                                </p>
                            @endif
                        </div>
                    </div>
                    <div class="text-right">
                        @if($currency->is_active)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                <span class="w-2 h-2 mr-2 rounded-full animate-pulse bg-tr-success-fill"></span>
                                เปิดใช้งาน
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                <span class="w-2 h-2 mr-2 rounded-full bg-tr-danger-fill"></span>
                                ปิดใช้งาน
                            </span>
                        @endif
                        <div class="text-xs text-tr-muted mt-2">
                            {{ number_format($currency->transactions_count ?? 0) }} ธุรกรรม
                        </div>
                    </div>
                </div>

                <!-- Currency Settings Form -->
                <form action="{{ route('admin.crypto.currencies.update', $currency->id) }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <!-- Toggle Switches -->
                    <div class="grid grid-cols-3 gap-4 p-4 rounded-lg bg-tr-sunken">
                        <!-- Active Status -->
                        <label class="flex items-center cursor-pointer group">
                            <input type="checkbox" name="is_active" value="1" {{ $currency->is_active ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="relative w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                            <span class="ms-3 text-sm font-medium text-tr-ink">เปิดใช้งาน</span>
                        </label>

                        <!-- Deposit Enabled -->
                        <label class="flex items-center cursor-pointer group">
                            <input type="checkbox" name="deposit_enabled" value="1" {{ $currency->deposit_enabled ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="relative w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-sunken"></div>
                            <span class="ms-3 text-sm font-medium text-tr-ink">ฝากได้</span>
                        </label>

                        <!-- Withdrawal Enabled -->
                        <label class="flex items-center cursor-pointer group">
                            <input type="checkbox" name="withdrawal_enabled" value="1" {{ $currency->withdrawal_enabled ? 'checked' : '' }}
                                   class="sr-only peer">
                            <div class="relative w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-sunken"></div>
                            <span class="ms-3 text-sm font-medium text-tr-ink">ถอนได้</span>
                        </label>
                    </div>

                    <!-- Limits & Fees -->
                    <div class="grid grid-cols-2 gap-4">
                        <!-- Min Deposit -->
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ฝากขั้นต่ำ ({{ $currency->code }})
                            </label>
                            <input type="number" step="0.00000001" name="min_deposit" value="{{ $currency->min_deposit ?? 0 }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        <!-- Withdrawal Fee -->
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ค่าธรรมเนียมถอน ({{ $currency->code }})
                            </label>
                            <input type="number" step="0.00000001" name="withdrawal_fee" value="{{ $currency->withdrawal_fee ?? 0 }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        <!-- Min Withdrawal -->
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ถอนขั้นต่ำ ({{ $currency->code }})
                            </label>
                            <input type="number" step="0.00000001" name="min_withdrawal" value="{{ $currency->min_withdrawal ?? 0 }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        <!-- Max Withdrawal -->
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                ถอนสูงสุด ({{ $currency->code }})
                            </label>
                            <input type="number" step="0.00000001" name="max_withdrawal" value="{{ $currency->max_withdrawal ?? 0 }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>
                    </div>

                    <!-- Save Button -->
                    <div class="flex justify-end pt-4">
                        <button type="submit" class="px-6 py-2.5 font-semibold rounded-lg transform transition duration-200 flex items-center bg-tr-primary text-tr-on-primary">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            บันทึกการตั้งค่า
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @empty
        <div class="col-span-2">
            <div class="rounded-xl p-12 bg-tr-surface">
                <div class="flex flex-col items-center justify-center text-center">
                    <svg class="w-20 h-20 text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p class="text-tr-muted text-xl font-semibold">ไม่พบสกุลเงินดิจิทัล</p>
                    <p class="text-tr-muted text-sm mt-2">กรุณาเพิ่มสกุลเงินใหม่ในระบบ</p>
                </div>
            </div>
        </div>
        @endforelse
    </div>
</div>

@push('scripts')
<script>
    // Auto-submit form on toggle change (optional)
    document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            // Optional: Auto-save on toggle
            // this.closest('form').submit();
        });
    });
</script>
@endpush
@endsection
