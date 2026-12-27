<?php

namespace App\Support;

use App\Models\MlmMember;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Classroom\CourseHonours;
use App\Services\GpSplitService;

/**
 * กฎเดียวของทั้งระบบ: บัญชี CEO และ superadmin ต้องไม่ปรากฏบนบอร์ดใด ๆ
 * (อันดับ รางวัล ประวัติ เรื่องราว) ทั้งฝั่งสมาชิก แอป และหลังบ้าน
 *
 * - CEO = ไอดีที่ตั้งไว้ในหน้าแบ่ง GP (gp_split.ceo_user_id)
 * - superadmin = ธง is_super_admin หรือบทบาท super_admin (คอลัมน์ role หรือ role_id)
 *
 * ต้องกรองใน query ก่อน limit เสมอ อันดับของคนถัดไปจะได้เลื่อนขึ้นมาแทนโดยไม่มีช่องว่าง
 * ⚠️ ใช้กับบอร์ดเท่านั้น ห้ามใช้กับยอดรวม บัญชี หรือคิวอนุมัติ เพราะตัวเลขจะขาด
 */
final class BoardVisibility
{
    /**
     * ไอดีผู้ใช้ที่ห้ามขึ้นบอร์ด (รวมบัญชีที่ถูกลบแบบ soft delete)
     *
     * @return array<int, int>
     */
    public static function hiddenUserIds(): array
    {
        $ids = User::withTrashed()
            ->where(fn ($q) => $q->where('is_super_admin', true)
                ->orWhere('role', 'super_admin')
                ->orWhereHas('roleModel', fn ($r) => $r->where('name', 'super_admin')))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ceo = Setting::get(GpSplitService::KEY_CEO_USER_ID);
        if (is_numeric($ceo) && (int) $ceo > 0) {
            $ids[] = (int) $ceo;
        }

        return array_values(array_unique($ids));
    }

    /**
     * ผู้ใช้คนนี้ถูกซ่อนจากบอร์ดหรือไม่
     */
    public static function isHidden(?User $user): bool
    {
        return $user !== null && in_array((int) $user->id, self::hiddenUserIds(), true);
    }

    /**
     * ข้อมูลสมาชิกเท่าที่บอร์ดส่งให้คนอื่นเห็นได้ — ห้ามส่งโมเดล User ทั้งก้อน (มีอีเมล เบอร์ ที่อยู่ ติดไปด้วย)
     *
     * @return array{id: int, name: string, avatar: ?string, profile_picture_url: string, course_honours: array<int, array<string, mixed>>}|null
     */
    public static function publicProfile(?User $user): ?array
    {
        return $user === null ? null : [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'avatar' => $user->avatar,
            'profile_picture_url' => $user->profile_picture_url,
            // 🏆 ถ้วยคอร์สที่เรียนผ่าน (รายการหลายคนให้เรียก CourseHonours::prime ก่อน)
            'course_honours' => CourseHonours::for((int) $user->id),
        ];
    }

    /**
     * ตัดแถวของบัญชีที่ซ่อนออกจาก query (แถวที่ไม่มีเจ้าของยังอยู่)
     *
     * @template T
     *
     * @param  T  $query  Eloquent builder, relation หรือ query builder
     * @param  string  $column  คอลัมน์ที่เก็บไอดีผู้ใช้
     * @return T
     */
    public static function exclude($query, string $column = 'user_id')
    {
        return self::excludeIds($query, $column, self::hiddenUserIds());
    }

    /**
     * เหมือน exclude() แต่คอลัมน์เก็บไอดีสมาชิก MLM (mlm_members.id)
     *
     * @template T
     *
     * @param  T  $query
     * @return T
     */
    public static function excludeMembers($query, string $column)
    {
        return self::excludeOwnedBy($query, $column, MlmMember::class);
    }

    /**
     * เหมือน exclude() แต่คอลัมน์เก็บไอดีผู้ให้บริการ (service_providers.id)
     *
     * @template T
     *
     * @param  T  $query
     * @return T
     */
    public static function excludeProviders($query, string $column)
    {
        return self::excludeOwnedBy($query, $column, ServiceProvider::class);
    }

    /**
     * ตัดคำทำนายของบัญชีที่ซ่อนออก: fortune_readings ผูกกับ user_id หรือไอดี Facebook/LINE
     * (ไอดี LINE เก็บอยู่ในคอลัมน์ facebook_user_id ด้วย)
     *
     * @template T
     *
     * @param  T  $query
     * @return T
     */
    public static function excludeFortuneCustomers($query)
    {
        $ids = self::hiddenUserIds();
        $platformIds = User::withTrashed()
            ->whereIn('id', $ids)
            ->get(['facebook_user_id', 'facebook_psid', 'line_user_id'])
            ->flatMap(fn (User $u) => [$u->facebook_user_id, $u->facebook_psid, $u->line_user_id])
            ->filter()
            ->unique()
            ->values()
            ->all();

        return self::excludeIds(self::excludeIds($query, 'user_id', $ids), 'facebook_user_id', $platformIds);
    }

    /**
     * แปลงไอดีผู้ใช้ที่ซ่อนเป็นไอดีของโมเดลที่มีคอลัมน์ user_id แล้วค่อยตัดออก
     */
    private static function excludeOwnedBy($query, string $column, string $model)
    {
        $ids = $model::withoutGlobalScopes()->whereIn('user_id', self::hiddenUserIds())->pluck('id')->all();

        return self::excludeIds($query, $column, $ids);
    }

    /**
     * NOT IN ของ SQL ตัดแถวที่เป็น NULL ทิ้งด้วย จึงต้องยอมรับ NULL ไว้ตรง ๆ
     *
     * @param  array<int, int|string>  $ids
     */
    private static function excludeIds($query, string $column, array $ids)
    {
        if ($ids === []) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $ids));
    }
}
