<?php

namespace App\Services\Moderation;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Database\Eloquent\Model;

/**
 * หาว่า "ใครเป็นฝ่ายไหน" ในธุรกรรมหนึ่ง และผู้ใช้มีบทบาทนั้นจริงหรือไม่
 *
 * ธุรกรรมที่รองรับ: Order (ร้านค้า) · FreshMarketOrder (ตลาดไทยพร้อม) · RiderJob (งานไรเดอร์) · ServiceBooking (เรียกบริการ)
 *   - Order          : ผู้ซื้อ = orders.user_id · ร้าน = order_items.seller_id · ไรเดอร์ = งานของออเดอร์นี้
 *   - FreshMarketOrder: ผู้ซื้อ = buyer_id · ร้าน = fresh_market_sellers.user_id · ไรเดอร์ = rider_job_id + งานของออเดอร์นี้
 *   - RiderJob       : ไรเดอร์ = riders.user_id · ผู้ซื้อ = customer_id · ฝ่ายของออเดอร์ต้นทาง (ผู้ซื้อ/ร้าน)
 */
class PartyResolver
{
    /**
     * โหลดธุรกรรมจากชื่อย่อ/คลาส + id (ไม่รู้จัก/ไม่พบ = null)
     */
    public function loadSource(?string $type, int|string|null $id): ?Model
    {
        $class = PartyCatalog::sourceClass($type);
        $id = (int) $id;

        if ($class === null || $id <= 0) {
            return null;
        }

        return $class::query()->find($id);
    }

    /**
     * ฝ่ายทั้งหมดของธุรกรรม
     *
     * @return array<int, array{user_id: int, role: string}>
     */
    public function partiesFor(Model $source): array
    {
        $parties = [];
        $add = function (int|string|null $userId, string $role) use (&$parties) {
            $userId = (int) $userId;
            if ($userId > 0) {
                $parties[$role.':'.$userId] = ['user_id' => $userId, 'role' => $role];
            }
        };

        if ($source instanceof Order) {
            $add($source->user_id, PartyCatalog::ROLE_BUYER);
            foreach ($source->sellerIds() as $sellerUserId) {
                $add($sellerUserId, PartyCatalog::ROLE_STORE);
            }
            foreach ($this->riderUserIdsForSource($source) as $riderUserId) {
                $add($riderUserId, PartyCatalog::ROLE_RIDER);
            }
        } elseif ($source instanceof FreshMarketOrder) {
            $add($source->buyer_id, PartyCatalog::ROLE_BUYER);
            $add(FreshMarketSeller::whereKey($source->seller_id)->value('user_id'), PartyCatalog::ROLE_STORE);
            foreach ($this->riderUserIdsForSource($source) as $riderUserId) {
                $add($riderUserId, PartyCatalog::ROLE_RIDER);
            }
            if ($source->rider_job_id) {
                $riderId = RiderJob::whereKey($source->rider_job_id)->value('rider_id');
                if ($riderId) {
                    $add(Rider::withTrashed()->whereKey($riderId)->value('user_id'), PartyCatalog::ROLE_RIDER);
                }
            }
        } elseif ($source instanceof ServiceBooking) {
            $add($source->user_id, PartyCatalog::ROLE_BUYER);
            // นับเป็นคู่กรณีเมื่อรับงานแล้วเท่านั้น (แค่ถูกเสนองานยังไม่ได้เจอกัน)
            if ($source->provider_accepted_at) {
                $add($source->provider?->user_id, PartyCatalog::ROLE_PROVIDER);
            }
        } elseif ($source instanceof RiderJob) {
            if ($source->rider_id) {
                $add(Rider::withTrashed()->whereKey($source->rider_id)->value('user_id'), PartyCatalog::ROLE_RIDER);
            }
            $add($source->customer_id, PartyCatalog::ROLE_BUYER);

            $origin = $source->source_type && $source->source_id && class_exists($source->source_type)
                ? $source->source
                : null;
            if ($origin instanceof Order) {
                $add($origin->user_id, PartyCatalog::ROLE_BUYER);
                foreach ($origin->sellerIds() as $sellerUserId) {
                    $add($sellerUserId, PartyCatalog::ROLE_STORE);
                }
            } elseif ($origin instanceof FreshMarketOrder) {
                $add($origin->buyer_id, PartyCatalog::ROLE_BUYER);
                $add(FreshMarketSeller::whereKey($origin->seller_id)->value('user_id'), PartyCatalog::ROLE_STORE);
            }
        }

        return array_values($parties);
    }

