@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบ Wallet')

@section('content')
<x-royal.page-header title="ระบบจัดการกระเป๋าเงิน" icon="fa-wallet" sub="จัดการกระเป๋าเงินผู้ใช้ ตั้งค่าระบบ และดูสถิติรวม" />

<div x-data="{
    activeTab: 'wallets',
    showCalculator: false,
    calcAmount: 1000,
    calcFee: 0,
    calcTax: 0,
    calcNet: 0,
    calculating: false
}" class="space-y-4 md:space-y-5">

    <x-royal.stats :items="[
        ['label' => 'กระเป๋าทั้งหมด', 'value' => number_format($walletStats['total_wallets']), 'icon' => 'fa-wallet', 'note' => 'ใช้งาน '.number_format($walletStats['active_wallets'])],
        ['label' => 'กระเป๋าถูกล็อก', 'value' => number_format($walletStats['locked_wallets']), 'icon' => 'fa-lock', 'tone' => 'warning'],
        ['label' => 'ยอดเงินรวมทั้งระบบ', 'value' => '฿'.number_format($walletStats['total_balance'], 2), 'icon' => 'fa-coins'],
        ['label' => 'รายรับรวมทั้งหมด', 'value' => '฿'.number_format($walletStats['total_income'], 2), 'icon' => 'fa-arrow-up', 'tone' => 'success'],
        ['label' => 'รายจ่ายรวมทั้งหมด', 'value' => '฿'.number_format($walletStats['total_expense'], 2), 'icon' => 'fa-arrow-down', 'tone' => 'danger'],
    ]" />

    <section class="tr-card">
    <div class="tr-tabs" role="tablist">
        <button type="button" role="tab" class="tr-tab" :aria-selected="activeTab === 'wallets'" @click="activeTab = 'wallets'">
            <i class="fas fa-users" aria-hidden="true"></i> กระเป๋าเงินผู้ใช้
            <span class="tr-pill">{{ number_format($walletStats['total_wallets']) }}</span>
        </button>
        <button type="button" role="tab" class="tr-tab" :aria-selected="activeTab === 'settings'" @click="activeTab = 'settings'">
            <i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าระบบ
        </button>
        <button type="button" role="tab" class="tr-tab" :aria-selected="activeTab === 'tools'" @click="activeTab = 'tools'">
            <i class="fas fa-calculator" aria-hidden="true"></i> เครื่องมือ
        </button>
    </div>

    {{-- แท็บ 1: กระเป๋าเงินผู้ใช้ทุกคน --}}
    <div x-show="activeTab === 'wallets'" role="tabpanel">
            <x-royal.toolbar :action="route('admin.wallet-settings.index')" search="search" placeholder="ค้นหาชื่อ, อีเมล, เบอร์...">
                <select name="status" class="tr-select" aria-label="สถานะ">
                    <option value="">ทุกสถานะ</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>ใช้งาน</option>
                    <option value="locked" {{ request('status') == 'locked' ? 'selected' : '' }}>ล็อก</option>
                    <option value="suspended" {{ request('status') == 'suspended' ? 'selected' : '' }}>ระงับ</option>
                </select>
                <select name="sort_by" class="tr-select" aria-label="เรียงตาม">
                    <option value="balance" {{ request('sort_by') == 'balance' ? 'selected' : '' }}>เรียงตามยอดเงิน</option>
                    <option value="created_at" {{ request('sort_by') == 'created_at' ? 'selected' : '' }}>เรียงตามวันที่สร้าง</option>
                    <option value="last_transaction_at" {{ request('sort_by') == 'last_transaction_at' ? 'selected' : '' }}>เรียงตามทำรายการล่าสุด</option>
                </select>
            </x-royal.toolbar>

            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>ผู้ใช้</th>
                            <th>ที่อยู่กระเป๋า</th>
                            <th class="num">ยอดเงิน</th>
                            <th class="num">รายรับ</th>
                            <th class="num">รายจ่าย</th>
                            <th>สถานะ</th>
                            <th>ทำรายการล่าสุด</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($wallets as $wallet)
                            <tr>
                                <td data-label="ผู้ใช้">
                                    <span class="flex items-center gap-3 text-left">
                                        {{-- ใช้ component เพื่อความสอดคล้องทั้งระบบ --}}
                                        @if($wallet->user)
                                            <x-user-avatar :user="$wallet->user" size="md" :ring="false" />
                                        @else
                                            <span class="w-10 h-10 flex-none rounded-full bg-tr-surface border border-tr-border grid place-items-center text-tr-muted">?</span>
                                        @endif
                                        <span class="min-w-0">
                                            <b class="block">{{ $wallet->user?->name ?? 'ไม่ระบุ' }}</b>
                                            <span class="sub">{{ $wallet->user?->email ?? '-' }}</span>
                                        </span>
                                    </span>
                                </td>
                                <td data-label="ที่อยู่กระเป๋า"><code class="tr-code">{{ $wallet->wallet_address }}</code></td>
                                <td data-label="ยอดเงิน" class="num">
                                    <span><b class="{{ $wallet->balance > 0 ? 'text-tr-success' : 'text-tr-muted' }}">{{ number_format($wallet->balance, 2) }}</b>
                                    <small class="text-tr-muted">{{ $wallet->currency }}</small></span>
                                </td>
                                <td data-label="รายรับ" class="num"><span class="text-tr-success">+{{ number_format($wallet->total_income, 2) }}</span></td>
                                <td data-label="รายจ่าย" class="num"><span class="text-tr-danger">−{{ number_format($wallet->total_expense, 2) }}</span></td>
                                <td data-label="สถานะ">
                                    @if($wallet->status === 'active')
                                        <x-royal.status value="active" />
                                    @elseif($wallet->status === 'locked')
                                        <x-royal.status value="locked" />
                                    @else
                                        <x-royal.status :value="$wallet->status" />
                                    @endif
                                </td>
                                <td data-label="ทำรายการล่าสุด">
                                    <span class="text-tr-muted">
                                        @if($wallet->last_transaction_at)
                                            {{ $wallet->last_transaction_at->diffForHumans() }}
                                        @else
                                            -
                                        @endif
                                    </span>
                                </td>
                                <td class="act">
                                    @if($wallet->user)
                                        <a href="{{ route('admin.users.show', $wallet->user_id) }}" class="tr-btn tr-btn-sm" title="ดูโปรไฟล์ผู้ใช้"><i class="fas fa-user" aria-hidden="true"></i> <span class="md:sr-only">โปรไฟล์</span></a>
                                    @endif
                                    <a href="{{ route('admin.wallet.all-transactions', ['wallet_id' => $wallet->id]) }}" class="tr-btn tr-btn-sm" title="ดูรายการธุรกรรม"><i class="fas fa-clipboard-list" aria-hidden="true"></i> <span class="md:sr-only">รายการธุรกรรม</span></a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="full"><x-royal.empty icon="fa-wallet" title="ไม่พบข้อมูลกระเป๋าเงิน" text="ลองปรับเงื่อนไขการค้นหา" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
    </div>

    {{-- แท็บ 2: ตั้งค่าระบบ --}}
    <div x-show="activeTab === 'settings'" x-cloak role="tabpanel">

        @php
            $groupIcons = [
                'limits' => 'fa-gauge-high',
                'fees' => 'fa-coins',
                'tax' => 'fa-receipt',
                'payment_methods' => 'fa-credit-card',
                'general' => 'fa-gear',
            ];
        @endphp

        @foreach($groups as $groupKey => $groupName)
            @if(isset($settings[$groupKey]) && $settings[$groupKey]->count() > 0)
                <x-royal.section :title="$groupName" :icon="$groupIcons[$groupKey] ?? 'fa-gear'" :hint="$settings[$groupKey]->count().' รายการตั้งค่า'">
                    @if($groupKey === 'tax')
                        {{-- ผลของค่าที่ตั้งไว้ตอนนี้ = ข้อความเดียวกับที่สมาชิกเห็นตอนถอน --}}
                        <x-royal.alert tone="info" title="ภาษีตอนถอนดูจากที่มาของเงินในกระเป๋า" class="mb-4">
                            @if($taxPolicy)
                                <ul class="list-disc pl-5 space-y-1 m-0">
                                    @foreach($taxPolicy as $rule)
                                        <li><b>{{ $rule['label'] }}:</b> {{ $rule['reason'] }}</li>
                                    @endforeach
                                </ul>
                            @else
                                ตอนนี้ปิดการหักภาษีอยู่ สมาชิกถอนเงินโดยไม่ถูกหักภาษี
                            @endif
                        </x-royal.alert>
                    @endif
                    <div class="divide-y divide-tr-border">
                        @foreach($settings[$groupKey] as $setting)
                            <form action="{{ route('admin.wallet-settings.update', $setting->key) }}" method="POST" class="py-4 first:pt-0 last:pb-0">
                                @csrf
                                @method('PUT')

                                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                    <div class="flex-1 min-w-0">
                                        <label class="tr-label mb-0" for="setting-{{ $setting->key }}">{{ $setting->label }}</label>
                                        @if($setting->description)
                                            <p class="tr-help mt-0">{{ $setting->description }}</p>
                                        @endif
                                        @if($setting->validation_rules)
                                            <p class="tr-help mt-1"><b>กฎ:</b> {{ $setting->validation_rules }}</p>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-3 flex-none">
                                        @if($setting->type === 'boolean')
                                            <input type="checkbox" id="setting-{{ $setting->key }}" name="value" value="1"
                                                   {{ $setting->value == '1' ? 'checked' : '' }}
                                                   onchange="this.form.submit()" class="tr-switch">
                                            <span class="font-medium {{ $setting->value == '1' ? 'text-tr-success' : 'text-tr-muted' }}">
                                                {{ $setting->value == '1' ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}
                                            </span>

                                        @elseif($setting->type === 'percentage')
                                            <div class="tr-affix w-32">
                                                <input type="number" id="setting-{{ $setting->key }}" name="value" value="{{ $setting->value }}"
                                                       step="0.01" min="0" max="100" class="tr-input tr-num text-right" required>
                                                <span>%</span>
                                            </div>
                                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>

                                        @elseif($setting->type === 'number')
                                            <input type="number" id="setting-{{ $setting->key }}" name="value" value="{{ $setting->value }}"
                                                   step="0.01" min="0" class="tr-input tr-num text-right !w-40" required>
                                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>

                                        @else
                                            <input type="text" id="setting-{{ $setting->key }}" name="value" value="{{ $setting->value }}"
                                                   class="tr-input !w-full lg:!w-64 min-w-0" required>
                                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                                        @endif
                                    </div>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </x-royal.section>
            @endif
        @endforeach
    </div>

    {{-- แท็บ 3: เครื่องมือ --}}
    <div x-show="activeTab === 'tools'" x-cloak role="tabpanel">
            <x-royal.section title="คำนวณค่าธรรมเนียม" icon="fa-calculator" hint="คำนวณค่าธรรมเนียมและภาษี">
                <div class="space-y-4" x-data="feeCalculator()">
                    <div>
                        <label class="tr-label" for="calc_type">ประเภทธุรกรรม</label>
                        <select id="calc_type" x-model="type" class="tr-select">
                            <option value="withdrawal">ถอนเงิน</option>
                            <option value="transfer">โอนเงิน</option>
                        </select>
                    </div>
                    <div x-show="type === 'withdrawal'">
                        <label class="tr-label" for="calc_source">ที่มาของเงิน (สำหรับคิดภาษี)</label>
                        <select id="calc_source" x-model="source" class="tr-select">
                            @foreach(\App\Services\Wallet\WalletIncomeSource::ALL as $source)
                                <option value="{{ $source }}">{{ \App\Services\Wallet\WalletIncomeSource::label($source) }}</option>
                            @endforeach
                        </select>
                        <p class="tr-help mt-1">ใช้ลองคิดเท่านั้น ตอนสมาชิกถอนจริง ระบบดูที่มาจากรายการในกระเป๋าเอง เลือกเองไม่ได้</p>
                    </div>
                    <div>
                        <label class="tr-label" for="calc_amount">จำนวนเงิน (THB)</label>
                        <input type="number" id="calc_amount" x-model="amount" min="0" step="0.01" class="tr-input tr-num text-right">
                    </div>
                    <button type="button" @click="calculate()" :disabled="calculating" class="tr-btn tr-btn-primary tr-btn-block">
                        <span x-show="!calculating">คำนวณ</span>
                        <span x-show="calculating" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังคำนวณ...</span>
                    </button>

                    <dl x-show="result" x-cloak x-transition class="tr-dl tr-total">
                        <div>
                            <dt>จำนวนเงิน</dt>
                            <dd class="tr-num" x-text="result?.formatted?.amount || '-'"></dd>
                        </div>
                        <div>
                            <dt>ค่าธรรมเนียม</dt>
                            <dd class="tr-num text-tr-danger" x-text="result?.formatted?.fee ? '-' + result.formatted.fee : '-'"></dd>
                        </div>
                        <div x-show="result?.tax">
                            <dt>ภาษี</dt>
                            <dd class="tr-num text-tr-danger" x-text="result?.formatted?.tax ? '-' + result.formatted.tax : '-'"></dd>
                        </div>
                        <div x-show="result?.tax_platform_share > 0">
                            <dt>ภาษีที่แพลตฟอร์มออกให้</dt>
                            <dd class="tr-num" x-text="result?.formatted?.tax_platform_share || '-'"></dd>
                        </div>
                        <div>
                            <dt>ยอดสุทธิ</dt>
                            <dd class="tr-num text-lg text-tr-success" x-text="result?.formatted?.net_amount || result?.formatted?.total_amount || '-'"></dd>
                        </div>
                    </dl>
                </div>
            </x-royal.section>

            <x-royal.section title="รีเซ็ตค่าเริ่มต้น" icon="fa-rotate-left">
                <p class="mt-0 mb-3">การดำเนินการนี้จะคืนค่าการตั้งค่าทั้งหมดกลับเป็นค่าเริ่มต้นของระบบ
                    <strong class="text-tr-danger">ไม่สามารถยกเลิกได้</strong></p>
                <x-royal.alert tone="danger" class="mb-4">ต้องเป็น Super Admin เท่านั้นที่สามารถรีเซ็ตได้</x-royal.alert>
                <form action="{{ route('admin.wallet-settings.reset-defaults') }}" method="POST"
                      data-confirm-tone="danger" data-confirm-ok="รีเซ็ตทั้งหมด"
                      data-confirm="คุณแน่ใจหรือว่าต้องการรีเซ็ตการตั้งค่าทั้งหมด?

การดำเนินการนี้ไม่สามารถยกเลิกได้!">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-rotate-left" aria-hidden="true"></i> รีเซ็ตทั้งหมด</button>
                </form>
            </x-royal.section>

            <x-royal.section title="คู่มือการใช้งาน" icon="fa-book" hint="คำอธิบายการตั้งค่า">
                <ol class="list-decimal pl-5 space-y-3 m-0">
                    <li><b class="block">ข้อจำกัดและขีดจำกัด</b><span class="text-tr-muted">กำหนดจำนวนเงินขั้นต่ำและสูงสุดในการถอน</span></li>
                    <li><b class="block">ค่าธรรมเนียม</b><span class="text-tr-muted">กำหนดค่าธรรมเนียมแบบ % หรือคงที่</span></li>
                    <li><b class="block">ภาษี</b><span class="text-tr-muted">หักทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ กำหนดอัตราหลัก และอัตราแยกของรายได้ไรเดอร์ ยอดขายของร้านที่จด VAT และเงินที่เติมเองหรือได้คืน (ร้านที่ไม่จด VAT ใช้อัตราหลัก) อัตราแยกตั้งได้ไม่เกินอัตราหลัก</span></li>
                    <li><b class="block">ช่องทางชำระเงิน</b><span class="text-tr-muted">เปิด/ปิดช่องทางแต่ละประเภท</span></li>
                </ol>
            </x-royal.section>
    </div>
    </section>

    {{-- เลขหน้าของตารางกระเป๋า (อยู่นอกการ์ด) --}}
    @if($wallets->hasPages())
        <div x-show="activeTab === 'wallets'">{{ $wallets->links('components.royal.pagination') }}</div>
    @endif
</div>

@push('scripts')
<script>
    /**
     * Alpine.js component สำหรับคำนวณค่าธรรมเนียม
     */
    function feeCalculator() {
        return {
            type: 'withdrawal',
            source: 'general',
            amount: 1000,
            result: null,
            calculating: false,

            async calculate() {
                this.calculating = true;
                this.result = null;

                try {
                    const response = await fetch('{{ route('admin.wallet-settings.calculate-fee') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            type: this.type,
                            source: this.type === 'withdrawal' ? this.source : null,
                            amount: parseFloat(this.amount) || 0,
                        }),
                    });

                    if (response.ok) {
                        this.result = await response.json();
                    } else {
                        console.error('เกิดข้อผิดพลาดในการคำนวณ');
                    }
                } catch (error) {
                    console.error('Error:', error);
                } finally {
                    this.calculating = false;
                }
            }
        };
    }
</script>
@endpush
@endsection
