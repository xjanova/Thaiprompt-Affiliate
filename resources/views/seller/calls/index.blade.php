@extends($layout ?? 'layouts.seller-v4')

@section('title', 'สายจากลูกค้า')

{{--
 | 📞 สายที่ลูกค้าโทรสอบถามร้าน (2026-12-30) — /seller/calls และ /taladsod/seller/calls (หน้าเดียวกันคนละธีม)
 |   $calls    = ShopInquiryCallService::recentFor() (50 สายล่าสุด ไม่มีเบอร์โทร)
 |   $appReady = มีแอปรุ่นที่รับสายได้ล็อกอินอยู่ · $enabled = แอดมินเปิดระบบโทรสอบถาม
 | จอรับสายเองอยู่ที่ <x-seller.shop-call /> (มากับ <x-seller.order-alert /> ทุกหน้าของร้าน)
 --}}
@section('content')
<div class="sv4-page" x-data="shopCallsPage({ calls: @js($calls), blockUrl: @js(url('/order-chat/shop-calls/calls')), recentUrl: @js(url('/order-chat/shop-calls/recent')) })">
    @isset($seller)
        @include('taladsod.partials.seller-nav', ['seller' => $seller, 'active' => 'calls'])
    @endisset

    <div class="mb-5 mt-4" data-tour="shop.calls.head">
        <h1 class="text-2xl font-extrabold text-gray-900 dark:text-white">📞 สายจากลูกค้า</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            ลูกค้ากด “โทรหาร้าน” ที่หน้าร้านหรือหน้าสินค้าได้ตอนร้านเปิด โทรผ่านอินเทอร์เน็ต ไม่เสียค่าโทร และไม่เห็นเบอร์ของกัน
        </p>
    </div>

    {{-- พร้อมรับสายหรือยัง --}}
    <section data-tour="shop.calls.ready" class="mb-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
        @if(! $enabled)
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">ตอนนี้ระบบปิดการโทรสอบถามร้านชั่วคราว ลูกค้าจะไม่เห็นปุ่มโทร</p>
        @else
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">รับสายได้ทางไหนบ้าง</h2>
            <ul class="mt-3 flex flex-col gap-3 text-sm text-gray-700 dark:text-gray-300">
                <li class="flex gap-3">
                    <span aria-hidden="true" x-text="webOk ? '✅' : '⚠️'">✅</span>
                    <span x-text="webOk ? 'หน้าเว็บร้าน: เปิดหน้านี้หรือหน้าไหนของร้านค้างไว้ สายจะดังขึ้นมาเอง' : webWhy">หน้าเว็บร้าน: เปิดหน้านี้หรือหน้าไหนของร้านค้างไว้ สายจะดังขึ้นมาเอง</span>
                </li>
                <li class="flex gap-3">
                    <span aria-hidden="true">{{ $appReady ? '✅' : '➖' }}</span>
                    <span>{{ $appReady ? 'แอปไทยพร้อม: พร้อมรับสายแล้ว แม้ไม่ได้เปิดแอปอยู่' : 'แอปไทยพร้อม: ยังไม่พบเครื่องที่รับสายได้ ล็อกอินบัญชีร้านในแอปรุ่น '.config('order_chat.shop_calls.min_app_version').' ขึ้นไปแล้วเปิดการแจ้งเตือน' }}</span>
                </li>
            </ul>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">ร้านปิดอยู่ หรือไม่มีเครื่องไหนรับสายได้ ลูกค้าจะโทรไม่ได้และเห็นเหตุผลที่ปุ่ม</p>
        @endif
    </section>

    <div x-show="message" x-cloak x-text="message" role="status" class="mb-4 rounded-xl border border-gray-200 bg-white p-3 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"></div>

    <section data-tour="shop.calls.list" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">สายล่าสุด</h2>

        <template x-if="calls.length === 0">
            <div class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400">ยังไม่มีลูกค้าโทรเข้ามา</div>
        </template>

        <div class="flex flex-col gap-2">
            <template x-for="c in calls" :key="c.id">
                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <span class="text-2xl" aria-hidden="true" x-text="c.missed ? '📵' : '📞'"></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-gray-900 dark:text-white" x-text="c.caller_name"></div>
                            <div class="text-xs text-gray-500 dark:text-gray-400"><span x-text="when(c.called_at)"></span> · <span x-text="c.shop_name"></span></div>
                            <div class="text-sm font-semibold" :class="c.missed ? 'text-red-600 dark:text-red-400' : 'text-gray-700 dark:text-gray-300'" x-text="c.status_text"></div>
                        </div>
                        <span x-show="c.blocked" class="text-xs font-semibold text-gray-500 dark:text-gray-400">บล็อกแล้ว</span>
                        <button type="button" x-show="!c.blocked && asking !== c.id" x-on:click="asking = c.id" class="min-h-[44px] rounded-xl border border-gray-300 px-4 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200">บล็อก</button>
                    </div>
                    <div x-show="asking === c.id" class="mt-3 rounded-xl bg-gray-50 p-3 dark:bg-gray-900">
                        <p class="text-sm text-gray-700 dark:text-gray-200">บล็อกแล้วลูกค้าคนนี้จะโทรหาและสั่งของจากร้านคุณไม่ได้</p>
                        <div class="mt-3 flex gap-2">
                            <button type="button" x-on:click="asking = null" class="min-h-[44px] flex-1 rounded-xl bg-gray-100 px-4 text-sm font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">ไม่บล็อก</button>
                            <button type="button" x-on:click="block(c)" :disabled="busy" class="min-h-[44px] flex-1 rounded-xl bg-red-500 px-4 text-sm font-semibold text-white hover:bg-red-600 disabled:opacity-50">บล็อก</button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <a href="{{ route('user.moderation.index') }}" class="mt-4 inline-block text-sm font-semibold text-blue-600 hover:underline dark:text-blue-400">ปลดบล็อกที่หน้า บล็อก &amp; รายงาน</a>
    </section>
