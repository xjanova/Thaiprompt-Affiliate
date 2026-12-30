<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Shop\OutsideProductMerger;
use App\Services\Shop\OutsideStockWatch;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * รวมสินค้าลิงก์ Lazada ที่แยกขนาด/สีเป็นคนละชิ้น ให้เป็นชิ้นเดียวที่เลือกแบบได้
 *
 * ไม่ใส่ --apply = แสดงแผนอย่างเดียว ไม่แก้ข้อมูล
 */
class ProductsMergeOptions extends Command
{
    protected $signature = 'products:merge-options
        {--apply : ทำจริง (ไม่ใส่ = ดูแผนอย่างเดียว)}
        {--split= : แยกสินค้าหลักเลขนี้กลับเป็นคนละชิ้น}';

    protected $description = 'รวมสินค้าลิงก์ Lazada ที่แยกขนาด/สีเป็นคนละชิ้น ให้เป็นชิ้นเดียวมีตัวเลือก';

    public function handle(OutsideProductMerger $merger, OutsideStockWatch $stock): int
    {
        if ($this->option('split') !== null) {
            return $this->split($merger, (int) $this->option('split'));
        }

        $apply = (bool) $this->option('apply');
        $done = $skipped = $pages = 0;

        foreach (require database_path('seeders/data/lazada-option-groups.php') as $group) {
            try {
                $plan = $merger->plan($group);
                $parent = $apply ? $merger->merge($group) : $plan['parent'];
                $done++;
                $pages += $plan['rows']->count();
                $this->line(($apply ? '✅ ' : '• ').$plan['name'].($parent ? " (#{$parent->id})" : ''));
                foreach ($plan['rows'] as $row) {
                    $this->line(sprintf('     #%d ฿%s — %s', $row['product']->id, number_format((float) $row['product']->price, 2), implode(' / ', $row['values'])));
                }
            } catch (InvalidArgumentException|ValidationException $e) {
                $skipped++;
                $this->warn('⏭️  ข้าม '.($group['name'] ?? '-').' — '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->info($apply
            ? "รวมแล้ว {$done} สินค้า จาก {$pages} ชิ้น · ข้าม {$skipped} กลุ่ม"
            : "จะรวม {$pages} ชิ้น เหลือ {$done} สินค้า · ข้าม {$skipped} กลุ่ม (ยังไม่แก้ข้อมูล ใส่ --apply เพื่อทำจริง)");

        if ($apply && $done > 0) {
            // สต็อกแยกตามแบบต้องเป็นของจริงตั้งแต่นาทีแรก ไม่รอรอบรายชั่วโมง
            $checked = $stock->run();
            $this->info("ถามสต็อก {$checked['asked']} แบบ · ได้คำตอบ {$checked['seen']} · หมด {$checked['sold_out']}".($checked['error'] ? " · {$checked['error']}" : ''));
        }

        return self::SUCCESS;
    }

    private function split(OutsideProductMerger $merger, int $id): int
    {
        $parent = Product::find($id);
        if (! $parent) {
            $this->error("ไม่พบสินค้า #{$id}");

            return self::FAILURE;
        }

        try {
            $count = $merger->split($parent);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("แยก \"{$parent->name}\" กลับเป็น {$count} ชิ้นแล้ว");

        return self::SUCCESS;
    }
}
