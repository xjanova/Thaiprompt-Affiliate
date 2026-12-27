<?php

namespace App\Support;

use App\Models\FreshMarketSeller;
use App\Models\Hotel;
use App\Models\MlmMember;
use App\Models\Rider;
use App\Models\Role;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * สมุดรายชื่อผู้ใช้ของหลังบ้าน: คนหนึ่งเป็นสมาชิกประเภทใดบ้าง
 *
 * ประเภทอ่านจากข้อมูลจริง (สายงาน ร้าน ไรเดอร์ ค่าตั้งแบ่ง GP) ไม่ได้อ่านจากบทบาท
 * เพราะคนเดียวเป็นได้หลายอย่าง เช่น นักธุรกิจที่เปิดร้านและวิ่งไรเดอร์ด้วย
 *
 * บทบาท (users.role) มีไว้ตอบคำถามเดียว: เข้าใช้งานส่วนไหนของระบบได้ (CheckRole / AdminMiddleware)
 */
class MemberDirectory
{
    /** ประเภท => [ป้าย, ไอคอน, โทนสี] เรียงตามลำดับที่แสดง */
    public const TYPES = [
        'ceo' => ['CEO', 'fa-chess-king', 'warning'],
        'keyman' => ['คีย์แมน', 'fa-key', 'warning'],
        'zone_manager' => ['ผู้จัดการเขต', 'fa-map-location-dot', 'warning'],
        'business' => ['นักธุรกิจ', 'fa-crown', 'warning'],
        'consumer' => ['ผู้บริโภค', 'fa-leaf', 'success'],
        'fresh_shop' => ['ร้านตลาดไทยพร้อม', 'fa-basket-shopping', 'info'],
        'ecommerce' => ['ร้าน e-commerce', 'fa-store', 'info'],
        'rider' => ['ไรเดอร์', 'fa-motorcycle', 'info'],
        'provider' => ['ผู้ให้บริการ', 'fa-user-gear', 'info'],
        'hotel' => ['เจ้าของโรงแรม', 'fa-hotel', 'info'],
        'no_network' => ['ยังไม่อยู่ในสายงาน', 'fa-circle-minus', 'neutral'],
    ];

    /** แท็บของหน้ารายชื่อ => [ป้าย, ไอคอน] */
    public const VIEWS = [
        'all' => ['ทั้งหมด', 'fa-users'],
        'self' => ['สมัครเอง', 'fa-user-check'],
        'bot' => ['บอทสร้างให้', 'fa-robot'],
        'staff' => ['ทีมงานหลังบ้าน', 'fa-user-shield'],
        'suspended' => ['ถูกระงับ', 'fa-ban'],
        'review' => ['ต้องตรวจ', 'fa-triangle-exclamation'],
    ];

    /** ป้ายสถานะย่อยของร้าน/ไรเดอร์/ผู้ให้บริการ (ไม่อยู่ในนี้ = ใช้งานปกติ ไม่ต้องบอก) */
    private const STATE_NOTES = [
        'pending' => 'รออนุมัติ',
        'rejected' => 'ไม่ผ่าน',
        'suspended' => 'ระงับ',
        'inactive' => 'ปิดใช้งาน',
    ];

    /** @var array{ceo: ?int, keymen: array<int, int>, managers: array<int, int>}|null */
    private ?array $appointed = null;

    /** @var array<string, int>|null ชื่อบทบาท => ไอดี */
    private ?array $roleIds = null;

    // ── ตัวกรอง ──────────────────────────────────────────────

    public function applyView(Builder $query, string $view): Builder
    {
        return match ($view) {
            'self' => $this->whereBot($query, false),
            'bot' => $this->whereBot($query, true),
            'staff' => $this->whereStaff($query),
            'suspended' => $query->whereNotNull('users.blocked_at'),
            'review' => $this->whereNeedsReview($query),
            default => $query,
        };
    }

