{{-- resources/views/admin/user-guide-v3.blade.php --}}
@extends('layouts.admin-v3')

@section('title', 'คู่มือการใช้งาน')
@section('page-title', 'คู่มือการใช้งาน')

@section('content')
<div x-data="userGuideManager()" class="space-y-6">
    {{-- Hero Section --}}
    <div class="overflow-hidden p-8 relative tr-card">
        {{-- Background Pattern --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute inset-0 bg-tr-navy"></div>
        </div>

        <div class="relative z-10">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink mb-2 drop-shadow-lg">
                        <i class="fas fa-book-open mr-3"></i>
                        ยินดีต้อนรับสู่คู่มือการใช้งาน
                    </h1>
                    <p class="text-tr-muted text-lg">
                        เรียนรู้การใช้งานระบบ TP-Affiliate แบบครบวงจร
                    </p>
                </div>
                <div class="hidden md:block">
                    <div class="w-32 h-32 rounded-full flex items-center justify-center animate-pulse bg-tr-navy">
                        <i class="fas fa-graduation-cap text-6xl text-white drop-shadow-lg"></i>
                    </div>
                </div>
            </div>

            {{-- Quick Stats --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="rounded-xl p-4 border border-tr-border bg-tr-sunken">
                    <div class="text-3xl font-bold text-tr-ink mb-1">50+</div>
                    <div class="text-tr-muted text-sm">บทเรียน</div>
                </div>
                <div class="rounded-xl p-4 border border-tr-border bg-tr-sunken">
                    <div class="text-3xl font-bold text-tr-ink mb-1">20+</div>
                    <div class="text-tr-muted text-sm">วิดีโอสอน</div>
                </div>
                <div class="rounded-xl p-4 border border-tr-border bg-tr-sunken">
                    <div class="text-3xl font-bold text-tr-ink mb-1">100+</div>
                    <div class="text-tr-muted text-sm">FAQ</div>
                </div>
                <div class="rounded-xl p-4 border border-tr-border bg-tr-sunken">
                    <div class="text-3xl font-bold text-tr-ink mb-1">24/7</div>
                    <div class="text-tr-muted text-sm">Support</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Search Bar --}}
    <div class="p-4 tr-card">
        <div class="relative">
            <input type="text"
                   x-model="searchQuery"
                   @input="filterContent()"
                   placeholder="ค้นหาคู่มือ, FAQ, วิธีใช้งาน..."
                   class="w-full px-6 py-4 pl-14 text-tr-ink placeholder-tr-muted rounded-xl border border-tr-border focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line transition-all text-lg bg-tr-sunken">
            <div class="absolute left-5 top-1/2 -translate-y-1/2 pointer-events-none">
                <i class="fas fa-search text-2xl text-tr-muted drop-shadow"></i>
            </div>
            <template x-if="searchQuery.length > 0">
                <button @click="searchQuery = ''; filterContent()"
                        class="absolute right-5 top-1/2 -translate-y-1/2 text-tr-muted hover:text-tr-ink transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </template>
        </div>
    </div>

    {{-- Tab Navigation --}}
    <div class="overflow-hidden tr-card">
        <div class="border-b border-tr-border">
            <nav class="flex overflow-x-auto -mb-px">
                <template x-for="tab in tabs" :key="tab.id">
                    <button @click="currentTab = tab.id"
                            :class="{
                                'border-b-2 border-tr-info bg-tr-sunken': currentTab === tab.id,
                                'border-transparent': currentTab !== tab.id
                            }"
                            class="px-6 py-4 text-sm font-semibold text-tr-ink hover:bg-tr-sunken transition-all whitespace-nowrap">
                        <i :class="tab.icon" class="mr-2"></i>
                        <span x-text="tab.label"></span>
                    </button>
                </template>
            </nav>
        </div>

        {{-- Tab Contents --}}
        <div class="p-6">
            {{-- Getting Started Tab --}}
            <div x-show="currentTab === 'getting-started'" x-transition class="space-y-6">
                <h2 class="text-2xl font-bold text-tr-ink mb-4">
                    <i class="fas fa-rocket mr-2"></i>
                    เริ่มต้นใช้งาน
                </h2>

                {{-- Step Cards --}}
                <div class="grid md:grid-cols-2 gap-6">
                    <template x-for="(step, index) in gettingStartedSteps" :key="index">
                        <div class="rounded-xl p-6 border border-tr-border hover:border-tr-border transition cursor-pointer group bg-tr-sunken">
                            <div class="flex items-start gap-4">
                                <div class="flex-shrink-0 w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink font-bold text-xl transition bg-tr-raised border border-tr-gold-line">
                                    <span x-text="index + 1"></span>
                                </div>
                                <div class="flex-1">
                                    <h3 class="text-lg font-bold text-tr-ink mb-2" x-text="step.title"></h3>
                                    <p class="text-tr-muted text-sm" x-text="step.description"></p>
                                    <button @click="openStepDetail(step)"
                                            class="mt-3 text-tr-info hover:text-tr-info text-sm font-medium inline-flex items-center gap-2">
                                        <span>เรียนรู้เพิ่มเติม</span>
                                        <i class="fas fa-arrow-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Features Tab --}}
            <div x-show="currentTab === 'features'" x-transition class="space-y-6">
                <h2 class="text-2xl font-bold text-tr-ink mb-4">
                    <i class="fas fa-star mr-2"></i>
                    ฟีเจอร์หลักของระบบ
                </h2>

                <div class="grid md:grid-cols-3 gap-6">
                    <template x-for="feature in features" :key="feature.id">
                        <div class="rounded-xl p-6 border border-tr-border hover:border-tr-border transition cursor-pointer group bg-tr-sunken">
                            <div class="mb-4">
                                <div class="w-16 h-16 rounded-xl flex items-center justify-center text-3xl transition"
                                     :class="feature.gradient">
                                    <i :class="feature.icon" class="text-tr-ink drop-shadow"></i>
                                </div>
                            </div>
                            <h3 class="text-xl font-bold text-tr-ink mb-2" x-text="feature.title"></h3>
                            <p class="text-tr-muted text-sm mb-4" x-text="feature.description"></p>
                            <button @click="openFeatureDetail(feature)"
                                    class="text-tr-info hover:text-tr-info text-sm font-medium inline-flex items-center gap-2">
                                <span>ดูรายละเอียด</span>
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            {{-- FAQ Tab --}}
            <div x-show="currentTab === 'faq'" x-transition class="space-y-4">
                <h2 class="text-2xl font-bold text-tr-ink mb-4">
                    <i class="fas fa-question-circle mr-2"></i>
                    คำถามที่พบบ่อย (FAQ)
                </h2>

                <div class="space-y-3">
                    <template x-for="(faq, index) in faqs" :key="index">
                        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-sunken">
                            <button @click="toggleFaq(index)"
                                    class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-tr-sunken transition">
                                <span class="flex items-center gap-3 flex-1">
                                    <i class="fas fa-question-circle text-tr-info"></i>
                                    <span class="font-medium text-tr-ink" x-text="faq.question"></span>
                                </span>
                                <i class="fas fa-chevron-down text-tr-muted transition-transform"
                                   :class="{ 'rotate-180': faq.open }"></i>
                            </button>
                            <div x-show="faq.open"
                                 x-collapse
                                 class="px-6 pb-4">
                                <div class="pl-8 text-tr-muted" x-text="faq.answer"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Videos Tab --}}
            <div x-show="currentTab === 'videos'" x-transition class="space-y-6">
                <h2 class="text-2xl font-bold text-tr-ink mb-4">
                    <i class="fas fa-video mr-2"></i>
                    วิดีโอสอนการใช้งาน
                </h2>

                {{-- Featured Video - Click to Play --}}
                <div class="mb-8" x-data="{ playing: false }">
                    <h3 class="text-lg font-semibold text-tr-muted mb-4">
                        <i class="fas fa-star text-tr-warning mr-2"></i>
                        วิดีโอแนะนำระบบ
                    </h3>
                    <div class="relative rounded-xl overflow-hidden border border-tr-border group cursor-pointer"
                         @click="playing = true">
                        {{-- Thumbnail --}}
                        <div class="aspect-video" x-show="!playing">
                            <img src="https://img.youtube.com/vi/-GsrFb2tO1I/maxresdefault.jpg"
                                 alt="วิดีโอแนะนำ TP-Affiliate"
                                 class="w-full h-full object-cover">

                            {{-- Overlay --}}
                            <div class="absolute inset-0 to-transparent flex flex-col items-center justify-center bg-tr-navy">
                                {{-- Play Button --}}
                                <div class="w-20 h-20 rounded-full flex items-center justify-center mb-4 group-hover:bg-white/20 transition-all duration-300 border border-white/30 bg-white/15">
                                    <i class="fas fa-play text-4xl text-white ml-1"></i>
                                </div>
                                <h4 class="text-2xl font-bold text-white drop-shadow-lg mb-2">
                                    แนะนำระบบ TP-Affiliate
                                </h4>
                                <p class="text-white/80 text-sm">
                                    ทำความรู้จักกับระบบจัดการ Admin
                                </p>
                            </div>
                        </div>

                        {{-- Video iframe (loads when clicked) --}}
                        <div class="aspect-video" x-show="playing" x-cloak>
                            <template x-if="playing">
                                <iframe
                                    src="https://www.youtube.com/embed/-GsrFb2tO1I?autoplay=1&rel=0"
                                    title="TP-Affiliate Admin Introduction"
                                    class="w-full h-full"
                                    frameborder="0"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                    allowfullscreen>
                                </iframe>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Other Videos Grid --}}
                <h3 class="text-lg font-semibold text-tr-muted mb-4">
                    <i class="fas fa-list text-tr-info mr-2"></i>
                    วิดีโอทั้งหมด
                </h3>
                <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <template x-for="video in videos" :key="video.id">
                        <div class="rounded-xl overflow-hidden border border-tr-border hover:border-tr-border transition cursor-pointer group bg-tr-sunken"
                             x-data="{ videoPlaying: false }">
                            {{-- Thumbnail with Click to Play --}}
                            <div class="relative aspect-video" @click="videoPlaying = true">
                                <template x-if="!videoPlaying">
                                    <div class="w-full h-full">
                                        <img :src="'https://img.youtube.com/vi/' + video.youtubeId + '/mqdefault.jpg'"
                                             :alt="video.title"
                                             class="w-full h-full object-cover bg-tr-navy">
                                        <div class="bg-black/30 absolute inset-0 flex items-center justify-center group-hover:bg-tr-sunken transition">
                                            <div class="w-14 h-14 rounded-full flex items-center justify-center group-hover:bg-tr-sunken transition-all border border-tr-border bg-tr-sunken">
                                                <i class="fas fa-play text-2xl text-tr-ink ml-1"></i>
                                            </div>
                                        </div>
                                        <div class="bg-black/70 absolute bottom-2 right-2 px-2 py-1 rounded text-tr-ink text-xs" x-text="video.duration"></div>
                                    </div>
                                </template>
                                <template x-if="videoPlaying">
                                    <iframe
                                        :src="'https://www.youtube.com/embed/' + video.youtubeId + '?autoplay=1&rel=0'"
                                        :title="video.title"
                                        class="w-full h-full"
                                        frameborder="0"
                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                        allowfullscreen>
                                    </iframe>
                                </template>
                            </div>
                            {{-- Info --}}
                            <div class="p-4">
                                <h3 class="font-bold text-tr-ink mb-2 line-clamp-2" x-text="video.title"></h3>
                                <p class="text-tr-muted text-xs mb-3" x-text="video.description"></p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Support Tab --}}
            <div x-show="currentTab === 'support'" x-transition class="space-y-6">
                <h2 class="text-2xl font-bold text-tr-ink mb-4">
                    <i class="fas fa-headset mr-2"></i>
                    ติดต่อฝ่ายสนับสนุน
                </h2>

                <div class="grid md:grid-cols-2 gap-6">
                    {{-- Contact Methods --}}
                    <div class="space-y-4">
                        <div class="rounded-xl p-6 border border-tr-border bg-tr-sunken">
                            <div class="flex items-center gap-4 mb-4">
                                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fab fa-line text-2xl text-tr-gold-ink"></i>
                                </div>
                                <div>
                                    <h3 class="font-bold text-tr-ink">LINE Official</h3>
                                    <p class="text-tr-muted text-sm">@thaiprompt</p>
                                </div>
                            </div>
                            <button class="w-full px-4 py-2 text-white rounded-lg transition font-medium bg-tr-success-fill">
                                <i class="fab fa-line mr-2"></i>
                                เพิ่มเพื่อน
                            </button>
                        </div>

                        <div class="rounded-xl p-6 border border-tr-border bg-tr-sunken">
                            <div class="flex items-center gap-4 mb-4">
                                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas fa-envelope text-2xl text-tr-gold-ink"></i>
                                </div>
                                <div>
                                    <h3 class="font-bold text-tr-ink">Email Support</h3>
                                    <p class="text-tr-muted text-sm">{{ \App\Support\ContactInfo::supportEmail() }}</p>
                                </div>
                            </div>
                            <button class="w-full px-4 py-2 rounded-lg transition font-medium bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-paper-plane mr-2"></i>
                                ส่งอีเมล
                            </button>
                        </div>

                        <div class="rounded-xl p-6 border border-tr-border bg-tr-sunken">
                            <div class="flex items-center gap-4 mb-4">
                                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas fa-comments text-2xl text-tr-gold-ink"></i>
                                </div>
                                <div>
                                    <h3 class="font-bold text-tr-ink">Live Chat</h3>
                                    <p class="text-tr-muted text-sm">24/7 ทุกวัน</p>
                                </div>
                            </div>
                            <button class="w-full px-4 py-2 rounded-lg transition font-medium bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-comment-dots mr-2"></i>
                                เริ่มแชท
                            </button>
                        </div>
                    </div>

                    {{-- Contact Form --}}
                    <div class="rounded-xl p-6 border border-tr-border bg-tr-sunken">
                        <h3 class="text-xl font-bold text-tr-ink mb-4">ส่งคำถามถึงเรา</h3>
                        <form @submit.prevent="submitContactForm" class="space-y-4">
                            <div>
                                <label class="block text-tr-ink text-sm font-medium mb-2">หัวข้อ</label>
                                <input type="text"
                                       x-model="contactForm.subject"
                                       class="w-full px-4 py-2 text-tr-ink placeholder-tr-muted rounded-lg border border-tr-border focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line bg-tr-sunken"
                                       placeholder="เรื่องที่ต้องการสอบถาม">
                            </div>
                            <div>
                                <label class="block text-tr-ink text-sm font-medium mb-2">ข้อความ</label>
                                <textarea x-model="contactForm.message"
                                          rows="4"
                                          class="w-full px-4 py-2 text-tr-ink placeholder-tr-muted rounded-lg border border-tr-border focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line bg-tr-sunken"
                                          placeholder="รายละเอียดคำถาม..."></textarea>
                            </div>
                            <button type="submit"
                                    class="w-full px-6 py-3 rounded-lg transition font-bold bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-paper-plane mr-2"></i>
                                ส่งคำถาม
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * User Guide Manager - Alpine.js Component
 */