    /**
     * ผู้ใช้คนนี้เป็นฝ่าย $role ในธุรกรรมนี้หรือไม่
     */
    public function isParty(Model $source, int $userId, string $role): bool
    {
        foreach ($this->partiesFor($source) as $party) {
            if ($party['user_id'] === $userId && $party['role'] === $role) {
                return true;
            }
        }

        return false;
    }

    /**
     * ผู้ใช้มีบทบาทนี้บนแพลตฟอร์มจริงหรือไม่ (ผู้ซื้อ = ผู้ใช้ทุกคน)
     */
    public function hasRole(int $userId, string $role): bool
    {
        return match ($role) {
            PartyCatalog::ROLE_BUYER => User::whereKey($userId)->exists(),
            PartyCatalog::ROLE_STORE => VendorStore::where('user_id', $userId)->exists()
                || FreshMarketSeller::where('user_id', $userId)->exists(),
            PartyCatalog::ROLE_RIDER => Rider::withTrashed()->where('user_id', $userId)->exists(),
            PartyCatalog::ROLE_PROVIDER => ServiceProvider::where('user_id', $userId)->exists(),
            default => false,
        };
    }

    /**
     * ชื่อที่แสดงของฝ่ายหนึ่ง (ร้าน = ชื่อร้าน · ไรเดอร์ = ชื่อ + อักษรย่อนามสกุล · ผู้ซื้อ = ชื่อผู้ใช้แบบย่อ)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, string> user_id => ชื่อ
     */
    public function displayNames(array $userIds, string $role): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds === []) {
            return [];
        }

        $names = [];
        if ($role === PartyCatalog::ROLE_STORE) {
            $names = VendorStore::whereIn('user_id', $userIds)->pluck('store_name', 'user_id')->all();
            $missing = array_diff($userIds, array_keys($names));
            if ($missing) {
                $names += FreshMarketSeller::whereIn('user_id', $missing)->pluck('shop_name', 'user_id')->all();
            }
        } elseif ($role === PartyCatalog::ROLE_RIDER) {
            foreach (Rider::withTrashed()->whereIn('user_id', $userIds)->get(['user_id', 'full_name']) as $rider) {
                $names[(int) $rider->user_id] = self::shortName((string) $rider->full_name);
            }
        }

        if ($role === PartyCatalog::ROLE_PROVIDER) {
            foreach (ServiceProvider::whereIn('user_id', $userIds)->get(['user_id', 'name']) as $provider) {
                $names[(int) $provider->user_id] = self::shortName((string) $provider->name);
            }
        }

        $missing = array_diff($userIds, array_keys($names));
        if ($missing) {
            foreach (User::whereIn('id', $missing)->pluck('name', 'id') as $id => $name) {
                $names[(int) $id] = self::shortName((string) $name);
            }
        }

        return array_map(fn ($n) => (string) ($n ?: PartyCatalog::roleLabel($role)), $names);
    }

    /**
     * ชื่อจริง + อักษรตัวแรกของนามสกุล (ไม่เปิดเผยนามสกุลเต็ม)
     */
    public static function shortName(string $full): string
    {
        $parts = preg_split('/\s+/u', trim($full)) ?: [];
        if (count($parts) < 2) {
            return trim($full);
        }

        return $parts[0].' '.mb_substr($parts[1], 0, 1).'.';
    }

    /**
     * user_id ของไรเดอร์ทุกคนที่ถูกมอบงานของออเดอร์นี้
     *
     * @return array<int, int>
     */
    private function riderUserIdsForSource(Model $source): array
    {
        $riderIds = RiderJob::forSource($source)->whereNotNull('rider_id')->pluck('rider_id')->all();
        if ($riderIds === []) {
            return [];
        }

        return Rider::withTrashed()->whereIn('id', $riderIds)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }
}
