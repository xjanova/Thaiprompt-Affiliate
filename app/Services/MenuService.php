<?php

namespace App\Services;

use App\Support\DirectPayment;
use App\Support\LeadershipPanel;
use App\Support\ProviderPanel;
use App\Support\RiderPanel;
use Illuminate\Support\Facades\Route;

/**
 * Menu Service
 *
 * จัดการเมนูทั้งหมดในระบบ
 * - ดึงเมนูจาก config/menus.php เท่านั้น
 * - รวมเมนูจาก Feature Providers
 * - กรองตาม permissions
 * - แปลง route names เป็น URLs
 *
 * @version 3.1.0
 *
 * @since 2025-11-15
 */
class MenuService
{
    /**
     * MenuRegistrar instance สำหรับรวบรวมเมนูจาก providers
     */
    protected $registrar;

    /**
     * Constructor
     */
    public function __construct(?MenuRegistrar $registrar = null)
    {
        $this->registrar = $registrar;
    }

    /**
     * ดึงเมนูสำหรับ role ที่กำหนด
     *
     * แนวทางใหม่ (V3.2):
     * - ใช้ config/menus.php เป็นหลักเสมอ (Hardcoded - ง่ายต่อการพัฒนา)
     * - Pinned menus จัดการแยกทาง localStorage (frontend)
     *
     * @param  string  $role  Role ของผู้ใช้ (admin, seller, user, rider)
     * @param  mixed  $user  User instance (optional) สำหรับกรอง permissions
     * @return array เมนูทั้งหมดที่กรองแล้ว
     *
     * @example
     * $menus = $menuService->getMenuForRole('admin', auth()->user());
     */
    public function getMenuForRole(string $role, $user = null): array
    {
        // 1. ดึงเมนูจาก config/menus.php เป็นหลัก (Hardcoded)
        $configMenus = config("menus.{$role}", []);

        // 2. ดึงเมนูจาก Feature Providers (ถ้ามี)
        $providerMenus = [];
        if ($this->registrar) {
            $providerMenus = $this->registrar->getMenusForRole($role);
        }

        // 3. รวมเมนูทั้งหมด
        $allMenus = $this->mergeMenus($configMenus, $providerMenus);

        // 4. กรองตาม permissions
        if ($user) {
            $allMenus = $this->filterByPermissions($allMenus, $user);
        }

        // 5. แปลง routes เป็น URLs
        $allMenus = $this->resolveRoutes($allMenus);

        // 6. เรียงลำดับตาม order
        $allMenus = $this->sortMenus($allMenus);

        return $allMenus;
    }

    /**
     * รวมเมนูจาก config กับ providers
     *
     * @param  array  $configMenus  เมนูจาก config
     * @param  array  $providerMenus  เมนูจาก providers
     * @return array เมนูที่รวมแล้ว
     */
    protected function mergeMenus(array $configMenus, array $providerMenus): array
    {
        // ใช้ id เป็น key เพื่อป้องกันเมนูซ้ำ
        $merged = [];

        // เพิ่มเมนูจาก config
        foreach ($configMenus as $menu) {
            $id = $menu['id'] ?? uniqid('menu_');
            $merged[$id] = $menu;
        }

        // เพิ่มเมนูจาก providers (ถ้า id ซ้ำจะ override)
        foreach ($providerMenus as $menu) {
            $id = $menu['id'] ?? uniqid('menu_');
            $merged[$id] = $menu;
        }

        return array_values($merged);
    }

