<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ชี้ไอคอนยศไปที่รูปเหรียญจริง (public/images/ranks/*.webp)
 *
 * เดิม RankSeeder ใส่ /images/ranks/*.svg ซึ่งไม่เคยมีไฟล์ — แก้เฉพาะค่าเริ่มต้นนั้น ไม่ทับไอคอนที่แอดมินตั้งเอง
 */
return new class extends Migration
{
    private const NAMES = ['bronze', 'silver', 'gold', 'platinum', 'diamond', 'crown', 'royal', 'legend'];

    public function up(): void
    {
        $this->swap('svg', 'webp');
    }

    public function down(): void
    {
        $this->swap('webp', 'svg');
    }

    private function swap(string $from, string $to): void
    {
        if (! Schema::hasTable('ranks')) {
            return;
        }

        foreach (self::NAMES as $name) {
            DB::table('ranks')->where('icon', "/images/ranks/{$name}.{$from}")->update(['icon' => "/images/ranks/{$name}.{$to}"]);
        }
    }
};
