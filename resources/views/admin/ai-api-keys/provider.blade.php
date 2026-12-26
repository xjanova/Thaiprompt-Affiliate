@extends('layouts.admin-royal')

@section('title', $pageTitle)

@php
    $voiceOnly = in_array($provider, \App\Models\AiApiKey::VOICE_PROVIDERS, true);
    $unit = $provider === 'elevenlabs' ? 'เครดิต' : 'Tokens';
@endphp

@section('content')
<div x-data="providerDashboard()">

    <x-royal.page-header :title="$providerName" icon="fa-server" :sub="'จัดการ API Keys สำหรับ '.$providerName" :back="route('admin.ai-api-keys.index')">
        {{-- รีเฟรชสถิติ (AJAX → provider.stats → reload) --}}
        <button @click="refreshStats()" class="tr-btn" type="button">
            <i class="fas fa-rotate" :class="{ 'fa-spin': loading }"></i> รีเฟรช
        </button>
        @if($provider === 'elevenlabs')
            <a href="{{ route('admin.fortune.character-voices.index') }}" class="tr-btn"><i class="fas fa-microphone" aria-hidden="true"></i> หน้าเสียงตัวละคร</a>
        @endif
        <a href="{{ route('admin.ai-api-keys.create', $provider) }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plus"></i> เพิ่ม API Key
        </a>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
    {{-- สถิติของ provider --}}
    <x-royal.stats :items="[
        ['label' => 'Keys ทั้งหมด', 'value' => $stats['total_keys'], 'icon' => 'fa-key', 'note' => 'Active '.$stats['active_keys'].' · พร้อมใช้ '.$stats['available_keys']],
        ['label' => $unit.'ที่ใช้วันนี้', 'value' => number_format($stats['tokens_used_today']), 'icon' => 'fa-coins', 'tone' => 'warning'],
        ['label' => $unit.'ที่ใช้เดือนนี้', 'value' => number_format($stats['tokens_used_month']), 'icon' => 'fa-calendar-days'],
        ['label' => $unit.'ที่ใช้ทั้งหมด', 'value' => number_format($stats['tokens_used_total']), 'icon' => 'fa-database'],
        ['label' => 'Requests วันนี้', 'value' => number_format($stats['requests_today']), 'icon' => 'fa-arrow-trend-up'],
    ]" />

    <x-royal.card title="ตั้งค่าการวนใช้ Keys" icon="fa-arrows-rotate">
        <form class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3.5 items-end" @submit.prevent="saveSettings()">
            {{-- โหมดวนใช้ --}}
            <div>
                <label class="tr-label">โหมดวนใช้</label>
                <select x-model="currentSettings.rotation_mode" class="tr-select">
                    @foreach($rotationModes as $mode => $description)
                    <option value="{{ $mode }}">{{ $description }}</option>
                    @endforeach
                </select>
            </div>
            @unless($voiceOnly)
            {{-- Max Errors ก่อน Disable --}}
            <div>
                <label class="tr-label">Max Errors ก่อน Disable</label>
                <input type="number" x-model="currentSettings.max_consecutive_errors" min="1" max="10" class="tr-input">
            </div>
            {{-- Disable Duration (นาที) --}}
            <div>
                <label class="tr-label">Disable Duration (นาที)</label>
                <input type="number" x-model="currentSettings.disable_duration_minutes" min="1" max="1440" class="tr-input">
            </div>
            @endunless
            {{-- ปุ่มบันทึก --}}
            <div>
                <button type="submit" :disabled="savingSettings" class="tr-btn tr-btn-primary">
                    <i class="fas fa-floppy-disk" aria-hidden="true" :class="{ 'fa-spin': savingSettings }"></i>
                    <span>บันทึกการวนใช้</span>
                </button>
            </div>
        </form>
        @if($provider === 'elevenlabs')
            <p class="tr-hint mt-3 mb-0">บัญชีไหนเครดิตไม่พอ คีย์ใช้ไม่ได้ หรือไม่มีเสียงที่เลือก ระบบสลับไปบัญชีถัดไปให้ทันทีในคำขอเดียวกัน ทุกโหมด</p>
        @endif
    </x-royal.card>

    {{-- ── ตาราง Keys ── --}}
    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ชื่อ / Key</th>
                        <th>สถานะ</th>
                        <th class="num">Priority</th>
                        <th>เครดิตเหลือ</th>
                        <th class="num">{{ $unit }}วันนี้</th>
                        <th class="num">{{ $unit }}เดือนนี้</th>
                        {{-- (2026-10-30) ราคาโมเดล + ค่าใช้จ่ายเดือนนี้ --}}
                        @unless($provider === 'elevenlabs')
                        <th title="ราคาทางการของค่าย (USD) — เข้า = input, ออก = output, cache = input ที่ cache ไว้">ราคา (USD / 1M)</th>
                        <th title="ประมาณจาก input/output tokens ใน usage logs เดือนนี้ × ราคาโมเดล (ไม่รวมส่วนลด cache)">ค่าใช้จ่ายเดือนนี้</th>
                        @endunless
                        <th class="num">Requests</th>
                        <th>ใช้ล่าสุด</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($keys as $key)
                    <tr>
                        {{-- ชื่อ / Key --}}
                        <td data-label="ชื่อ / Key">
                            <div class="flex flex-col">
                                <span class="font-semibold text-tr-ink">{{ $key['name'] }}</span>
                                <span class="text-tr-muted text-xs font-mono">{{ $key['masked_key'] }}</span>
                            </div>
                        </td>
                        {{-- สถานะ + badge ต่างๆ --}}
                        <td data-label="สถานะ">
                            <div class="flex flex-wrap gap-1 items-center">
                                {{-- (2026-05-01) Critical state — สูงสุด priority --}}
                                @if(!empty($key['is_critical']))
                                <span class="tr-pill is-danger" title="{{ $key['last_error'] }}">ล็อก — คีย์มีปัญหา</span>
                                @elseif($key['is_available'] && $key['credit']['tone'] === 'danger')
                                <span class="tr-pill is-danger">เครดิตหมด</span>
                                @elseif($key['is_available'])
                                <span class="tr-pill is-success">พร้อมใช้</span>
                                @elseif($key['is_active'])
                                <span class="tr-pill is-warning">
                                    @if($key['disabled_until'])
                                        พัก — กลับมา {{ $key['disabled_until'] }}
                                    @elseif(! $key['is_tested'])
                                        ยังไม่ผ่านการทดสอบ — ไม่ถูกใช้
                                    @else
                                        ถึงเพดานที่ตั้งไว้ — พักถึงรอบใหม่
                                    @endif
                                </span>
                                @else
                                <span class="tr-pill is-danger">ปิดใช้งาน</span>
                                @endif

                                {{-- Health-check attempts (1/3, 2/3, 3/3) --}}
                                @if(!empty($key['error_check_attempts']) && $key['error_check_attempts'] > 0)
                                <span class="tr-pill is-warning" title="Health-check attempts ก่อน critical">
                                    {{ $key['error_check_attempts'] }}/3
                                </span>
                                @endif

                                {{-- Per-key model badge --}}
                                @if(!empty($key['model']))
                                <span class="tr-pill is-info font-mono" title="Model สำหรับ key นี้">
                                    {{ $key['model'] }}
                                </span>
                                @endif

                                {{-- (2026-05-05) Purpose badge — แสดงวัตถุประสงค์ของ key --}}
                                @php
                                    $purposeBadges = [
                                        'free_card' => ['label' => 'ฟรี'],
                                        'prediction' => ['label' => 'ทำนายเสีย'],
                                        'prediction_deep' => ['label' => 'Deep 39'],
                                        'prediction_celtic' => ['label' => 'Celtic 99'],
                                        'chat' => ['label' => 'แชท'],
                                        // (2026-05-23) Paid chat — LAST RESORT badge สีฟ้าเข้ม
                                        'chat_paid' => ['label' => 'แชทพิเศษ'],
                                        'sensitive' => ['label' => 'Sensitive'],
                                        'tts' => ['label' => 'TTS'],
                                        // (2026-05-23) purpose='any' = DEPRECATED — Pool ไม่ pick
                                        'any' => ['label' => 'any (DEPRECATED)'],
                                    ];
                                    // (2026-05-23) ห้าม default 'any' — ถ้าไม่ระบุ ให้เป็น null
                                    $purpose = $key['purpose'] ?? null;
                                @endphp
                                @if($purpose && isset($purposeBadges[$purpose]))
                                <span class="tr-pill" title="วัตถุประสงค์: {{ $purpose }}">
                                    {{ $purposeBadges[$purpose]['label'] }}
                                </span>
                                @endif

                                @if($key['consecutive_errors'] > 0)
                                {{-- Clickable error badge — เปิด modal แสดง last_error + ปุ่มไปดู logs ทั้งหมด --}}
                                <button type="button"
                                        @click="showErrorDetail({
                                            id: {{ $key['id'] }},
                                            name: @js($key['name']),
                                            consecutive_errors: {{ $key['consecutive_errors'] }},
                                            last_error: @js($key['last_error'] ?? ''),
                                            last_error_at: @js($key['last_error_at'] ?? ''),
                                        })"
                                        class="tr-pill is-danger border-0 cursor-pointer"
                                        title="คลิกเพื่อดู error message">
                                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>{{ $key['consecutive_errors'] }} errors
                                </button>
                                @endif
                            </div>
                        </td>
                        {{-- Priority --}}
                        <td data-label="Priority" class="num">
                            <span class="text-sm text-tr-ink">{{ $key['priority'] }}</span>
                        </td>
                        <td data-label="เครดิตเหลือ">@include('admin.ai-api-keys._credit', ['key' => $key])</td>
                        {{-- Tokens วันนี้ + progress bar --}}
                        <td data-label="{{ $unit }}วันนี้" class="num">
                            <div class="flex flex-col">
                                <span class="text-sm text-tr-ink">{{ number_format($key['tokens_used_today']) }}</span>
                                @if($key['tokens_limit_daily'])
                                <div class="border border-tr-border bg-tr-sunken w-20 h-1.5 rounded-full mt-1 ml-auto overflow-hidden">
                                    <div class="h-full rounded-full" style="width:{{ min(100, $key['daily_usage_percent']) }}%; background:var(--tr-{{ $key['daily_usage_percent'] >= 90 ? 'danger' : ($key['daily_usage_percent'] >= 70 ? 'warning' : 'success') }})"></div>
                                </div>
                                <span class="text-tr-muted text-xs mt-0.5">{{ $key['daily_usage_percent'] }}%</span>
                                @endif
                            </div>
                        </td>
                        {{-- Tokens เดือนนี้ + progress bar --}}
                        <td data-label="{{ $unit }}เดือนนี้" class="num">
                            <div class="flex flex-col">
                                <span class="text-sm text-tr-ink">{{ number_format($key['tokens_used_month']) }}</span>
                                @if($key['tokens_limit_monthly'])
                                <div class="border border-tr-border bg-tr-sunken w-20 h-1.5 rounded-full mt-1 ml-auto overflow-hidden">
                                    <div class="h-full rounded-full" style="width:{{ min(100, $key['monthly_usage_percent']) }}%; background:var(--tr-{{ $key['monthly_usage_percent'] >= 90 ? 'danger' : ($key['monthly_usage_percent'] >= 70 ? 'warning' : 'success') }})"></div>
                                </div>
                                <span class="text-tr-muted text-xs mt-0.5">{{ $key['monthly_usage_percent'] }}%</span>
                                @endif
                            </div>
                        </td>
                        @unless($provider === 'elevenlabs')
                        {{-- ราคาโมเดลที่ key นี้ใช้จริง --}}
                        <td data-label="ราคา (USD / 1M)">
                            @php $price = $key['pricing'] ?? null; @endphp
                            @if($price === null)
                                <span class="text-tr-muted text-sm" title="{{ $key['resolved_model'] ?? '-' }}">ไม่ทราบราคา</span>
                            @elseif($price['free'])
                                <span class="tr-pill is-success">ฟรี</span>
                            @elseif($price['unit'] === 'chars')
                                <div class="text-sm font-mono">${{ rtrim(rtrim(number_format($price['input'], 2), '0'), '.') }}</div>
                                <div class="text-tr-muted text-xs">ต่อ 1M ตัวอักษร</div>
                            @else
                                <div class="text-sm font-mono" title="เข้า (input) / ออก (output)">
                                    ${{ rtrim(rtrim(number_format($price['input'], 4), '0'), '.') }} / ${{ rtrim(rtrim(number_format($price['output'], 4), '0'), '.') }}
                                </div>
                                <div class="text-tr-muted text-xs">
                                    เข้า / ออก
                                    @if($price['cached'] !== null)
                                        · cache ${{ rtrim(rtrim(number_format($price['cached'], 4), '0'), '.') }}
                                    @endif
                                </div>
                            @endif
                        </td>
                        {{-- ค่าใช้จ่ายเดือนนี้ (ประมาณ) --}}
                        <td data-label="ค่าใช้จ่ายเดือนนี้">
                            <span class="tr-num text-sm font-bold text-tr-ink">≈ ${{ number_format($key['cost_month_usd'] ?? 0, 2) }}</span>
                            @if(!empty($key['cost_month_partial']))
                                <div class="text-xs text-tr-warning" title="มี token ของโมเดลที่ไม่รู้ราคา — ยอดจริงสูงกว่านี้">+ บางส่วนไม่ทราบราคา</div>
                            @endif
                        </td>
                        @endunless
                        {{-- Requests --}}
                        <td data-label="Requests" class="num">
                            <span class="text-sm text-tr-ink">{{ number_format($key['requests_today']) }}</span>
                        </td>
                        {{-- ใช้ล่าสุด --}}
                        <td data-label="ใช้ล่าสุด">
                            <span class="text-tr-muted text-sm">{{ $key['last_used_at'] ?? 'ยังไม่ใช้งาน' }}</span>
                        </td>
                        {{-- จัดการ: ปุ่มหลัก + เมนู ⋯ --}}
                        <td class="act">
                            <a href="{{ route('admin.ai-api-keys.edit', $key['id']) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                            @component('admin.users._row-menu')
                                <button @click="testKey({{ $key['id'] }})" type="button" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบ</button>
                                <button @click="toggleKey({{ $key['id'] }})" type="button" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas {{ $key['is_active'] ? 'fa-toggle-off' : 'fa-toggle-on' }}" aria-hidden="true"></i> {{ $key['is_active'] ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}</button>
                                @if($key['consecutive_errors'] > 0)
                                    <button @click="resetErrors({{ $key['id'] }})" type="button" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต Errors</button>
                                @endif
                                <a href="{{ route('admin.ai-api-keys.key.logs', $key['id']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการเรียก</a>
                                <button @click="deleteKey({{ $key['id'] }}, @js($key['name']))" type="button" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                            @endcomponent
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td class="full" colspan="11">
                            <x-royal.empty icon="fa-key" :title="'ยังไม่มี API Key สำหรับ '.$providerName">
                                <a href="{{ route('admin.ai-api-keys.create', $provider) }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม API Key</a>
                            </x-royal.empty>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>

    {{-- รายละเอียด error ของคีย์ที่คลิก --}}
    <div class="tr-modal" x-show="errorModal.open" x-cloak x-transition.opacity
         @keydown.escape.window="errorModal.open = false" @click.self="errorModal.open = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="err-title">
            <div class="tr-modal-h"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><h2 id="err-title">Error ล่าสุดของ <span x-text="errorModal.name"></span></h2></div>
            <div class="tr-modal-b space-y-3">
                <p class="tr-hint m-0"><span x-text="errorModal.consecutive_errors"></span> errors ติดต่อกัน<span x-show="errorModal.last_error_at"> · เกิดเมื่อ <span x-text="errorModal.last_error_at"></span></span></p>
                <pre class="tr-code bg-tr-sunken border border-tr-border rounded-xl p-3 overflow-auto max-h-72 whitespace-pre-wrap break-words text-tr-danger m-0" x-show="errorModal.last_error" x-text="errorModal.last_error"></pre>
                <p class="text-tr-muted m-0" x-show="!errorModal.last_error">ยังไม่มีข้อความ error ที่บันทึกไว้</p>
                <a :href="`/admin/ai-api-keys/${errorModal.id}/logs`" class="tr-link"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ดูประวัติการเรียกทั้งหมดของคีย์นี้</a>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="resetErrors(errorModal.id); errorModal.open = false"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต Errors</button>
                <button type="button" class="tr-btn tr-btn-primary" @click="errorModal.open = false">ปิด</button>
            </div>
        </div>
    </div>
