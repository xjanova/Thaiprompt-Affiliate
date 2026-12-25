<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ZoneComplaintService;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use App\Support\SafeLog;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * ผู้จัดการเขตใกล้คุณ — หน้าเขตของผู้ใช้ทั่วไป (เจ้าของสั่ง 2026-12-25)
 *
 * หน้าเว็บเปิดจาก ZoneMapController::index (เมนูเดียวกัน) · ที่นี่คือ API ของหน้านั้น
 */
class ZoneNearbyController extends Controller
{
    /**
     * เขตที่อยู่ตอนนี้และเขตรอบ ๆ (ใช้ POST เพื่อไม่ให้พิกัดไปอยู่ใน URL/บันทึกของเซิร์ฟเวอร์)
     */
    public function find(Request $request, ZoneNearbyService $nearby): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'amp_code' => ['nullable', 'digits:4'],
        ], ['*' => 'ตำแหน่งที่ส่งมาไม่ถูกต้อง กรุณาเลือกอำเภอเอง']);

        return response()->json(['success' => true, 'data' => $nearby->find(
            $request->user(),
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            $data['amp_code'] ?? null,
        )]);
    }

    /**
     * ส่งเรื่องร้องเรียนของเขตหนึ่ง
     */
    public function complain(Request $request, ZoneComplaintService $complaints, ZoneMapService $zones): JsonResponse
    {
        $data = $request->validate([
            'amp_code' => ['required', Rule::in(array_map('strval', array_keys($zones->amphoeIndexOrFail())))],
            'topic' => ['required', Rule::in(array_keys(ZoneComplaintService::TOPICS))],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
            'tell_manager' => ['nullable', 'boolean'],
        ], [
            'amp_code.*' => 'กรุณาเลือกเขตที่ต้องการร้องเรียน',
            'topic.*' => 'กรุณาเลือกเรื่องที่ร้องเรียน',
            'details.required' => 'กรุณาเล่ารายละเอียดเรื่องที่ร้องเรียน',
            'details.min' => 'เล่ารายละเอียดเพิ่มอีกนิด (อย่างน้อย 10 ตัวอักษร)',
            'details.max' => 'รายละเอียดยาวได้ไม่เกิน 2,000 ตัวอักษร',
        ]);

        try {
            $result = $complaints->submit($request->user(), (string) $data['amp_code'], $data['topic'], $data['details'], (bool) ($data['tell_manager'] ?? false));
        } catch (LockTimeoutException) {
            return response()->json(['success' => false, 'message' => 'กำลังส่งเรื่องก่อนหน้าอยู่ กรุณารอสักครู่'], 409);
        } catch (\Throwable $e) {
            Log::error('ZoneComplaint: submit failed', ['user_id' => $request->user()->id, 'error' => SafeLog::withoutUserData($e)]);

            return response()->json(['success' => false, 'message' => 'ส่งเรื่องไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $result['duplicate'] ? 'เรื่องนี้ส่งถึงทีมงานแล้ว' : 'ส่งเรื่องถึงทีมงานแล้ว',
            'ticket_number' => $result['ticket']->ticket_number,
            'ticket_url' => route('user.tickets.show', $result['ticket']->id),
            'manager' => $result['manager'],
        ]);
    }
}
