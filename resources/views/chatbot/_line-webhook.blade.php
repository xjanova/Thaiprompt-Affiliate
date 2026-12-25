{{-- ที่อยู่ webhook ของบอทสำหรับวางใน LINE Developers · รับ $bot และ $line (ChatbotPlatformIntegration หรือ null)
     แสดงที่อยู่เฉพาะเมื่อกรอกค่า LINE ครบ ห้ามพิมพ์ Channel Secret หรือ Access Token ลงหน้านี้ --}}
@php $connected = $line?->is_active && $line->verifyCredentials(); @endphp

<x-chatbot.card title="Webhook URL ของ LINE" icon="fas fa-link">
    @if($connected)
        <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">วางที่อยู่นี้ใน LINE Developers เพื่อให้บอทตอบแชทของ LINE OA ร้าน</p>

        <div class="flex flex-col sm:flex-row gap-3"
             x-data="{ copied: false, async copy() {
                 $refs.url.select();
                 try { await navigator.clipboard.writeText($refs.url.value); }
                 catch { if (! document.execCommand('copy')) return; }
                 this.copied = true;
                 setTimeout(() => this.copied = false, 2000);
             } }">
            <input x-ref="url" type="text" readonly value="{{ $line->getWebhookUrl() }}" aria-label="Webhook URL ของ LINE"
                   class="flex-1 min-w-0 px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-sm text-gray-900 dark:text-white">
            <button type="button" @click="copy()"
                    class="min-h-[44px] px-6 py-3 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-medium transition">
                <span x-text="copied ? 'คัดลอกแล้ว' : 'คัดลอก'">คัดลอก</span>
            </button>
        </div>

        <ol class="mt-4 space-y-2 list-decimal list-inside text-sm text-gray-700 dark:text-gray-300">
            <li>เปิด LINE Developers เลือก Channel ของร้าน แล้วไปที่แท็บ Messaging API</li>
            <li>วางที่อยู่ในช่อง Webhook URL กด Update แล้วกด Verify ต้องขึ้นว่า Success</li>
            <li>เปิดสวิตช์ Use webhook</li>
            <li>ใน LINE Official Account Manager ปิดข้อความตอบกลับอัตโนมัติ เพื่อไม่ให้ลูกค้าได้คำตอบซ้อนกัน</li>
        </ol>

        <p class="mt-4 text-sm text-gray-700 dark:text-gray-300">
            บอทตอบเฉพาะข้อความตัวอักษรในแชทส่วนตัว ไม่ตอบในกลุ่ม
            และใช้ AI ได้วันละ {{ number_format(config('chatbot.line.per_owner_per_day')) }} คำตอบ รวมบอททุกตัวของคุณ
        </p>
    @else
        <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">ยังไม่ได้เชื่อม LINE กรอก Channel ID, Channel Secret และ Access Token ให้ครบก่อน แล้วที่อยู่จะแสดงตรงนี้</p>
        <a href="{{ route('chatbot.edit', $bot) }}#line"
           class="inline-flex items-center min-h-[44px] px-6 py-3 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-medium transition">
            กรอกค่าเชื่อมต่อ LINE
        </a>
    @endif
</x-chatbot.card>
