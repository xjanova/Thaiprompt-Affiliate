<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * deploy.sh ต้องให้หน่วยความจำพอกับคำสั่งที่โหลด route ทั้งระบบ
 *
 * 🐛 (2026-12-26) route:list ใช้เกิน 128M (ค่าเริ่มต้นของ CLI) แล้วล้มเงียบ ๆ
 *    สคริปต์นึกว่าหน้าแรกหายจึงล้าง route cache ทิ้ง เว็บจริงทำงานแบบไม่มี cache ทั้งที่หน้าแรกปกติ
 */
class DeployRouteCheckTest extends TestCase
{
    public function test_every_route_command_gets_enough_memory(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2).'/deploy.sh');
        $code = implode("\n", preg_grep('/^\s*#/', preg_split('/\R/', $script), PREG_GREP_INVERT));

        preg_match_all('/php\s+(?:-d\s+\S+\s+)?artisan route:(?:list|cache)\b/', $code, $m);

        $this->assertGreaterThanOrEqual(4, count($m[0]), 'หาคำสั่ง route:list / route:cache ใน deploy.sh ไม่เจอ');
        foreach ($m[0] as $command) {
            $this->assertStringContainsString('-d memory_limit=512M', $command, "{$command} ต้องใช้ 512M ไม่งั้นหน่วยความจำเต็มแล้ว route cache ถูกล้าง");
        }
    }
}
