<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\VendorStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🤖 ระบบบอทแชทและตลาดบอท เปิดได้เฉพาะคนที่ซื้อแพ็กเกจที่มีบอท (เจ้าของสั่ง 2026-12-25)
 *
 * กติกาอยู่ที่ VendorStore::userHasBotPackage() ที่เดียว — เมนู หน้าหลักสมาชิก และน้อง Eve ใช้ตัวเดียวกัน
 * แพ็กเกจหมดอายุ = เข้าไม่ได้ทุกหน้า แต่ไม่ลบข้อมูล ต่อแพ็กเกจแล้วกลับมาใช้บอทเดิมได้
 */
class EnsureBotPackage
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        // Super Admin และ Admin ข้ามการตรวจสอบ (เงื่อนไขเดียวกับ EnsureHasVendorStore)
        if ($user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true)) {
            return $next($request);
        }

        if (VendorStore::userHasBotPackage($user)) {
            return $next($request);
        }

        [$route, $message] = $this->wayIn($user);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'code' => 'BOT_PACKAGE_REQUIRED',
                'message' => $message,
            ], 403);
        }

        return redirect()->route($route)->with('warning', $message);
    }

    /**
     * หน้าที่ควรพาไปต่อ และข้อความที่บอกว่าต้องทำอะไรจึงจะใช้บอทได้
     *
     * @return array{0: string, 1: string}
     */
    private function wayIn(User $user): array
    {
        if ($user->role !== 'seller') {
            return ['user.seller-apply.index', 'บอทแชทใช้ได้เฉพาะร้านที่มีแพ็กเกจแชทบอท AI เริ่มจากสมัครเปิดร้าน e-commerce ก่อน'];
        }

        $store = VendorStore::currentFor($user);

        // หน้าแพ็กเกจเปิดได้เฉพาะร้านที่ยืนยันตัวตนและอนุมัติแล้ว ร้านอื่นจะโดนเด้งต่อจนข้อความหาย
        // หรือเจอหน้า 403 (EnsureKycVerified, EnsureHasVendorStore) จึงพาไปหน้าเริ่มต้นร้านแทน
        if (! $store || ! $user->isKycVerified() || $store->isPendingApproval() || $store->isBlockedFromSelling()) {
            return ['seller.onboarding.index', 'บอทแชทใช้ได้เมื่อร้านพร้อมขายและมีแพ็กเกจแชทบอท AI ทำขั้นตอนเปิดร้านให้ครบก่อน'];
        }

        return ['seller.packages', 'บอทแชทใช้ได้เฉพาะแพ็กเกจที่มีแชทบอท AI และยังไม่หมดอายุ เลือกได้ที่หน้าแพ็กเกจ'];
    }
}