    public function applyType(Builder $query, string $type): Builder
    {
        $owned = fn (string $model, string $column = 'user_id') => $query->whereIn(
            'users.id',
            $model::query()->whereNotNull($column)->select($column)
        );

        return match ($type) {
            'ceo' => $query->whereIn('users.id', array_filter([$this->appointed()['ceo']])),
            'keyman' => $query->whereIn('users.id', $this->appointed()['keymen']),
            'zone_manager' => $query->whereIn('users.id', $this->appointed()['managers']),
            'business' => $query->whereIn('users.id', $this->memberIds(true)),
            // เป็นนักธุรกิจแล้ว = ไม่นับเป็นผู้บริโภคซ้ำ (กติกาเดียวกับป้ายใน badges)
            'consumer' => $query->whereIn('users.id', $this->memberIds(false))->whereNotIn('users.id', $this->memberIds(true)),
            'no_network' => $query->whereNotIn('users.id', MlmMember::query()->whereNotNull('user_id')->select('user_id')),
            'fresh_shop' => $owned(FreshMarketSeller::class),
            'ecommerce' => $owned(VendorStore::class),
            'rider' => $owned(Rider::class),
            'provider' => $owned(ServiceProvider::class),
            'hotel' => $query->where(fn ($q) => $q->where('users.is_hotel_admin', true)
                ->orWhereIn('users.id', Hotel::query()->whereNotNull('owner_id')->select('owner_id'))),
            default => $query,
        };
    }

    /** ค้นด้วยชื่อ อีเมล เบอร์ ชื่อ LINE เลขสมาชิก รหัสสายงาน หรือชื่อร้าน */
    public function applySearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $phone = preg_replace('/[\s-]+/', '', $term);

