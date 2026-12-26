@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@php
    // หา key ปัจจุบัน (กรณีดูเฉพาะ key เดียว)
    $currentKey = $keyId ? \App\Models\AiApiKey::find($keyId) : null;
    $logsUrl = $keyId ? route('admin.ai-api-keys.key.logs', $keyId) : route('admin.ai-api-keys.logs');
@endphp
<div x-data="logsView()">
    <x-royal.page-header :title="($keyId && $currentKey) ? 'ประวัติการเรียก · '.$currentKey->name : 'ประวัติการเรียก AI'" icon="fa-clock-rotate-left"
        :sub="'ประวัติการใช้งาน API Keys'.($logs->total() > 0 ? ' ('.number_format($logs->total()).' รายการ)' : '')"
        :back="($keyId && $currentKey) ? route('admin.ai-api-keys.provider', $currentKey->provider) : route('admin.ai-api-keys.index')" />

    <div class="space-y-4 md:space-y-5">
        <section class="tr-card">
            <x-royal.toolbar :action="$logsUrl">
                @unless($keyId)
                    <select name="provider" class="tr-select" aria-label="Provider">
                        <option value="">ทุก Provider</option>
                        @foreach($providers as $key => $name)
                            <option value="{{ $key }}" @selected(request('provider') === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                @endunless
                <select name="success" class="tr-select" aria-label="สถานะ">
                    <option value="">ทุกสถานะ</option>
                    <option value="false" @selected(request('success') === 'false')>ล้มเหลวเท่านั้น</option>
                    <option value="true" @selected(request('success') === 'true')>สำเร็จเท่านั้น</option>
                </select>
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>เวลา</th>
                            @unless($keyId)<th>Key</th>@endunless
                            <th>Type</th><th>Model</th><th>สถานะ</th><th class="num">Tokens</th><th class="num">เวลาตอบ</th><th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $log->created_at->format('d/m/Y') }}<span class="sub">{{ $log->created_at->format('H:i:s') }} น.</span></span></td>
                                @unless($keyId)
                                    <td data-label="Key">
                                        @if($log->apiKey)
                                            <span>{{ $log->apiKey->name }}<span class="sub">{{ \App\Models\AiApiKey::PROVIDERS[$log->apiKey->provider] ?? $log->apiKey->provider }}</span></span>
                                        @else
                                            <span class="tr-hint">ลบแล้ว</span>
                                        @endif
                                    </td>
                                @endunless
                                <td data-label="Type"><span class="tr-code">{{ $log->request_type ?? '-' }}</span></td>
                                <td data-label="Model">{{ $log->model ?? '-' }}</td>
                                <td data-label="สถานะ">
                                    <x-royal.status :value="$log->is_success ? 'success' : 'failed'" :label="$log->is_success ? 'สำเร็จ' : 'ล้มเหลว'" />
                                </td>
                                <td data-label="Tokens" class="num">
                                    <span>{{ number_format($log->total_tokens) }}
                                        @if($log->input_tokens || $log->output_tokens)<span class="sub">in {{ number_format($log->input_tokens) }} / out {{ number_format($log->output_tokens) }}</span>@endif
                                    </span>
                                </td>
                                <td data-label="เวลาตอบ" class="num">{{ $log->response_time_ms !== null ? number_format($log->response_time_ms).' ms' : '-' }}</td>
                                <td data-label="Error">
                                    @if(! empty($log->error_message))
                                        <button type="button" class="tr-rowlink text-tr-danger max-w-[20rem] truncate" title="คลิกเพื่อดูเต็ม"
                                                @click="showLog({ time: @js($log->created_at->format('d/m/Y H:i:s')), key: @js($log->apiKey?->name ?? 'ลบแล้ว'), error: @js($log->error_message) })">
                                            {{ \Illuminate\Support\Str::limit($log->error_message, 80) }}
                                        </button>
                                    @else
                                        <span class="tr-hint">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="full" colspan="{{ $keyId ? 7 : 8 }}"><x-royal.empty title="ยังไม่มีประวัติการเรียก" icon="fa-file-lines" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{ $logs->withQueryString()->links('components.royal.pagination') }}
    </div>

    {{-- ข้อความ error เต็ม --}}
    <div class="tr-modal" x-show="logModal.open" x-cloak x-transition.opacity
         @keydown.escape.window="logModal.open = false" @click.self="logModal.open = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="log-title">
            <div class="tr-modal-h"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><h2 id="log-title">รายละเอียด Error</h2></div>
            <div class="tr-modal-b">
                <p class="tr-hint mt-0"><span x-text="logModal.key"></span> · <span x-text="logModal.time"></span></p>
                <pre class="tr-code bg-tr-sunken border border-tr-border rounded-xl p-3 overflow-auto max-h-96 whitespace-pre-wrap break-words text-tr-danger m-0" x-text="logModal.error"></pre>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="copyError()"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอก</button>
                <button type="button" class="tr-btn tr-btn-primary" @click="logModal.open = false">ปิด</button>
            </div>
        </div>
    </div>
</div>
@endsection

{{-- scripts stack: Alpine logsView (คง state/method เดิม 100%) --}}
@push('scripts')
<script>
function logsView() {
    return {
        logModal: {
            open: false,
            time: '',
            key: '',
            error: '',
        },

        showLog(payload) {
            this.logModal = {
                open: true,
                time: payload.time || '',
                key: payload.key || '',
                error: payload.error || '',
            };
        },

        async copyError() {
            try {
                await navigator.clipboard.writeText(this.logModal.error);
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: 'คัดลอกแล้ว' } }));
            } catch (e) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'คัดลอกไม่สำเร็จ' } }));
            }
        },
    };
}
</script>
@endpush
