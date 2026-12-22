@extends('layouts.admin-v3')

@section('title', 'TPIX Network Status')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold mb-2 flex items-center gap-3">
                        <span class="text-5xl">🌐</span>
                        <span>TPIX Network Status</span>
                    </h1>
                    <p class="text-white/85">สถานะและข้อมูลเครือข่าย TPIX Blockchain</p>
                </div>
                <div class="flex items-center gap-4">
                    <div class="text-right">
                        <div class="text-sm text-white/85 mb-1">สถานะ</div>
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full animate-pulse bg-tr-success-fill"></span>
                            <span class="text-2xl font-bold">Online</span>
                        </div>
                    </div>
                    <a href="{{ route('admin.tpix.dashboard') }}" class="px-4 py-2 bg-opacity-20 hover:bg-opacity-30 text-sm font-semibold transition tr-card">
                        ← Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Network Information --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        {{-- Network Name --}}
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 rounded-full style="background: var(--arrow-x-primary-gradient)" flex items-center justify-center text-white text-2xl">
                    🏷️
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Network Name</div>
                    <div class="text-lg font-bold text-tr-ink">{{ $status['network_name'] }}</div>
                </div>
            </div>
        </div>

        {{-- Chain ID --}}
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 rounded-full style="background: var(--arrow-x-accent-gradient)" flex items-center justify-center text-white text-2xl">
                    🔗
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Chain ID</div>
                    <div class="text-lg font-bold text-tr-ink">{{ $status['chain_id'] }}</div>
                </div>
            </div>
        </div>

        {{-- Current Block --}}
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 rounded-full style="background: var(--arrow-x-success-gradient)" flex items-center justify-center text-white text-2xl">
                    📦
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Current Block</div>
                    <div class="text-lg font-bold text-tr-ink">{{ number_format((float)$status['block_number']) }}</div>
                </div>
            </div>
        </div>

        {{-- Block Time --}}
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 rounded-full style="background: var(--arrow-x-warning-gradient)" flex items-center justify-center text-white text-2xl">
                    ⏱️
                </div>
                <div>
                    <div class="text-xs text-tr-muted">Block Time</div>
                    <div class="text-lg font-bold text-tr-ink">{{ $status['block_time'] }} วินาที</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Gas and Supply Information --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        {{-- Gas Price --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-4">
                <div class="text-5xl">⛽</div>
                <span class="px-3 py-1 bg-opacity-20 text-xs font-semibold tr-card">
                    Real-time
                </span>
            </div>
            <p class="text-white text-opacity-80 text-sm mb-1">Gas Price</p>
            <p class="text-4xl font-bold">{{ number_format((float)$status['gas_price_gwei'], 2) }}</p>
            <p class="text-xs text-white text-opacity-70 mt-2">Gwei ({{ number_format((float)$status['gas_price']) }} Wei)</p>
        </div>

        {{-- Total Supply --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-4">
                <div class="text-5xl">💎</div>
            </div>
            <p class="text-white text-opacity-80 text-sm mb-1">Total Supply</p>
            <p class="text-4xl font-bold">{{ number_format((float)$status['total_supply']) }}</p>
            <p class="text-xs text-white text-opacity-70 mt-2">TPIX Tokens</p>
        </div>

        {{-- Network Health --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between mb-4">
                <div class="text-5xl">❤️</div>
                <span class="px-3 py-1 bg-opacity-20 text-xs font-semibold tr-card">
                    100%
                </span>
            </div>
            <p class="text-white text-opacity-80 text-sm mb-1">Network Health</p>
            <p class="text-4xl font-bold">Excellent</p>
            <p class="text-xs text-white text-opacity-70 mt-2">เครือข่ายทำงานปกติ</p>
        </div>
    </div>

    {{-- Connection Information --}}
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <span>🔌</span>
            <span>ข้อมูลการเชื่อมต่อ</span>
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- RPC URL --}}
            <div class="dark:bg-gray-800/50/50 rounded-xl p-5 bg-tr-sunken">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                        🌍
                    </div>
                    <div>
                        <div class="text-xs text-tr-muted">RPC Endpoint</div>
                        <div class="text-sm font-semibold text-tr-ink">Remote Procedure Call</div>
                    </div>
                </div>
                <div class="p-3 tr-card" border border-white/20 dark:border-white/10>
                    <code class="text-sm text-tr-ink break-all">{{ $status['rpc_url'] }}</code>
                </div>
                <button onclick="copyToClipboard('{{ $status['rpc_url'] }}')" class="mt-3 w-full px-4 py-2 hover:bg-tr-primary-hover text-sm font-semibold rounded-xl transition bg-tr-primary text-tr-on-primary">
                    📋 Copy RPC URL
                </button>
            </div>

            {{-- Explorer URL --}}
            <div class="dark:bg-gray-800/50/50 rounded-xl p-5 bg-tr-sunken">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                        🔍
                    </div>
                    <div>
                        <div class="text-xs text-tr-muted">Block Explorer</div>
                        <div class="text-sm font-semibold text-tr-ink">Blockchain Explorer</div>
                    </div>
                </div>
                <div class="p-3 tr-card" border border-white/20 dark:border-white/10>
                    <code class="text-sm text-tr-ink break-all">{{ $status['explorer_url'] }}</code>
                </div>
                <a href="{{ $status['explorer_url'] }}" target="_blank" class="mt-3 block w-full px-4 py-2 hover:bg-tr-primary-hover text-sm font-semibold rounded-xl transition text-center bg-tr-primary text-tr-on-primary">
                    🚀 เปิด Explorer
                </a>
            </div>
        </div>
    </div>

    {{-- Network Features --}}
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <span>⚙️</span>
            <span>คุณสมบัติเครือข่าย</span>
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="flex items-center gap-3 p-4 dark:bg-opacity-20 border border-tr-success rounded-xl bg-tr-success-soft">
                <div class="text-2xl">✅</div>
                <div>
                    <div class="text-sm font-bold text-tr-success">Smart Contracts</div>
                    <div class="text-xs text-tr-success">ใช้งานได้</div>
                </div>
            </div>

            <div class="flex items-center gap-3 p-4 dark:bg-opacity-20 border border-tr-info rounded-xl bg-tr-info-soft">
                <div class="text-2xl">✅</div>
                <div>
                    <div class="text-sm font-bold text-tr-info">ERC-20 Tokens</div>
                    <div class="text-xs text-tr-info">รองรับ</div>
                </div>
            </div>

            <div class="flex items-center gap-3 p-4 dark:bg-opacity-20 border border-tr-gold-line rounded-xl bg-tr-raised">
                <div class="text-2xl">✅</div>
                <div>
                    <div class="text-sm font-bold text-tr-gold-ink">NFT Support</div>
                    <div class="text-xs text-tr-gold-ink">รองรับ ERC-721</div>
                </div>
            </div>

            <div class="flex items-center gap-3 p-4 dark:bg-opacity-20 border border-tr-warning rounded-xl bg-tr-warning-soft">
                <div class="text-2xl">✅</div>
                <div>
                    <div class="text-sm font-bold text-tr-warning">Fast Transactions</div>
                    <div class="text-xs text-tr-warning">{{ $status['block_time'] }}s block time</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Connection Test --}}
    <div class="rounded-xl p-6 bg-tr-raised">
        <h2 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-2">
            <span>🧪</span>
            <span>ทดสอบการเชื่อมต่อ</span>
        </h2>
        <p class="text-sm text-tr-muted mb-4">
            ทดสอบการเชื่อมต่อกับ TPIX Blockchain เพื่อตรวจสอบสถานะการทำงาน
        </p>
        <button
            onclick="testConnection()"
            class="px-6 py-3 text-white font-semibold rounded-xl transform transition duration-300 bg-tr-success-fill"
        >
            <span class="flex items-center gap-2">
                <span>🔄</span>
                <span id="testBtnText">ทดสอบการเชื่อมต่อ</span>
            </span>
        </button>
        <div id="testResult" class="mt-4 hidden"></div>
    </div>
</div>

@push('scripts')
<script>
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        alert('คัดลอกไปยังคลิปบอร์ดแล้ว!');
    }).catch(err => {
        console.error('Failed to copy:', err);
    });
}

