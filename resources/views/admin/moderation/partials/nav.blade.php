{{-- หัวหน้า + ทางไปหน้าพี่น้อง ของระบบรายงาน/บล็อก/แบนข้ามฝ่าย (เมนูมีทางเข้าเดียว) --}}
<x-royal.page-header :title="$heading ?? 'รายงานข้ามฝ่าย'" :icon="$icon ?? 'fa-flag'" sub="ผู้ซื้อ · ร้าน · ไรเดอร์ รายงาน/บล็อกกันได้ แอดมินตัดสิน ปลดคะแนน และแบนรายบทบาท">
    @foreach([
        ['admin.moderation.reports.index', 'รายงาน', 'fa-flag'],
        ['admin.moderation.bans.index', 'แบน', 'fa-ban'],
        ['admin.moderation.blocks.index', 'การบล็อก', 'fa-user-slash'],
    ] as [$modRoute, $modName, $modIcon])
        @unless(request()->routeIs($modRoute))
            <a href="{{ route($modRoute) }}" class="tr-btn"><i class="fas {{ $modIcon }}" aria-hidden="true"></i> {{ $modName }}</a>
        @endunless
    @endforeach
</x-royal.page-header>
