<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Services\ImageUploadService;
use App\Services\ServiceBookingService;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\ServiceTrades\WorkHours;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        $note = $assigned ? null : $this->offHoursNote($booking);

        return $note !== null ? 'เรียกแล้ว '.$note : ($assigned
            ? "เรียกแล้ว กำลังรอ{$who}กดรับ ค่าธรรมเนียมล็อกไว้ก่อน ตัดเมื่อรับงาน"
            : "เรียกแล้ว กำลังหา{$who}ใกล้คุณ ค่าธรรมเนียมล็อกไว้ก่อน ไม่มีคนรับก็ปลดล็อกคืนเต็มจำนวน");
    }

    /** ขอบเขตงานของคนที่ได้งานนี้ (null = ยังไม่มีคน) @return array{skills: array, does: ?string, not: ?string, years: ?int}|null */
    protected function providerScope(ServiceBooking $booking): ?array
    {
        $category = $booking->provider?->categories()->where('service_categories.id', $booking->jobCategoryId())->first();

        return $category ? app(ProviderSkills::class)->describe($category) : null;
    }

    /** กำลังหาคนอยู่แต่ทุกคนอยู่นอกเวลาทำงาน → บอกลูกค้าตรง ๆ ว่าเริ่มมีคนเมื่อไร (null = ไม่มีอะไรต้องบอก) */
    protected function offHoursNote(ServiceBooking $booking): ?string
    {
        $off = app(ServiceBookingService::class)->offHours($booking);
        if ($off === null) {
            return null;
        }
        $who = $booking->provider_word;
        $next = $off['next_text'];

        return $booking->isUrgentNow()
            ? "ตอนนี้ยังไม่มี{$who}อยู่ในเวลาทำงาน ระบบยังหาให้ต่อ".($next ? " ถ้าไม่รีบ ยกเลิกแล้วนัด{$next}ได้ ก่อนมีคนรับคืนค่าธรรมเนียมเต็มจำนวน" : ' ถ้าไม่มีคนรับ คืนค่าธรรมเนียมให้เต็มจำนวน')
            : "ยังไม่มี{$who}ทำงานในเวลาที่นัดไว้ ระบบหาให้จนใกล้เวลานัด".($next ? " เวลาถัดไปที่มีคนทำงานคือ{$next}" : '').' ถ้าไม่มีคนรับ คืนค่าธรรมเนียมให้เต็มจำนวน';
    }

    /**
     * ก่อนกดเรียก: เวลาที่เลือกมีคนทำงานไหม และใครบ้างที่อาจได้งานนี้ พร้อมขอบเขตงาน (เว็บและแอปถามเส้นเดียวกัน)
     *
     * GET ?urgency=now|schedule&at=&latitude=&longitude=&mode=online&topics[]=
     * รายชื่อคนส่งเมื่อปักหมุดแล้วหรือเป็นงานออนไลน์ (ไม่งั้นจะเห็นคนที่มาไม่ถึง)
     */
    public function callHours(Request $request, ServiceCategory $category): JsonResponse
    {
        abort_unless($category->is_active, 404);
        $data = $request->validate([
            'urgency' => 'nullable|in:now,schedule',
            'at' => 'nullable|required_unless:urgency,now|date',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'mode' => 'nullable|in:onsite,online',
            'topics' => 'nullable|array|max:20',
            'topics.*' => 'string|max:50',
        ]);
        $urgent = ($data['urgency'] ?? null) === 'now';
        $at = $urgent ? null : Carbon::parse($data['at']);
        $lat = isset($data['latitude']) ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) ? (float) $data['longitude'] : null;
        $userId = (int) $request->user()->id;
        $service = app(ServiceBookingService::class);
        $off = $service->offHoursAt($category, $urgent, $at, $lat, $lng, $userId);
        $people = ($lat !== null && $lng !== null) || ($data['mode'] ?? null) === 'online'
            ? $service->peopleFor($category, $data['topics'] ?? [], $urgent, $at, $lat, $lng, $userId)
            : [];
        $who = app(TradeCatalog::class)->forCategory($category)['provider'];

        return response()->json(['success' => true, 'data' => [
            'off_hours' => $off !== null,
            'next_at' => $off['next_at'] ?? null,
            // ช่องเลือกเวลาบนเว็บไม่มีโซน → ส่งเวลาไทยแบบไม่มีโซนไปด้วย
            'next_local' => isset($off['next_at']) ? Carbon::parse($off['next_at'])->setTimezone(WorkHours::TIMEZONE)->format('Y-m-d\\TH:i') : null,
            'next_text' => $off['next_text'] ?? null,
            'message' => $off === null ? null : ($urgent ? "ตอนนี้ยังไม่มี{$who}อยู่ในเวลาทำงาน" : "เวลานี้ยังไม่มี{$who}ทำงาน")
                .(isset($off['next_text']) ? " เริ่มมีคนอีกครั้ง{$off['next_text']}" : ''),
            'people' => $people,
        ]]);
    }
}