    /**
     * กรองเมนูตาม permissions ของ user
     *
     * @param  array  $menus  รายการเมนู
     * @param  mixed  $user  User instance
     * @return array เมนูที่กรองแล้ว
     */
    public function filterByPermissions(array $menus, $user): array
    {
        $filteredMenus = [];

        foreach ($menus as $menu) {
            // ตรวจสอบ permissions
            if (! empty($menu['permissions']) && is_array($menu['permissions'])) {
                $hasAllPermissions = true;
                foreach ($menu['permissions'] as $permission) {
                    if (! $this->userHasPermission($user, $permission)) {
                        $hasAllPermissions = false;
                        break;
                    }
                }
                if (! $hasAllPermissions) {
                    continue; // ข้ามเมนูนี้
                }
            }

            // ตรวจสอบเงื่อนไขพิเศษ: condition
            // รองรับ conditions ต่างๆ เช่น hasProviderAccess, hideIfProvider
            // ⚠️ Admin bypass: Admin เห็นเมนูทั้งหมดเสมอ (ไม่ถูกกรองโดย condition)
            // 'strict_condition' => true = ไม่ยกเว้นให้ admin (เมนูเฉพาะบุคคล เช่น CEO / ซูเปอร์แอดมิน)
            if (! empty($menu['condition']) && $user) {
                // Admin เห็นเมนูทั้งหมด ไม่ต้องเช็ค condition
                if (! empty($menu['strict_condition']) || ! $this->userHasAdminAccess($user)) {
                    if (! $this->checkCondition($menu['condition'], $user)) {
                        continue; // ข้ามเมนูนี้
                    }
                }
            }

            // ตรวจสอบเงื่อนไขพิเศษ: hide_if_kyc_verified
            // ซ่อนเมนูเมื่อ user ยืนยัน KYC แล้ว
            if (! empty($menu['hide_if_kyc_verified']) && $user) {
                if (method_exists($user, 'isKycVerified') && $user->isKycVerified()) {
                    continue; // ข้ามเมนูนี้
                }
            }

            // กรอง submenu ด้วย (แก้ไข: อัพเดท submenu ใน $menu ก่อน push)
            if (! empty($menu['submenu'])) {
                $menu['submenu'] = $this->filterByPermissions($menu['submenu'], $user);

                // ถ้า submenu ว่างหมดให้ซ่อนเมนูหลักด้วย
                if (empty($menu['submenu'])) {
                    continue; // ข้ามเมนูนี้
                }
            }

            // เพิ่มเมนูที่ผ่านการกรองเข้า array
            $filteredMenus[] = $menu;
        }

        return $filteredMenus;
    }