function userGuideManager() {
    return {
        currentTab: 'getting-started',
        searchQuery: '',

        tabs: [
            { id: 'getting-started', label: 'เริ่มต้นใช้งาน', icon: 'fas fa-rocket' },
            { id: 'features', label: 'ฟีเจอร์', icon: 'fas fa-star' },
            { id: 'faq', label: 'FAQ', icon: 'fas fa-question-circle' },
            { id: 'videos', label: 'วิดีโอ', icon: 'fas fa-video' },
            { id: 'support', label: 'ติดต่อเรา', icon: 'fas fa-headset' }
        ],

        gettingStartedSteps: [
            {
                title: '1. สร้างบัญชีผู้ใช้',
                description: 'เริ่มต้นด้วยการสมัครสมาชิกและยืนยันอีเมล'
            },
            {
                title: '2. ตั้งค่าโปรไฟล์',
                description: 'กรอกข้อมูลส่วนตัวและข้อมูลธนาคารสำหรับรับเงิน'
            },
            {
                title: '3. เลือกแผนการใช้งาน',
                description: 'เลือกแพ็คเกจที่เหมาะสมกับความต้องการของคุณ'
            },
            {
                title: '4. สร้างลิงก์ Affiliate',
                description: 'สร้างลิงก์พิเศษสำหรับแชร์และรับค่าคอมมิชชั่น'
            },
            {
                title: '5. เริ่มแชร์และสร้างรายได้',
                description: 'แชร์ลิงก์ผ่านช่องทางต่างๆ และเริ่มรับค่าคอมมิชชั่น'
            },
            {
                title: '6. ติดตามผลและถอนเงิน',
                description: 'ดูสถิติการทำงานและถอนเงินเข้าบัญชี'
            }
        ],

        features: [
            {
                id: 1,
                title: 'ระบบ Affiliate หลายระดับ',
                description: 'ผังผู้บริโภค 5 ชั้น (คิดจาก PV) · ผังผู้บริหาร 20 ชั้น (ค่า GP เฉพาะนักธุรกิจ)',
                icon: 'fas fa-network-wired',
                gradient: ''
            },
            {
                id: 2,
                title: 'Dashboard แบบ Real-time',
                description: 'ติดตามยอดขายและรายได้แบบเรียลไทม์',
                icon: 'fas fa-chart-line',
                gradient: ''
            },
            {
                id: 3,
                title: 'ระบบ Rank & Bonus',
                description: 'ระบบยศและโบนัสพิเศษตามผลงาน',
                icon: 'fas fa-trophy',
                gradient: ''
            },
            {
                id: 4,
                title: 'E-Wallet ในตัว',
                description: 'กระเป๋าเงินอิเล็กทรอนิกส์พร้อมถอนอัตโนมัติ',
                icon: 'fas fa-wallet',
                gradient: ''
            },
            {
                id: 5,
                title: 'AI Chatbot Integration',
                description: 'เชื่อมต่อ LINE Bot AI ช่วยขายอัตโนมัติ',
                icon: 'fas fa-robot',
                gradient: ''
            },
            {
                id: 6,
                title: 'Marketing Tools',
                description: 'เครื่องมือการตลาดครบครัน Banner, QR Code',
                icon: 'fas fa-bullhorn',
                gradient: ''
            }
        ],

        faqs: [
            {
                question: 'ระบบ Affiliate คืออะไร?',
                answer: 'ระบบ Affiliate คือการหารายได้จากการแนะนำผู้อื่นมาใช้บริการ โดยคุณจะได้รับค่าคอมมิชชั่นจากยอดขายของคนที่คุณแนะนำ',
                open: false
            },
            {
                question: 'ต้องลงทุนเท่าไหร่ในการเริ่มต้น?',
                answer: 'สามารถเริ่มต้นได้ฟรี ไม่มีค่าใช้จ่ายในการสมัครสมาชิก แต่หากต้องการฟีเจอร์เพิ่มเติม สามารถอัพเกรดแพ็คเกจได้',
                open: false
            },
            {
                question: 'ได้รับค่าคอมมิชชั่นกี่ชั้น?',
                answer: 'ผังผู้บริโภครับค่าคอมมิชชั่นจาก PV ได้ 5 ชั้น · สมาชิกนักธุรกิจรับค่าบริหารสายงานจากค่า GP ในผังผู้บริหารได้ถึง 20 ชั้น',
                open: false
            },
            {
                question: 'ถอนเงินขั้นต่ำเท่าไหร่?',
                answer: 'ถอนเงินขั้นต่ำ 100 บาท โดยจะโอนเข้าบัญชีธนาคารภายใน 24 ชั่วโมง',
                open: false
            },
            {
                question: 'มีค่าธรรมเนียมการถอนเงินหรือไม่?',
                answer: 'ไม่มีค่าธรรมเนียมการถอนเงิน ระบบจะโอนเต็มจำนวนที่คุณถอน',
                open: false
            }
        ],

        videos: [
            {
                id: 1,
                title: 'สอนสมัครสมาชิกและเริ่มต้นใช้งาน',
                description: 'วิธีการสมัครและตั้งค่าบัญชีครั้งแรก',
                duration: '05:30',
                youtubeId: '-GsrFb2tO1I'
            },
            {
                id: 2,
                title: 'วิธีสร้างลิงก์ Affiliate และแชร์',
                description: 'สร้างลิงก์พิเศษและวิธีการแชร์ที่มีประสิทธิภาพ',
                duration: '08:45',
                youtubeId: '-GsrFb2tO1I'
            },
            {
                id: 3,
                title: 'เทคนิคการสร้างรายได้ที่ดี',
                description: 'เคล็ดลับการทำ Affiliate Marketing ให้ประสบความสำเร็จ',
                duration: '12:20',
                youtubeId: '-GsrFb2tO1I'
            },
            {
                id: 4,
                title: 'การใช้งาน Dashboard และรายงาน',
                description: 'วิธีอ่านและใช้งานระบบรายงานต่างๆ',
                duration: '06:15',
                youtubeId: '-GsrFb2tO1I'
            },
            {
                id: 5,
                title: 'วิธีถอนเงินและตรวจสอบยอด',
                description: 'ขั้นตอนการถอนเงินและการตรวจสอบรายได้',
                duration: '04:50',
                youtubeId: '-GsrFb2tO1I'
            },
            {
                id: 6,
                title: 'ระบบ Rank และการอัพเกรดยศ',
                description: 'เข้าใจระบบยศและเงื่อนไขการอัพเกรด',
                duration: '07:30',
                youtubeId: '-GsrFb2tO1I'
            }
        ],

        contactForm: {
            subject: '',
            message: ''
        },

        filterContent() {
            // TODO: Implement search filtering
            console.log('Searching for:', this.searchQuery);
        },

        toggleFaq(index) {
            this.faqs[index].open = !this.faqs[index].open;
        },

        openStepDetail(step) {
            alert('เปิดรายละเอียด: ' + step.title);
        },

        openFeatureDetail(feature) {
            alert('เปิดรายละเอียดฟีเจอร์: ' + feature.title);
        },

        playVideo(video) {
            alert('เล่นวิดีโอ: ' + video.title);
        },

        async submitContactForm() {
            try {
                // TODO: Implement API call
                alert('✅ ส่งคำถามสำเร็จ!\n\nเราจะติดต่อกลับภายใน 24 ชั่วโมง');
                this.contactForm = { subject: '', message: '' };
            } catch (error) {
                alert('❌ เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง');
            }
        }
    }
}
</script>
@endsection