        return $query->where(function ($q) use ($like, $term, $phone) {
            foreach (['name', 'email', 'member_number', 'line_display_name', 'facebook_name', 'thai_first_name', 'thai_last_name'] as $column) {
                $q->orWhere('users.'.$column, 'like', $like);
            }
            if (preg_match('/^\+?\d{4,}$/', $phone)) {
                $q->orWhereRaw("REPLACE(REPLACE(users.phone, '-', ''), ' ', '') LIKE ?", ['%'.$phone.'%']);
            }
            if (ctype_digit($term) && strlen($term) < 10) {
                $q->orWhere('users.id', (int) $term);
            }
            $q->orWhereIn('users.id', MlmMember::query()->where('member_code', 'like', $like)->whereNotNull('user_id')->select('user_id'))
                ->orWhereIn('users.id', VendorStore::query()->where('store_name', 'like', $like)->whereNotNull('user_id')->select('user_id'))
                ->orWhereIn('users.id', FreshMarketSeller::query()->where('shop_name', 'like', $like)->whereNotNull('user_id')->select('user_id'));
        });
    }

    // ── จำนวน ──────────────────────────────────────────────

    /** @return array<string, int> */
    public function viewCounts(): array
    {
        return collect(array_keys(self::VIEWS))
            ->mapWithKeys(fn (string $v) => [$v => $this->applyView(User::query(), $v)->count()])
            ->all();
    }

    /** @return array<string, int> */
    public function typeCounts(): array
    {
        return collect(array_keys(self::TYPES))
            ->mapWithKeys(fn (string $t) => [$t => $this->applyType(User::query(), $t)->count()])
            ->all();
    }

    // ── ป้ายของแต่ละคน ──────────────────────────────────────

    /**
     * ป้ายประเภทของผู้ใช้ทั้งหน้า (query ต่อประเภทครั้งเดียว ไม่ยิงต่อแถว)
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<int, array{key: string, label: string, icon: string, tone: string, name: ?string, note: ?string, url: ?string}>>
     */
    public function badges(Collection $users): array
    {
        $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $found = array_fill_keys($ids, []);
        $add = function (int $userId, string $key, ?string $name = null, ?string $note = null, ?string $url = null) use (&$found) {
            [$label, $icon, $tone] = self::TYPES[$key];
            $found[$userId][$key][] = compact('key', 'label', 'icon', 'tone', 'name', 'note', 'url');
        };

        $appointed = $this->appointed();
        foreach ($ids as $id) {
            if ($id === $appointed['ceo']) {
                $add($id, 'ceo');
            }
            if (in_array($id, $appointed['keymen'], true)) {
                $add($id, 'keyman');
            }
            if (in_array($id, $appointed['managers'], true)) {
                $add($id, 'zone_manager');
            }
        }

        // คนหนึ่งอาจมีหลายแถว → นักธุรกิจมาก่อน แล้วใช้แถวเดียว
        MlmMember::query()->whereIn('user_id', $ids)->get(['id', 'user_id', 'member_code', 'member_type', 'status'])
            ->groupBy('user_id')
            ->each(function (Collection $rows, $userId) use ($add) {
                $m = $rows->first(fn (MlmMember $r) => $r->isBusiness()) ?? $rows->first();
                $add((int) $userId, $m->isBusiness() ? 'business' : 'consumer', $m->member_code,
                    self::STATE_NOTES[$m->status] ?? null, route('admin.mlm.members.show', $m->id));
            });

        FreshMarketSeller::query()->whereIn('user_id', $ids)->get(['id', 'user_id', 'shop_name', 'is_active', 'is_suspended'])
            ->each(fn ($s) => $add((int) $s->user_id, 'fresh_shop', $s->shop_name,
                $s->is_suspended ? 'ระงับ' : ($s->is_active ? null : 'ปิดใช้งาน'), route('admin.fresh-market.sellers.show', $s->id)));

        VendorStore::query()->whereIn('user_id', $ids)->get(['id', 'user_id', 'store_name', 'status'])
            ->each(fn ($s) => $add((int) $s->user_id, 'ecommerce', $s->store_name,
                self::STATE_NOTES[$s->status] ?? null, route('admin.storefront.vendor-stores.show', $s->id)));

        Rider::query()->whereIn('user_id', $ids)->get(['id', 'user_id', 'status'])
            ->each(fn ($r) => $add((int) $r->user_id, 'rider', null,
                self::STATE_NOTES[$r->status] ?? null, route('admin.riders.show', $r->id)));

        ServiceProvider::query()->whereIn('user_id', $ids)->get(['id', 'user_id', 'verification_status'])
            ->each(fn ($p) => $add((int) $p->user_id, 'provider', null,
                self::STATE_NOTES[$p->verification_status] ?? null, route('admin.service-providers.show', $p->id)));

        $hotelOwners = Hotel::query()->whereIn('owner_id', $ids)->pluck('owner_id')->map(fn ($id) => (int) $id)->all();
        foreach ($users as $user) {
            if ($user->is_hotel_admin || in_array((int) $user->id, $hotelOwners, true)) {
                $add((int) $user->id, 'hotel', null, null, $user->is_hotel_admin ? route('admin.hotel-owners.show', $user->id) : null);
            }
        }

        // เรียงตามลำดับใน TYPES ทุกคน อ่านไล่ลงมาแล้วตำแหน่งตรงกัน
        return array_map(
            fn (array $byKey) => collect(array_keys(self::TYPES))->flatMap(fn ($key) => $byKey[$key] ?? [])->all(),
            $found
        );
    }

    /**
     * สิ่งที่ไม่สอดคล้องกันในบัญชี พร้อมวิธีแก้ (ต้องตรงกับ whereNeedsReview)
     *
     * @param  array<int, array{key: string, note: ?string}>  $badges  ผลจาก badges() ของคนนี้
     * @return array<int, array{title: string, fix: string}>
     */
    public function issuesFor(User $user, array $badges): array
    {
        $issues = [];
        $stores = array_filter($badges, fn (array $b) => $b['key'] === 'ecommerce');
        $openStores = array_filter($stores, fn (array $b) => $b['note'] === null);
        $roleIds = $this->roleIds();

        if ($user->role === 'seller' && $stores === []) {
            $issues[] = ['title' => 'บทบาทเป็นผู้ขาย แต่ไม่มีร้าน e-commerce',
                'fix' => 'ถ้าไม่ได้ขายแล้ว ให้เปลี่ยนบทบาทเป็นผู้ใช้ทั่วไป (ร้านตลาดไทยพร้อมไม่ต้องใช้บทบาทผู้ขาย)'];
        }
        if ($openStores !== [] && ! in_array($user->role, ['seller', 'admin', 'super_admin'], true) && ! $user->is_super_admin) {
            $issues[] = ['title' => 'มีร้าน e-commerce เปิดอยู่ แต่เข้าหลังร้านไม่ได้', 'fix' => 'เปลี่ยนบทบาทเป็นผู้ขาย'];
        }
        if (! isset($roleIds[$user->role])) {
            $issues[] = ['title' => 'บทบาท "'.$user->role.'" ไม่มีในรายการบทบาท', 'fix' => 'เลือกบทบาทที่มีอยู่ในหน้าแก้ไข'];
        } elseif ($user->role_id !== null && (int) $user->role_id !== $roleIds[$user->role]) {
            $issues[] = ['title' => 'บทบาทที่ใช้เข้าระบบกับบทบาทที่ใช้คิดสิทธิ์ไม่ตรงกัน', 'fix' => 'เปิดหน้าแก้ไข ตรวจบทบาท แล้วกดบันทึก'];
        }
        if ($user->role === 'super_admin' && ! $user->is_super_admin) {
            $issues[] = ['title' => 'บทบาทเป็นผู้ดูแลระบบสูงสุด แต่บัญชีไม่ได้รับสิทธิ์สูงสุดจริง', 'fix' => 'เปลี่ยนเป็นผู้ดูแลระบบ แล้วกำหนดสิทธิ์รายคน'];
        }

        return $issues;
    }

    /** @return array{ceo: ?int, keymen: array<int, int>, managers: array<int, int>} */
    public function appointed(): array
    {
        if ($this->appointed === null) {
            $config = app(GpSplitService::class)->config();
            $this->appointed = [
                'ceo' => $config['ceo_user_id'],
                'keymen' => $config['keymen_user_ids'],
                'managers' => ZoneMapService::configuredManagerIds(),
            ];
        }

        return $this->appointed;
    }

    // ── ภายใน ──────────────────────────────────────────────

    /** @return array<string, int> */
    private function roleIds(): array
    {
        return $this->roleIds ??= Role::query()->pluck('id', 'name')->map(fn ($id) => (int) $id)->all();
    }

    private function memberIds(bool $business): Builder
    {
        $query = MlmMember::query()->whereNotNull('user_id')->select('user_id');

        // แถวเก่าที่ยังไม่มีค่า = ผู้บริโภค (เหมือน MlmMember::isBusiness)
        return $business
            ? $query->where('member_type', MlmMember::TYPE_BUSINESS)
            : $query->where(fn ($q) => $q->whereNull('member_type')->orWhere('member_type', '!=', MlmMember::TYPE_BUSINESS));
    }

    private function whereBot(Builder $query, bool $bot): Builder
    {
        if (! User::hasBotProvisionedColumn()) {
            return $bot ? $query->whereRaw('1 = 0') : $query;
        }

        return $bot
            ? $query->where('users.bot_provisioned', true)
            : $query->where(fn ($q) => $q->whereNull('users.bot_provisioned')->orWhere('users.bot_provisioned', false));
    }

    /** นิยามเดียวกับ User::isStaffAccount() */
    private function whereStaff(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('users.is_super_admin', true)
            ->orWhereIn('users.role', User::STAFF_ROLES)
            ->orWhereIn('users.role_id', Role::query()->whereIn('name', User::STAFF_ROLES)->select('id')));
    }

    private function whereNeedsReview(Builder $query): Builder
    {
        $stores = fn () => VendorStore::query()->whereNotNull('user_id')->select('user_id');

        return $query->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('users.role', 'seller')->whereNotIn('users.id', $stores()))
            ->orWhere(fn ($w) => $w->whereNotIn('users.role', ['seller', 'admin', 'super_admin'])
                ->where(fn ($s) => $s->whereNull('users.is_super_admin')->orWhere('users.is_super_admin', false))
                ->whereIn('users.id', $stores()->where(fn ($s) => $s->whereNull('status')->orWhereNotIn('status', array_keys(self::STATE_NOTES)))))
            ->orWhereNotIn('users.role', Role::query()->select('name'))
            ->orWhere(fn ($w) => $w->whereNotNull('users.role_id')->whereNotExists(fn ($r) => $r->selectRaw('1')->from('roles')
                ->whereColumn('roles.id', 'users.role_id')->whereColumn('roles.name', 'users.role')))
            ->orWhere(fn ($w) => $w->where('users.role', 'super_admin')
                ->where(fn ($s) => $s->whereNull('users.is_super_admin')->orWhere('users.is_super_admin', false))));
    }
}
