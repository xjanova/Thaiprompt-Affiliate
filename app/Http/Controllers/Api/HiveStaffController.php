<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HiveLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🐝 (2027-01-02) รายชื่อทีมงานสำหรับหลังบ้านของรังไทยพร้อม — POST /api/hive/staff (เซิร์ฟเวอร์ถึงเซิร์ฟเวอร์)
 *
 * เจ้าของสั่ง: หลังบ้านของรังใช้สิทธิ์เดียวกับไทยพร้อมหลัก รังจึงตั้งทีมงานเองไม่ได้ ถอดสิทธิ์ที่นี่แล้วรังถอดตาม
 * ระดับ 2 = ซูเปอร์แอดมิน (คุมระบบ) · ระดับ 1 = admin / moderator (ตรวจเนื้อหา)
 *
 * 🔒 ส่งเฉพาะรหัสผู้ใช้กับระดับ ไม่มีชื่อหรือช่องทางติดต่อ
 */
class HiveStaffController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(HiveLink::signed($request, 'staff'), 404);

        $staff = User::query()
            ->with('roleModel')
            ->where(fn ($q) => $q->where('is_super_admin', true)
                ->orWhereIn('role', User::STAFF_ROLES)
                ->orWhereHas('roleModel', fn ($r) => $r->whereIn('name', User::STAFF_ROLES)))
            ->get()
            ->reject(fn (User $user) => $user->isSuspended() || $user->isAnonymized())
            ->mapWithKeys(fn (User $user) => [$user->id => $user->isSuperAdmin() ? 2 : 1]);

        return response()->json(['staff' => (object) $staff->all()])->header('Cache-Control', 'no-store');
    }
}