</div>
@endsection

@push('scripts')
@include('order-chat._rtc-script')
@include('order-chat._call-script')
<script>
    window.shopCallsPage = function (cfg) {
        return {
            calls: cfg.calls, asking: null, busy: false, message: '', webOk: true, webWhy: '',

            init() {
                if (!window.OrderChatPeer || !window.OrderChatPeer.supported()) {
                    this.webOk = false;
                    this.webWhy = 'หน้าเว็บร้าน: เบราว์เซอร์นี้รับสายไม่ได้ เปิดด้วย Chrome หรือ Safari รุ่นใหม่';
                } else if (navigator.permissions && navigator.permissions.query) {
                    navigator.permissions.query({ name: 'microphone' }).then((state) => {
                        const read = () => {
                            this.webOk = state.state !== 'denied';
                            this.webWhy = 'หน้าเว็บร้าน: เบราว์เซอร์ปิดไมโครโฟนของเว็บนี้อยู่ อนุญาตไมโครโฟนก่อนจึงจะรับสายได้';
                        };
                        read();
                        state.addEventListener('change', read);
                    }).catch(() => {});
                }
                // กลับมาที่หน้านี้ = ดูรายการล่าสุด
                document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { this.reload(); } });
            },

            async reload() {
                const r = await window.orderCallApi('GET', cfg.recentUrl);
                if (r.ok && r.data) { this.calls = r.data.calls; }
            },

            async block(c) {
                if (this.busy) { return; }
                this.busy = true;
                const r = await window.orderCallApi('POST', cfg.blockUrl + '/' + c.id + '/block');
                this.busy = false;
                this.asking = null;
                this.message = r.message;
                if (r.ok) { this.reload(); }
            },

            when(iso) {
                if (!iso) { return ''; }
                return new Date(iso).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) + ' น.';
            },
        };
    };
</script>
@endpush

@isset($layout)
    @push('scripts')
        <x-seller.order-alert />
    @endpush
@endisset
