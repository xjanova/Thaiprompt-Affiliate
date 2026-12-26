@extends('layouts.admin-royal')

@section('title', 'คู่มือการใช้งาน')

@section('content')
<div class="space-y-5" x-data="userGuideManager()">
    <x-royal.page-header title="คู่มือการใช้งาน" icon="fa-book-open" sub="เรียนรู้การใช้งานระบบ TP-Affiliate">
        <a href="mailto:{{ \App\Support\ContactInfo::supportEmail() }}" class="tr-btn"><i class="fas fa-envelope"></i> {{ \App\Support\ContactInfo::supportEmail() }}</a>
    </x-royal.page-header>

    <div class="tr-card">
        <div class="tr-card-body">
            <label for="guide-search" class="tr-label">ค้นหาคู่มือและคำถามที่พบบ่อย</label>
            <input type="search" id="guide-search" x-model="q" class="tr-input" placeholder="พิมพ์คำที่ต้องการค้นหา">
        </div>
    </div>

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="เริ่มต้นใช้งาน" icon="fa-rocket">
            <ul class="space-y-3">
                <template x-for="step in match(gettingStartedSteps)" :key="step.title">
                    <li><div class="font-semibold" x-text="step.title"></div><div class="tr-hint" x-text="step.description"></div></li>
                </template>
            </ul>
            <p class="tr-help" x-show="!match(gettingStartedSteps).length">ไม่พบหัวข้อที่ค้นหา</p>
        </x-royal.card>

        <x-royal.card title="ฟีเจอร์หลักของระบบ" icon="fa-star">
            <ul class="space-y-3">
                <template x-for="feature in match(features)" :key="feature.id">
                    <li class="flex gap-3">
                        <i :class="feature.icon" class="text-tr-gold-ink mt-1 w-5 text-center"></i>
                        <div><div class="font-semibold" x-text="feature.title"></div><div class="tr-hint" x-text="feature.description"></div></div>
                    </li>
                </template>
            </ul>
            <p class="tr-help" x-show="!match(features).length">ไม่พบหัวข้อที่ค้นหา</p>
        </x-royal.card>

        <x-royal.card title="คำถามที่พบบ่อย" icon="fa-circle-question">
            <div class="space-y-2">
                <template x-for="faq in match(faqs)" :key="faq.question">
                    <details class="rounded-lg border border-tr-border p-3">
                        <summary class="font-semibold cursor-pointer" x-text="faq.question"></summary>
                        <p class="text-tr-muted mt-2" x-text="faq.answer"></p>
                    </details>
                </template>
            </div>
            <p class="tr-help" x-show="!match(faqs).length">ไม่พบคำถามที่ค้นหา</p>
        </x-royal.card>
    </div>
</div>

{{-- กติกาถอนเงินจากค่าตั้งจริง (ขั้นต่ำ ค่าธรรมเนียม ภาษี รอบโอน) --}}
@php($withdrawRules = app(\App\Services\WithdrawalService::class)->policyTexts())
<script>
function userGuideManager() {
    return {
        q: '',

        // กรองตามคำค้นจากข้อความทุกช่องของรายการ
        match(list) {
            const q = this.q.trim().toLowerCase();
            return q ? list.filter(item => Object.values(item).join(' ').toLowerCase().includes(q)) : list;
        },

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
                description: 'ผังผู้บริโภค 5 ชั้น (คิดจาก PV) · ผังผู้บริหาร 20 ชั้น (ค่า GP ค่าเที่ยว และค่าหิ้ว เฉพาะนักธุรกิจ)',
                icon: 'fas fa-network-wired'
            },
            {
                id: 2,
                title: 'Dashboard แบบ Real-time',
                description: 'ติดตามยอดขายและรายได้แบบเรียลไทม์',
                icon: 'fas fa-chart-line'
            },
            {
                id: 3,
                title: 'ระบบ Rank & Bonus',
                description: 'ระบบยศและโบนัสพิเศษตามผลงาน',
                icon: 'fas fa-trophy'
            },
            {
                id: 4,
                title: 'E-Wallet ในตัว',
                description: 'กระเป๋าเงินอิเล็กทรอนิกส์พร้อมถอนอัตโนมัติ',
                icon: 'fas fa-wallet'
            },
            {
                id: 5,
                title: 'AI Chatbot Integration',
                description: 'เชื่อมต่อ LINE Bot AI ช่วยขายอัตโนมัติ',
                icon: 'fas fa-robot'
            },
            {
                id: 6,
                title: 'Marketing Tools',
                description: 'เครื่องมือการตลาดครบครัน Banner, QR Code',
                icon: 'fas fa-bullhorn'
            }
        ],

        faqs: [
            {
                question: 'ระบบ Affiliate คืออะไร?',
                answer: 'ระบบ Affiliate คือการหารายได้จากการแนะนำผู้อื่นมาใช้บริการ โดยคุณจะได้รับค่าคอมมิชชั่นจากยอดขายของคนที่คุณแนะนำ'
            },
            {
                question: 'ต้องลงทุนเท่าไหร่ในการเริ่มต้น?',
                answer: 'สามารถเริ่มต้นได้ฟรี ไม่มีค่าใช้จ่ายในการสมัครสมาชิก แต่หากต้องการฟีเจอร์เพิ่มเติม สามารถอัพเกรดแพ็คเกจได้'
            },
            {
                question: 'ได้รับค่าคอมมิชชั่นกี่ชั้น?',
                answer: 'ผังผู้บริโภครับค่าคอมมิชชั่นจาก PV ได้ 5 ชั้น · สมาชิกนักธุรกิจรับค่าบริหารสายงานจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้วในผังผู้บริหารได้ถึง 20 ชั้น'
            },
            {
                question: 'ถอนเงินขั้นต่ำเท่าไหร่?',
                answer: @js('ถอนเงินขั้นต่ำ '.$withdrawRules['min'].' '.$withdrawRules['schedule'])
            },
            {
                question: 'ถอนเงินมีค่าธรรมเนียมหรือภาษีหรือไม่?',
                answer: @js($withdrawRules['fee'].($withdrawRules['tax'] ? ' · '.$withdrawRules['tax'] : ''))
            }
        ],
    };
}
</script>
@endsection
