@extends('layouts.admin-v3')

@section('title', 'Two-Factor Authentication Settings')

@section('content')
<div class="container-fluid" x-data="{
    enabled: {{ old('enabled', $settings->enabled) ? 'true' : 'false' }},
    defaultMethod: '{{ old('default_method', $settings->default_method) }}'
}">
    <!-- Animated Header -->
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjEiIHN0cm9rZS13aWR0aD0iMSIvPjwvcGF0dGVybj48L2RlZnM+PHJlY3Qgd2lkdGg9IjEwMCUiIGhlaWdodD0iMTAwJSIgZmlsbD0idXJsKCNncmlkKSIvPjwvc3ZnPg==')] opacity-30"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-14 h-14 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                        <i class="fas fa-user-shield text-3xl text-tr-ink"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-1">Two-Factor Authentication</h1>
                        <p class="text-white/85">Advanced security with multi-channel 2FA verification</p>
                    </div>
                </div>
            </div>
            <div>
                <a href="{{ route('admin.dashboard') }}"
                   class="px-6 py-3 text-tr-ink hover:glass-fusion transition-all duration-300 transform tr-card">
                    <i class="fas fa-arrow-left me-2"></i>Back
                </a>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl border border-tr-success animate-fade-in bg-tr-success-soft">
            <div class="flex items-center">
                <div class="w-10 h-10 rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <p class="font-semibold text-tr-success">Success!</p>
                    <p class="text-sm text-tr-success">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 rounded-xl border border-tr-danger animate-fade-in bg-tr-danger-soft">
            <div class="flex items-center">
                <div class="w-10 h-10 rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-exclamation-circle text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <p class="font-semibold text-tr-danger">Error!</p>
                    <p class="text-sm text-tr-danger">{{ session('error') }}</p>
                </div>
            </div>
        </div>
    @endif

    <form action="{{ route('admin.two-factor.settings') }}" method="POST">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Main Settings (Left - 2 columns) -->
            <div class="lg:col-span-2 space-y-6">

                <!-- System Status Card -->
                <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center">
                            <i class="fas fa-power-off mr-2"></i>
                            System Control
                        </h3>
                    </div>
                    <div class="p-6">
                        <div class="flex items-center justify-between">
                            <div class="flex-1">
                                <h4 class="text-lg font-bold text-tr-ink mb-1">Enable Two-Factor Authentication</h4>
                                <p class="text-sm text-tr-muted">Activate 2FA security for your application</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" id="enabled" name="enabled" value="1" class="sr-only peer"
                                    {{ old('enabled', $settings->enabled) ? 'checked' : '' }}
                                    x-model="enabled">
                                <div class="w-16 h-8 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-8 peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-7 after:w-7 after:transition-all bg-tr-border" border border-white/20 dark:border-white/10></div>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- When to Require 2FA -->
                <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center">
                            <i class="fas fa-lock mr-2"></i>
                            When to Require 2FA
                        </h3>
                    </div>
                    <div class="p-6">
                        <p class="text-sm text-tr-muted mb-6">Choose which actions require two-factor authentication</p>

                        <div class="grid grid-cols-2 gap-4">
                            <!-- Login -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-sign-in-alt text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Login</p>
                                        <p class="text-xs text-tr-muted">User login attempts</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_login" value="1" class="sr-only peer"
                                        {{ old('require_on_login', $settings->require_on_login) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>

                            <!-- Withdrawal -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-success bg-tr-success-soft">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-money-bill-wave text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Withdrawal</p>
                                        <p class="text-xs text-tr-muted">Money withdrawals</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_withdrawal" value="1" class="sr-only peer"
                                        {{ old('require_on_withdrawal', $settings->require_on_withdrawal) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>

                            <!-- Transfer -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-info bg-tr-info-soft">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-exchange-alt text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Transfer</p>
                                        <p class="text-xs text-tr-muted">Money transfers</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_transfer" value="1" class="sr-only peer"
                                        {{ old('require_on_transfer', $settings->require_on_transfer) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-info-fill bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>

                            <!-- Profile Change -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-user-edit text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Profile Change</p>
                                        <p class="text-xs text-tr-muted">Edit profile info</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_profile_change" value="1" class="sr-only peer"
                                        {{ old('require_on_profile_change', $settings->require_on_profile_change) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>

                            <!-- Password Change -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-danger bg-tr-danger-soft">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-key text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Password Change</p>
                                        <p class="text-xs text-tr-muted">Change password</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_password_change" value="1" class="sr-only peer"
                                        {{ old('require_on_password_change', $settings->require_on_password_change) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-danger-fill bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>

                            <!-- Payment Method Change -->
                            <div class="flex items-center justify-between p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-credit-card text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-tr-ink">Payment Method</p>
                                        <p class="text-xs text-tr-muted">Update payment info</p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="require_on_payment_method_change" value="1" class="sr-only peer"
                                        {{ old('require_on_payment_method_change', $settings->require_on_payment_method_change) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-navy bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Verification Methods -->
                <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center">
                            <i class="fas fa-mobile-alt mr-2"></i>
                            Verification Methods
                        </h3>
                    </div>
                    <div class="p-6">
                        <p class="text-sm text-tr-muted mb-6">Enable or disable verification channels</p>

                        <div class="grid grid-cols-3 gap-4">
                            <!-- SMS -->
                            <label class="relative cursor-pointer group">
                                <input type="checkbox" name="allow_sms" value="1" class="sr-only peer"
                                    {{ old('allow_sms', $settings->allow_sms) ? 'checked' : '' }}>
                                <div class="h-32 rounded-xl border-2 transition-all duration-300 flex flex-col items-center justify-center peer-checked:border-tr-success peer-checked:bg-tr-success-soft peer-checked:scale-105 border-tr-border dark:bg-gray-800/50/50 group-hover:border-tr-success bg-tr-sunken">
                                    <div class="text-4xl mb-2">
                                        <i class="fas fa-sms" :class="'text-tr-success'"></i>
                                    </div>
                                    <span class="font-bold text-tr-ink">SMS</span>
                                    <span class="text-xs text-tr-muted">Via phone</span>
                                </div>
                            </label>

                            <!-- LINE OA -->
                            <label class="relative cursor-pointer group">
                                <input type="checkbox" name="allow_line" value="1" class="sr-only peer"
                                    {{ old('allow_line', $settings->allow_line) ? 'checked' : '' }}>
                                <div class="h-32 rounded-xl border-2 transition-all duration-300 flex flex-col items-center justify-center peer-checked:border-tr-success peer-checked:bg-tr-success-soft peer-checked:scale-105 border-tr-border dark:bg-gray-800/50/50 group-hover:border-tr-success bg-tr-sunken">
                                    <div class="text-4xl mb-2">
                                        <i class="fab fa-line" :class="'text-tr-success'"></i>
                                    </div>
                                    <span class="font-bold text-tr-ink">LINE OA</span>
                                    <span class="text-xs text-tr-muted">Via LINE</span>
                                </div>
                            </label>

                            <!-- Email (Disabled) -->
                            <div class="relative opacity-50 cursor-not-allowed" title="Email verification coming soon">
                                <input type="checkbox" name="allow_email" value="1" class="sr-only" disabled>
                                <div class="h-32 rounded-xl border-2 border-tr-border flex flex-col items-center justify-center bg-tr-sunken">
                                    <div class="text-4xl mb-2">
                                        <i class="fas fa-envelope text-tr-muted"></i>
                                    </div>
                                    <span class="font-bold text-tr-muted">Email</span>
                                    <span class="text-xs text-tr-muted">Coming Soon</span>
                                </div>
                                <div class="absolute inset-0 flex items-center justify-center">
                                    <span class="text-tr-ink text-xs px-3 py-1 rounded-full bg-tr-surface">Coming Soon</span>
                                </div>
                            </div>
                        </div>

                        <!-- Default Method -->
                        <div class="mt-6">
                            <label class="block text-sm font-semibold text-tr-ink mb-3">
                                <i class="fas fa-star text-tr-warning mr-1"></i> Default Verification Method
                            </label>
                            <div class="grid grid-cols-3 gap-3">
                                <label class="relative cursor-pointer">
                                    <input type="radio" name="default_method" value="sms" class="sr-only peer"
                                        {{ old('default_method', $settings->default_method) === 'sms' ? 'checked' : '' }}
                                        x-model="defaultMethod">
                                    <div class="p-4 border-2 transition-all peer-checked:border-tr-gold-line peer-checked:bg-tr-raised text-center tr-card" border border-white/20 dark:border-white/10>
                                        <i class="fas fa-sms text-2xl mb-2" :class="defaultMethod === 'sms' ? 'text-tr-gold-ink' : 'text-tr-muted'"></i>
                                        <p class="font-bold text-sm" :class="defaultMethod === 'sms' ? 'text-tr-gold-ink' : 'text-tr-muted'">SMS</p>
                                    </div>
                                </label>

                                <label class="relative cursor-pointer">
                                    <input type="radio" name="default_method" value="line" class="sr-only peer"
                                        {{ old('default_method', $settings->default_method) === 'line' ? 'checked' : '' }}
                                        x-model="defaultMethod">
                                    <div class="p-4 border-2 transition-all peer-checked:border-tr-gold-line peer-checked:bg-tr-raised text-center tr-card" border border-white/20 dark:border-white/10>
                                        <i class="fab fa-line text-2xl mb-2" :class="defaultMethod === 'line' ? 'text-tr-gold-ink' : 'text-tr-muted'"></i>
                                        <p class="font-bold text-sm" :class="defaultMethod === 'line' ? 'text-tr-gold-ink' : 'text-tr-muted'">LINE</p>
                                    </div>
                                </label>

                                <div class="opacity-50 cursor-not-allowed">
                                    <div class="p-4 rounded-xl border-2 border-tr-border text-center bg-tr-sunken">
                                        <i class="fas fa-envelope text-2xl mb-2 text-tr-muted"></i>
                                        <p class="font-bold text-sm text-tr-muted">Email</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Security Settings -->
                <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
                    <div class="px-6 py-4 bg-tr-navy">
                        <h3 class="text-lg font-bold text-white flex items-center">
                            <i class="fas fa-shield-alt mr-2"></i>
                            Security Settings
                        </h3>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-2 gap-4">
                            <!-- Grace Period -->
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    <i class="fas fa-clock text-tr-warning mr-1"></i> Grace Period
                                </label>
                                <div class="relative">
                                    <input type="number" name="grace_period_minutes" value="{{ old('grace_period_minutes', $settings->grace_period_minutes) }}"
                                        min="0" max="120"
                                        class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm text-tr-muted">min</span>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">Don't ask again for X minutes after verification</p>
                            </div>

                            <!-- Remember Device Days -->
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    <i class="fas fa-laptop text-tr-warning mr-1"></i> Remember Device
                                </label>
                                <div class="relative">
                                    <input type="number" name="remember_device_days" value="{{ old('remember_device_days', $settings->remember_device_days) }}"
                                        min="1" max="365"
                                        class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm text-tr-muted">days</span>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">Trust devices for X days</p>
                            </div>

                            <!-- Withdrawal Threshold -->
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    <i class="fas fa-coins text-tr-warning mr-1"></i> Withdrawal Threshold
                                </label>
                                <div class="relative">
                                    <input type="number" name="withdrawal_threshold" value="{{ old('withdrawal_threshold', $settings->withdrawal_threshold) }}"
                                        min="0" step="0.01"
                                        class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                                        placeholder="0.00">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm text-tr-muted">THB</span>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">Require 2FA above this amount (0 = always)</p>
                            </div>

                            <!-- Transfer Threshold -->
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    <i class="fas fa-wallet text-tr-warning mr-1"></i> Transfer Threshold
                                </label>
                                <div class="relative">
                                    <input type="number" name="transfer_threshold" value="{{ old('transfer_threshold', $settings->transfer_threshold) }}"
                                        min="0" step="0.01"
                                        class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                                        placeholder="0.00">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm text-tr-muted">THB</span>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">Require 2FA above this amount (0 = always)</p>
                            </div>

                            <!-- Allow Remember Device Toggle -->
                            <div class="col-span-2 flex items-center justify-between p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                                <div>
                                    <p class="font-bold text-tr-ink">Allow Remember Device</p>
                                    <p class="text-sm text-tr-muted">Let users trust devices for faster login</p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="allow_remember_device" value="1" class="sr-only peer"
                                        {{ old('allow_remember_device', $settings->allow_remember_device) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:glass-fusion after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-warning-fill bg-tr-border" border border-white/20 dark:border-white/10></div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Status Sidebar (Right - 1 column) -->
            <div class="lg:col-span-1 space-y-6">

                <!-- Current Status Card -->
                <div class="rounded-xl p-6 text-white sticky top-6 bg-tr-navy">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-12 h-12 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                            <i class="fas fa-chart-bar text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold">Current Status</h3>
                            <p class="text-sm text-white/85">2FA Configuration</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between p-3 tr-card" border border-white/20 dark:border-white/10>
                            <span class="text-sm">System:</span>
                            @if($settings->enabled)
                                <span class="px-3 py-1 rounded-full text-xs font-bold bg-tr-success-fill">Enabled</span>
                            @else
                                <span class="px-3 py-1 rounded-full text-xs font-bold bg-tr-danger-fill">Disabled</span>
                            @endif
                        </div>

                        <div class="flex items-center justify-between p-3 tr-card" border border-white/20 dark:border-white/10>
                            <span class="text-sm">Default Method:</span>
                            <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tr-card">{{ $settings->default_method }}</span>
                        </div>

                        <div class="flex items-center justify-between p-3 tr-card" border border-white/20 dark:border-white/10>
                            <span class="text-sm">Grace Period:</span>
                            <span class="font-bold text-sm">{{ $settings->grace_period_minutes }} min</span>
                        </div>

                        <div class="flex items-center justify-between p-3 tr-card" border border-white/20 dark:border-white/10>
                            <span class="text-sm">Remember Device:</span>
                            <span class="font-bold text-sm">{{ $settings->remember_device_days }} days</span>
                        </div>
                    </div>

                    <div class="mt-6 p-4 tr-card" border border-white/20 dark:border-white/10>
                        <p class="text-xs text-tr-gold-ink mb-2">Protected Actions:</p>
                        <div class="flex flex-wrap gap-2">
                            @if($settings->require_on_login)
                                <span class="px-2 py-1 rounded text-xs tr-card">Login</span>
                            @endif
                            @if($settings->require_on_withdrawal)
                                <span class="px-2 py-1 rounded text-xs tr-card">Withdrawal</span>
                            @endif
                            @if($settings->require_on_transfer)
                                <span class="px-2 py-1 rounded text-xs tr-card">Transfer</span>
                            @endif
                            @if($settings->require_on_profile_change)
                                <span class="px-2 py-1 rounded text-xs tr-card">Profile</span>
                            @endif
                            @if($settings->require_on_password_change)
                                <span class="px-2 py-1 rounded text-xs tr-card">Password</span>
                            @endif
                            @if($settings->require_on_payment_method_change)
                                <span class="px-2 py-1 rounded text-xs tr-card">Payment</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Setup Guide -->
                <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                    <div class="flex items-center gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-info-soft">
                            <i class="fas fa-book text-tr-info"></i>
                        </div>
                        <h3 class="font-bold text-tr-ink">Setup Guide</h3>
                    </div>

                    <ol class="space-y-3">
                        <li class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full text-tr-info flex items-center justify-center text-xs font-bold bg-tr-info-soft">1</span>
                            <span class="text-sm text-tr-ink">Configure OTP providers in OTP Settings</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full text-tr-info flex items-center justify-center text-xs font-bold bg-tr-info-soft">2</span>
                            <span class="text-sm text-tr-ink">Enable verification methods</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full text-tr-info flex items-center justify-center text-xs font-bold bg-tr-info-soft">3</span>
                            <span class="text-sm text-tr-ink">Choose protected actions</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full text-tr-info flex items-center justify-center text-xs font-bold bg-tr-info-soft">4</span>
                            <span class="text-sm text-tr-ink">Set security preferences</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-6 h-6 rounded-full text-tr-success flex items-center justify-center text-xs font-bold bg-tr-success-soft">5</span>
                            <span class="text-sm text-tr-ink font-semibold">Enable 2FA system</span>
                        </li>
                    </ol>
                </div>

                <!-- Quick Links -->
                <div class="rounded-xl border border-tr-gold-line p-6 bg-tr-raised">
                    <div class="flex items-center gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                            <i class="fas fa-link text-tr-gold-ink"></i>
                        </div>
                        <h3 class="font-bold text-tr-gold-ink">Quick Links</h3>
                    </div>

                    <div class="space-y-2">
                        <a href="{{ route('admin.otp.settings') }}" class="flex items-center gap-2 p-3 hover:bg-tr-raised transition text-sm text-tr-gold-ink font-medium tr-card">
                            <i class="fas fa-cog"></i>
                            <span>OTP Settings</span>
                        </a>
                        <a href="{{ route('user.two-factor.setup') }}" class="flex items-center gap-2 p-3 hover:bg-tr-raised transition text-sm text-tr-gold-ink font-medium tr-card">
                            <i class="fas fa-user-shield"></i>
                            <span>User 2FA Setup</span>
                        </a>
                    </div>
                </div>

            </div>
        </div>

        <!-- Save Button -->
        <div class="mt-8">
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-info-circle text-tr-info text-xl"></i>
                        <p class="text-sm text-tr-muted">
                            Changes will take effect immediately for all users
                        </p>
                    </div>
                    <button type="submit" class="px-8 py-3 rounded-xl transition-all duration-300 transform font-bold bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-save mr-2"></i>Save Settings
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<style>
@keyframes fade-in {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-fade-in {
    animation: fade-in 0.3s ease-out;
}

[x-cloak] {
    display: none !important;
}
</style>
@endsection