async function testConnection() {
    const btn = document.querySelector('button[onclick="testConnection()"]');
    const btnText = document.getElementById('testBtnText');
    const resultDiv = document.getElementById('testResult');

    // Disable button
    btn.disabled = true;
    btnText.textContent = 'กำลังทดสอบ...';

    try {
        const response = await fetch('{{ route('admin.tpix.check-connection') }}');
        const data = await response.json();

        if (data.success) {
            resultDiv.className = 'mt-4 p-4 dark:bg-opacity-30 border border-tr-success rounded-xl bg-tr-success-soft';
            resultDiv.innerHTML = `
                <div class="flex items-center gap-3">
                    <div class="text-3xl">✅</div>
                    <div>
                        <div class="font-bold text-tr-success">${data.message}</div>
                        <div class="text-sm text-tr-success">Block Number: ${data.block_number}</div>
                    </div>
                </div>
            `;
        } else {
            throw new Error(data.message);
        }
    } catch (error) {
        resultDiv.className = 'mt-4 p-4 dark:bg-opacity-30 border border-tr-danger rounded-xl bg-tr-danger-soft';
        resultDiv.innerHTML = `
            <div class="flex items-center gap-3">
                <div class="text-3xl">❌</div>
                <div>
                    <div class="font-bold text-tr-danger">เชื่อมต่อล้มเหลว</div>
                    <div class="text-sm text-tr-danger">${error.message}</div>
                </div>
            </div>
        `;
    } finally {
        resultDiv.classList.remove('hidden');
        btn.disabled = false;
        btnText.textContent = 'ทดสอบการเชื่อมต่อ';
    }
}
</script>
@endpush
@endsection