</div>
@endsection

{{-- scripts stack: Alpine providerDashboard (คง endpoint/method/payload/CSRF เดิม 100%) --}}
@include('admin.ai-api-keys._credit-script')
@push('scripts')
<script>
function providerDashboard() {
    return {
        loading: false,
        savingSettings: false,
        currentSettings: @json($settings),
        ...aiKeyCredits(@json(collect($keys)->mapWithKeys(fn ($k) => [$k['id'] => $k['credit']]))),

        // Error detail modal state
        errorModal: {
            open: false,
            id: null,
            name: '',
            consecutive_errors: 0,
            last_error: '',
            last_error_at: '',
        },

        // เปิด modal แสดง error detail (เรียกจาก clickable badge)
        showErrorDetail(payload) {
            this.errorModal = {
                open: true,
                id: payload.id,
                name: payload.name || '',
                consecutive_errors: payload.consecutive_errors || 0,
                last_error: payload.last_error || '',
                last_error_at: payload.last_error_at || '',
            };
        },

        async refreshStats() {
            this.loading = true;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.provider.stats', $provider) }}');
                const data = await response.json();
                if (data.success) {
                    // Refresh page to update table data
                    window.location.reload();
                }
            } catch (error) {
                console.error('Error:', error);
            } finally {
                this.loading = false;
            }
        },

        async saveSettings() {
            this.savingSettings = true;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.provider.settings', $provider) }}', {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(this.currentSettings)
                });
                const data = await response.json();
                if (data.success) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: 'บันทึกการวนใช้แล้ว มีผลกับงานถัดไปทันที' } }));
                } else {
                    this.fail(data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาด' } }));
            } finally {
                this.savingSettings = false;
            }
        },

        fail(message) {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: message || 'ทำรายการไม่สำเร็จ' } }));
        },

        async toggleKey(id) {
            try {
                const response = await fetch(`/admin/ai-api-keys/${id}/toggle`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    this.fail(data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                this.fail();
            }
        },

        async testKey(id) {
            try {
                const response = await fetch(`/admin/ai-api-keys/${id}/test`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: data.success ? 'success' : 'error', message: data.message } }));
                // สถานะ/เครดิตในตารางเปลี่ยนตามผลทดสอบ — เว้นให้อ่านข้อความก่อน
                setTimeout(() => window.location.reload(), data.success ? 1200 : 3500);
            } catch (error) {
                console.error('Error:', error);
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาดในการทดสอบ' } }));
            }
        },

        async resetErrors(id) {
            try {
                const response = await fetch(`/admin/ai-api-keys/${id}/reset-errors`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    this.fail(data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                this.fail();
            }
        },

        async deleteKey(id, name) {
            if (! await trAsk(`ต้องการลบ API Key "${name}" หรือไม่?`, { title: 'ลบ API Key', ok: 'ลบ', tone: 'danger' })) return;

            try {
                const response = await fetch(`/admin/ai-api-keys/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    this.fail(data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                this.fail();
            }
        }
    };
}
</script>
@endpush
