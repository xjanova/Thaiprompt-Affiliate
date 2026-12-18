<?php

use App\Support\NetworkWording;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * เอาคำว่า MLM ออกจากข้อความที่เก็บในฐานและแสดงให้คนเห็น (2026-12-18)
 *
 * โค้ด/วิว/seeder เปลี่ยนเป็น "สายงาน" / "Network" แล้ว แต่เครื่องจริงไม่รัน seeder ซ้ำ
 * → ข้อความเก่า (SEO, ชื่อสิทธิ์แอดมิน, แพ็กเกจ, กระเป๋ากองทุน, ประวัติกระเป๋าเงิน ฯลฯ) ยังมีคำนี้อยู่
 *
 * แตะเฉพาะคอลัมน์ข้อความที่แสดงผลในตารางที่ระบุด้านล่าง ไม่แตะ slug/key/รหัสสมาชิก
 * (NetworkWording แทนเฉพาะ "MLM" ที่ยืนเดี่ยว — MLMAB12CD34 / mlm_commission ไม่ถูกแตะ)
 * ไม่ทำ down(): ข้อความเดิมเป็นแค่ถ้อยคำ ไม่มีโค้ดใดเทียบค่าเหล่านี้
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->targets() as $table => $spec) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $text = array_values(array_filter($spec['text'] ?? [], fn ($c) => Schema::hasColumn($table, $c)));
            $json = array_values(array_filter($spec['json'] ?? [], fn ($c) => Schema::hasColumn($table, $c)));
            if ($text === [] && $json === []) {
                continue;
            }

            $changed = 0;
            $query = DB::table($table)
                ->where(function ($q) use ($text, $json) {
                    foreach (array_merge($text, $json) as $column) {
                        // collation ของตารางไม่สนตัวพิมพ์ → '%mlm%' ครอบ MLM ด้วย
                        $q->orWhere($column, 'like', '%mlm%')
                            ->orWhere($column, 'like', '%multi-level%')
                            ->orWhere($column, 'like', '%multi level%');
                    }
                });
            if (isset($spec['scope'])) {
                $spec['scope']($query);
            }

            $query->chunkById(500, function ($rows) use ($table, $text, $json, &$changed) {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($text as $column) {
                        $new = NetworkWording::clean($row->{$column});
                        if ($new !== $row->{$column}) {
                            $updates[$column] = $new;
                        }
                    }
                    foreach ($json as $column) {
                        $new = NetworkWording::cleanJson($row->{$column});
                        if ($new !== $row->{$column}) {
                            $updates[$column] = $new;
                        }
                    }
                    if ($updates !== []) {
                        DB::table($table)->where('id', $row->id)->update($updates);
                        $changed++;
                    }
                }
            });

            if ($changed > 0) {
                Log::info("[network-wording] {$table}: แก้ {$changed} แถว");
            }
        }

        // ค่าชื่อระบบที่แอดมินแก้ได้ — เปลี่ยนเฉพาะเมื่อยังเป็นค่าเริ่มต้น
        if (Schema::hasTable('mlm_global_settings')) {
            DB::table('mlm_global_settings')
                ->where('key', 'mlm_system_name')
                ->where('value', 'Thai Prompt MLM')
                ->update(['value' => 'Thai Prompt Network']);
        }

        // site_settings เป็นแบบคอลัมน์ (meta_keywords ค่าเริ่มต้นใช้ "mlm" ตัวเล็ก)
        if (Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'meta_keywords')) {
            DB::table('site_settings')
                ->where('meta_keywords', 'like', '%, mlm,%')
                ->update(['meta_keywords' => DB::raw("REPLACE(meta_keywords, ', mlm,', ', สายงาน,')")]);
        }
    }

    public function down(): void
    {
        // ไม่ย้อน — ดูหมายเหตุด้านบน
    }

    /**
     * @return array<string, array{text?: list<string>, json?: list<string>, scope?: \Closure}>
     */
    private function targets(): array
    {
        return [
            // ข้อความ SEO (title/description ที่ Google และแท็บเบราว์เซอร์แสดง)
            'seo_meta' => ['text' => ['meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description', 'twitter_title', 'twitter_description']],
            'site_settings' => ['text' => ['site_description', 'meta_description']],
            // หลังบ้าน: ชื่อ/คำอธิบายสิทธิ์
            'permissions' => ['text' => ['display_name', 'description']],
            // แพ็กเกจ/แผน/ค่าตั้งสายงาน
            'mlm_packages' => ['text' => ['name', 'name_th', 'description', 'description_th'], 'json' => ['features', 'benefits']],
            'mlm_plans' => ['text' => ['name', 'name_th', 'description', 'description_th']],
            'mlm_global_settings' => ['text' => ['description', 'description_th', 'placeholder']],
            'marketplace_settings' => ['text' => ['description']],
            // หน้าชวนสมัครของแม่ทีม (เทมเพลตกลาง)
            'recruit_templates' => ['text' => ['title', 'description', 'welcome_message', 'pitch_message'], 'json' => ['benefits', 'instructions', 'required_steps', 'features']],
            // สินค้าซอฟต์แวร์ / ฟีเจอร์แพ็กเกจร้าน
            'software_product_categories' => ['text' => ['name', 'description']],
            'software_products' => ['text' => ['name', 'short_description', 'description'], 'json' => ['features', 'tags']],
            'software_product_options' => ['text' => ['display_name', 'description']],
            'vendor_package_features' => ['text' => ['feature_name', 'display_name', 'description']],
            // สินค้าไลเซนส์ของร้านทางการ (เฉพาะแถวที่ seeder สร้าง — ไม่แตะสินค้าของร้านอื่น)
            'products' => ['text' => ['description', 'short_description'], 'scope' => fn ($q) => $q->where('sku', 'OFFICIAL-LIC-PRO-1Y')],
            // กระเป๋า/การจ่าย ของแพลตฟอร์ม
            'platform_wallets' => ['text' => ['name', 'description']],
            'payout_settings' => ['text' => ['name', 'description']],
            // ประวัติที่ระบบเขียนตอนทำงาน (สมาชิกเห็นในหน้ากระเป๋าเงิน / แอดมินเห็นในบัญชีแพลตฟอร์ม)
            'wallet_transactions' => ['text' => ['description']],
            'wallet_debts' => ['text' => ['reason']],
            'platform_transactions' => ['text' => ['description']],
            // แอดมินตัวอย่างจาก seeder
            'users' => ['text' => ['name'], 'scope' => fn ($q) => $q->where('email', 'mlm-admin@thaiprompt.com')],
        ];
    }
};