    /**
     * ตรวจสอบเงื่อนไขพิเศษของเมนู
     *
     * @param  string  $condition  ชื่อเงื่อนไข
     * @param  mixed  $user  User instance
     * @return bool true ถ้าผ่านเงื่อนไข
     */
    protected function checkCondition(string $condition, $user): bool
    {
        switch ($condition) {
            case 'hasProviderAccess':
                // ตรวจสอบว่า user เป็น service provider หรือไม่
                // แสดงเมนูเฉพาะเมื่อเป็น approved provider
                return $this->userHasProviderAccess($user);

            case 'hideIfProvider':
                // ซ่อนเมนูเมื่อเป็น provider แล้ว (เช่น เมนูสมัครเป็นผู้ให้บริการ)
                // แสดงเมนูเฉพาะเมื่อยังไม่เป็น provider
                return ! $this->userHasProviderAccess($user);

            case 'hasSellerAccess':
                // ตรวจสอบว่า user เป็น seller หรือไม่
                return $this->userHasSellerAccess($user);

            case 'hasAdminAccess':
                // ตรวจสอบว่า user เป็น admin หรือไม่
                return $this->userHasAdminAccess($user);

            case 'canIssueZoneAppointments':
                // ออกหนังสือแต่งตั้งผู้จัดการเขตได้: ไอดี CEO (gp_split.ceo_user_id) หรือซูเปอร์แอดมิน
                return app(\App\Services\ZoneAppointmentService::class)->canManage($user);

                // แผงไรเดอร์: เมนูตามขั้นของการเป็นไรเดอร์ (App\Support\RiderPanel)
            case 'riderNone':
                return RiderPanel::stage($user) === RiderPanel::STAGE_NONE;

            case 'riderApplying':
                return RiderPanel::stage($user) === RiderPanel::STAGE_APPLYING;

            case 'riderApproved':
                return RiderPanel::stage($user) === RiderPanel::STAGE_APPROVED;

            case 'riderWorking':
                return in_array(RiderPanel::stage($user), [RiderPanel::STAGE_APPROVED, RiderPanel::STAGE_SUSPENDED], true);

            case 'riderAny':
                return RiderPanel::stage($user) !== RiderPanel::STAGE_NONE;

                // แผงผู้รับงานช่างและบริการ: เมนูตามขั้นของใบสมัคร (App\Support\ProviderPanel)
            case 'providerNone':
                return ProviderPanel::stage($user) === ProviderPanel::STAGE_NONE;

            case 'providerApplying':
                return ProviderPanel::stage($user) === ProviderPanel::STAGE_APPLYING;

            case 'providerWorking':
                return in_array(ProviderPanel::stage($user), [ProviderPanel::STAGE_APPROVED, ProviderPanel::STAGE_SUSPENDED], true);

            case 'providerAny':
                return ProviderPanel::stage($user) !== ProviderPanel::STAGE_NONE;

            case 'hasBotPackage':
                // ระบบบอทแชท/ตลาดบอท: เฉพาะร้านที่ซื้อแพ็กเกจหรือฟีเจอร์เสริมที่มีแชทบอท AI
                return \App\Models\VendorStore::userHasBotPackage($user);

            case 'ceoPanel':
                // แผง CEO: ไอดี CEO หรือผู้ดูแลระบบสูงสุด
                return LeadershipPanel::isCeo($user);

            case 'zonePanel':
                // แผงผู้จัดการเขต: อนุมัติแล้ว ถือเขตอยู่ หรือผู้ดูแลระบบสูงสุด
                return LeadershipPanel::canOpenZone($user);

            case 'zoneWaiting':
                return LeadershipPanel::zoneStage($user) === LeadershipPanel::WAITING;

            case 'canHostMeetings':
                // เปิดห้องประชุมได้: ผู้ดูแลระบบสูงสุด · CEO · ผู้จัดการเขตที่อนุมัติแล้ว
                return app(\App\Services\Meeting\MeetingAccess::class)->canHost($user);

            case 'hiveVisible':
                // 🐝 รังไทยพร้อม: เปิดสาธารณะแล้ว = ทุกคน · ยังไม่เปิด = ซูเปอร์แอดมิน
                return \App\Support\HiveLink::visibleTo($user);

            case 'directPaymentOffered':
                // รับชำระเงินตรง: ซ่อนจนกว่าจะมีแพ็กเกจร้านที่เปิดสิทธิ์นี้
                return DirectPayment::offered();

            default:
                // ถ้าไม่รู้จัก condition ให้ผ่าน
                return true;
        }
    }

    /**
     * ตรวจสอบว่า user เป็น Service Provider หรือไม่
     *
     * @param  mixed  $user  User instance
     */
    protected function userHasProviderAccess($user): bool
    {
        if (! $user) {
            return false;
        }

        // ใช้ method isApprovedProvider() ที่สร้างไว้ใน User model
        if (method_exists($user, 'isApprovedProvider')) {
            return $user->isApprovedProvider();
        }

        // Fallback: ตรวจสอบ relation serviceProvider
        if (method_exists($user, 'serviceProvider')) {
            $provider = $user->serviceProvider;

            // ต้องมี provider และใบสมัครอนุมัติแล้ว
            return $provider && $provider->verification_status === 'approved';
        }

        // ตรวจสอบ is_provider flag
        if (isset($user->is_provider)) {
            return (bool) $user->is_provider;
        }

        // ตรวจสอบ role
        if (method_exists($user, 'hasRole')) {
            return $user->hasRole('provider') || $user->hasRole('service_provider');
        }

        return false;
    }

