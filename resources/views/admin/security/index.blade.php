@extends('layouts.admin-v3')

@section('title', 'ความปลอดภัย')

@section('own-errors', '1')

@section('content')
<div x-data="{ activeTab: 'dashboard' }" class="space-y-6">
    <!-- Page Header -->
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-tr-ink">🛡️ ระบบความปลอดภัย</h1>
    </div>

    <!-- Tab Navigation -->
    <div class="tr-card" border border-white/20 dark:border-white/10>
        <div class="border-b border-tr-border">
            <nav class="flex -mb-px">
                <button @click="activeTab = 'dashboard'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'dashboard', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'dashboard' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">📊</span>
                        Dashboard
                    </span>
                </button>

                <button @click="activeTab = 'turnstile'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'turnstile', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'turnstile' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">🤖</span>
                        Cloudflare Turnstile
                    </span>
                </button>

                <button @click="activeTab = 'ratelimit'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'ratelimit', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'ratelimit' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">⏱️</span>
                        Rate Limiting
                    </span>
                </button>

                <button @click="activeTab = 'autoban'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'autoban', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'autoban' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">🚨</span>
                        Auto-Ban
                    </span>
                </button>

                <button @click="activeTab = 'ipmanagement'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'ipmanagement', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'ipmanagement' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">🚫</span>
                        IP Blocking
                    </span>
                </button>

                <button @click="activeTab = 'logs'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'logs', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'logs' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">📝</span>
                        Security Logs
                    </span>
                </button>

                <button @click="activeTab = 'threat'"
                        :class="{ 'border-tr-info text-tr-info': activeTab === 'threat', 'border-transparent text-tr-muted hover:text-tr-ink hover:border-tr-border': activeTab !== 'threat' }"
                        class="px-6 py-4 text-sm font-medium border-b-2 transition-colors duration-200">
                    <span class="flex items-center">
                        <span class="text-lg mr-2">🌍</span>
                        Threat Intelligence
                    </span>
                </button>
            </nav>
        </div>

        <!-- Tab Contents -->
        <div class="p-6">
            <!-- Dashboard Tab -->
            <div x-show="activeTab === 'dashboard'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <div class="space-y-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-tr-ink">สถิติความปลอดภัย</h3>
                        <a href="{{ route('admin.security.analytics') }}"
                           class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                            <span>📊</span>
                            <span>View Full Analytics</span>
                        </a>
                    </div>

                    <!-- Statistics Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <!-- Blocked IPs -->
                        <div class="rounded-xl p-6 text-white bg-tr-navy">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-white/85 text-sm font-medium">IP ที่ถูกบล็อก</p>
                                    <p class="text-3xl font-bold mt-2">{{ number_format($stats['total_blocked_ips']) }}</p>
                                </div>
                                <div class="text-5xl opacity-50">🚫</div>
                            </div>
                        </div>

                        <!-- Whitelisted IPs -->
                        <div class="rounded-xl p-6 text-white bg-tr-navy">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-white/85 text-sm font-medium">IP Whitelist</p>
                                    <p class="text-3xl font-bold mt-2">{{ number_format($stats['total_whitelisted_ips']) }}</p>
                                </div>
                                <div class="text-5xl opacity-50">✅</div>
                            </div>
                        </div>

                        <!-- Failed Logins Today -->
                        <div class="rounded-xl p-6 text-white bg-tr-navy">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-white/85 text-sm font-medium">Login ล้มเหลววันนี้</p>
                                    <p class="text-3xl font-bold mt-2">{{ number_format($stats['failed_logins_today']) }}</p>
                                </div>
                                <div class="text-5xl opacity-50">🔒</div>
                            </div>
                        </div>

                        <!-- Rate Limit Hits Today -->
                        <div class="style="background: var(--arrow-x-accent-gradient)" rounded-xl shadow-lg p-6 text-white">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-tr-gold-ink text-sm font-medium">Rate Limit วันนี้</p>
                                    <p class="text-3xl font-bold mt-2">{{ number_format($stats['rate_limit_hits_today']) }}</p>
                                </div>
                                <div class="text-5xl opacity-50">⏱️</div>
                            </div>
                        </div>

                        <!-- Turnstile Failures Today -->
                        <div class="style="background: var(--arrow-x-primary-gradient)" rounded-xl shadow-lg p-6 text-white">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-tr-info text-sm font-medium">Turnstile ล้มเหลววันนี้</p>
                                    <p class="text-3xl font-bold mt-2">{{ number_format($stats['turnstile_failures_today']) }}</p>
                                </div>
                                <div class="text-5xl opacity-50">🤖</div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Blocked IPs -->
                    <div class="p-6 tr-card" border border-white/20 dark:border-white/10>
                        <h4 class="text-md font-semibold text-tr-ink mb-4">IP ที่ถูกบล็อกล่าสุด</h4>

                        @if($blockedIps->count() > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-tr-line">
                                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">IP Address</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ประเภท</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เหตุผล</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">วันที่บล็อก</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-tr-line tr-card">
                                    @foreach($blockedIps->take(10) as $blockedIp)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-tr-ink">{{ $blockedIp->ip_address }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if($blockedIp->type === 'blacklist')
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-danger bg-tr-danger-soft">Blacklist</span>
                                            @else
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-success bg-tr-success-soft">Whitelist</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-tr-muted">{{ $blockedIp->reason ?? '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $blockedIp->created_at->diffForHumans() }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if($blockedIp->is_active)
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-success bg-tr-success-soft">Active</span>
                                            @else
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-ink bg-tr-sunken">Inactive</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <p class="text-tr-muted text-center py-8">ไม่มี IP ที่ถูกบล็อก</p>
                        @endif
                    </div>

                    <!-- Recent Security Logs -->
                    <div class="p-6 tr-card" border border-white/20 dark:border-white/10>
                        <h4 class="text-md font-semibold text-tr-ink mb-4">Security Logs ล่าสุด</h4>

                        @if($securityLogs->count() > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-tr-line">
                                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เวลา</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Event</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Location</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">IP Address</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Device</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ความรุนแรง</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-tr-line tr-card">
                                    @foreach($securityLogs->take(15) as $log)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                                        <td class="px-6 py-4 text-sm text-tr-ink">
                                            <span class="px-2 py-1 text-xs font-mono rounded bg-tr-sunken">{{ $log->event_type }}</span>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-tr-ink">
                                            @if($log->country_code)
                                            <span class="flex items-center gap-2">
                                                <span>{{ \App\Services\IpIntelligenceService::getCountryFlag($log->country_code) }}</span>
                                                <span>{{ $log->country_name }}</span>
                                            </span>
                                            @else
                                            <span class="text-tr-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-tr-ink">
                                            {{ $log->ip_address }}
                                            @if($log->is_vpn || $log->is_proxy)
                                            <span class="ml-2 px-2 py-1 text-xs font-semibold rounded-full text-tr-warning bg-tr-warning-soft">VPN/Proxy</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-tr-muted">
                                            @if($log->os || $log->browser)
                                            <div class="flex flex-col gap-1">
                                                @if($log->os)
                                                <span class="flex items-center gap-1">
                                                    <span>{{ \App\Services\UserAgentParser::getOsIcon($log->os) }}</span>
                                                    <span>{{ $log->os }}</span>
                                                </span>
                                                @endif
                                                @if($log->browser)
                                                <span class="flex items-center gap-1">
                                                    <span>{{ \App\Services\UserAgentParser::getBrowserIcon($log->browser) }}</span>
                                                    <span>{{ $log->browser }}</span>
                                                </span>
                                                @endif
                                            </div>
                                            @else
                                            <span class="text-tr-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if($log->severity === 'critical')
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-danger bg-tr-danger-soft">Critical</span>
                                            @elseif($log->severity === 'high')
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-warning bg-tr-warning-soft">High</span>
                                            @elseif($log->severity === 'medium')
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-warning bg-tr-warning-soft">Medium</span>
                                            @else
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-info bg-tr-info-soft">Low</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <p class="text-tr-muted text-center py-8">ไม่มี Security Logs</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Cloudflare Turnstile Tab -->
            <div x-show="activeTab === 'turnstile'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <form method="POST" action="{{ route('admin.security.turnstile.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="space-y-6">
                        <h3 class="text-lg font-semibold text-tr-ink mb-4">ตั้งค่า Cloudflare Turnstile</h3>

                        {{-- ⚠️ Turnstile Status Warning --}}
                        @php
                            $turnstileStatus = \App\Helpers\TurnstileHelper::getStatusInfo();
                        @endphp

                        @if($turnstileStatus['status'] === 'misconfigured')
                        {{-- 🚨 DANGER: Misconfigured Warning --}}
                        <div class="border-l-4 border-tr-danger p-4 rounded-r-xl mb-6 bg-tr-danger-soft">
                            <div class="flex items-start">
                                <div class="flex-shrink-0">
                                    <svg class="h-6 w-6 text-tr-danger" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </div>
                                <div class="ml-3">
                                    <h4 class="text-sm font-bold text-tr-danger">
                                        🚨 SECURITY WARNING: Turnstile ตั้งค่าไม่ครบ!
                                    </h4>
                                    <p class="mt-1 text-sm text-tr-danger">
                                        Turnstile <strong>เปิดใช้งาน</strong> แต่ไม่มี Site Key หรือ Secret Key ตั้งค่าไว้
                                    </p>
                                    <p class="mt-1 text-sm text-tr-danger">
                                        ⚠️ <strong>ผลลัพธ์:</strong> ระบบจะ <strong>BYPASS</strong> การตรวจสอบทั้งหมด - ไม่มีการป้องกัน bot จริง!
                                    </p>
                                    <p class="mt-2 text-sm text-tr-danger">
                                        <strong>วิธีแก้ไข:</strong> ตั้งค่า Site Key และ Secret Key จาก Cloudflare Dashboard หรือ ปิดใช้งาน Turnstile
                                    </p>
                                </div>
                            </div>
                        </div>
                        @elseif($turnstileStatus['status'] === 'active')
                        {{-- ✅ SUCCESS: Properly Configured --}}
                        <div class="border-l-4 border-tr-success p-4 rounded-r-xl mb-6 bg-tr-success-soft">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-tr-success" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span class="ml-2 text-sm font-medium text-tr-success">
                                    ✅ Turnstile ทำงานปกติ - Bot protection เปิดใช้งานและตั้งค่าครบถ้วน
                                </span>
                            </div>
                        </div>
                        @else
                        {{-- ℹ️ INFO: Disabled --}}
                        <div class="border-l-4 border-tr-border p-4 rounded-r-xl mb-6 bg-tr-sunken">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-tr-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span class="ml-2 text-sm font-medium text-tr-ink">
                                    ℹ️ Turnstile ปิดใช้งาน - Bot protection ไม่ได้เปิดใช้งาน
                                </span>
                            </div>
                        </div>
                        @endif

                        <!-- Enable Turnstile -->
                        <div class="flex items-center">
                            <input type="checkbox" name="turnstile_enabled" id="turnstile_enabled"
                                   {{ config('turnstile.enabled') ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                            <label for="turnstile_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                เปิดใช้งาน Cloudflare Turnstile
                            </label>
                        </div>

                        <!-- Site Key -->
                        <div>
                            <label for="turnstile_site_key" class="block text-sm font-medium text-tr-ink mb-2">Site Key</label>
                            <input type="text" name="turnstile_site_key" id="turnstile_site_key"
                                   value="{{ old('turnstile_site_key', config('turnstile.site_key')) }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent"
                                   placeholder="1x00000000000000000000AA">
                            <p class="mt-1 text-sm text-tr-muted">Site Key ที่ได้จาก Cloudflare Dashboard</p>
                        </div>

                        <!-- Secret Key -->
                        <div>
                            <label for="turnstile_secret_key" class="block text-sm font-medium text-tr-ink mb-2">Secret Key</label>
                            <input type="text" name="turnstile_secret_key" id="turnstile_secret_key"
                                   value="{{ old('turnstile_secret_key', config('turnstile.secret_key')) }}"
                                   class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent"
                                   placeholder="1x0000000000000000000000000000000AA">
                            <p class="mt-1 text-sm text-tr-muted">Secret Key ที่ได้จาก Cloudflare Dashboard</p>
                        </div>

                        <!-- Admin Bypass -->
                        <div class="flex items-center">
                            <input type="checkbox" name="turnstile_bypass_admin" id="turnstile_bypass_admin"
                                   {{ config('turnstile.bypass_admin') ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                            <label for="turnstile_bypass_admin" class="ml-2 text-sm font-medium text-tr-ink">
                                ยกเว้น Admin จากการตรวจสอบ Turnstile
                            </label>
                        </div>

                        <!-- Theme -->
                        <div>
                            <label for="turnstile_theme" class="block text-sm font-medium text-tr-ink mb-2">ธีม</label>
                            <select name="turnstile_theme" id="turnstile_theme"
                                    class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                <option value="auto" {{ config('turnstile.theme') === 'auto' ? 'selected' : '' }}>Auto</option>
                                <option value="light" {{ config('turnstile.theme') === 'light' ? 'selected' : '' }}>Light</option>
                                <option value="dark" {{ config('turnstile.theme') === 'dark' ? 'selected' : '' }}>Dark</option>
                            </select>
                        </div>

                        <!-- Size -->
                        <div>
                            <label for="turnstile_size" class="block text-sm font-medium text-tr-ink mb-2">ขนาด</label>
                            <select name="turnstile_size" id="turnstile_size"
                                    class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                <option value="normal" {{ config('turnstile.size') === 'normal' ? 'selected' : '' }}>Normal</option>
                                <option value="compact" {{ config('turnstile.size') === 'compact' ? 'selected' : '' }}>Compact</option>
                            </select>
                        </div>

                        <!-- Protection Points -->
                        <div>
                            <h4 class="text-sm font-medium text-tr-ink mb-3">จุดป้องกัน</h4>
                            <div class="space-y-2">
                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_login" id="turnstile_login"
                                           {{ config('turnstile.points.login') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_login" class="ml-2 text-sm text-tr-ink">หน้า Login</label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_register" id="turnstile_register"
                                           {{ config('turnstile.points.register') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_register" class="ml-2 text-sm text-tr-ink">หน้า Register</label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_password_change" id="turnstile_password_change"
                                           {{ config('turnstile.points.password_change') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_password_change" class="ml-2 text-sm text-tr-ink">การเปลี่ยนรหัสผ่าน</label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_profile_update" id="turnstile_profile_update"
                                           {{ config('turnstile.points.profile_update') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_profile_update" class="ml-2 text-sm text-tr-ink">การแก้ไขโปรไฟล์</label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_withdrawal" id="turnstile_withdrawal"
                                           {{ config('turnstile.points.withdrawal_request') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_withdrawal" class="ml-2 text-sm text-tr-ink">การถอนเงิน</label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="turnstile_affiliate_app" id="turnstile_affiliate_app"
                                           {{ config('turnstile.points.affiliate_application') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="turnstile_affiliate_app" class="ml-2 text-sm text-tr-ink">การสมัคร Affiliate</label>
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-6 py-2 font-semibold rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                                บันทึกการตั้งค่า
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Rate Limiting Tab -->
            <div x-show="activeTab === 'ratelimit'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <form method="POST" action="{{ route('admin.security.rate-limiting.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="space-y-6">
                        <h3 class="text-lg font-semibold text-tr-ink mb-4">ตั้งค่า Rate Limiting</h3>

                        <!-- Enable Rate Limiting -->
                        <div class="flex items-center">
                            <input type="checkbox" name="rate_limiting_enabled" id="rate_limiting_enabled"
                                   {{ config('ratelimit.enabled') ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                            <label for="rate_limiting_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                เปิดใช้งาน Rate Limiting
                            </label>
                        </div>

                        <!-- Login Rate Limiting Settings -->
                        <div class="dark:bg-gray-800/50/50 rounded-xl p-4 bg-tr-sunken">
                            <h4 class="text-sm font-medium text-tr-ink mb-3">การ Login</h4>

                            <div class="space-y-4">
                                <div>
                                    <label for="rate_limit_login_max_attempts" class="block text-sm font-medium text-tr-ink mb-2">
                                        จำนวนครั้งสูงสุดที่พยายาม Login
                                    </label>
                                    <input type="number" name="rate_limit_login_max_attempts" id="rate_limit_login_max_attempts"
                                           value="{{ old('rate_limit_login_max_attempts', config('ratelimit.login.max_attempts')) }}"
                                           min="1" max="50"
                                           class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                    <p class="mt-1 text-sm text-tr-muted">จำนวนครั้งที่อนุญาตให้พยายาม Login ล้มเหลวได้</p>
                                </div>

                                <div>
                                    <label for="rate_limit_login_decay_minutes" class="block text-sm font-medium text-tr-ink mb-2">
                                        เวลารีเซ็ตจำนวนครั้ง (นาที)
                                    </label>
                                    <input type="number" name="rate_limit_login_decay_minutes" id="rate_limit_login_decay_minutes"
                                           value="{{ old('rate_limit_login_decay_minutes', config('ratelimit.login.decay_minutes')) }}"
                                           min="1" max="1440"
                                           class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                    <p class="mt-1 text-sm text-tr-muted">ระยะเวลาที่จะรีเซ็ตจำนวนครั้งที่พยายาม</p>
                                </div>

                                <div>
                                    <label for="rate_limit_login_lockout_minutes" class="block text-sm font-medium text-tr-ink mb-2">
                                        เวลาล็อกบัญชี (นาที)
                                    </label>
                                    <input type="number" name="rate_limit_login_lockout_minutes" id="rate_limit_login_lockout_minutes"
                                           value="{{ old('rate_limit_login_lockout_minutes', config('ratelimit.login.lockout_minutes')) }}"
                                           min="1" max="1440"
                                           class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                    <p class="mt-1 text-sm text-tr-muted">ระยะเวลาที่จะล็อกไม่ให้ Login ได้</p>
                                </div>
                            </div>
                        </div>

                        <div class="border border-tr-info rounded-xl p-4 bg-tr-info-soft">
                            <p class="text-sm text-tr-info">
                                <strong>คำแนะนำ:</strong> การตั้งค่า Rate Limiting ช่วยป้องกันการโจมตีแบบ Brute Force
                                โดยจำกัดจำนวนครั้งที่สามารถพยายาม Login ได้ในระยะเวลาหนึ่ง
                            </p>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-6 py-2 font-semibold rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                                บันทึกการตั้งค่า
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Auto-Ban Settings Tab -->
            <div x-show="activeTab === 'autoban'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <form method="POST" action="{{ route('admin.security.auto-ban.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="space-y-6">
                        <h3 class="text-lg font-semibold text-tr-ink mb-4">ตั้งค่า Auto-Ban System</h3>

                        <!-- Enable Auto-Ban -->
                        <div class="flex items-center">
                            <input type="checkbox" name="auto_ban_enabled" id="auto_ban_enabled"
                                   {{ config('autoban.enabled') ? 'checked' : '' }}
                                   class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                            <label for="auto_ban_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                เปิดใช้งาน Auto-Ban System
                            </label>
                        </div>

                        <!-- Failed Login Auto-Ban -->
                        <div class="border border-tr-danger rounded-xl p-6 bg-tr-danger-soft">
                            <div class="flex items-center mb-4">
                                <span class="text-2xl mr-3">🔒</span>
                                <h4 class="text-md font-semibold text-tr-ink">Failed Login Auto-Ban</h4>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-center">
                                    <input type="checkbox" name="auto_ban_failed_login_enabled" id="auto_ban_failed_login_enabled"
                                           {{ config('autoban.failed_login.enabled') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-danger border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="auto_ban_failed_login_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        เปิดใช้งาน
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">จำนวนครั้ง (Threshold)</label>
                                        <input type="number" name="auto_ban_failed_login_threshold"
                                               value="{{ old('auto_ban_failed_login_threshold', config('autoban.failed_login.threshold')) }}"
                                               min="1" max="100"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">ครั้ง</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ช่วงเวลา (Time Window)</label>
                                        <input type="number" name="auto_ban_failed_login_time_window"
                                               value="{{ old('auto_ban_failed_login_time_window', config('autoban.failed_login.time_window')) }}"
                                               min="1" max="1440"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">นาที</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ระยะเวลาแบน (Ban Duration)</label>
                                        <input type="number" name="auto_ban_failed_login_ban_duration"
                                               value="{{ old('auto_ban_failed_login_ban_duration', config('autoban.failed_login.ban_duration')) }}"
                                               min="1" max="10080"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">นาที ({{ round(config('autoban.failed_login.ban_duration') / 60, 1) }} ชม.)</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Turnstile Failure Auto-Ban -->
                        <div class="border border-tr-info rounded-xl p-6 bg-tr-info-soft">
                            <div class="flex items-center mb-4">
                                <span class="text-2xl mr-3">🤖</span>
                                <h4 class="text-md font-semibold text-tr-ink">Turnstile Failure Auto-Ban</h4>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-center">
                                    <input type="checkbox" name="auto_ban_turnstile_enabled" id="auto_ban_turnstile_enabled"
                                           {{ config('autoban.turnstile_failure.enabled') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="auto_ban_turnstile_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        เปิดใช้งาน
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">จำนวนครั้ง</label>
                                        <input type="number" name="auto_ban_turnstile_threshold"
                                               value="{{ old('auto_ban_turnstile_threshold', config('autoban.turnstile_failure.threshold')) }}"
                                               min="1" max="100"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ช่วงเวลา (นาที)</label>
                                        <input type="number" name="auto_ban_turnstile_time_window"
                                               value="{{ old('auto_ban_turnstile_time_window', config('autoban.turnstile_failure.time_window')) }}"
                                               min="1" max="1440"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ระยะเวลาแบน (นาที)</label>
                                        <input type="number" name="auto_ban_turnstile_ban_duration"
                                               value="{{ old('auto_ban_turnstile_ban_duration', config('autoban.turnstile_failure.ban_duration')) }}"
                                               min="1" max="10080"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">{{ round(config('autoban.turnstile_failure.ban_duration') / 60, 1) }} ชม.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Rate Limit Auto-Ban -->
                        <div class="border border-tr-gold-line rounded-xl p-6 bg-tr-raised">
                            <div class="flex items-center mb-4">
                                <span class="text-2xl mr-3">⏱️</span>
                                <h4 class="text-md font-semibold text-tr-ink">Rate Limit Auto-Ban</h4>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-center">
                                    <input type="checkbox" name="auto_ban_rate_limit_enabled" id="auto_ban_rate_limit_enabled"
                                           {{ config('autoban.rate_limit.enabled') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-gold-ink border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="auto_ban_rate_limit_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        เปิดใช้งาน
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">จำนวนครั้ง</label>
                                        <input type="number" name="auto_ban_rate_limit_threshold"
                                               value="{{ old('auto_ban_rate_limit_threshold', config('autoban.rate_limit.threshold')) }}"
                                               min="1" max="100"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ช่วงเวลา (นาที)</label>
                                        <input type="number" name="auto_ban_rate_limit_time_window"
                                               value="{{ old('auto_ban_rate_limit_time_window', config('autoban.rate_limit.time_window')) }}"
                                               min="1" max="1440"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">ระยะเวลาแบน (นาที)</label>
                                        <input type="number" name="auto_ban_rate_limit_ban_duration"
                                               value="{{ old('auto_ban_rate_limit_ban_duration', config('autoban.rate_limit.ban_duration')) }}"
                                               min="1" max="10080"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">{{ round(config('autoban.rate_limit.ban_duration') / 60, 1) }} ชม.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Email Notifications -->
                        <div class="border border-tr-success rounded-xl p-6 bg-tr-success-soft">
                            <div class="flex items-center mb-4">
                                <span class="text-2xl mr-3">📧</span>
                                <h4 class="text-md font-semibold text-tr-ink">Email Notifications</h4>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-center">
                                    <input type="checkbox" name="auto_ban_notifications_enabled" id="auto_ban_notifications_enabled"
                                           {{ config('autoban.notifications.enabled') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-success border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="auto_ban_notifications_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        เปิดใช้งานการแจ้งเตือน
                                    </label>
                                </div>

                                <div class="flex items-center">
                                    <input type="checkbox" name="auto_ban_email_enabled" id="auto_ban_email_enabled"
                                           {{ config('autoban.notifications.email.enabled') ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-success border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="auto_ban_email_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        ส่งอีเมล
                                    </label>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-tr-ink mb-2">อีเมลผู้รับ (คั่นด้วย comma)</label>
                                    <input type="text" name="auto_ban_email_recipients"
                                           value="{{ old('auto_ban_email_recipients', config('autoban.notifications.email.recipients')) }}"
                                           class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                                           placeholder="admin@example.com, security@example.com">
                                    <p class="mt-1 text-xs text-tr-muted">อีเมลที่จะได้รับการแจ้งเตือนเมื่อมี IP ถูก Auto-Ban</p>
                                </div>
                            </div>
                        </div>

                        <!-- Info Box -->
                        <div class="border border-tr-warning rounded-xl p-4 bg-tr-warning-soft">
                            <div class="flex items-start">
                                <span class="text-2xl mr-3">💡</span>
                                <div>
                                    <h5 class="font-semibold text-tr-warning mb-2">คำอธิบาย Auto-Ban System</h5>
                                    <ul class="text-sm text-tr-warning space-y-1 list-disc list-inside">
                                        <li><strong>Threshold:</strong> จำนวนครั้งที่ล้มเหลวก่อนแบน IP</li>
                                        <li><strong>Time Window:</strong> ช่วงเวลาที่นับจำนวนครั้ง (นาที)</li>
                                        <li><strong>Ban Duration:</strong> ระยะเวลาที่แบน IP (นาที)</li>
                                        <li>ตัวอย่าง: 10 ครั้ง / 30 นาที → แบน 1440 นาที (24 ชม.) หมายความว่า ถ้า Login ล้มเหลว 10 ครั้งใน 30 นาที จะถูกแบน IP เป็นเวลา 24 ชั่วโมง</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-6 py-2 font-semibold rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                                บันทึกการตั้งค่า Auto-Ban
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- IP Management Tab -->
            <div x-show="activeTab === 'ipmanagement'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <div class="space-y-6" x-data="{ showAddModal: false }">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-tr-ink">จัดการ IP Blocking</h3>
                        <button @click="showAddModal = true"
                                class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                            <span>➕</span>
                            <span>เพิ่ม IP</span>
                        </button>
                    </div>

                    <!-- Add IP Modal -->
                    <div x-show="showAddModal"
                         x-cloak
                         @click.self="showAddModal = false"
                         class="fixed inset-0 bg-opacity-50 flex items-center justify-center z-50 bg-tr-navy"
                         style="display: none;">
                        <div class="max-w-2xl w-full mx-4 max-h-[90vh] overflow-y-auto tr-card" border border-white/20 dark:border-white/10>
                            <div class="p-6">
                                <div class="flex justify-between items-center mb-6">
                                    <h3 class="text-xl font-semibold text-tr-ink">เพิ่ม IP Address</h3>
                                    <button @click="showAddModal = false" class="text-tr-muted hover:text-tr-ink">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>

                                <form method="POST" action="{{ route('admin.security.ip.block') }}" class="space-y-6" x-data="{ ipType: 'single' }">
                                    @csrf

                                    <!-- IP Type Selection -->
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">
                                            ประเภท IP <span class="text-tr-danger">*</span>
                                        </label>
                                        <div class="grid grid-cols-3 gap-3">
                                            <label class="relative flex items-center justify-center p-3 border rounded-xl cursor-pointer transition-all"
                                                   :class="ipType === 'single' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:border-tr-info'">
                                                <input type="radio" name="ip_type" value="single" x-model="ipType" class="sr-only" checked>
                                                <div class="text-center">
                                                    <div class="text-2xl mb-1">🎯</div>
                                                    <div class="text-sm font-medium">Single IP</div>
                                                    <div class="text-xs text-tr-muted">IP เดียว</div>
                                                </div>
                                            </label>

                                            <label class="relative flex items-center justify-center p-3 border rounded-xl cursor-pointer transition-all"
                                                   :class="ipType === 'range' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:border-tr-info'">
                                                <input type="radio" name="ip_type" value="range" x-model="ipType" class="sr-only">
                                                <div class="text-center">
                                                    <div class="text-2xl mb-1">↔️</div>
                                                    <div class="text-sm font-medium">IP Range</div>
                                                    <div class="text-xs text-tr-muted">ช่วง IP</div>
                                                </div>
                                            </label>

                                            <label class="relative flex items-center justify-center p-3 border rounded-xl cursor-pointer transition-all"
                                                   :class="ipType === 'cidr' ? 'border-tr-info bg-tr-info-soft' : 'border-tr-border hover:border-tr-info'">
                                                <input type="radio" name="ip_type" value="cidr" x-model="ipType" class="sr-only">
                                                <div class="text-center">
                                                    <div class="text-2xl mb-1">🌐</div>
                                                    <div class="text-sm font-medium">CIDR</div>
                                                    <div class="text-xs text-tr-muted">Class IP</div>
                                                </div>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Single IP Address -->
                                    <div x-show="ipType === 'single'" x-transition>
                                        <label for="ip_address" class="block text-sm font-medium text-tr-ink mb-2">
                                            IP Address <span class="text-tr-danger">*</span>
                                        </label>
                                        <input type="text"
                                               name="ip_address"
                                               id="ip_address"
                                               placeholder="192.168.1.1 หรือ 2001:0db8:85a3::8a2e:0370:7334"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                        <p class="mt-1 text-xs text-tr-muted">รองรับทั้ง IPv4 และ IPv6</p>
                                    </div>

                                    <!-- IP Range -->
                                    <div x-show="ipType === 'range'" x-transition>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">
                                            ช่วง IP Address <span class="text-tr-danger">*</span>
                                        </label>
                                        <div class="grid grid-cols-2 gap-3">
                                            <div>
                                                <input type="text"
                                                       name="ip_range_start"
                                                       placeholder="เริ่มต้น: 192.168.1.1"
                                                       class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                                <p class="mt-1 text-xs text-tr-muted">IP เริ่มต้น</p>
                                            </div>
                                            <div>
                                                <input type="text"
                                                       name="ip_range_end"
                                                       placeholder="สิ้นสุด: 192.168.1.255"
                                                       class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                                <p class="mt-1 text-xs text-tr-muted">IP สิ้นสุด</p>
                                            </div>
                                        </div>
                                        <p class="mt-2 text-xs text-tr-info">
                                            💡 ตัวอย่าง: 192.168.1.1 ถึง 192.168.1.255 (256 IP addresses)
                                        </p>
                                    </div>

                                    <!-- CIDR Notation -->
                                    <div x-show="ipType === 'cidr'" x-transition>
                                        <label for="ip_cidr" class="block text-sm font-medium text-tr-ink mb-2">
                                            CIDR Notation <span class="text-tr-danger">*</span>
                                        </label>
                                        <input type="text"
                                               name="ip_cidr"
                                               id="ip_cidr"
                                               placeholder="192.168.1.0/24 หรือ 2001:db8::/32"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                        <p class="mt-1 text-xs text-tr-muted">รูปแบบ CIDR เช่น 192.168.1.0/24 (256 addresses)</p>
                                        <div class="mt-2 p-3 border border-tr-info rounded-xl bg-tr-info-soft">
                                            <p class="text-xs text-tr-info font-medium mb-1">📚 CIDR ที่ใช้บ่อย:</p>
                                            <ul class="text-xs text-tr-info space-y-1">
                                                <li>• /32 = 1 IP (Single host)</li>
                                                <li>• /24 = 256 IPs (Class C)</li>
                                                <li>• /16 = 65,536 IPs (Class B)</li>
                                                <li>• /8 = 16,777,216 IPs (Class A)</li>
                                            </ul>
                                        </div>
                                    </div>

                                    <!-- Type -->
                                    <div>
                                        <label for="type" class="block text-sm font-medium text-tr-ink mb-2">
                                            ประเภท <span class="text-tr-danger">*</span>
                                        </label>
                                        <select name="type"
                                                id="type"
                                                required
                                                class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                            <option value="blacklist">🚫 Blacklist (บล็อก)</option>
                                            <option value="whitelist">✅ Whitelist (อนุญาต)</option>
                                        </select>
                                        <p class="mt-1 text-xs text-tr-muted">
                                            Blacklist จะบล็อกการเข้าถึง / Whitelist จะอนุญาตเสมอ (ข้าม Auto-Ban)
                                        </p>
                                    </div>

                                    <!-- Reason -->
                                    <div>
                                        <label for="reason" class="block text-sm font-medium text-tr-ink mb-2">
                                            เหตุผล
                                        </label>
                                        <textarea name="reason"
                                                  id="reason"
                                                  rows="3"
                                                  maxlength="500"
                                                  placeholder="ระบุเหตุผลในการบล็อกหรือเพิ่ม IP นี้..."
                                                  class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent"></textarea>
                                        <p class="mt-1 text-xs text-tr-muted">สูงสุด 500 ตัวอักษร (ไม่จำเป็น)</p>
                                    </div>

                                    <!-- Expires At -->
                                    <div>
                                        <label for="expires_at" class="block text-sm font-medium text-tr-ink mb-2">
                                            วันหมดอายุ
                                        </label>
                                        <input type="datetime-local"
                                               name="expires_at"
                                               id="expires_at"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-transparent">
                                        <p class="mt-1 text-xs text-tr-muted">
                                            ถ้าไม่ระบุจะเป็นการบล็อก/อนุญาตแบบถาวร
                                        </p>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div class="flex justify-end gap-3 pt-4 border-t">
                                        <button type="button"
                                                @click="showAddModal = false"
                                                class="px-6 py-2 border border-tr-border text-tr-ink rounded-xl hover:bg-tr-sunken dark:bg-gray-800/50/50 transition">
                                            ยกเลิก
                                        </button>
                                        <button type="submit"
                                                class="px-6 py-2 font-semibold rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                                            เพิ่ม IP
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Blocked IPs Table -->
                    @if($blockedIps->count() > 0)
                    <div class="overflow-x-auto tr-card" border border-white/20 dark:border-white/10>
                        <table class="min-w-full divide-y divide-tr-line">
                            <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">IP Type</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">IP Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ประเภท</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เหตุผล</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">บล็อกโดย</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">วันที่บล็อก</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">หมดอายุ</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">การดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-tr-line tr-card">
                                @foreach($blockedIps as $blockedIp)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($blockedIp->ip_type === 'single')
                                        <span class="px-2 py-1 text-xs font-semibold rounded text-tr-info bg-tr-info-soft">🎯 Single</span>
                                        @elseif($blockedIp->ip_type === 'range')
                                        <span class="px-2 py-1 text-xs font-semibold rounded text-tr-gold-ink bg-tr-raised">↔️ Range</span>
                                        @elseif($blockedIp->ip_type === 'cidr')
                                        <span class="px-2 py-1 text-xs font-semibold rounded text-tr-info bg-tr-info-soft">🌐 CIDR</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm font-mono text-tr-ink">
                                        {{ $blockedIp->getIpDisplay() }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($blockedIp->type === 'blacklist')
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-danger bg-tr-danger-soft">Blacklist</span>
                                        @else
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-success bg-tr-success-soft">Whitelist</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-tr-muted">{{ $blockedIp->reason ?? '-' }}</td>
                                    <td class="px-6 py-4 text-sm text-tr-muted">{{ $blockedIp->blocker->name ?? 'System' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $blockedIp->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        {{ $blockedIp->expires_at ? $blockedIp->expires_at->format('Y-m-d H:i') : 'ถาวร' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($blockedIp->is_active)
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-success bg-tr-success-soft">Active</span>
                                        @else
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-ink bg-tr-sunken">Inactive</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        <form method="POST" action="{{ route('admin.security.ip.unblock', $blockedIp->id) }}" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-tr-danger hover:text-tr-danger" onclick="return confirm('คุณต้องการลบ IP นี้หรือไม่?')">
                                                ลบ
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="mt-4">
                        {{ $blockedIps->links('components.royal.pagination') }}
                    </div>
                    @else
                    <div class="p-8 tr-card" border border-white/20 dark:border-white/10>
                        <p class="text-tr-muted text-center">ไม่มี IP ที่ถูกบล็อก</p>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Threat Intelligence Tab -->
            <div x-show="activeTab === 'threat'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <div class="space-y-6">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-tr-ink">🌍 Global Threat Intelligence</h3>
                        <a href="{{ route('admin.security.threat-intelligence') }}"
                           class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                            <span>📊</span>
                            <span>View Full Dashboard</span>
                        </a>
                    </div>

                    <!-- Settings Form -->
                    <form method="POST" action="{{ route('admin.security.threat-intelligence.settings') }}">
                        @csrf
                        @method('PUT')

                        <div class="space-y-6">
                            <!-- Enable Threat Intelligence -->
                            <div class="border border-tr-gold-line rounded-xl p-6 bg-tr-raised">
                                <div class="flex items-center mb-4">
                                    <input type="checkbox" name="threat_intelligence_enabled" id="threat_intelligence_enabled"
                                           {{ \App\Models\Setting::get('threat_intelligence_enabled', false) ? 'checked' : '' }}
                                           class="w-4 h-4 text-tr-gold-ink border-tr-field rounded focus:ring-tr-gold-line">
                                    <label for="threat_intelligence_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                        เปิดใช้งาน Global Threat Intelligence
                                    </label>
                                </div>

                                <p class="text-sm text-tr-ink mb-4">
                                    ระบบจะตรวจสอบและบล็อก IP ที่อยู่ในบล็อกลิสต์ทั่วโลกโดยอัตโนมัติ จากแหล่งข้อมูลที่น่าเชื่อถือ
                                </p>

                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                    <div class="flex items-center">
                                        <input type="checkbox" name="threat_block_proxy" id="threat_block_proxy"
                                               {{ \App\Models\Setting::get('threat_block_proxy', false) ? 'checked' : '' }}
                                               class="w-4 h-4 text-tr-warning border-tr-field rounded">
                                        <label for="threat_block_proxy" class="ml-2 text-sm text-tr-ink">🔀 Proxy</label>
                                    </div>

                                    <div class="flex items-center">
                                        <input type="checkbox" name="threat_block_vpn" id="threat_block_vpn"
                                               {{ \App\Models\Setting::get('threat_block_vpn', false) ? 'checked' : '' }}
                                               class="w-4 h-4 text-tr-warning border-tr-field rounded">
                                        <label for="threat_block_vpn" class="ml-2 text-sm text-tr-ink">🔒 VPN</label>
                                    </div>

                                    <div class="flex items-center">
                                        <input type="checkbox" name="threat_block_tor" id="threat_block_tor"
                                               {{ \App\Models\Setting::get('threat_block_tor', false) ? 'checked' : '' }}
                                               class="w-4 h-4 text-tr-gold-ink border-tr-field rounded">
                                        <label for="threat_block_tor" class="ml-2 text-sm text-tr-ink">🧅 Tor</label>
                                    </div>

                                    <div class="flex items-center">
                                        <input type="checkbox" name="threat_block_abuse" id="threat_block_abuse"
                                               {{ \App\Models\Setting::get('threat_block_abuse', false) ? 'checked' : '' }}
                                               class="w-4 h-4 text-tr-danger border-tr-field rounded">
                                        <label for="threat_block_abuse" class="ml-2 text-sm text-tr-ink">⚠️ Abuse</label>
                                    </div>
                                </div>

                                <p class="mt-4 text-xs text-tr-warning">
                                    ⚠️ ฟีด Proxy มี residential และ mobile proxy ซึ่งอาจตรงกับ IP ลูกค้าจริง ควรเปิดเมื่อวัดผลกระทบแล้วเท่านั้น
                                </p>
                                <p class="mt-1 text-xs text-tr-muted">
                                    ช่อง Abuse รวม Scanner, Spam และ Malware · ตอนนี้ยังไม่มีฟีด VPN และ Tor
                                </p>
                            </div>

                            <!-- Confidence Threshold -->
                            <div>
                                <label for="threat_confidence_threshold" class="block text-sm font-medium text-tr-ink mb-2">
                                    Confidence Threshold (%)
                                </label>
                                <input type="number" name="threat_confidence_threshold" id="threat_confidence_threshold"
                                       value="{{ old('threat_confidence_threshold', \App\Models\Setting::get('threat_confidence_threshold', \App\Models\ThreatIp::DEFAULT_CONFIDENCE_THRESHOLD)) }}"
                                       min="0" max="100"
                                       class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                <p class="mt-1 text-xs text-tr-muted">
                                    บล็อกเฉพาะ IP ที่มีคะแนนความน่าเชื่อถือมากกว่าหรือเท่ากับค่านี้
                                </p>
                                <p class="mt-1 text-xs text-tr-muted">
                                    85 = เฉพาะ Firehol Level 1 · 80 = รวม Proxy ถ้าติ๊กไว้ · 75 = รวม Webserver ซึ่งจะบล็อกบอทค้นหาบางตัวด้วย
                                </p>
                            </div>

                            <!-- Auto Update Schedule -->
                            <div class="border border-tr-success rounded-xl p-6 bg-tr-success-soft" x-data="{
                                frequency: '{{ \App\Models\Setting::get('threat_update_frequency', 'daily') }}'
                            }">
                                <h4 class="text-md font-semibold text-tr-ink mb-4">⏰ ตั้งเวลาอัปเดตอัตโนมัติ</h4>

                                <div class="space-y-4">
                                    <!-- Enable Auto Update -->
                                    <div class="flex items-center">
                                        <input type="checkbox" name="threat_auto_update_enabled" id="threat_auto_update_enabled"
                                               {{ \App\Models\Setting::get('threat_auto_update_enabled', true) ? 'checked' : '' }}
                                               class="w-4 h-4 text-tr-success border-tr-field rounded focus:ring-tr-gold-line">
                                        <label for="threat_auto_update_enabled" class="ml-2 text-sm font-medium text-tr-ink">
                                            เปิดใช้งานการอัปเดตอัตโนมัติ
                                        </label>
                                    </div>

                                    <!-- Frequency Selection -->
                                    <div>
                                        <label class="block text-sm font-medium text-tr-ink mb-2">
                                            ความถี่ในการอัปเดต
                                        </label>
                                        <select name="threat_update_frequency"
                                                x-model="frequency"
                                                class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                            <option value="hourly">⏱️ ทุกชั่วโมง (Hourly)</option>
                                            <option value="daily">📅 ทุกวัน (Daily)</option>
                                            <option value="weekly">📆 ทุกสัปดาห์ (Weekly)</option>
                                            <option value="custom">⚙️ กำหนดเอง (Custom Cron)</option>
                                        </select>
                                    </div>

                                    <!-- Time Selection (for daily and weekly) -->
                                    <div x-show="frequency === 'daily' || frequency === 'weekly'" x-transition>
                                        <label for="threat_update_time" class="block text-sm font-medium text-tr-ink mb-2">
                                            เวลาที่ต้องการอัปเดต
                                        </label>
                                        <input type="time" name="threat_update_time" id="threat_update_time"
                                               value="{{ old('threat_update_time', \App\Models\Setting::get('threat_update_time', '03:00')) }}"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">
                                            แนะนำ: 03:00 (ช่วงที่เซิร์ฟเวอร์ไม่ยุ่ง)
                                        </p>
                                    </div>

                                    <!-- Day Selection (for weekly) -->
                                    <div x-show="frequency === 'weekly'" x-transition>
                                        <label for="threat_update_day" class="block text-sm font-medium text-tr-ink mb-2">
                                            วันที่ต้องการอัปเดต
                                        </label>
                                        <select name="threat_update_day" id="threat_update_day"
                                                class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                            <option value="0" {{ \App\Models\Setting::get('threat_update_day', 0) == 0 ? 'selected' : '' }}>อาทิตย์ (Sunday)</option>
                                            <option value="1" {{ \App\Models\Setting::get('threat_update_day', 0) == 1 ? 'selected' : '' }}>จันทร์ (Monday)</option>
                                            <option value="2" {{ \App\Models\Setting::get('threat_update_day', 0) == 2 ? 'selected' : '' }}>อังคาร (Tuesday)</option>
                                            <option value="3" {{ \App\Models\Setting::get('threat_update_day', 0) == 3 ? 'selected' : '' }}>พุธ (Wednesday)</option>
                                            <option value="4" {{ \App\Models\Setting::get('threat_update_day', 0) == 4 ? 'selected' : '' }}>พฤหัสบดี (Thursday)</option>
                                            <option value="5" {{ \App\Models\Setting::get('threat_update_day', 0) == 5 ? 'selected' : '' }}>ศุกร์ (Friday)</option>
                                            <option value="6" {{ \App\Models\Setting::get('threat_update_day', 0) == 6 ? 'selected' : '' }}>เสาร์ (Saturday)</option>
                                        </select>
                                    </div>

                                    <!-- Custom Cron Expression -->
                                    <div x-show="frequency === 'custom'" x-transition>
                                        <label for="threat_update_cron" class="block text-sm font-medium text-tr-ink mb-2">
                                            Cron Expression
                                        </label>
                                        <input type="text" name="threat_update_cron" id="threat_update_cron"
                                               value="{{ old('threat_update_cron', \App\Models\Setting::get('threat_update_cron', '')) }}"
                                               placeholder="0 3 * * *"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line font-mono">
                                        <div class="mt-2 p-3 border border-tr-info rounded bg-tr-info-soft">
                                            <p class="text-xs text-tr-info font-medium mb-2">📖 รูปแบบ Cron Expression:</p>
                                            <code class="text-xs text-tr-info">* * * * *</code>
                                            <p class="text-xs text-tr-info mt-1">นาที ชั่วโมง วัน เดือน วันในสัปดาห์</p>
                                            <div class="mt-2 space-y-1 text-xs text-tr-info">
                                                <p>• <code>0 3 * * *</code> - ทุกวันเวลา 03:00</p>
                                                <p>• <code>0 */6 * * *</code> - ทุก 6 ชั่วโมง</p>
                                                <p>• <code>0 0 * * 0</code> - ทุกวันอาทิตย์เวลา 00:00</p>
                                                <p>• <code>*/30 * * * *</code> - ทุก 30 นาที</p>
                                            </div>
                                            <p class="text-xs text-tr-info mt-2">
                                                🔗 <a href="https://crontab.guru/" target="_blank" class="underline hover:text-tr-info">ตรวจสอบ Cron Expression ที่ crontab.guru</a>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Current Schedule Info -->
                                    <div class="mt-4 p-3 border border-tr-warning rounded bg-tr-warning-soft">
                                        <p class="text-xs text-tr-warning">
                                            <strong>💡 สำคัญ:</strong> ต้องตั้งค่า Cron Job บนเซิร์ฟเวอร์ด้วย:
                                        </p>
                                        <code class="block mt-2 p-2 text-tr-gold text-xs rounded font-mono bg-tr-navy">
                                            * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
                                        </code>
                                        <p class="text-xs text-tr-warning mt-2">
                                            Cron job นี้จะรันทุกนาทีและ Laravel จะจัดการ schedule ที่คุณตั้งค่าไว้
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- API Keys -->
                            <div class="border border-tr-info rounded-xl p-6 bg-tr-info-soft">
                                <h4 class="text-md font-semibold text-tr-ink mb-4">🔑 API Keys (Optional)</h4>

                                <div class="space-y-4">
                                    <div>
                                        <label for="abuseipdb_api_key" class="block text-sm font-medium text-tr-ink mb-2">
                                            AbuseIPDB API Key
                                        </label>
                                        <input type="text" name="abuseipdb_api_key" id="abuseipdb_api_key"
                                               value="{{ old('abuseipdb_api_key', config('services.abuseipdb.api_key', '')) }}"
                                               placeholder="Your AbuseIPDB API Key"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">
                                            Free tier: 1,000 requests/day • <a href="https://www.abuseipdb.com/api" target="_blank" class="text-tr-info hover:underline">Get API Key</a>
                                        </p>
                                    </div>

                                    <div>
                                        <label for="ipqualityscore_api_key" class="block text-sm font-medium text-tr-ink mb-2">
                                            IPQualityScore API Key
                                        </label>
                                        <input type="text" name="ipqualityscore_api_key" id="ipqualityscore_api_key"
                                               value="{{ old('ipqualityscore_api_key', config('services.ipqualityscore.api_key', '')) }}"
                                               placeholder="Your IPQualityScore API Key"
                                               class="w-full px-4 py-2 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                        <p class="mt-1 text-xs text-tr-muted">
                                            Free tier: 5,000 requests/month • <a href="https://www.ipqualityscore.com/create-account" target="_blank" class="text-tr-info hover:underline">Get API Key</a>
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-4 p-3 border border-tr-warning rounded bg-tr-warning-soft">
                                    <p class="text-xs text-tr-warning">
                                        <strong>💡 หมายเหตุ:</strong> ระบบจะใช้ Firehol Blocklists (ฟรี) โดยอัตโนมัติ API keys ข้างต้นเป็น optional เพื่อเพิ่มความแม่นยำ
                                    </p>
                                </div>
                            </div>

                            <!-- Progress Bar (Hidden by default) -->
                            <div id="threatUpdateProgress" class="mb-4 p-4 hidden tr-card" border border-white/20 dark:border-white/10>
                                <div class="flex items-center gap-3 mb-3">
                                    <div class="flex-shrink-0">
                                        <div class="animate-spin rounded-full h-6 w-6 border-b-2 border-tr-success"></div>
                                    </div>
                                    <div class="flex-1">
                                        <p id="threatProgressMessage" class="text-sm text-tr-muted">กำลังอัปเดต Threat Intelligence...</p>
                                    </div>
                                    <div class="text-right">
                                        <p id="threatProgressPercentage" class="text-lg font-bold text-tr-success">0%</p>
                                    </div>
                                </div>
                                <div class="w-full rounded-full h-2 overflow-hidden bg-tr-sunken">
                                    <div id="threatProgressBar" class="h-2 rounded-full transition-all duration-300 bg-tr-success-fill" style="width: 0%"></div>
                                </div>
                            </div>

                            <!-- Update Button -->
                            <div class="flex items-center justify-between">
                                <button type="button" id="updateThreatBtnSettings" class="px-6 py-2 text-white font-semibold rounded-xl hover:opacity-90 transition bg-tr-success-fill">
                                    🔄 อัปเดตข้อมูลทันที
                                </button>

                                <button type="submit" class="px-6 py-2 font-semibold rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                                    บันทึกการตั้งค่า
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Info Box -->
                    <div class="border border-tr-info rounded-xl p-6 bg-tr-info-soft">
                        <h4 class="text-md font-semibold text-tr-ink mb-3">📚 แหล่งข้อมูล Threat Intelligence</h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                            <div>
                                <h5 class="font-semibold text-tr-info mb-2">🆓 Firehol Blocklists</h5>
                                <ul class="text-tr-info space-y-1 text-xs">
                                    <li>• ฟรี ไม่ต้อง API Key</li>
                                    <li>• อัปเดตทุกวันเวลา 03:00</li>
                                    <li>• บล็อกลิสต์ทั่วโลก</li>
                                </ul>
                            </div>

                            <div>
                                <h5 class="font-semibold text-tr-info mb-2">🔍 AbuseIPDB</h5>
                                <ul class="text-tr-info space-y-1 text-xs">
                                    <li>• Free: 1,000 req/day</li>
                                    <li>• IP abuse reports</li>
                                    <li>• Community-driven</li>
                                </ul>
                            </div>

                            <div>
                                <h5 class="font-semibold text-tr-info mb-2">🛡️ IPQualityScore</h5>
                                <ul class="text-tr-info space-y-1 text-xs">
                                    <li>• Free: 5,000 req/month</li>
                                    <li>• VPN/Proxy detection</li>
                                    <li>• Fraud scoring</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Security Logs Tab -->
            <div x-show="activeTab === 'logs'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                <div class="space-y-6">
                    <h3 class="text-lg font-semibold text-tr-ink">Security Logs</h3>

                    @if($securityLogs->count() > 0)
                    <div class="overflow-x-auto tr-card" border border-white/20 dark:border-white/10>
                        <table class="min-w-full divide-y divide-tr-line">
                            <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เวลา</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Event Type</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">IP Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">User</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Email</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ความรุนแรง</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">รายละเอียด</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-tr-line tr-card">
                                @foreach($securityLogs as $log)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                                    <td class="px-6 py-4 text-sm text-tr-ink">
                                        <span class="px-2 py-1 text-xs font-mono rounded bg-tr-sunken">{{ $log->event_type }}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-tr-ink">{{ $log->ip_address }}</td>
                                    <td class="px-6 py-4 text-sm text-tr-muted">{{ $log->user->name ?? '-' }}</td>
                                    <td class="px-6 py-4 text-sm text-tr-muted">{{ $log->email ?? '-' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($log->severity === 'critical')
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-danger bg-tr-danger-soft">Critical</span>
                                        @elseif($log->severity === 'high')
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-warning bg-tr-warning-soft">High</span>
                                        @elseif($log->severity === 'medium')
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-warning bg-tr-warning-soft">Medium</span>
                                        @else
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full text-tr-info bg-tr-info-soft">Low</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-tr-muted">{{ Str::limit($log->description, 50) }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                    <div class="p-8 tr-card" border border-white/20 dark:border-white/10>
                        <p class="text-tr-muted text-center">ไม่มี Security Logs</p>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if(session('success'))
<div class="fixed bottom-4 right-4 text-white px-6 py-3 rounded-xl bg-tr-success-fill"
     x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3000)">
    {{ session('success') }}
</div>
@endif

@if($errors->any())
<div class="fixed bottom-4 right-4 text-white px-6 py-3 rounded-xl bg-tr-danger-fill"
     x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
    @foreach($errors->all() as $error)
        <p>{{ $error }}</p>
    @endforeach
</div>
@endif
@endsection

@push('scripts')
<script>
// Threat Intelligence Update with Progress
const updateThreatBtn = document.getElementById('updateThreatBtnSettings');
if (updateThreatBtn) {
    const progressDiv = document.getElementById('threatUpdateProgress');
    const progressBar = document.getElementById('threatProgressBar');
    const progressMessage = document.getElementById('threatProgressMessage');
    const progressPercentage = document.getElementById('threatProgressPercentage');

    let pollInterval = null;

    updateThreatBtn.addEventListener('click', function() {
        // Disable button
        updateThreatBtn.disabled = true;
        updateThreatBtn.classList.add('opacity-50', 'cursor-not-allowed');

        // Show progress
        progressDiv.classList.remove('hidden');
        updateThreatProgress(0, 'กำลังส่งคำสั่งอัปเดต...');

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
                updateThreatProgress(0, data.message);
                startThreatPolling();
            } else {
                showThreatError(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(error => {
            console.error('Update error:', error);
            showThreatError('เกิดข้อผิดพลาดในการเชื่อมต่อ');
        });
    });

    function startThreatPolling() {
        if (pollInterval) clearInterval(pollInterval);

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
                    updateThreatProgress(data.percentage, data.message);
                } else if (data.percentage === 100) {
                    updateThreatProgress(100, data.message);
                    stopThreatPolling();
                    setTimeout(() => {
                        progressDiv.classList.add('hidden');
                        updateThreatBtn.disabled = false;
                        updateThreatBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                        showThreatSuccess(data.message);
                    }, 2000);
                } else {
                    // progress หมดอายุแล้ว = งานไม่ได้เริ่มหรือหยุดกลางทาง
                    showThreatError('ไม่พบงานอัปเดตที่กำลังทำงาน กรุณาลองใหม่อีกครั้ง');
                }
            })
            .catch(error => console.error('Polling error:', error));
        }, 3000);
    }

    function stopThreatPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    function updateThreatProgress(percentage, message) {
        progressBar.style.width = percentage + '%';
        progressPercentage.textContent = percentage + '%';
        progressMessage.textContent = message;

        if (percentage === 100) {
            progressBar.classList.remove('bg-tr-success-fill');
            progressBar.classList.add('bg-tr-info-fill');
            progressPercentage.classList.remove('text-tr-success');
            progressPercentage.classList.add('text-tr-info');
        }
    }

    function showThreatSuccess(message) {
        const alertDiv = document.createElement('div');
        alertDiv.className = 'fixed bottom-4 right-4 text-white px-6 py-3 rounded-xl z-50 bg-tr-success-fill';
        alertDiv.textContent = message;
        document.body.appendChild(alertDiv);
        setTimeout(() => alertDiv.remove(), 5000);
    }

    function showThreatError(message) {
        stopThreatPolling();
        progressDiv.classList.add('hidden');
        updateThreatBtn.disabled = false;
        updateThreatBtn.classList.remove('opacity-50', 'cursor-not-allowed');

        const alertDiv = document.createElement('div');
        alertDiv.className = 'fixed bottom-4 right-4 text-white px-6 py-3 rounded-xl z-50 bg-tr-danger-fill';
        alertDiv.textContent = message;
        document.body.appendChild(alertDiv);
        setTimeout(() => alertDiv.remove(), 5000);
    }
}
</script>
@endpush
