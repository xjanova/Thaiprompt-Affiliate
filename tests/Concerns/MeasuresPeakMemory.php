<?php

namespace Tests\Concerns;

/**
 * วัดหน่วยความจำสูงสุดของงานหนึ่งชิ้น รวมส่วนที่ GD จองเอง
 *
 * PHP ที่ใช้ libgd ของระบบ (เช่นใน CI) ไม่นับรูปเข้า memory_get_peak_usage() และ memory_limit
 * ส่วน PHP ที่มี GD ในตัว (production) นับ → ดูหน่วยความจำจริงของโปรเซสด้วย ไม่งั้นเทสต์ผ่านทั้งที่โค้ดถอยหลัง
 */
trait MeasuresPeakMemory
{
    /**
     * หน่วยความจำสูงสุดที่ $action ใช้เพิ่มจากจุดเริ่ม (ไบต์)
     */
    private function peakMemoryOf(callable $action): int
    {
        gc_collect_cycles();
        gc_mem_caches();
        memory_reset_peak_usage();
        @file_put_contents('/proc/self/clear_refs', '5'); // ล้างค่าสูงสุดของโปรเซส (Linux)
        $php = memory_get_usage();
        $process = $this->processMemory('VmRSS');

        $action();

        return max(memory_get_peak_usage() - $php, $this->processMemory('VmHWM') - $process);
    }

    private function processMemory(string $field): int
    {
        $status = (string) @file_get_contents('/proc/self/status');

        return preg_match('/^'.$field.':\s+(\d+) kB/m', $status, $match) ? (int) $match[1] * 1024 : 0;
    }
}
