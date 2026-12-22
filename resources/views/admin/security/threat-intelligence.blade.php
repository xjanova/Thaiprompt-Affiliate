@extends('layouts.admin-royal')

@section('title', 'Threat Intelligence Dashboard')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Threat Intelligence" icon="fa-globe" sub="รายงานและข้อมูล IP ที่เป็นภัยคุกคามจากทั่วโลก" :back="route('admin.security.index')">
        <button type="button" id="updateThreatBtn" class="tr-btn tr-btn-success"><i class="fas fa-rotate" aria-hidden="true"></i>อัปเดตข้อมูล</button>
    </x-royal.page-header>

    <!-- Progress Bar (Hidden by default) -->
    <div id="updateProgress" class="tr-card p-5 hidden">
        <div class="flex items-center gap-4 mb-3">
            <i class="fas fa-spinner fa-spin text-tr-success text-2xl" aria-hidden="true"></i>
            <div class="flex-1 min-w-0">
                <p class="font-semibold text-tr-ink">กำลังอัปเดต Threat Intelligence</p>
                <p id="progressMessage" class="text-sm text-tr-muted">เริ่มต้นการอัปเดต...</p>
            </div>
            <p id="progressPercentage" class="text-2xl font-bold text-tr-success">0%</p>
        </div>
        <div class="w-full rounded-full h-3 overflow-hidden bg-tr-sunken">
            <div id="progressBar" class="h-3 rounded-full transition-all duration-300 bg-tr-navy" style="width: 0%"></div>
        </div>
    </div>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ภัยคุกคามทั้งหมด" icon="fa-triangle-exclamation" tone="danger" :value="number_format($stats['total_threats'] ?? 0)" />
        <x-royal.kpi label="ความเชื่อมั่นสูง" icon="fa-star" tone="warning" :value="number_format($stats['high_confidence'] ?? 0)" />
        <x-royal.kpi label="แหล่งข้อมูลที่ใช้" icon="fa-database" tone="info" :value="count($stats['by_source'] ?? [])" />
        <x-royal.kpi label="อัปเดตล่าสุด" icon="fa-clock" tone="success" :value="($stats['last_update'] ?? null) ? \Carbon\Carbon::parse($stats['last_update'])->diffForHumans() : 'ยังไม่เคย'" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="แยกตามประเภท" icon="fa-chart-pie">
            @forelse($threatsByType as $threat)
            <div class="mb-3">
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm font-medium text-tr-ink">{{ ['proxy' => 'Proxy', 'vpn' => 'VPN', 'tor' => 'Tor', 'spam' => 'Spam', 'abuse' => 'Abuse', 'malware' => 'Malware', 'scanner' => 'Scanner'][$threat->threat_type] ?? 'อื่น ๆ' }}</span>
                    <span class="text-sm font-bold text-tr-ink">{{ number_format($threat->count) }}</span>
                </div>
                <div class="w-full rounded-full h-2 bg-tr-sunken">
                    <div class="h-2 rounded-full bg-tr-navy" style="width: {{ $stats['total_threats'] > 0 ? ($threat->count / $stats['total_threats']) * 100 : 0 }}%"></div>
                </div>
            </div>
            @empty
            <x-royal.empty icon="fa-chart-pie" title="ยังไม่มีข้อมูล" />
            @endforelse
        </x-royal.card>
        <x-royal.card title="แยกตามแหล่งข้อมูล" icon="fa-database">
            @forelse($threatsBySource as $source)
            <div class="mb-3">
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm font-medium text-tr-ink">{{ ['firehol' => 'Firehol', 'abuseipdb' => 'AbuseIPDB', 'ipqualityscore' => 'IPQualityScore'][$source->source] ?? $source->source }}</span>
                    <span class="text-sm font-bold text-tr-ink">{{ number_format($source->count) }}</span>
                </div>
                <div class="w-full rounded-full h-2 bg-tr-sunken">
                    <div class="h-2 rounded-full bg-tr-navy" style="width: {{ $stats['total_threats'] > 0 ? ($source->count / $stats['total_threats']) * 100 : 0 }}%"></div>
                </div>
            </div>
            @empty
            <x-royal.empty icon="fa-database" title="ยังไม่มีข้อมูล" />
            @endforelse
        </x-royal.card>

        <x-royal.card title="ตรวจสอบ IP" icon="fa-magnifying-glass">
            <div x-data="{
                    checking: false, result: null,
                    async check() {
                        this.checking = true;
                        try {
                            const r = await fetch('{{ route('admin.security.threat-intelligence.check') }}', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                body: JSON.stringify({ ip_address: this.$refs.ipInput.value })
                            });
                            const data = await r.json();
                            if (! r.ok) throw new Error(data.message || 'ตรวจสอบไม่สำเร็จ');
                            this.result = data;
                        } catch (e) {
                            this.result = null;
                            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: e.message } }));
                        }
                        this.checking = false;
                    }
                }">
                <form @submit.prevent="check()" class="flex flex-col sm:flex-row xl:flex-col 2xl:flex-row gap-2">
                    <input type="text" x-ref="ipInput" placeholder="192.168.1.1" class="tr-input flex-1 font-mono" required aria-label="IP Address">
                    <button type="submit" :disabled="checking" class="tr-btn tr-btn-primary">
                        <span x-text="checking ? 'กำลังตรวจสอบ...' : 'ตรวจสอบ'"></span>
                    </button>
                </form>
                <div x-show="result" x-cloak class="mt-4 p-3 rounded-lg bg-tr-sunken">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="text-lg font-bold font-mono text-tr-ink break-all" x-text="result?.ip"></span>
                        <span x-show="result?.is_threat" class="px-2 py-1 text-tr-danger text-xs font-semibold rounded bg-tr-danger-soft">THREAT</span>
                        <span x-show="!result?.is_threat" class="px-2 py-1 text-tr-success text-xs font-semibold rounded bg-tr-success-soft">SAFE</span>
                    </div>
                    <template x-if="result?.local_threat">
                        <div class="text-sm text-tr-ink">
                            <p><strong>Type:</strong> <span x-text="result.local_threat.threat_type"></span></p>
                            <p><strong>Source:</strong> <span x-text="result.local_threat.source"></span></p>
                            <p><strong>Confidence:</strong> <span x-text="result.local_threat.confidence_score"></span>%</p>
                        </div>
                    </template>
                </div>
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="ตัวกรองข้อมูล" icon="fa-filter">
        <form method="GET" action="{{ route('admin.security.threat-intelligence') }}" class="space-y-4">
            <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-8 gap-3">
                <!-- IP Address -->
                <div>
                    <label class="tr-label">IP Address</label>
                    <input class="tr-input" type="text" name="ip_address" value="{{ request('ip_address') }}"
                           placeholder="Search IP..."
                          >
                </div>

                <!-- Threat Type -->
                <div>
                    <label class="tr-label">ประเภทภัย</label>
                    <select class="tr-select" name="threat_type">
                        <option value="">-- ทั้งหมด --</option>
                        @foreach($threatTypes as $type)
                        <option value="{{ $type }}" {{ request('threat_type') == $type ? 'selected' : '' }}>
                            {{ ucfirst($type) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <!-- Source -->
                <div>
                    <label class="tr-label">แหล่งข้อมูล</label>
                    <select class="tr-select" name="source">
                        <option value="">-- ทั้งหมด --</option>
                        @foreach($sources as $source)
                        <option value="{{ $source }}" {{ request('source') == $source ? 'selected' : '' }}>
                            {{ ucfirst($source) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <!-- Per Page -->
                <div>
                    <label class="tr-label">แสดงต่อหน้า</label>
                    <select class="tr-select" name="per_page">
                        <option value="10" {{ request('per_page') == 10 ? 'selected' : '' }}>10</option>
                        <option value="20" {{ request('per_page', 20) == 20 ? 'selected' : '' }}>20</option>
                        <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
                        <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100</option>
                    </select>
                </div>

                <!-- Confidence Min -->
                <div>
                    <label class="tr-label">ความเชื่อมั่นต่ำสุด</label>
                    <input class="tr-input" type="number" name="confidence_min" value="{{ request('confidence_min') }}"
                           min="0" max="100" placeholder="0"
                          >
                </div>

                <!-- Confidence Max -->
                <div>
                    <label class="tr-label">ความเชื่อมั่นสูงสุด</label>
                    <input class="tr-input" type="number" name="confidence_max" value="{{ request('confidence_max') }}"
                           min="0" max="100" placeholder="100"
                          >
                </div>

                <!-- Date From -->
                <div>
                    <label class="tr-label">ตั้งแต่วันที่</label>
                    <input class="tr-input" type="date" name="date_from" value="{{ request('date_from') }}"
                          >
                </div>

                <!-- Date To -->
                <div>
                    <label class="tr-label">ถึงวันที่</label>
                    <input class="tr-input" type="date" name="date_to" value="{{ request('date_to') }}"
                          >
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-1">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>ค้นหา</button>
                <a href="{{ route('admin.security.threat-intelligence') }}" class="tr-btn"><i class="fas fa-rotate-left" aria-hidden="true"></i>ล้างฟิลเตอร์</a>
            </div>
        </form>
    </x-royal.card>

    <section class="tr-card">
        <div class="tr-card-h">
            <i class="fas fa-list" aria-hidden="true"></i>
            <h2>รายการภัยล่าสุด</h2>
            <span class="tr-card-act text-sm text-tr-muted">แสดง {{ $recentThreats->count() }} จาก {{ number_format($recentThreats->total()) }} รายการ</span>
        </div>
        <div class="p-3 md:p-4">
        @if($recentThreats->count() > 0)
        @php $sortCols = ['ip_address' => 'IP Address', 'threat_type' => 'ประเภท', 'source' => 'แหล่งข้อมูล', 'confidence_score' => 'ความเชื่อมั่น', 'last_seen' => 'พบล่าสุด', 'expires_at' => 'หมดอายุ']; @endphp
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach($sortCols as $col => $label)
                        <th>
                            <a href="{{ request()->fullUrlWithQuery(['sort_by' => $col, 'sort_order' => request('sort_order') === 'asc' ? 'desc' : 'asc']) }}" class="inline-flex items-center gap-1 hover:text-tr-ink">
                                {{ $label }}
                                @if(request('sort_by') === $col)
                                    <i class="fas {{ request('sort_order') === 'asc' ? 'fa-caret-up' : 'fa-caret-down' }}" aria-hidden="true"></i>
                                @endif
                            </a>
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentThreats as $threat)
                    @php
                        $tone = ['red' => 'text-tr-danger bg-tr-danger-soft', 'orange' => 'text-tr-warning bg-tr-warning-soft', 'yellow' => 'text-tr-warning bg-tr-warning-soft', 'blue' => 'text-tr-info bg-tr-info-soft', 'green' => 'text-tr-success bg-tr-success-soft'][$threat->getThreatTypeBadgeColor()] ?? 'text-tr-ink bg-tr-sunken';
                    @endphp
                    <tr>
                        <td data-label="IP Address"><span class="font-mono font-medium break-all">{{ $threat->ip_address }}</span></td>
                        <td data-label="ประเภท"><span class="px-2 py-1 text-xs font-semibold rounded-full {{ $tone }}">{{ $threat->getThreatTypeLabel() }}</span></td>
                        <td data-label="แหล่งข้อมูล">{{ $threat->source }}</td>
                        <td data-label="ความเชื่อมั่น">
                            <div class="inline-flex items-center gap-2">
                                <div class="w-16 rounded-full h-2 bg-tr-sunken">
                                    <div class="h-2 rounded-full {{ $threat->confidence_score >= 70 ? 'bg-tr-danger-fill' : ($threat->confidence_score >= 50 ? 'bg-tr-warning-fill' : 'bg-tr-success-fill') }}" style="width: {{ $threat->confidence_score }}%"></div>
                                </div>
                                <span class="font-semibold">{{ $threat->confidence_score }}%</span>
                            </div>
                        </td>
                        <td data-label="พบล่าสุด" class="text-tr-muted">{{ $threat->last_seen?->diffForHumans() ?? '-' }}</td>
                        <td data-label="หมดอายุ" class="text-tr-muted">{{ $threat->expires_at?->diffForHumans() ?? 'ไม่หมดอายุ' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">
            {{ $recentThreats->links('components.royal.pagination') }}
        </div>
        @else
        <x-royal.empty icon="fa-magnifying-glass" title="ยังไม่มีข้อมูลภัยคุกคาม" text="กดปุ่ม อัปเดตข้อมูล เพื่อดึงข้อมูล Threat Intelligence" />
        @endif
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const updateBtn = document.getElementById('updateThreatBtn');
    const progressDiv = document.getElementById('updateProgress');
    const progressBar = document.getElementById('progressBar');
    const progressMessage = document.getElementById('progressMessage');
    const progressPercentage = document.getElementById('progressPercentage');

    let pollInterval = null;

    // Update button click handler
    updateBtn.addEventListener('click', function() {
        // Disable button
        updateBtn.disabled = true;
        updateBtn.classList.add('opacity-50', 'cursor-not-allowed');

        // Show progress div
        progressDiv.classList.remove('hidden');

        // Reset progress
        updateProgress(0, 'กำลังส่งคำสั่งอัปเดต...');

        // งานจริงรันเบื้องหลังหลายนาที response แค่บอกว่ารับคำสั่งแล้ว ต้อง poll จนจบ
        fetch('{{ route('admin.security.threat-intelligence.update') }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateProgress(0, data.message);
                startPolling();
            } else {
                showError(data.message || 'เกิดข้อผิดพลาดในการอัปเดต');
            }
        })
        .catch(error => {
            console.error('Update error:', error);
            showError('เกิดข้อผิดพลาดในการเชื่อมต่อ');
        });
    });

    function startPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
        }

        pollInterval = setInterval(() => {
            fetch('{{ route('admin.security.threat-intelligence.progress') }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.is_running) {
                    updateProgress(data.percentage, data.message);
                } else if (data.percentage === 100) {
                    updateProgress(100, data.message);
                    stopPolling();
                    setTimeout(() => {
                        // Reload page to show updated stats
                        window.location.reload();
                    }, 2000);
                } else {
                    // progress หมดอายุแล้ว = งานไม่ได้เริ่มหรือหยุดกลางทาง
                    showError('ไม่พบงานอัปเดตที่กำลังทำงาน กรุณาลองใหม่อีกครั้ง');
                }
            })
            .catch(error => {
                console.error('Polling error:', error);
            });
        }, 3000);
    }

    function stopPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    function updateProgress(percentage, message) {
        progressBar.style.width = percentage + '%';
        progressPercentage.textContent = percentage + '%';
        progressMessage.textContent = message;
    }

    function showError(message) {
        stopPolling();
        progressDiv.classList.add('hidden');
        updateBtn.disabled = false;
        updateBtn.classList.remove('opacity-50', 'cursor-not-allowed');

        window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message } }));
    }
});
</script>
@endpush
