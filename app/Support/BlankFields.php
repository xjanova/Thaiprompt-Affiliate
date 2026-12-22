<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

/**
 * ช่องที่แอดมินเว้นว่างในฟอร์มหลังบ้าน
 *
 * กติกาฟอร์มเป็น nullable แต่บางคอลัมน์เป็น NOT NULL — เดิมกดบันทึกแล้วล้มด้วย 500 (พบ 12 ฟอร์ม เมื่อ 2026-12-22)
 * ช่องแบบนั้นไม่ส่ง null ลงฐานข้อมูล: แก้ไขแถวเดิม = คงค่าเดิม · สร้างแถวใหม่ = ใช้ค่าเริ่มต้นของคอลัมน์
 * มีผลเฉพาะกรณีที่คำสั่ง SQL จะล้มแน่ ๆ อยู่แล้ว และเฉพาะคำขอใต้ /admin
 */
class BlankFields
{
    /** @var array<string, array<string, mixed>> คอลัมน์ NOT NULL ต่อตาราง (จำไว้ตลอดโปรเซส) */
    private static array $required = [];

    public static function guardAdminForms(): void
    {
        Event::listen('eloquent.saving: *', function (string $event, array $payload): void {
            if (($payload[0] ?? null) instanceof Model && request()->is('admin', 'admin/*')) {
                self::keepRequired($payload[0]);
            }
        });
    }

    /**
     * ถอนค่า null ออกจากคอลัมน์ที่ไม่รับ null
     */
    public static function keepRequired(Model $model): void
    {
        $blank = array_filter($model->getDirty(), 'is_null');
        if ($blank === []) {
            return;
        }

        $key = $model->getConnectionName().'.'.$model->getTable();
        self::$required[$key] ??= array_column(
            array_filter($model->getConnection()->getSchemaBuilder()->getColumns($model->getTable()), fn (array $c) => ! $c['nullable']),
            'default',
            'name'
        );

        $attributes = $model->getAttributes();
        foreach (array_keys($blank) as $column) {
            if (! array_key_exists($column, self::$required[$key])) {
                continue;
            }
            if ($model->exists) {
                $attributes[$column] = $model->getRawOriginal($column);
            } elseif (self::$required[$key][$column] !== null) {
                // ไม่มีค่าเริ่มต้น = ปล่อยให้ฐานข้อมูลแจ้งตามเดิม
                unset($attributes[$column]);
            }
        }
        $model->setRawAttributes($attributes);
    }
}
