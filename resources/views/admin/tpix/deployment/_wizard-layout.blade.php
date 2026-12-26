@extends('layouts.admin-royal')

@section('title', 'ติดตั้งเหรียญ TPIX - ขั้นที่ ' . $config->current_step)

@section('content')
<div class="">
    <div class="">
        <x-royal.page-header :title="'ติดตั้งเหรียญ: '.$config->name" icon="fa-rocket" :sub="'ขั้นตอนที่ '.$config->current_step.'/7 · '.$config->getCurrentStepTitle()" :back="route('admin.tpix.deployment.index')" class="mb-5" />

        {{-- Progress Bar --}}
        <div class="mb-8">
            <div class="relative">
                {{-- Progress Line --}}
                <div class="absolute top-4 md:top-5 left-0 w-full h-1 rounded-full bg-tr-sunken">
                    <div class="h-full rounded-full bg-tr-gold"
                         style="width: {{ ($config->current_step / 7) * 100 }}%"></div>
                </div>

                {{-- Steps --}}
                <div class="relative flex justify-between">
                    @foreach([
                        ['num' => 1, 'label' => 'ความพร้อม', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                        ['num' => 2, 'label' => 'ตั้งค่าเหรียญ', 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
                        ['num' => 3, 'label' => 'การกระจายเหรียญ', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                        ['num' => 4, 'label' => 'สัญญา', 'icon' => 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4'],
                        ['num' => 5, 'label' => 'ติดตั้ง', 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                        ['num' => 6, 'label' => 'สภาพคล่อง', 'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
                        ['num' => 7, 'label' => 'ขึ้นกระดาน', 'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z']
                    ] as $step)
                        @php $isCompleted = $config->current_step > $step['num']; @endphp
                        @php $isCurrent = $config->current_step === $step['num']; @endphp

                        <div class="flex flex-col items-center" x-data="{ show: false }" @mouseenter="show = true" @mouseleave="show = false">
                            {{-- Circle --}}
                            <div class="w-9 h-9 md:w-12 md:h-12 rounded-full flex items-center justify-center {{ $isCompleted ? 'bg-tr-success-soft text-tr-success border border-tr-success' : '' }}
                                        {{ $isCurrent ? 'bg-tr-primary text-tr-on-primary ring-4 ring-tr-gold-line' : '' }}
                                        {{ !$isCompleted && !$isCurrent ? 'text-tr-muted bg-tr-sunken' : '' }}">
                                @if($isCompleted)
                                    <svg class="w-5 h-5 md:w-6 md:h-6" aria-hidden="true" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                    </svg>
                                @else
                                    <svg class="w-5 h-5 md:w-6 md:h-6" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $step['icon'] }}"></path>
                                    </svg>
                                @endif
                            </div>

                            {{-- Label --}}
                            <span class="mt-2 text-xs font-medium {{ $isCurrent ? '' : 'hidden sm:block' }} {{ $isCurrent ? 'text-tr-info font-bold' : 'text-tr-muted' }}">
                                {{ $step['label'] }}
                            </span>

                            {{-- Tooltip --}}
                            <div x-show="show" x-transition
                                 class="absolute top-16 z-10 px-3 py-2 text-tr-ink text-xs rounded-lg whitespace-nowrap bg-tr-surface">
                                ขั้นที่ {{ $step['num'] }}: {{ $step['label'] }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Step Info --}}
            <div class="mt-6 text-center">
                <p class="text-sm text-tr-muted">
                    ขั้นที่ <strong class="text-tr-info">{{ $config->current_step }}/7</strong> •
                    <strong>{{ $config->getCurrentStepTitle() }}</strong> •
                    <span class="text-tr-muted">คืบหน้า {{ number_format($config->getProgressPercentage(), 0) }}%</span>
                </p>
            </div>
        </div>

        {{-- Wallet Connection (ด้านบน) --}}
        <div class="mb-6">
            @php
                $pricingService = app(\App\Services\TPIX\TpixPricingService::class);
                $pricing = $pricingService->calculateTotalPrice($config);
                $requiredTPIX = $pricing['total'];
            @endphp
            <x-tpix.wallet-connector
                :requiredAmount="$requiredTPIX"
                :showBalance="true"
                :required="true"
            />
        </div>

        {{-- Content Area (2 Columns: Content + Pricing Sidebar) --}}
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            {{-- Main Content (Left - 2/3) --}}
            <div class="xl:col-span-2">
                <div class="relative group">
                    {{-- Card --}}
                    <div class="tr-card p-5 md:p-7">
                        @yield('step-content')
                    </div>
                </div>
            </div>

            {{-- Pricing Sidebar (Right - 1/3) --}}
            <div class="xl:col-span-1">
                <div class="sticky top-4">
                    <x-tpix.pricing-calculator
                        :config="$config"
                        :showBreakdown="true"
                    />
                </div>
            </div>
        </div>

        {{-- Help Box --}}
        <div class="mt-6 text-center">
            <p class="text-sm text-tr-muted">
                <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i>คุณสามารถบันทึกและกลับมาทำต่อได้ทุกเมื่อ
                • <a href="{{ route('admin.tpix.deployment.index') }}" class="text-tr-info hover:underline">กลับไปรายการ</a>
            </p>
        </div>
    </div>
</div>

@endsection
