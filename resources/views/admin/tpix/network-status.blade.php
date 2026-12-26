@extends('layouts.admin-royal')

@section('title', 'TPIX Network Status')

@section('content')
@php($trOffline = ! empty($networkInfo['error']))
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="สถานะเครือข่าย TPIX" icon="fa-network-wired" sub="สถานะและข้อมูลเครือข่าย TPIX Blockchain" :back="route('admin.tpix.dashboard')">
        <x-royal.status :tone="$trOffline ? 'danger' : 'success'" :icon="$trOffline ? 'fa-circle-xmark' : 'fa-circle-check'" :label="$trOffline ? 'เชื่อมต่อไม่ได้' : 'Online'" />
    </x-royal.page-header>

    @if($trOffline)
        <x-royal.alert tone="danger">เชื่อมต่อ TPIX Blockchain ไม่ได้ ตรวจค่า RPC แล้วกดทดสอบการเชื่อมต่ออีกครั้ง</x-royal.alert>
    @endif

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Network Name" :value="$status['network_name']" icon="fa-tag" />
        <x-royal.kpi label="Chain ID" :value="$status['chain_id']" icon="fa-link" />
        <x-royal.kpi label="Current Block" :value="number_format((float) $status['block_number'])" icon="fa-cube" />
        <x-royal.kpi label="Block Time" :value="$status['block_time']" unit="วินาที" icon="fa-stopwatch" />
        <x-royal.kpi label="Gas Price" :value="number_format((float) $status['gas_price_gwei'], 2)" unit="Gwei" icon="fa-gas-pump" :note="number_format((float) $status['gas_price']).' Wei'" />
        <x-royal.kpi label="Total Supply" :value="number_format((float) $status['total_supply'])" unit="TPIX" icon="fa-coins" />
    </div>

    <x-royal.card title="ข้อมูลการเชื่อมต่อ" icon="fa-plug">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4" x-data="{ copy(text) { navigator.clipboard.writeText(text).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกแล้ว' })).catch(() => $dispatch('notify', { type: 'error', message: 'คัดลอกไม่สำเร็จ' })) } }">
            @foreach([['RPC Endpoint', $status['rpc_url'], 'fa-server'], ['Block Explorer', $status['explorer_url'], 'fa-magnifying-glass']] as [$trLabel, $trUrl, $trIcon])
                <div class="p-4 rounded-lg border border-tr-line">
                    <div class="font-semibold text-tr-ink"><i class="fas {{ $trIcon }} text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $trLabel }}</div>
                    <code class="block mt-2 p-3 rounded-lg bg-tr-sunken text-sm text-tr-ink break-all">{{ $trUrl }}</code>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <button type="button" class="tr-btn" x-on:click="copy(@js($trUrl))"><i class="fas fa-copy" aria-hidden="true"></i>คัดลอก</button>
                        @if($trLabel === 'Block Explorer' && \Illuminate\Support\Str::startsWith($trUrl, ['http://', 'https://']))
                            <a href="{{ $trUrl }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>เปิด Explorer</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </x-royal.card>

    <x-royal.card title="ทดสอบการเชื่อมต่อ" icon="fa-flask">
        <div x-data="{ busy: false, ok: null, text: '',
                async test() {
                    this.busy = true; this.ok = null;
                    try {
                        const data = await (await fetch(@js(route('admin.tpix.check-connection')), { headers: { Accept: 'application/json' } })).json();
                        this.ok = !!data.success;
                        this.text = data.success ? data.message + ' · Block Number: ' + data.block_number : data.message;
                    } catch (e) { this.ok = false; this.text = 'เรียกตรวจสอบไม่สำเร็จ'; }
                    this.busy = false;
                } }">
            <p class="text-sm text-tr-muted mb-3">ทดสอบการเชื่อมต่อกับ TPIX Blockchain เพื่อตรวจสอบสถานะการทำงาน</p>
            <button type="button" class="tr-btn tr-btn-primary" x-on:click="test()" :disabled="busy">
                <i class="fas fa-rotate" :class="busy && 'fa-spin'" aria-hidden="true"></i><span x-text="busy ? 'กำลังทดสอบ...' : 'ทดสอบการเชื่อมต่อ'">ทดสอบการเชื่อมต่อ</span>
            </button>
            <div x-show="ok !== null" x-cloak class="tr-alert mt-3" :class="ok ? 'is-success' : 'is-danger'" role="status">
                <i class="fas" :class="ok ? 'fa-circle-check' : 'fa-circle-xmark'" aria-hidden="true"></i><div x-text="text"></div>
            </div>
        </div>
    </x-royal.card>
</div>
@endsection
