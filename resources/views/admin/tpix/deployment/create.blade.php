@extends('layouts.admin-v3')

@section('title', 'สร้าง TPIX Configuration ใหม่')

@section('content')
<div class="">
    <div class="">
        {{-- Back Button --}}
        <div class="mb-6">
            <a href="{{ route('admin.tpix.deployment.index') }}"
               class="inline-flex items-center gap-2 text-tr-muted hover:text-tr-ink transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                กลับไปรายการ
            </a>
        </div>

        {{-- Header --}}
        <div class="text-center mb-12">
            <div class="inline-flex items-center justify-center w-20 h-20 rounded-full mb-6 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <svg class="w-10 h-10 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
            </div>
            <h1 class="text-2xl font-bold mb-4 text-tr-ink">
                สร้าง TPIX Configuration ใหม่
            </h1>
            <p class="text-lg text-tr-muted max-w-2xl mx-auto">
                เริ่มต้นสร้าง Native Coin บน TPIX Blockchain ด้วย Wizard แบบ Step-by-Step
            </p>
        </div>

        {{-- Card --}}
        <div class="relative group">
            {{-- Glow Effect --}}
            <div class="absolute -inset-1 rounded-xl blur-lg opacity-25 group-hover:opacity-40 transition duration-300 bg-tr-navy"></div>

            {{-- Card Content --}}
            <div class="relative rounded-xl p-8 md:p-12 border border-tr-border bg-tr-surface">
                {{-- Info Box --}}
                <div class="mb-8 p-6 border-l-4 border-tr-info rounded-r-xl bg-tr-info-soft">
                    <div class="flex items-start gap-4">
                        <div class="flex-shrink-0">
                            <svg class="w-6 h-6 text-tr-info" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <h3 class="text-lg font-semibold text-tr-info mb-2">
                                ข้อมูลที่ต้องเตรียม
                            </h3>
                            <ul class="space-y-1 text-sm text-tr-info">
                                <li>✅ ชื่อโครงการ (Project Name)</li>
                                <li>✅ Logo และ Branding Materials</li>
                                <li>✅ Whitepaper (ถ้ามี)</li>
                                <li>✅ Social Media Accounts</li>
                                <li>✅ TPIX สำหรับ Gas Fee (≥1 TPIX)</li>
                            </ul>
                        </div>
                    </div>
                </div>

                {{-- Form --}}
                <form method="POST" action="{{ route('admin.tpix.deployment.store') }}" class="space-y-8">
                    @csrf

                    {{-- Configuration Name --}}
                    <div x-data="{ focused: false }">
                        <label class="block text-sm font-medium text-tr-ink mb-3">
                            ชื่อ Configuration <span class="text-tr-danger">*</span>
                        </label>
                        <div class="relative">
                            <input
                                type="text"
                                name="name"
                                value="{{ old('name') }}"
                                @focus="focused = true"
                                @blur="focused = false"
                                class="w-full px-6 py-4 text-lg rounded-xl border-2 transition-all duration-300 focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line"
                                :class="focused ? 'border-tr-gold-line' : 'border-tr-field'"
                                placeholder="เช่น: My Awesome Token Project"
                                required
                                autofocus
                            />
                            <div class="absolute right-4 top-1/2 -translate-y-1/2">
                                <svg class="w-6 h-6 transition-colors duration-300"
                                     :class="focused ? 'text-tr-info' : 'text-tr-muted'"
                                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                            </div>
                        </div>
                        @error('name')
                            <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                        @enderror
                        <p class="mt-2 text-sm text-tr-muted">
                            💡 ใช้ชื่อที่สื่อความหมายและจดจำง่าย เช่น "DeFi Token 2024", "My GameFi Coin"
                        </p>
                    </div>

                    {{-- Features Preview --}}
                    <div class="p-6 rounded-xl border border-tr-gold-line bg-tr-raised">
                        <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                            <svg class="w-6 h-6 text-tr-gold-ink" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"></path>
                                <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm3 4a1 1 0 000 2h.01a1 1 0 100-2H7zm3 0a1 1 0 000 2h3a1 1 0 100-2h-3zm-3 4a1 1 0 100 2h.01a1 1 0 100-2H7zm3 0a1 1 0 100 2h3a1 1 0 100-2h-3z" clip-rule="evenodd"></path>
                            </svg>
                            สิ่งที่คุณจะได้รับ
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @foreach([
                                'Wizard แบบ Step-by-Step (7 ขั้นตอน)',
                                'Prerequisites Check อัตโนมัติ',
                                'Smart Contract Generator',
                                'One-Click Deployment',
                                'DEX Integration (Liquidity Pool)',
                                'CoinMarketCap/CoinGecko Ready',
                                'Real-time Progress Tracking',
                                'Full Documentation & Support'
                            ] as $feature)
                                <div class="flex items-center gap-3">
                                    <div class="flex-shrink-0 w-6 h-6 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <svg class="w-4 h-4 text-tr-gold-ink" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                        </svg>
                                    </div>
                                    <span class="text-sm text-tr-ink">{{ $feature }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 7 Steps Preview --}}
                    <div class="p-6 rounded-xl bg-tr-sunken">
                        <h3 class="text-lg font-semibold text-tr-ink mb-6">
                            📋 ขั้นตอนการ Deploy (7 Steps)
                        </h3>
                        <div class="space-y-3">
                            @foreach([
                                ['num' => 1, 'title' => 'Prerequisites Check', 'desc' => 'ตรวจสอบความพร้อมของระบบ'],
                                ['num' => 2, 'title' => 'Token Configuration', 'desc' => 'ตั้งค่าพื้นฐานของเหรียญ'],
                                ['num' => 3, 'title' => 'Tokenomics', 'desc' => 'กำหนดเศรษฐศาสตร์เหรียญ'],
                                ['num' => 4, 'title' => 'Smart Contract', 'desc' => 'ปรับแต่ง Contract'],
                                ['num' => 5, 'title' => 'Deploy & Verify', 'desc' => 'Deploy ขึ้น Blockchain'],
                                ['num' => 6, 'title' => 'DEX Integration', 'desc' => 'สร้าง Liquidity Pool'],
                                ['num' => 7, 'title' => 'Listing', 'desc' => 'List บน CMC/CoinGecko']
                            ] as $step)
                                <div class="flex items-center gap-4 p-3 rounded-xl transition bg-tr-surface">
                                    <div class="flex-shrink-0 w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                        {{ $step['num'] }}
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-semibold text-tr-ink">{{ $step['title'] }}</h4>
                                        <p class="text-sm text-tr-muted">{{ $step['desc'] }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Estimated Time --}}
                    <div class="flex items-center justify-center gap-2 p-4 border border-tr-warning rounded-xl bg-tr-warning-soft">
                        <svg class="w-5 h-5 text-tr-warning" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                        </svg>
                        <span class="text-sm font-medium text-tr-warning">
                            ⏱️ เวลาโดยประมาณ: <strong>20-30 นาที</strong> (ถ้าเตรียมข้อมูลครบ)
                        </span>
                    </div>

                    {{-- Action Buttons --}}
                    <div class="flex gap-4 pt-6">
                        <a href="{{ route('admin.tpix.deployment.index') }}"
                           class="flex-1 px-6 py-4 text-center text-tr-ink font-semibold rounded-xl hover:bg-tr-sunken transition bg-tr-sunken">
                            ยกเลิก
                        </a>
                        <button type="submit"
                                class="flex-1 px-6 py-4 font-semibold rounded-xl transition-all duration-300 flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                            </svg>
                            เริ่มต้น Wizard
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Help Box --}}
        <div class="mt-8 text-center text-sm text-tr-muted">
            <p>💡 <strong>Tip:</strong> คุณสามารถบันทึกและกลับมาทำต่อได้ทุกเมื่อ ไม่ต้องทำให้เสร็จในครั้งเดียว</p>
        </div>
    </div>
</div>

{{-- Error Messages --}}
@if(session('error'))
    <div x-data="{ show: true }" x-show="show" x-transition
         class="fixed top-4 right-4 z-50 max-w-md">
        <div class="flex items-center gap-3 p-4 border-l-4 border-tr-danger rounded-r-xl bg-tr-danger-soft">
            <svg class="w-6 h-6 text-tr-danger flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
            </svg>
            <p class="text-tr-danger font-medium">{{ session('error') }}</p>
            <button @click="show = false" class="ml-auto text-tr-danger hover:text-tr-danger text-2xl leading-none">&times;</button>
        </div>
    </div>
@endif
@endsection
