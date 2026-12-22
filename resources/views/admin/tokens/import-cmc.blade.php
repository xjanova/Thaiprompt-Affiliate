@extends('layouts.admin-v3')

@section('title', 'Import Token จาก CoinMarketCap')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10">
            <div class="flex items-center gap-4 mb-2">
                <div class="text-5xl">🔗</div>
                <div>
                    <h1 class="text-2xl font-bold">Import Token จาก CoinMarketCap</h1>
                    <p class="text-white/85 mt-1">นำเข้าข้อมูล Token จาก CoinMarketCap API</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Import Form --}}
    <div class="border border-tr-border rounded-xl p-6 transition-transform bg-tr-surface">
        <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <span>📥</span>
            <span>Import Token ใหม่</span>
        </h2>

        <form action="{{ route('admin.tokens.import-cmc.store') }}" method="POST" class="space-y-6">
            @csrf

            {{-- CMC ID Input --}}
            <div>
                <label for="cmc_id" class="block text-sm font-semibold text-tr-ink mb-2">
                    CoinMarketCap ID
                </label>
                <div class="relative">
                    <input
                        type="text"
                        id="cmc_id"
                        name="cmc_id"
                        value="{{ old('cmc_id') }}"
                        placeholder="เช่น: 1027 (สำหรับ Ethereum)"
                        class="w-full px-4 py-3 rounded-xl border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all bg-tr-surface"
                        required
                    >
                    <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                        <span class="text-tr-muted text-sm">CMC</span>
                    </div>
                </div>
                <p class="mt-2 text-sm text-tr-muted">
                    💡 <strong>วิธีหา CMC ID:</strong> ไปที่ CoinMarketCap → เลือก Token → ดูใน URL (เช่น /currencies/bitcoin/ → ID = 1)
                </p>
                @error('cmc_id')
                    <p class="mt-2 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Submit Button --}}
            <div class="flex items-center gap-4">
                <button
                    type="submit"
                    class="px-8 py-3 text-white font-semibold rounded-xl transform transition duration-300 bg-tr-warning-fill"
                >
                    <span class="flex items-center gap-2">
                        <span>🚀</span>
                        <span>Import Token</span>
                    </span>
                </button>
                <a
                    href="{{ route('admin.tokens.index') }}"
                    class="px-6 py-3 hover:bg-tr-sunken text-tr-ink font-semibold rounded-xl transition-all bg-tr-sunken"
                >
                    ยกเลิก
                </a>
            </div>
        </form>
    </div>

    {{-- Instructions --}}
    <div class="dark:bg-opacity-20 border border-tr-info rounded-xl p-6 bg-tr-info-soft">
        <h3 class="text-lg font-bold text-tr-info mb-4 flex items-center gap-2">
            <span>ℹ️</span>
            <span>คำแนะนำการใช้งาน</span>
        </h3>
        <div class="space-y-3 text-sm text-tr-info">
            <div class="flex items-start gap-3">
                <span class="font-bold">1️⃣</span>
                <p>ค้นหา Token ที่ต้องการบน <a href="https://coinmarketcap.com" target="_blank" class="underline hover:text-tr-info">CoinMarketCap</a></p>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold">2️⃣</span>
                <p>คัดลอก CMC ID จาก URL (ตัวเลขใน URL หรือจากหน้ารายละเอียด)</p>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold">3️⃣</span>
                <p>วาง CMC ID ในฟอร์มด้านบนแล้วกด Import</p>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold">4️⃣</span>
                <p>ระบบจะดึงข้อมูล Token (ชื่อ, สัญลักษณ์, ราคา, logo) จาก CMC โดยอัตโนมัติ</p>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold">5️⃣</span>
                <p>Token ที่ import จะถูกสร้างในฐานะ "draft" - คุณสามารถแก้ไขและ deploy ได้ภายหลัง</p>
            </div>
        </div>
    </div>

    {{-- Recently Imported Tokens --}}
    @if($importedTokens && $importedTokens->count() > 0)
    <div class="border border-tr-border rounded-xl p-6 transition-transform bg-tr-surface">
        <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <span>📜</span>
            <span>Tokens ที่ Import ล่าสุด</span>
        </h2>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-navy">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Token
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-bold text-white uppercase tracking-wider">
                            CMC ID
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-bold text-white uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-bold text-white uppercase tracking-wider">
                            Import โดย
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-bold text-white uppercase tracking-wider">
                            วันที่
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-bold text-white uppercase tracking-wider">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @foreach($importedTokens as $token)
                    <tr class="hover:bg-tr-sunken transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                @if($token->logo)
                                <img src="{{ $token->logo }}" alt="{{ $token->name }}" class="w-8 h-8 rounded-full">
                                @else
                                <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-xs bg-tr-raised border border-tr-gold-line">
                                    {{ substr($token->symbol, 0, 2) }}
                                </div>
                                @endif
                                <div>
                                    <div class="text-sm font-semibold text-tr-ink">
                                        {{ $token->name }}
                                    </div>
                                    <div class="text-xs text-tr-muted">
                                        {{ $token->symbol }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-warning bg-tr-warning-soft">
                                #{{ $token->cmc_id }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @php
                                $statusColors = [
                                    'draft' => 'text-tr-ink bg-tr-sunken',
                                    'deploying' => 'text-tr-info bg-tr-info-soft',
                                    'deployed' => 'text-tr-success bg-tr-success-soft',
                                    'verified' => 'text-tr-gold-ink bg-tr-raised',
                                    'active' => 'text-tr-success bg-tr-success-soft',
                                    'paused' => 'text-tr-warning bg-tr-warning-soft',
                                    'suspended' => 'text-tr-danger bg-tr-danger-soft',
                                ];
                            @endphp
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$token->status] ?? $statusColors['draft'] }}">
                                {{ ucfirst($token->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                            {{ $token->creator->name ?? 'System' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                            {{ $token->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                            <a href="{{ route('admin.tokens.show', $token->id) }}" class="text-tr-info hover:text-tr-info font-medium">
                                ดูรายละเอียด →
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
