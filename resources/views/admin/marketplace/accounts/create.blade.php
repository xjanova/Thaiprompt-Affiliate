@extends('layouts.admin-v3')

@section('title', 'เพิ่มบัญชี Marketplace')

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-link"></i>
            </div>
            <div class="absolute text-white/10 text-6xl bottom-10 right-40" style="animation: float 6s ease-in-out infinite; animation-delay: 0.3s">
                <i class="fas fa-key"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.marketplace.accounts.index') }}"
                   class="p-3 hover:bg-tr-sunken transition-all tr-card">
                    <i class="fas fa-arrow-left text-xl text-tr-ink"></i>
                </a>
                <div class="p-4 tr-card">
                    <i class="fas fa-plus text-3xl text-tr-ink drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">เพิ่มบัญชี Marketplace</h1>
                    <p class="text-white/85 mt-1">เชื่อมต่อบัญชี Lazada, Shopee, TikTok Shop</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Form --}}
    <form action="{{ route('admin.marketplace.accounts.store') }}" method="POST" class="space-y-6">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Main Form --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Basic Info --}}
                <div class="p-6 tr-card">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                            <i class="fas fa-info-circle text-tr-gold-ink"></i>
                        </div>
                        <h3 class="text-xl font-bold text-tr-ink">ข้อมูลพื้นฐาน</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- Platform --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-store mr-1 text-tr-warning"></i>
                                Platform <span class="text-tr-danger">*</span>
                            </label>
                            <select name="platform_id" required id="platform_select"
                                    class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                                <option value="">เลือก Platform</option>
                                @foreach($platforms ?? [] as $platform)
                                    <option value="{{ $platform->id }}" data-slug="{{ $platform->slug }}">
                                        {{ $platform->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('platform_id')
                                <p class="text-tr-danger text-sm mt-1 flex items-center gap-1"><i class="fas fa-exclamation-circle"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Account Name --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-tag mr-1 text-tr-info"></i>
                                ชื่อบัญชี <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text" name="account_name" value="{{ old('account_name') }}" required
                                   placeholder="เช่น Lazada Main Account"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                            @error('account_name')
                                <p class="text-tr-danger text-sm mt-1 flex items-center gap-1"><i class="fas fa-exclamation-circle"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Shop ID --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-id-badge mr-1 text-tr-gold-ink"></i>
                                Shop ID
                            </label>
                            <input type="text" name="shop_id" value="{{ old('shop_id') }}"
                                   placeholder="ID ร้านค้าจาก Platform"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                        </div>

                        {{-- Shop Name --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-store mr-1 text-tr-gold-ink"></i>
                                ชื่อร้านค้า
                            </label>
                            <input type="text" name="shop_name" value="{{ old('shop_name') }}"
                                   placeholder="ชื่อร้านค้า"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                        </div>

                        {{-- User --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-user mr-1 text-tr-info"></i>
                                ผู้ใช้เจ้าของบัญชี
                            </label>
                            <select name="user_id"
                                    class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                                <option value="">ไม่ระบุ (Admin)</option>
                                @foreach($users ?? [] as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Commission Rate --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-percentage mr-1 text-tr-success"></i>
                                อัตราคอมมิชชั่น (%)
                            </label>
                            <input type="number" name="commission_rate" value="{{ old('commission_rate', 5) }}"
                                   min="0" max="100" step="0.01"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                        </div>
                    </div>
                </div>

                {{-- API Credentials --}}
                <div class="p-6 tr-card">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                            <i class="fas fa-key text-tr-gold-ink"></i>
                        </div>
                        <h3 class="text-xl font-bold text-tr-ink">API Credentials</h3>
                    </div>
                    <p class="text-sm text-tr-muted mb-6 ml-13">ข้อมูล API จาก Developer Portal ของแต่ละ Platform</p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- App Key --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-key mr-1 text-tr-warning"></i>
                                App Key <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text" name="app_key" value="{{ old('app_key') }}" required
                                   placeholder="API App Key"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                            @error('app_key')
                                <p class="text-tr-danger text-sm mt-1 flex items-center gap-1"><i class="fas fa-exclamation-circle"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- App Secret --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-lock mr-1 text-tr-danger"></i>
                                App Secret <span class="text-tr-danger">*</span>
                            </label>
                            <input type="password" name="app_secret" value="{{ old('app_secret') }}" required
                                   placeholder="API App Secret"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                            @error('app_secret')
                                <p class="text-tr-danger text-sm mt-1 flex items-center gap-1"><i class="fas fa-exclamation-circle"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Access Token --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-ticket-alt mr-1 text-tr-success"></i>
                                Access Token
                            </label>
                            <input type="text" name="access_token" value="{{ old('access_token') }}"
                                   placeholder="OAuth Access Token (ถ้ามี)"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                        </div>

                        {{-- Refresh Token --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-sync-alt mr-1 text-tr-info"></i>
                                Refresh Token
                            </label>
                            <input type="text" name="refresh_token" value="{{ old('refresh_token') }}"
                                   placeholder="OAuth Refresh Token (ถ้ามี)"
                                   class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                        </div>
                    </div>

                    {{-- Shopee Additional Fields --}}
                    <div id="shopee-fields" class="hidden pt-6 mt-6 border-t border-tr-border">
                        <h4 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                            <i class="fas fa-store text-tr-warning"></i>
                            Shopee-Specific Fields
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    Partner ID (Shopee)
                                </label>
                                <input type="text" name="partner_id" value="{{ old('partner_id') }}"
                                       placeholder="Shopee Partner ID"
                                       class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-tr-ink mb-2">
                                    Partner Key (Shopee)
                                </label>
                                <input type="password" name="partner_key" value="{{ old('partner_key') }}"
                                       placeholder="Shopee Partner Key"
                                       class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all font-mono text-sm bg-tr-surface">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Sync Settings --}}
                <div class="p-6 tr-card">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                            <i class="fas fa-sync text-tr-gold-ink"></i>
                        </div>
                        <h3 class="text-xl font-bold text-tr-ink">ตั้งค่า Sync</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        {{-- Auto Sync Products --}}
                        <div class="flex items-center gap-3 p-4 rounded-xl bg-tr-sunken">
                            <input type="checkbox" name="auto_sync_products" value="1" id="auto_sync_products"
                                   {{ old('auto_sync_products', true) ? 'checked' : '' }}
                                   class="w-5 h-5 rounded border-tr-field text-tr-success focus:ring-tr-gold-line">
                            <label for="auto_sync_products" class="text-tr-ink font-medium">
                                <i class="fas fa-boxes mr-1 text-tr-gold-ink"></i>
                                Sync สินค้าอัตโนมัติ
                            </label>
                        </div>

                        {{-- Auto Sync Orders --}}
                        <div class="flex items-center gap-3 p-4 rounded-xl bg-tr-sunken">
                            <input type="checkbox" name="auto_sync_orders" value="1" id="auto_sync_orders"
                                   {{ old('auto_sync_orders', true) ? 'checked' : '' }}
                                   class="w-5 h-5 rounded border-tr-field text-tr-success focus:ring-tr-gold-line">
                            <label for="auto_sync_orders" class="text-tr-ink font-medium">
                                <i class="fas fa-shopping-cart mr-1 text-tr-warning"></i>
                                Sync ออเดอร์อัตโนมัติ
                            </label>
                        </div>

                        {{-- Sync Frequency --}}
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">
                                <i class="fas fa-clock mr-1 text-tr-info"></i>
                                ความถี่ Sync
                            </label>
                            <select name="sync_frequency"
                                    class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                                <option value="hourly" {{ old('sync_frequency') == 'hourly' ? 'selected' : '' }}>ทุกชั่วโมง</option>
                                <option value="daily" {{ old('sync_frequency', 'daily') == 'daily' ? 'selected' : '' }}>ทุกวัน</option>
                                <option value="weekly" {{ old('sync_frequency') == 'weekly' ? 'selected' : '' }}>ทุกสัปดาห์</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                {{-- Platform Guide --}}
                <div class="p-6 tr-card">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-book text-tr-info"></i>
                        คู่มือ Platform
                    </h3>

                    <div class="space-y-4">
                        {{-- Lazada --}}
                        <div class="group p-4 rounded-xl border border-tr-info transition-all bg-tr-info-soft">
                            <div class="flex items-center gap-3 mb-2">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas fa-shopping-bag text-tr-gold-ink"></i>
                                </div>
                                <h4 class="font-bold text-tr-info">Lazada</h4>
                            </div>
                            <p class="text-sm text-tr-info">
                                ลงทะเบียนที่ <a href="https://open.lazada.com" target="_blank" class="underline hover:text-tr-info font-medium">Lazada Open Platform</a>
                            </p>
                        </div>

                        {{-- Shopee --}}
                        <div class="group p-4 rounded-xl border border-tr-warning transition-all bg-tr-warning-soft">
                            <div class="flex items-center gap-3 mb-2">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas fa-store text-tr-gold-ink"></i>
                                </div>
                                <h4 class="font-bold text-tr-warning">Shopee</h4>
                            </div>
                            <p class="text-sm text-tr-warning">
                                ลงทะเบียนที่ <a href="https://open.shopee.com" target="_blank" class="underline hover:text-tr-warning font-medium">Shopee Open Platform</a>
                            </p>
                        </div>

                        {{-- TikTok Shop --}}
                        <div class="group p-4 rounded-xl border border-tr-border transition-all bg-tr-raised">
                            <div class="flex items-center gap-3 mb-2">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fab fa-tiktok text-tr-gold-ink"></i>
                                </div>
                                <h4 class="font-bold text-tr-ink">TikTok Shop</h4>
                            </div>
                            <p class="text-sm text-tr-muted">
                                ลงทะเบียนที่ <a href="https://partner.tiktokshop.com" target="_blank" class="underline hover:text-tr-ink font-medium">TikTok Shop Partner</a>
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Actions --}}
                <div class="p-6 space-y-4 tr-card">
                    <button type="submit"
                            class="w-full px-6 py-4 text-white rounded-xl font-bold transition-all duration-300 transform flex items-center justify-center gap-2 bg-tr-success-fill">
                        <i class="fas fa-save"></i>
                        บันทึกบัญชี
                    </button>

                    <a href="{{ route('admin.marketplace.accounts.index') }}"
                       class="block w-full px-6 py-4 text-tr-ink rounded-xl hover:bg-tr-sunken transition-all text-center font-medium bg-tr-sunken">
                        <i class="fas fa-times mr-2"></i>
                        ยกเลิก
                    </a>
                </div>

                {{-- Help Tips --}}
                <div class="p-6 tr-card">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-lightbulb text-tr-warning"></i>
                        Tips
                    </h3>
                    <ul class="space-y-3 text-sm text-tr-muted">
                        <li class="flex items-start gap-2">
                            <i class="fas fa-check-circle text-tr-success mt-0.5"></i>
                            <span>ตรวจสอบว่า API Key/Secret ถูกต้องก่อนบันทึก</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <i class="fas fa-check-circle text-tr-success mt-0.5"></i>
                            <span>เปิดใช้งาน Auto Sync เพื่อให้ข้อมูลอัปเดตอัตโนมัติ</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <i class="fas fa-check-circle text-tr-success mt-0.5"></i>
                            <span>หลังบันทึกจะสามารถทดสอบการเชื่อมต่อได้</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </form>
</div>

@push('styles')
<style>
    @keyframes float {
        0%, 100% { transform: translateY(0px) rotate(0deg); }
        50% { transform: translateY(-20px) rotate(5deg); }
    }
    .glass-card {
        background: rgba(255, 255, 255, 0.8);
        backdrop-filter: blur(20px);
    }
    .dark .glass-card {
        background: rgba(31, 41, 55, 0.8);
    }
</style>
@endpush

@push('scripts')
<script>
    // Show/hide Shopee fields based on platform selection
    document.getElementById('platform_select').addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        const slug = selected.getAttribute('data-slug');
        const shopeeFields = document.getElementById('shopee-fields');

        if (slug === 'shopee') {
            shopeeFields.classList.remove('hidden');
        } else {
            shopeeFields.classList.add('hidden');
        }
    });
</script>
@endpush
@endsection
