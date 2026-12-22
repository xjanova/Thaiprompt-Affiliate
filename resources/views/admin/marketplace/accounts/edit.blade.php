@extends('layouts.admin-v3')

@section('title', 'แก้ไขบัญชี - ' . $account->account_name)

@push('styles')
<style>
    @keyframes float {
        0%, 100% { transform: translateY(0px) rotate(0deg); }
        50% { transform: translateY(-20px) rotate(5deg); }
    }
    .float-animation {
        animation: float 6s ease-in-out infinite;
    }
</style>
@endpush

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute top-0 right-0 w-64 h-64 rounded-full blur-3xl animate-pulse bg-white/15"></div>
        <div class="absolute bottom-0 left-0 w-48 h-48 rounded-full blur-3xl animate-pulse bg-tr-warning-soft" style="animation-delay: 2s;"></div>

        {{-- Floating Icon --}}
        <div class="absolute right-8 top-1/2 -translate-y-1/2 hidden lg:block">
            <div class="w-32 h-32 rounded-xl flex items-center justify-center float-animation bg-white/15">
                <i class="fas fa-edit text-5xl text-white/80"></i>
            </div>
        </div>

        <div class="relative">
            {{-- Back Button --}}
            <a href="{{ route('admin.marketplace.accounts.show', $account) }}"
               class="inline-flex items-center gap-2 text-white/80 hover:text-white transition mb-4">
                <i class="fas fa-arrow-left"></i>
                <span>กลับไปรายละเอียด</span>
            </a>

            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-xl flex items-center justify-center text-white text-xl font-bold bg-white/15">
                    {{ strtoupper(substr($account->account_name, 0, 2)) }}
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white">แก้ไขบัญชี Marketplace</h1>
                    <p class="text-white/80 mt-1">{{ $account->account_name }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Form --}}
    <form action="{{ route('admin.marketplace.accounts.update', $account) }}" method="POST" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Main Form --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Basic Info Card --}}
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-info-circle text-tr-info"></i>
                            ข้อมูลพื้นฐาน
                        </h3>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">Platform</label>
                                <div class="relative">
                                    <input type="text" readonly
                                           value="{{ $account->platform->name ?? '-' }}"
                                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink cursor-not-allowed bg-tr-sunken">
                                    <div class="absolute right-3 top-1/2 -translate-y-1/2">
                                        <i class="fas fa-lock text-tr-muted"></i>
                                    </div>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">ไม่สามารถเปลี่ยน Platform ได้</p>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    ชื่อบัญชี <span class="text-tr-danger">*</span>
                                </label>
                                <input type="text" name="account_name" value="{{ old('account_name', $account->account_name) }}" required
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface"
                                       placeholder="ชื่อที่จะแสดงในระบบ">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">Shop ID</label>
                                <input type="text" name="shop_id" value="{{ old('shop_id', $account->shop_id) }}"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono bg-tr-surface"
                                       placeholder="ID ร้านค้าจาก Platform">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">ชื่อร้านค้า</label>
                                <input type="text" name="shop_name" value="{{ old('shop_name', $account->shop_name) }}"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface"
                                       placeholder="ชื่อร้านค้าบน Platform">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">ผู้ใช้เจ้าของบัญชี</label>
                                <select name="user_id"
                                        class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                                    <option value="">ไม่ระบุ (Admin)</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}" {{ $account->user_id == $user->id ? 'selected' : '' }}>
                                            {{ $user->name }} ({{ $user->email }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    อัตราคอมมิชชั่น (%)
                                </label>
                                <div class="relative">
                                    <input type="number" name="commission_rate" value="{{ old('commission_rate', $account->commission_rate) }}"
                                           min="0" max="100" step="0.01"
                                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface"
                                           placeholder="0.00">
                                    <div class="absolute right-3 top-1/2 -translate-y-1/2">
                                        <span class="text-tr-muted">%</span>
                                    </div>
                                </div>
                            </div>

                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-tr-ink mb-2">สถานะ</label>
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                    @php
                                        $statuses = [
                                            'active' => ['label' => 'ใช้งาน', 'color' => 'emerald', 'icon' => 'fa-check-circle'],
                                            'inactive' => ['label' => 'ไม่ใช้งาน', 'color' => 'gray', 'icon' => 'fa-pause-circle'],
                                            'pending' => ['label' => 'รอตรวจสอบ', 'color' => 'amber', 'icon' => 'fa-clock'],
                                            'suspended' => ['label' => 'ระงับ', 'color' => 'red', 'icon' => 'fa-ban'],
                                        ];
                                    @endphp
                                    @foreach($statuses as $value => $config)
                                        <label class="relative cursor-pointer">
                                            <input type="radio" name="status" value="{{ $value }}"
                                                   {{ $account->status == $value ? 'checked' : '' }}
                                                   class="peer sr-only">
                                            <div class="p-4 rounded-xl border-2 border-tr-border peer-checked:border-{{ $config['color'] }}-500  peer-checked:bg-{{ $config['color'] }}-50  dark:peer-checked:bg-{{ $config['color'] }}-900/30 transition-all hover:border-tr-border">
                                                <div class="flex flex-col items-center gap-2 text-center">
                                                    <i class="fas {{ $config['icon'] }} text-xl text-{{ $config['color'] }}-500 "></i>
                                                    <span class="text-sm font-medium text-tr-ink">{{ $config['label'] }}</span>
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- API Credentials Card --}}
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-key text-tr-gold-ink"></i>
                            API Credentials
                        </h3>
                    </div>
                    <div class="p-6">
                        <div class="flex items-center gap-3 p-4 rounded-xl mb-6 bg-tr-warning-soft">
                            <i class="fas fa-info-circle text-tr-warning text-lg"></i>
                            <p class="text-sm text-tr-warning">
                                เว้นว่างไว้หากไม่ต้องการเปลี่ยนแปลงค่าปัจจุบัน
                            </p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">App Key</label>
                                <input type="text" name="app_key" placeholder="เว้นว่างหากไม่เปลี่ยน"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">App Secret</label>
                                <input type="password" name="app_secret" placeholder="เว้นว่างหากไม่เปลี่ยน"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">Access Token</label>
                                <input type="text" name="access_token" placeholder="เว้นว่างหากไม่เปลี่ยน"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">Refresh Token</label>
                                <input type="text" name="refresh_token" placeholder="เว้นว่างหากไม่เปลี่ยน"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                            </div>
                        </div>

                        @if($account->platform && $account->platform->slug == 'shopee')
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-6 mt-6 border-t border-tr-border">
                                <div>
                                    <label class="block text-sm font-medium text-tr-ink mb-2">
                                        <span class="flex items-center gap-2">
                                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/f/fe/Shopee.svg/1200px-Shopee.svg.png"
                                                 class="w-5 h-5" alt="Shopee">
                                            Partner ID (Shopee)
                                        </span>
                                    </label>
                                    <input type="text" name="partner_id"
                                           value="{{ $account->additional_credentials['partner_id'] ?? '' }}"
                                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-tr-ink mb-2">Partner Key (Shopee)</label>
                                    <input type="password" name="partner_key" placeholder="เว้นว่างหากไม่เปลี่ยน"
                                           class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition font-mono text-sm bg-tr-surface">
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Sync Settings Card --}}
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-sync text-tr-info"></i>
                            ตั้งค่า Sync
                        </h3>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <label class="flex items-center gap-4 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                                <div class="relative">
                                    <input type="checkbox" name="auto_sync_products" value="1" id="auto_sync_products"
                                           {{ $account->auto_sync_products ? 'checked' : '' }}
                                           class="peer sr-only">
                                    <div class="w-12 h-7 rounded-full peer-checked:bg-tr-success-fill transition-colors bg-tr-border"></div>
                                    <div class="absolute left-1 top-1 w-5 h-5 rounded-full shadow-xl peer-checked:translate-x-5 transition-transform bg-tr-surface"></div>
                                </div>
                                <div>
                                    <p class="font-medium text-tr-ink">Sync สินค้าอัตโนมัติ</p>
                                    <p class="text-sm text-tr-muted">ดึงข้อมูลสินค้าจาก Platform โดยอัตโนมัติ</p>
                                </div>
                            </label>

                            <label class="flex items-center gap-4 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                                <div class="relative">
                                    <input type="checkbox" name="auto_sync_orders" value="1" id="auto_sync_orders"
                                           {{ $account->auto_sync_orders ? 'checked' : '' }}
                                           class="peer sr-only">
                                    <div class="w-12 h-7 rounded-full peer-checked:bg-tr-success-fill transition-colors bg-tr-border"></div>
                                    <div class="absolute left-1 top-1 w-5 h-5 rounded-full shadow-xl peer-checked:translate-x-5 transition-transform bg-tr-surface"></div>
                                </div>
                                <div>
                                    <p class="font-medium text-tr-ink">Sync ออเดอร์อัตโนมัติ</p>
                                    <p class="text-sm text-tr-muted">ดึงข้อมูลออเดอร์จาก Platform โดยอัตโนมัติ</p>
                                </div>
                            </label>

                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-tr-ink mb-2">ความถี่ Sync</label>
                                <div class="grid grid-cols-3 gap-3">
                                    @php
                                        $frequencies = [
                                            'hourly' => ['label' => 'ทุกชั่วโมง', 'icon' => 'fa-clock', 'desc' => 'แนะนำ'],
                                            'daily' => ['label' => 'ทุกวัน', 'icon' => 'fa-calendar-day', 'desc' => ''],
                                            'weekly' => ['label' => 'ทุกสัปดาห์', 'icon' => 'fa-calendar-week', 'desc' => ''],
                                        ];
                                    @endphp
                                    @foreach($frequencies as $value => $config)
                                        <label class="relative cursor-pointer">
                                            <input type="radio" name="sync_frequency" value="{{ $value }}"
                                                   {{ $account->sync_frequency == $value ? 'checked' : '' }}
                                                   class="peer sr-only">
                                            <div class="p-4 rounded-xl border-2 border-tr-border peer-checked:border-tr-info peer-checked:bg-tr-info-soft transition-all hover:border-tr-border">
                                                <div class="flex flex-col items-center gap-2 text-center">
                                                    <i class="fas {{ $config['icon'] }} text-xl text-tr-info"></i>
                                                    <span class="text-sm font-medium text-tr-ink">{{ $config['label'] }}</span>
                                                    @if($config['desc'])
                                                        <span class="text-xs text-tr-success">{{ $config['desc'] }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                {{-- Actions Card --}}
                <div class="overflow-hidden sticky top-6 tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-warning-soft">
                        <h3 class="text-lg font-semibold text-tr-ink">การดำเนินการ</h3>
                    </div>
                    <div class="p-6 space-y-4">
                        <button type="submit"
                                class="w-full px-4 py-4 text-white rounded-xl transition-all font-medium flex items-center justify-center gap-2 bg-tr-warning-fill">
                            <i class="fas fa-save"></i>
                            <span>บันทึกการเปลี่ยนแปลง</span>
                        </button>

                        <a href="{{ route('admin.marketplace.accounts.show', $account) }}"
                           class="block w-full px-4 py-4 text-tr-ink rounded-xl hover:bg-tr-sunken transition text-center bg-tr-sunken">
                            ยกเลิก
                        </a>
                    </div>
                </div>

                {{-- System Info Card --}}
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-server text-tr-muted"></i>
                            ข้อมูลระบบ
                        </h3>
                    </div>
                    <div class="p-6 space-y-4">
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">สร้างเมื่อ</p>
                            <p class="font-medium text-tr-ink">{{ $account->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">แก้ไขล่าสุด</p>
                            <p class="font-medium text-tr-ink">{{ $account->updated_at->format('d/m/Y H:i') }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Sync ล่าสุด</p>
                            <p class="font-medium text-tr-ink">{{ $account->last_sync_at ? $account->last_sync_at->format('d/m/Y H:i') : '-' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
