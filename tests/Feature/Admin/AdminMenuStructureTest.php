<?php

namespace Tests\Feature\Admin;

use App\Services\MenuService;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * กติกาจัดหมวดเมนูแอดมิน (config/menus.php) — กันเมนูกลับไปปนกัน
 */
class AdminMenuStructureTest extends TestCase
{
    /** หน้าที่ตั้งใจให้มีสองที่ (เจ้าของขอให้อยู่ในคีย์ AI ด้วย) */
    private const SHARED = ['admin.fortune.character-voices.index'];

    /** ลิงก์บนสุดที่ไม่อยู่ในหมวดใด */
    private const TOP = ['personal-posts', 'dashboard'];

    /**
     * ทุกกลุ่มอยู่ในหมวดที่ประกาศไว้ และกลุ่มของหมวดเดียวกันอยู่ติดกัน (หัวหมวดไม่โผล่ซ้ำ)
     */
    public function test_every_group_belongs_to_a_declared_section_and_sections_are_contiguous(): void
    {
        $sections = array_keys(config('menus.sections.admin'));
        $menus = collect(config('menus.admin'))->sortBy('order')->values();

        $seen = [];
        foreach ($menus as $menu) {
            if (in_array($menu['id'], self::TOP, true)) {
                $this->assertArrayNotHasKey('section', $menu);

                continue;
            }
            $this->assertContains($menu['section'] ?? null, $sections, "กลุ่ม {$menu['id']} ไม่มีหมวด");
            if (end($seen) !== $menu['section']) {
                $seen[] = $menu['section'];
            }
        }

        $this->assertSame($sections, $seen, 'ลำดับหมวดใน sidebar ไม่ตรงกับ menus.sections.admin หรือหมวดถูกแยกเป็นสองท่อน');
        $this->assertSame($menus->count(), $menus->pluck('id')->unique()->count(), 'id ของกลุ่มซ้ำกัน');
    }

    /**
     * หน้าหนึ่งอยู่ในเมนูที่เดียว ทุกลิงก์มี route จริง และทุกรายการมีไอคอน
     */
    public function test_each_page_is_listed_once_with_an_icon_and_a_real_route(): void
    {
        $routes = [];
        foreach (config('menus.admin') as $menu) {
            foreach ([$menu, ...($menu['submenu'] ?? [])] as $item) {
                if ($item['label'] === '---') {
                    continue;
                }
                $this->assertMatchesRegularExpression('/^fa[bsr] fa-/', $item['icon'] ?? '', "{$item['label']} ไม่มีไอคอน");
                if (empty($item['route'])) {
                    continue;
                }
                $this->assertTrue(Route::has($item['route']), "ไม่มี route {$item['route']}");
                $routes[] = $item['route'];
            }
        }

        $dupes = array_keys(array_filter(array_count_values($routes), fn ($n) => $n > 1));
        $this->assertSame([], array_values(array_diff($dupes, self::SHARED)), 'หน้าเดียวกันอยู่ในเมนูมากกว่าหนึ่งที่');
    }

    /**
     * เมนูที่ไฮไลต์ต้องเป็นตัวที่เจาะจงที่สุดตัวเดียว รวมถึงหน้าย่อยที่ไม่มีในเมนู
     */
    public function test_find_active_picks_the_most_specific_item(): void
    {
        $service = app(MenuService::class);
        $menus = $service->getMenuForRole('admin');
        $label = function (string $route, string $path) use ($service, $menus) {
            $hit = $service->findActive($menus, $route, $path);
            $group = $menus[$hit['group']];

            return $hit['sub'] === null ? $group['label'] : $group['submenu'][$hit['sub']]['label'];
        };

        $this->assertSame('คำขอถอนเงิน', $label('admin.withdrawals.pending', '/admin/withdrawals/pending'));
        $this->assertSame('ประวัติการถอน', $label('admin.withdrawals.show', '/admin/withdrawals/5'));
        $this->assertSame('จัดการคอมมิชชัน', $label('admin.fortune.commissions.manage', '/admin/fortune/commissions/manage'));
        $this->assertSame(['group' => null, 'sub' => null], $service->findActive($menus, 'ไม่มี.route', '/ไม่มีหน้า'));
    }
}
