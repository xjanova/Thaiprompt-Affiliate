@extends('layouts.admin-v3')

@section('title', 'TPIX Deployment Wizard - รายการ Configurations')

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink">
                        🚀 TPIX Deployment Wizard
                    </h1>
                    <p class="mt-2 text-tr-muted">
                        จัดการการ Deploy TPIX Native Coin แบบ Step-by-Step
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    {{-- Tutorial Link --}}
                    <a href="{{ route('admin.tpix.deployment.tutorial') }}"
                       class="px-6 py-3 text-white font-semibold rounded-xl transition-all duration-300 flex items-center gap-2 bg-tr-success-fill">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                        </svg>
                        📖 คู่มือ Deploy
                    </a>

                    {{-- Create New --}}
                    <a href="{{ route('admin.tpix.deployment.create') }}"
                       class="px-6 py-3 font-semibold rounded-xl transition-all duration-300 flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        สร้าง Configuration ใหม่
                    </a>
                </div>
            </div>
        </div>

        {{-- Stats Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            @foreach([
                ['label' => 'ทั้งหมด', 'value' => $stats['total'], 'color' => 'blue', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['label' => 'ฉบับร่าง', 'value' => $stats['draft'], 'color' => 'gray', 'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
                ['label' => 'Deploy แล้ว', 'value' => $stats['deployed'], 'color' => 'green', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'List แล้ว', 'value' => $stats['listed'], 'color' => 'purple', 'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z']
            ] as $stat)
                <div class="relative group">
                    <div class="absolute -inset-1 from-{{ $stat['color'] }}-600  to-{{ $stat['color'] }}-400 rounded-xl blur opacity-25 group-hover:opacity-40 transition duration-300"></div>
                    <div class="relative rounded-xl p-6 bg-tr-surface">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-tr-muted">{{ $stat['label'] }}</p>
                                <p class="text-3xl font-bold text-{{ $stat['color'] }}-600  dark:text-{{ $stat['color'] }}-400 mt-2">
                                    {{ $stat['value'] }}
                                </p>
                            </div>
                            <div class="p-3 bg-{{ $stat['color'] }}-100  dark:bg-{{ $stat['color'] }}-900/30 rounded-xl">
                                <svg class="w-8 h-8 text-{{ $stat['color'] }}-600  dark:text-{{ $stat['color'] }}-400 " fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $stat['icon'] }}"></path>
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Filters --}}
        <div class="rounded-xl p-6 mb-6 bg-tr-surface" x-data="{ showFilters: false }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-tr-ink">ตัวกรอง</h3>
                <button @click="showFilters = !showFilters" class="text-tr-info hover:underline">
                    <span x-text="showFilters ? 'ซ่อน' : 'แสดง'"></span> ตัวกรอง
                </button>
            </div>

            <form method="GET" x-show="showFilters" x-transition class="grid grid-cols-1 md:grid-cols-4 gap-4">
                {{-- Search --}}
                <div>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="ค้นหา (ชื่อ, Symbol, Contract)..."
                           class="w-full px-4 py-2 rounded-xl border-2 border-tr-field focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition">
                </div>

                {{-- Status Filter --}}
                <div>
                    <select name="status" class="w-full px-4 py-2 rounded-xl border-2 border-tr-field focus:border-tr-gold-line transition">
                        <option value="">-- ทุกสถานะ --</option>
                        <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>ฉบับร่าง</option>
                        <option value="deployed" {{ request('status') === 'deployed' ? 'selected' : '' }}>Deploy แล้ว</option>
                        <option value="listed" {{ request('status') === 'listed' ? 'selected' : '' }}>List แล้ว</option>
                    </select>
                </div>

                {{-- Step Filter --}}
                <div>
                    <select name="step" class="w-full px-4 py-2 rounded-xl border-2 border-tr-field focus:border-tr-gold-line transition">
                        <option value="">-- ทุก Step --</option>
                        @for($i = 1; $i <= 7; $i++)
                            <option value="{{ $i }}" {{ request('step') == $i ? 'selected' : '' }}>Step {{ $i }}</option>
                        @endfor
                    </select>
                </div>

                {{-- Submit Button --}}
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                        ค้นหา
                    </button>
                </div>
            </form>
        </div>

        {{-- Configurations List --}}
        <div class="space-y-4">
            @forelse($configurations as $config)
                <div class="relative group">
                    <div class="absolute -inset-1 rounded-xl blur opacity-0 group-hover:opacity-25 transition duration-300 bg-tr-navy"></div>
                    <div class="relative rounded-xl p-6 transition-all duration-300 bg-tr-surface">
                        <div class="flex items-start justify-between">
                            {{-- Left: Info --}}
                            <div class="flex-1">
                                <div class="flex items-center gap-3 mb-3">
                                    <h3 class="text-xl font-bold text-tr-ink">
                                        {{ $config->name }}
                                    </h3>
                                    <span class="px-3 py-1 text-xs font-semibold rounded-full bg-{{ $config->getStatusBadgeColor() }}-100  text-{{ $config->getStatusBadgeColor() }}-800  dark:bg-{{ $config->getStatusBadgeColor() }}-900/30  dark:text-{{ $config->getStatusBadgeColor() }}-400 ">
                                        {{ $config->getStatusLabel() }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                                    @if($config->token_name)
                                        <div>
                                            <span class="text-tr-muted">Token:</span>
                                            <span class="font-semibold text-tr-ink">{{ $config->token_name }} ({{ $config->token_symbol }})</span>
                                        </div>
                                    @endif

                                    @if($config->contract_address)
                                        <div>
                                            <span class="text-tr-muted">Contract:</span>
                                            <span class="font-mono text-xs text-tr-info">{{ Str::limit($config->contract_address, 20) }}</span>
                                        </div>
                                    @endif

                                    <div>
                                        <span class="text-tr-muted">สร้างโดย:</span>
                                        <span class="font-semibold text-tr-ink">{{ $config->user->name ?? 'N/A' }}</span>
                                    </div>
                                </div>

                                {{-- Progress Bar --}}
                                <div class="mt-4">
                                    <div class="flex items-center justify-between mb-2">
                                        <span class="text-xs font-medium text-tr-muted">
                                            ความคืบหน้า: Step {{ $config->current_step }}/7
                                        </span>
                                        <span class="text-xs font-bold text-tr-info">
                                            {{ number_format($config->getProgressPercentage(), 0) }}%
                                        </span>
                                    </div>
                                    <div class="w-full h-2 rounded-full overflow-hidden bg-tr-sunken">
                                        <div class="h-full rounded-full transition-all duration-500 bg-tr-navy"
                                             style="width: {{ $config->getProgressPercentage() }}%"></div>
                                    </div>
                                </div>
                            </div>

                            {{-- Right: Actions --}}
                            <div class="ml-6 flex flex-col gap-2">
                                @if($config->current_step < 8)
                                    <a href="{{ route('admin.tpix.deployment.wizard', $config->slug) }}"
                                       class="px-6 py-2 font-semibold rounded-xl transition-all duration-300 text-center bg-tr-primary text-tr-on-primary">
                                        ดำเนินการต่อ →
                                    </a>
                                @else
                                    <a href="{{ route('admin.tpix.deployment.wizard', $config->slug) }}"
                                       class="px-6 py-2 text-white font-semibold rounded-xl transition-all duration-300 text-center bg-tr-success-fill">
                                        ดูรายละเอียด
                                    </a>
                                @endif

                                @if(!$config->isDeployed())
                                    <form method="POST" action="{{ route('admin.tpix.deployment.destroy', $config->slug) }}"
                                          onsubmit="return confirm('คุณแน่ใจหรือไม่?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="w-full px-6 py-2 text-white font-semibold rounded-xl hover:opacity-90 transition bg-tr-danger-fill">
                                            ลบ
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-16">
                    <div class="inline-flex items-center justify-center w-20 h-20 rounded-full mb-4 bg-tr-sunken">
                        <svg class="w-10 h-10 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <h3 class="text-xl font-semibold text-tr-ink mb-2">ยังไม่มี Configuration</h3>
                    <p class="text-tr-muted mb-6">เริ่มต้นสร้าง TPIX Native Coin ของคุณเลย!</p>
                    <a href="{{ route('admin.tpix.deployment.create') }}"
                       class="inline-flex items-center gap-2 px-8 py-3 font-semibold rounded-xl transition-all duration-300 bg-tr-primary text-tr-on-primary">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        สร้าง Configuration แรก
                    </a>
                </div>
            @endforelse
        </div>

        {{-- Pagination --}}
        @if($configurations->hasPages())
            <div class="mt-8">
                {{ $configurations->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>

{{-- Success/Error Messages --}}
@if(session('success'))
    <div x-data="{ show: true }" x-show="show" x-transition
         class="fixed top-4 right-4 z-50 max-w-md">
        <div class="flex items-center gap-3 p-4 border-l-4 border-tr-success rounded-r-xl bg-tr-success-soft">
            <svg class="w-6 h-6 text-tr-success flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
            </svg>
            <p class="text-tr-success font-medium">{{ session('success') }}</p>
            <button @click="show = false" class="ml-auto text-tr-success hover:text-tr-success text-2xl leading-none">&times;</button>
        </div>
    </div>
@endif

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
