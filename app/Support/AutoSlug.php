<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * รหัสลิงก์ (slug) ที่สร้างจากชื่อในฟอร์มหลังบ้าน
 *
 * Str::slug() ของชื่อไทยล้วนได้ค่าว่าง และคอลัมน์ slug ทุกตารางห้ามซ้ำ — รายการแรกเปิดลิงก์ไม่ได้ (404)
 * รายการที่สองบันทึกแล้วล้มด้วย 500 · ชื่อซ้ำก็ล้มแบบเดียวกัน (พบ 2026-12-22)
 * ตัวนี้ทำงานหลัง hook ของโมเดล: ว่าง = ตั้งให้จากชนิดข้อมูล · ซ้ำ = ต่อท้ายด้วยเลข
 */
class AutoSlug
{
    /** @var array<string, bool> ตารางที่ slug ห้ามซ้ำ (จำไว้ตลอดโปรเซส) */
    private static array $unique = [];

    public static function guardAdminForms(): void
    {
        Event::listen(['eloquent.creating: *', 'eloquent.updating: *'], function (string $event, array $payload): void {
            if (($payload[0] ?? null) instanceof Model && request()->is('admin', 'admin/*')) {
                self::fix($payload[0]);
            }
        });
    }

    public static function fix(Model $model): void
    {
        $slug = $model->getAttributes()['slug'] ?? null;
        if (! is_string($slug) || ! ($slug === '' || $model->isDirty('slug')) || ! self::isUnique($model)) {
            return;
        }

        $base = $slug !== '' ? $slug : Str::kebab(class_basename($model));
        // query ตรงที่ตาราง — แถวที่ลบแบบเก็บไว้ (soft delete) ยังจองรหัสอยู่
        $taken = fn (string $value) => $model->getConnection()->table($model->getTable())
            ->where('slug', $value)
            ->when($model->exists, fn ($q) => $q->where($model->getKeyName(), '!=', $model->getKey()))
            ->exists();

        // รหัสที่ตั้งให้เองมีเลขท้ายเสมอ จะได้ไม่ชนลิงก์ของหน้าเมนู
        $try = $slug !== '' ? $slug : $base.'-1';
        for ($i = 2; $taken($try); $i++) {
            $try = $base.'-'.$i;
        }
        $model->setAttribute('slug', $try);
    }

    private static function isUnique(Model $model): bool
    {
        return self::$unique[$model->getConnectionName().'.'.$model->getTable()] ??= collect(
            $model->getConnection()->getSchemaBuilder()->getIndexes($model->getTable())
        )->contains(fn (array $index) => $index['unique'] && $index['columns'] === ['slug']);
    }
}