    /**
     * ตรวจสอบว่า user เป็น Seller หรือไม่
     *
     * @param  mixed  $user  User instance
     */
    protected function userHasSellerAccess($user): bool
    {
        if (! $user) {
            return false;
        }

        // ตรวจสอบ is_seller flag
        if (isset($user->is_seller)) {
            return (bool) $user->is_seller;
        }

        // ตรวจสอบ role
        if (method_exists($user, 'hasRole')) {
            return $user->hasRole('seller');
        }

        return false;
    }

    /**
     * ตรวจสอบว่า user เป็น Admin หรือไม่
     *
     * @param  mixed  $user  User instance
     */
    protected function userHasAdminAccess($user): bool
    {
        if (! $user) {
            return false;
        }

        // ตรวจสอบ is_admin flag
        if (isset($user->is_admin)) {
            return (bool) $user->is_admin;
        }

        // ตรวจสอบ role
        if (method_exists($user, 'hasRole')) {
            return $user->hasRole('admin') || $user->hasRole('super_admin');
        }

        return false;
    }

    /**
     * ตรวจสอบว่า user มี permission หรือไม่
     *
     * @param  mixed  $user  User instance
     * @param  string  $permission  Permission name
     */
    protected function userHasPermission($user, string $permission): bool
    {
        // ถ้าไม่มี user แสดงว่าไม่มี permission
        if (! $user) {
            return false;
        }

        // ถ้า permission เป็น string ว่าง แสดงว่าทุกคนดูได้
        if (empty($permission)) {
            return true;
        }

        // ตรวจสอบ permission (รองรับหลายรูปแบบ)
        if (method_exists($user, 'hasPermission')) {
            return $user->hasPermission($permission);
        }

        if (method_exists($user, 'can')) {
            return $user->can($permission);
        }

        // Default: อนุญาตทั้งหมด
        return true;
    }

    /**
     * แปลง route names เป็น URLs
     *
     * @param  array  $menus  รายการเมนู
     * @return array เมนูที่แปลง routes แล้ว
     */
    protected function resolveRoutes(array $menus): array
    {
        return array_map(function ($menu) {
            // แปลง route หลัก
            if (! empty($menu['route'])) {
                $menu['url'] = $this->routeToUrl($menu['route']);
            } elseif (! isset($menu['url'])) {
                $menu['url'] = '#';
            }

            // แปลง route ใน submenu
            if (! empty($menu['submenu'])) {
                $menu['submenu'] = $this->resolveRoutes($menu['submenu']);
            }

            return $menu;
        }, $menus);
    }

    /**
     * แปลง route name เป็น URL
     *
     * @param  string  $routeName  Route name
     * @param  string  $default  URL เริ่มต้นถ้า route ไม่มี
     * @return string URL
     */
    protected function routeToUrl(string $routeName, string $default = '#'): string
    {
        try {
            // ลองใช้ route() helper โดยตรง
            if (Route::has($routeName)) {
                return route($routeName);
            }
        } catch (\Exception $e) {
            // Log error สำหรับ debugging (optional)
            // \Log::warning("Route error: {$routeName} - " . $e->getMessage());
        }

        // Fallback: แปลง route name เป็น path
        // เช่น user.services.index -> /user/services
        // เช่น user.bookings.index -> /user/bookings
        $path = str_replace('.index', '', $routeName);
        $path = str_replace('.', '/', $path);

        // ตรวจสอบว่า path ไม่ว่างเปล่า
        if (! empty($path) && $path !== $routeName) {
            return '/'.$path;
        }

        return $default;
    }

    /**
     * เรียงลำดับเมนูตาม order
     *
     * @param  array  $menus  รายการเมนู
     * @return array เมนูที่เรียงแล้ว
     */
    protected function sortMenus(array $menus): array
    {
        usort($menus, function ($a, $b) {
            $orderA = $a['order'] ?? 9999;
            $orderB = $b['order'] ?? 9999;

            return $orderA <=> $orderB;
        });

        // เรียง submenu ด้วย
        return array_map(function ($menu) {
            if (! empty($menu['submenu'])) {
                $menu['submenu'] = $this->sortMenus($menu['submenu']);
            }

            return $menu;
        }, $menus);
    }

