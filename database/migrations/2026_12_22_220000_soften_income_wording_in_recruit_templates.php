<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ข้อความตั้งต้นที่อ้างรายได้ → ข้อความใหม่ (แทนเฉพาะประโยคที่ตรงกันทุกตัวอักษร) */
    private const REPLACE = [
        'ยินดีต้อนรับสู่โอกาสทองในการสร้างรายได้!' => 'ยินดีต้อนรับสู่ทีมของเรา!',
        'พร้อมระบบสนับสนุนที่ครบครัน และโอกาสในการสร้างรายได้แบบไม่จำกัด!' => 'พร้อมระบบสนับสนุนที่ครบครัน',
        'รายได้ไม่จำกัด - สร้างทีมได้เท่าไหร่ รายได้เท่านั้น' => 'รายได้ตามยอดขายจริง - ขึ้นอยู่กับยอดขายของแต่ละคนและทีม',
    ];

    /**
     * เอาคำสัญญารายได้ออกจากเทมเพลตหน้าชวนสมัคร ข้อความที่แอดมินแก้เองไม่ถูกแตะ
     */
    public function up(): void
    {
        if (! Schema::hasTable('recruit_templates')) {
            return;
        }

        foreach (DB::table('recruit_templates')->get(['id', 'welcome_message', 'benefits']) as $row) {
            $welcome = strtr((string) $row->welcome_message, self::REPLACE);
            $benefits = json_decode((string) $row->benefits, true);
            $changes = $welcome === (string) $row->welcome_message ? [] : ['welcome_message' => $welcome];

            if (is_array($benefits)) {
                $new = array_map(fn ($item) => is_string($item) ? strtr($item, self::REPLACE) : $item, $benefits);
                if ($new !== $benefits) {
                    $changes['benefits'] = json_encode($new, JSON_UNESCAPED_UNICODE);
                }
            }

            if ($changes !== []) {
                DB::table('recruit_templates')->where('id', $row->id)->update($changes);
            }
        }
    }

    /**
     * ไม่ย้อนกลับ เพราะไม่ควรนำคำสัญญารายได้กลับมา
     */
    public function down(): void {}
};
