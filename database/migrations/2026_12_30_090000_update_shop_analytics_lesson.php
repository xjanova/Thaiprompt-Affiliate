<?php

use App\Models\ClassroomCourse;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * บทเรียน "อ่านหน้าวิเคราะห์ร้าน" ให้ตรงกับหน้าใหม่ (ยอดของวันนี้เห็นทันที ไม่ต้องรอคืนนี้ และคำแนะนำไม่ต้องรอ 7 วัน)
 *
 * แก้เฉพาะข้อความที่ยังเหมือนต้นฉบับ ส่วนที่แอดมินแก้ไว้เองไม่ถูกแตะ · ไฟล์ seed แก้คู่กันแล้ว
 */
return new class extends Migration
{
    private const TEXT = [
        'ดูภาพรวมก่อน แล้วไล่ไปอันดับสินค้าและคำแนะนำจาก AI จบด้วยสิ่งที่จะทำหนึ่งอย่าง' => 'ดูภาพรวมก่อน แล้วไล่ไปคำแนะนำและอันดับสินค้า จบด้วยสิ่งที่จะทำหนึ่งอย่าง',
        '- ระบบ **สรุปตัวเลขทุกคืน** ยอดของวันนี้จะเข้ารายงานวันพรุ่งนี้' => '- ยอดขายนับเฉพาะออเดอร์ที่ **ลูกค้าจ่ายแล้ว** และหักเงินที่คืนแล้ว ยอดของวันนี้เห็นได้ทันที',
        '- คำแนะนำจาก AI ต้องมีข้อมูลอย่างน้อย **7 วัน** และการคาดการณ์ต้องมี **14 วัน** ร้านใหม่เห็นหน้าว่างไม่ใช่เรื่องผิดปกติ' => '- ทุกตัวเลขเทียบกับ **ช่วงก่อนหน้าที่ยาวเท่ากัน** ให้เอง ส่วนการประมาณยอดเดือนนี้ต้องขายมาแล้วอย่างน้อย **28 วัน**',
        '2. **อันดับสินค้า** 30 วันล่าสุด คิดจากยอดขาย จำนวนชิ้น และจำนวนออเดอร์รวมกัน' => '2. **คำแนะนำ** บอกว่าควรทำอะไรต่อ พร้อมเหตุผลและปุ่มไปทำ แล้วตรวจกับสิ่งที่คุณรู้จากหน้าร้าน',
        '3. **AI วิเคราะห์ร้าน** อ่านคำแนะนำ แล้วตรวจกับสิ่งที่คุณรู้จากหน้าร้าน' => '3. **อันดับสินค้า** ดูว่าตัวไหนขายดี ของจะพอขายอีกกี่วัน และตัวไหนไม่มีคนซื้อ',
        '[ดูคำแนะนำจาก AI](page:seller.analytics.ai-insights)' => '[ดูคำแนะนำร้าน](page:seller.analytics.ai-insights)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_lessons')) {
            return;
        }

        try {
            $lesson = ClassroomCourse::query()->where('seed_key', 'seller-growth')->first()?->lessons()->where('title', 'อ่านหน้าวิเคราะห์ร้านใน 10 นาที')->first();
            $lesson?->update([
                'summary' => strtr((string) $lesson->summary, self::TEXT),
                'content' => strtr(str_replace("\r\n", "\n", (string) $lesson->content), self::TEXT),
            ]);
        } catch (\Throwable $e) {
            // ข้อความบทเรียนไม่ใช่เหตุให้ deploy หยุด
            Log::warning('แก้บทเรียนหน้าวิเคราะห์ร้านไม่สำเร็จ', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    public function down(): void
    {
        // ไม่ย้อนข้อความ
    }
};
