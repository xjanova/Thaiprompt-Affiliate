@extends('admin.tpix.deployment._wizard-layout')

@section('step-content')
<form method="POST" action="{{ route('admin.tpix.deployment.step4.save', $config->slug) }}" class="space-y-8">
    @csrf

    {{-- Header --}}
    <div class="mb-8">
        <h2 class="text-xl font-bold mb-2 text-tr-ink">
            Step 4: Smart Contract
        </h2>
        <p class="text-tr-muted">
            ปรับแต่ง Smart Contract และเลือกฟีเจอร์เพิ่มเติม
        </p>
    </div>

    {{-- Contract Features --}}
    <div class="p-6 rounded-xl bg-tr-raised">
        <h3 class="text-xl font-semibold text-tr-ink mb-6 flex items-center gap-2">
            <svg class="w-6 h-6 text-tr-gold-ink" fill="currentColor" viewBox="0 0 20 20">
                <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"></path>
                <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm3 4a1 1 0 000 2h.01a1 1 0 100-2H7zm3 0a1 1 0 000 2h3a1 1 0 100-2h-3zm-3 4a1 1 0 100 2h.01a1 1 0 100-2H7zm3 0a1 1 0 100 2h3a1 1 0 100-2h-3z" clip-rule="evenodd"></path>
            </svg>
            เลือกฟีเจอร์ของ Contract
        </h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($availableFeatures as $key => $label)
                <label x-data="{ enabled: {{ in_array($key, old('contract_features', $config->contract_features ?? [])) ? 'true' : 'false' }} }"
                       class="flex items-center justify-between p-4 border-2 rounded-xl cursor-pointer transition-all duration-300 bg-tr-surface"
                       :class="enabled ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border'">
                    <span class="text-sm font-semibold text-tr-ink">{{ $label }}</span>
                    <div @click="enabled = !enabled" class="relative">
                        <input type="checkbox" name="contract_features[]" value="{{ $key }}" :checked="enabled" class="sr-only" />
                        <div class="w-14 h-8 rounded-full transition-colors duration-300"
                             :class="enabled ? 'bg-tr-navy' : 'bg-tr-border'">
                        </div>
                        <div class="absolute left-1 top-1 w-6 h-6 rounded-full shadow-xl transition-transform duration-300 bg-tr-surface"
                             :class="enabled ? 'transform translate-x-6' : ''">
                        </div>
                    </div>
                </label>
            @endforeach
        </div>
    </div>

    {{-- Access Control --}}
    <div class="p-6 rounded-xl bg-tr-info-soft">
        <h3 class="text-xl font-semibold text-tr-ink mb-6 flex items-center gap-2">
            <svg class="w-6 h-6 text-tr-info" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M18 8a6 6 0 01-7.743 5.743L10 14l-1 1-1 1H6v2H2v-4l4.257-4.257A6 6 0 1118 8zm-6-4a1 1 0 100 2 2 2 0 012 2 1 1 0 102 0 4 4 0 00-4-4z" clip-rule="evenodd"></path>
            </svg>
            ระบบควบคุมการเข้าถึง <span class="text-tr-danger">*</span>
        </h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach(['owner' => 'Owner Only', 'role_based' => 'Role-Based Access', 'dao' => 'DAO Governance', 'multi_sig' => 'Multi-Signature'] as $key => $label)
                <label class="relative cursor-pointer">
                    <input type="radio" name="access_control" value="{{ $key }}"
                           {{ old('access_control', $config->access_control) === $key ? 'checked' : '' }}
                           class="peer sr-only" required />
                    <div class="p-4 border-2 border-tr-border rounded-xl peer-checked:border-tr-info peer-checked:bg-tr-info-soft hover:border-tr-info transition-all duration-300 text-center bg-tr-surface">
                        <span class="text-sm font-medium text-tr-ink peer-checked:text-tr-info">
                            {{ $label }}
                        </span>
                    </div>
                </label>
            @endforeach
        </div>
        @error('access_control')
            <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
        @enderror
    </div>

    {{-- Contract Code Preview --}}
    <div class="p-6 rounded-xl bg-tr-raised">
        <h3 class="text-xl font-semibold text-tr-ink mb-6 flex items-center gap-2">
            <svg class="w-6 h-6 text-tr-muted" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M12.316 3.051a1 1 0 01.633 1.265l-4 12a1 1 0 11-1.898-.632l4-12a1 1 0 011.265-.633zM5.707 6.293a1 1 0 010 1.414L3.414 10l2.293 2.293a1 1 0 11-1.414 1.414l-3-3a1 1 0 010-1.414l3-3a1 1 0 011.414 0zm8.586 0a1 1 0 011.414 0l3 3a1 1 0 010 1.414l-3 3a1 1 0 11-1.414-1.414L16.586 10l-2.293-2.293a1 1 0 010-1.414z" clip-rule="evenodd"></path>
            </svg>
            Smart Contract Code
        </h3>

        <div class="relative">
            <textarea name="contract_code" rows="20"
                      class="w-full px-4 py-3 rounded-xl border-2 border-tr-field focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition font-mono text-sm resize-none"
                      placeholder="// Contract code will be generated based on your configuration..."
                      required>{{ old('contract_code', $config->contract_code) }}</textarea>
            @error('contract_code')
                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
            @enderror
            <p class="mt-2 text-sm text-tr-muted">
                <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i>Contract code จะถูก generate อัตโนมัติตาม configuration ที่คุณเลือก
            </p>
        </div>
    </div>

    {{-- Upgradeable Option --}}
    <div class="p-6 rounded-xl bg-tr-warning-soft">
        <label x-data="{ enabled: {{ old('is_upgradeable', $config->is_upgradeable) ? 'true' : 'false' }} }"
               class="flex items-center justify-between cursor-pointer">
            <div class="flex-1">
                <h3 class="text-lg font-semibold text-tr-ink mb-2 flex items-center gap-2">
                    <svg class="w-6 h-6 text-tr-warning" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"></path>
                    </svg>
                    Upgradeable Contract
                </h3>
                <p class="text-sm text-tr-muted">
                    เปิดใช้งาน Proxy Pattern เพื่อให้สามารถ upgrade contract ในอนาคตได้
                </p>
            </div>
            <div @click="enabled = !enabled" class="relative ml-6">
                <input type="checkbox" name="is_upgradeable" value="1" :checked="enabled" class="sr-only" />
                <div class="w-14 h-8 rounded-full transition-colors duration-300"
                     :class="enabled ? 'bg-tr-warning-fill' : 'bg-tr-border'">
                </div>
                <div class="absolute left-1 top-1 w-6 h-6 rounded-full shadow-xl transition-transform duration-300 bg-tr-surface"
                     :class="enabled ? 'transform translate-x-6' : ''">
                </div>
            </div>
        </label>
    </div>

    {{-- Action Buttons --}}
    <div class="flex gap-4 pt-6">
        <a href="{{ route('admin.tpix.deployment.step3', $config->slug) }}"
           class="px-6 py-3 text-tr-ink font-semibold rounded-xl hover:bg-tr-sunken transition bg-tr-sunken">
            ← ย้อนกลับ
        </a>
        <button type="submit"
                class="flex-1 px-8 py-3 font-semibold rounded-xl transition-all duration-300 flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
            ถัดไป: Deploy & Verify →
        </button>
    </div>
</form>
@endsection
