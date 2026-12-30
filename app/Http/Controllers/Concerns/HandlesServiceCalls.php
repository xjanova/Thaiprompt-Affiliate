<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ServiceBooking;
use App\Services\ImageUploadService;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * ส่วนที่เว็บและแอปใช้ร่วมกันของ "เรียกบริการตามอาชีพ" — กฎตรวจฟอร์ม · เก็บรูป · ข้อเสนอราคา/เวลา
 */
trait HandlesServiceCalls
{
    /** กฎของช่องที่ทุกอาชีพใช้เหมือนกัน (คำตอบเฉพาะอาชีพตรวจใน TradeCatalog::buildIntake) */
    protected function serviceCallRules(): array
    {
        $maxPhotos = app(TradeCatalog::class)->maxPhotos();

        return [
            'topics' => 'nullable|array|max:20',
            'topics.*' => 'string|max:50',
            'answers' => 'nullable|array|max:40',
            'urgency' => 'nullable|in:now,schedule',
            'mode' => 'nullable|in:onsite,online',
            'destination' => 'nullable|array',
            'destination.address' => 'nullable|string|max:500',
            'destination.latitude' => 'nullable|numeric|between:-90,90',
            'destination.longitude' => 'nullable|numeric|between:-180,180',
            'scheduled_at' => 'nullable|required_unless:urgency,now|date|after:now',
            'customer_latitude' => 'nullable|numeric|between:-90,90',
            'customer_longitude' => 'nullable|numeric|between:-180,180',
            'customer_address' => 'nullable|string|max:500',
            'building_name' => 'nullable|string|max:255',
            'floor_number' => 'nullable|string|max:50',
            'room_number' => 'nullable|string|max:50',
            'landmark' => 'nullable|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:20',
            'selected_options' => 'nullable|array|max:20',
            'customer_notes' => 'nullable|string|max:1000',
            'photos' => 'nullable|array|max:'.$maxPhotos,
            'photos.*' => 'file|mimes:jpg,jpeg,png,webp,heic,heif|max:10240',
            // 🪙 tpix = จ่ายด้วยเหรียญ TPIX (เหรียญเข้ากระเป๋าก่อน แล้วจ่ายค่าธรรมเนียมจากกระเป๋าให้อัตโนมัติ)
            'payment_method' => 'required|string|in:wallet,promptpay,card,tpix',
        ];
    }

    protected function serviceCallMessages(): array
    {
        return [
            'scheduled_at.required_unless' => 'กรุณาเลือกวันและเวลานัด',
            'scheduled_at.after' => 'เวลานัดต้องเป็นเวลาที่ยังไม่ถึง',
            'photos.max' => 'แนบรูปได้ไม่เกิน :max รูป',
            'photos.*.mimes' => 'แนบได้เฉพาะรูปภาพ (JPG, PNG, WebP)',
            'photos.*.max' => 'รูปแต่ละใบต้องไม่เกิน 10 MB',
            'photos.*.uploaded' => 'อัปโหลดรูปไม่สำเร็จ ลองรูปที่เล็กลง',
            'payment_method.required' => 'กรุณาเลือกวิธีจ่ายค่าธรรมเนียม',
        ];
    }

    /**
     * เก็บรูปที่แนบ (ที่เก็บส่วนตัว เปิดได้ผ่านลิงก์ลงชื่อเท่านั้น)
     *
     * @return array<int, string> path บนดิสก์ local
     */
    protected function storeServiceCallPhotos(Request $request): array
    {
        $paths = [];
        foreach (array_slice((array) $request->file('photos', []), 0, app(TradeCatalog::class)->maxPhotos()) as $file) {
            $path = app(ImageUploadService::class)->storeCompressed($file, 'service-intake/'.now()->format('Y-m'), 'local');
            if ($path) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /** สร้างการเรียกไม่สำเร็จ → ลบรูปที่เพิ่งเก็บ (ไม่ทิ้งรูปบ้านลูกค้าไว้โดยไม่มีเจ้าของ) */
    protected function discardServiceCallPhotos(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }
    }

    /** @return array{amount: float} ราคาที่ลูกค้าเห็นตอนกดจ่าย */
    protected function validateJobPayment(Request $request): array
    {
        return $request->validate(['amount' => 'required|numeric|min:0.01|max:9999999'], ['amount.required' => 'ไม่พบราคาที่จะจ่าย กรุณาเปิดหน้านี้ใหม่']);
    }

    /** @return array{type: string, description: string} */
    protected function validateJobReport(Request $request): array
    {
        return $request->validate([
            'type' => 'required|in:'.implode(',', array_keys(JobPayments::REPORT_TYPES)),
            'description' => 'required|string|min:5|max:2000',
        ], [
            'type.required' => 'กรุณาเลือกเรื่องที่มีปัญหา',
            'description.required' => 'กรุณาเล่าว่าเกิดอะไรขึ้น',
            'description.min' => 'เล่าเพิ่มอีกนิด ทีมงานจะได้ช่วยถูก',
        ]);
    }

    /**
     * @return array{price?: mixed, scheduled_at?: ?string, note?: ?string}
     */
    protected function validateAgreement(Request $request): array
    {
        return $request->validate([
            'price' => 'nullable|required_without:scheduled_at|numeric|min:0|max:9999999',
            'scheduled_at' => 'nullable|date|after:now',
            'note' => 'nullable|string|max:300',
        ], [
            'price.required_without' => 'กรุณาใส่ราคาหรือเวลานัดอย่างน้อยหนึ่งอย่าง',
            'price.numeric' => 'ราคาต้องเป็นตัวเลข',
            'price.max' => 'ราคาสูงเกินไป',
            'scheduled_at.after' => 'เวลานัดต้องเป็นเวลาที่ยังไม่ถึง',
        ]);
    }

    /** ข้อความหลังเรียกสำเร็จ */
    protected function serviceCallPlacedMessage(ServiceBooking $booking, bool $assigned): string
    {
        $who = $booking->provider_word;

        return $assigned
            ? "เรียกแล้ว กำลังรอ{$who}กดรับ ค่าธรรมเนียมล็อกไว้ก่อน ตัดเมื่อรับงาน"
            : "เรียกแล้ว กำลังหา{$who}ใกล้คุณ ค่าธรรมเนียมล็อกไว้ก่อน ไม่มีคนรับก็ปลดล็อกคืนเต็มจำนวน";
    }
}