    /**
     * หาเมนูที่ตรงกับหน้าปัจจุบันที่สุด "ตัวเดียว" จากเมนูทั้งชุด
     *
     * ใช้ร่วมกันทั้งไฮไลต์/เลื่อน sidebar และทางเดินหน้า (breadcrumb) ของหลังบ้าน
     *
     * ⚠️ ใช้ "คะแนนความตรง" ไม่ใช่ true/false — กฎ "URL เป็น prefix = active" ทำให้เมนูติดพร้อมกันหลายอัน
     *    (เช่น /admin/fortune/commissions กับ /admin/fortune/commissions/manage) ตัวที่เจาะจงที่สุดต้องชนะ
     *
     * @param  array  $menus  ผลจาก getMenuForRole()
     * @param  string|null  $route  ชื่อ route ปัจจุบัน
     * @param  string  $path  path ปัจจุบัน (ไม่มี / ท้าย)
     * @return array{group: int|null, sub: int|null} ตำแหน่งในอาร์เรย์ (null = ไม่พบ)
     */
    public function findActive(array $menus, ?string $route, string $path): array
    {
        $best = 0;
        $hit = ['group' => null, 'sub' => null];
        foreach ($menus as $gi => $group) {
            if (($score = $this->matchScore($group, $route, $path)) > $best) {
                $best = $score;
                $hit = ['group' => $gi, 'sub' => null];
            }
            foreach (($group['submenu'] ?? []) as $si => $sub) {
                if (is_array($sub) && ($score = $this->matchScore($sub, $route, $path)) > $best) {
                    $best = $score;
                    $hit = ['group' => $gi, 'sub' => $si];
                }
            }
        }

        return $hit;
    }

    /**
     * คะแนนความตรงของเมนู 1 รายการกับหน้าปัจจุบัน (0 = ไม่ใช่หน้านี้)
     */
    protected function matchScore(array $item, ?string $route, string $path): int
    {
        // ลิงก์ออกนอกเว็บ (เว็บจันทรา ฯลฯ) ไม่มีวันเป็นหน้าปัจจุบัน
        if (! empty($item['external'])) {
            return 0;
        }

        $best = 0;

        // 1) เทียบชื่อ route — แม่นที่สุด และรองรับหน้าย่อย เช่น admin.fortune.users.show
        $itemRoute = $item['route'] ?? null;
        if ($itemRoute && $route) {
            // เมนู "สร้าง…" ตรงเฉพาะหน้าสร้างเอง — หน้าแก้ไข/รายละเอียดเป็นของเมนูรายการหลัก
            $base = preg_replace('/\.(index|show|edit)$/', '', $itemRoute);
            if ($route === $itemRoute) {
                $best = 300000;
            } elseif ($base !== '' && str_starts_with($route, $base.'.')) {
                $best = 200000 + strlen($base);
            }
        }

        // หน้าลูกที่ชื่อ route คนละกลุ่มกับเมนู (เข้าจากปุ่มในหน้านั้น) — ประกาศไว้ที่ 'covers' ใน config/menus.php
        foreach ($route ? ($item['covers'] ?? []) : [] as $prefix) {
            if (str_starts_with($route, $prefix)) {
                $best = max($best, 200000 + strlen($prefix));
            }
        }

        // 2) เทียบ path ของ URL — ตัดโฮสต์/คิวรีทิ้งก่อน (config บางรายการเก็บ url แบบ relative)
        $url = $item['url'] ?? null;
        if ($url && $url !== '#') {
            $itemPath = rtrim(parse_url($url, PHP_URL_PATH) ?? '', '/');
            if ($itemPath !== '' && $path !== '') {
                if ($itemPath === $path) {
                    $best = max($best, 100000 + strlen($itemPath));
                } elseif (str_starts_with($path.'/', $itemPath.'/')) {
                    // หน้าปัจจุบันอยู่ "ใต้" เมนูนี้ — prefix ที่ยาวกว่า = เจาะจงกว่า = ชนะ
                    $best = max($best, strlen($itemPath));
                }
            }
        }

        return $best;
    }

    /**
     * ค้นหาเมนูจาก keyword
     *
     * @param  array  $menus  รายการเมนู
     * @param  string  $keyword  คำค้นหา
     * @return array เมนูที่ค้นพบ
     */
    public function search(array $menus, string $keyword): array
    {
        $keyword = strtolower($keyword);
        $results = [];

        foreach ($menus as $menu) {
            $label = strtolower($menu['label'] ?? '');

            // ค้นหาในเมนูหลัก
            if (str_contains($label, $keyword)) {
                $results[] = $menu;

                continue;
            }

            // ค้นหาใน submenu
            if (! empty($menu['submenu'])) {
                $subResults = $this->search($menu['submenu'], $keyword);
                if (! empty($subResults)) {
                    $menu['submenu'] = $subResults;
                    $results[] = $menu;
                }
            }
        }

        return $results;
    }

    /**
     * ดึง active menu จาก current route
     *
     * @param  array  $menus  รายการเมนู
     * @param  string  $currentRoute  Route ปัจจุบัน
     * @return array|null Menu ที่ active หรือ null
     */
    public function getActiveMenu(array $menus, string $currentRoute): ?array
    {
        foreach ($menus as $menu) {
            // ตรวจสอบเมนูหลัก
            if (isset($menu['route']) && $menu['route'] === $currentRoute) {
                return $menu;
            }

            // ตรวจสอบ submenu
            if (! empty($menu['submenu'])) {
                $activeSubmenu = $this->getActiveMenu($menu['submenu'], $currentRoute);
                if ($activeSubmenu) {
                    return $menu;
                }
            }
        }

        return null;
    }

    /**
     * นับจำนวนเมนูทั้งหมด (รวม submenu)
     *
     * @param  array  $menus  รายการเมนู
     * @return int จำนวนเมนู
     */
    public function count(array $menus): int
    {
        $count = count($menus);

        foreach ($menus as $menu) {
            if (! empty($menu['submenu'])) {
                $count += $this->count($menu['submenu']);
            }
        }

        return $count;
    }

    /**
     * แปลงเมนูเป็น flat array (ไม่มี submenu)
     *
     * @param  array  $menus  รายการเมนู
     * @return array เมนู flat array
     */
    public function flatten(array $menus): array
    {
        $flat = [];

        foreach ($menus as $menu) {
            // เพิ่มเมนูหลัก
            $flatMenu = $menu;
            unset($flatMenu['submenu']);
            $flat[] = $flatMenu;

            // เพิ่ม submenu
            if (! empty($menu['submenu'])) {
                $flat = array_merge($flat, $this->flatten($menu['submenu']));
            }
        }

        return $flat;
    }

    /**
     * ดึง breadcrumb สำหรับเมนูที่ active
     *
     * @param  array  $menus  รายการเมนู
     * @param  string  $currentRoute  Route ปัจจุบัน
     * @param  array  $breadcrumb  Breadcrumb ปัจจุบัน (ใช้ internal)
     * @return array Breadcrumb
     */
    public function getBreadcrumb(array $menus, string $currentRoute, array $breadcrumb = []): array
    {
        foreach ($menus as $menu) {
            $currentBreadcrumb = array_merge($breadcrumb, [$menu]);

            // พบเมนูที่ active
            if (isset($menu['route']) && $menu['route'] === $currentRoute) {
                return $currentBreadcrumb;
            }

            // ค้นหาใน submenu
            if (! empty($menu['submenu'])) {
                $result = $this->getBreadcrumb($menu['submenu'], $currentRoute, $currentBreadcrumb);
                if (! empty($result)) {
                    return $result;
                }
            }
        }

        return [];
    }
}
