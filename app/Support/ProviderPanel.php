<?php

namespace App\Support;

use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * แผงผู้รับงานช่างและบริการ (/provider) — พื้นที่ที่แยกจากหน้าสมาชิก แบบเดียวกับแผงไรเดอร์
 *
 * บอกว่าผู้ใช้อยู่ขั้นไหนของใบสมัคร ให้เมนูข้าง แถบล่างมือถือ และปุ่มสลับแดชบอร์ดใช้คำตอบเดียวกัน
 */
final class ProviderPanel
{
    /** ยังไม่เคยสมัคร */
    public const STAGE_NONE = 'none';

    /** รอตรวจ / ไม่ผ่าน */
    public const STAGE_APPLYING = 'applying';

    /** อนุมัติแล้ว */
    public const STAGE_APPROVED = 'approved';

    /** อนุมัติแล้วแต่ทีมงานปิดบัญชีไว้ (ยังดูงานและรายได้ย้อนหลังได้) */
    public const STAGE_SUSPENDED = 'suspended';

    private const CACHE_ATTRIBUTE = '_provider_panel';

    /**
     * ใบสมัครของผู้ใช้คนนี้ (ถามฐานข้อมูลครั้งเดียวต่อหนึ่งคำขอ)
     */
    public static function providerOf(?User $user): ?ServiceProvider
    {
        if (! $user) {
            return null;
        }

        $bag = request()->attributes;
        $cached = $bag->get(self::CACHE_ATTRIBUTE);

        if (! is_array($cached) || $cached['user_id'] !== (int) $user->id) {
            $cached = [
                'user_id' => (int) $user->id,
                'provider' => ServiceProvider::where('user_id', (int) $user->id)->first(),
            ];
            $bag->set(self::CACHE_ATTRIBUTE, $cached);
        }

        return $cached['provider'];
    }

    public static function stage(?User $user): string
    {
        return self::stageOf(self::providerOf($user));
    }

    public static function stageOf(?ServiceProvider $provider): string
    {
        return match (true) {
            $provider === null => self::STAGE_NONE,
            $provider->verification_status !== 'approved' => self::STAGE_APPLYING,
            (bool) $provider->is_active => self::STAGE_APPROVED,
            default => self::STAGE_SUSPENDED,
        };
    }

    /** สีไฟสถานะ (คลาส is-* ชุดเดียวกับไรเดอร์) */
    public static function lampOf(ServiceProvider $provider): string
    {
        if (self::stageOf($provider) !== self::STAGE_APPROVED) {
            return 'offline';
        }

        return match ($provider->status) {
            'available' => 'online',
            'busy' => 'busy',
            default => 'offline',
        };
    }

    public static function statusText(ServiceProvider $provider): string
    {
        return match (self::stageOf($provider)) {
            self::STAGE_SUSPENDED => 'บัญชีถูกปิดไว้',
            self::STAGE_APPLYING => $provider->verification_status === 'rejected' ? 'ใบสมัครไม่ผ่าน' : 'รอทีมงานตรวจ',
            default => match (self::lampOf($provider)) {
                'online' => 'พร้อมรับงาน',
                'busy' => 'กำลังมีงาน',
                default => 'ปิดรับงาน',
            },
        };
    }

    public static function photoUrl(ServiceProvider $provider): ?string
    {
        // avatar = ช่องรุ่นเก่า บางแถวเก็บเป็น URL เต็ม
        $photo = $provider->profile_photo ?: $provider->avatar;

        return $photo ? (str_starts_with($photo, 'http') ? $photo : Storage::disk('public')->url($photo)) : null;
    }

    /**
     * สถานะงานในมุมของผู้รับงาน (ข้อความของลูกค้าคือ "รอช่างตอบรับ" ฝั่งนี้คือ "รอคุณตอบ")
     *
     * @return array{text: string, tone: string, icon: string} tone = ok|warn|info|bad|'' (คลาส nvm-chip--*)
     */
    public static function jobStatus(ServiceBooking $booking): array
    {
        [$text, $tone, $icon] = match ($booking->status) {
            'notifying_provider', 'waiting_provider' => ['รอคุณตอบ', 'warn', 'bell'],
            'provider_accepted' => ['รับงานแล้ว', 'info', 'check'],
            'provider_on_way' => ['กำลังเดินทาง', 'info', 'pin'],
            'in_progress' => ['กำลังทำงาน', 'info', 'clock'],
            'completed' => ['จบงานแล้ว', 'ok', 'check'],
            'cancelled' => ['ยกเลิกแล้ว', '', 'x'],
            'provider_rejected' => ['ไม่ได้รับงานนี้', '', 'x'],
            default => [$booking->status_text, '', 'info'],
        };

        return ['text' => $text, 'tone' => $tone, 'icon' => $icon];
    }

    /** หมวดของงาน (งานรุ่นเดิมผูกหมวดผ่านบริการ) */
    public static function categoryOf(ServiceBooking $booking): ?ServiceCategory
    {
        return $booking->category ?: $booking->service?->category;
    }

    /** รูปอาชีพ (.svg ใน public) — ค่าอื่นเช่นอีโมจิหรือคลาสไอคอนไม่ใช่ไฟล์รูป = null */
    public static function categoryIcon(?ServiceCategory $category): ?string
    {
        return TradeArt::small($category);
    }

    /**
     * ปุ่มแถบล่างมือถือ (รูปแบบเดียวกับ components/nova/member-tabbar)
     *
     * @return array<int, array{route: string, label: string, icon: string, match: array<int, string>, mid?: bool}>
     */
    public static function tabs(?User $user): array
    {
        return match (self::stage($user)) {
            self::STAGE_NONE => [],
            self::STAGE_APPLYING => [
                ['route' => 'provider.register.status', 'label' => 'สถานะ', 'icon' => 'clock', 'match' => ['provider.register.status', 'provider.register']],
                ['route' => 'provider.profile.edit', 'label' => 'โปรไฟล์', 'icon' => 'user', 'mid' => true, 'match' => ['provider.profile.edit']],
                ['route' => 'provider.settings.index', 'label' => 'พื้นที่รับงาน', 'icon' => 'pin', 'match' => ['provider.settings.index']],
            ],
            default => [
                ['route' => 'provider.dashboard', 'label' => 'แดชบอร์ด', 'icon' => 'grid', 'match' => ['provider.dashboard']],
                ['route' => 'provider.bookings.index', 'label' => 'งานของฉัน', 'icon' => 'history', 'match' => ['provider.bookings.index', 'provider.bookings.show', 'provider.bookings.track']],
                ['route' => 'provider.bookings.pending', 'label' => 'งานใหม่', 'icon' => 'bell', 'mid' => true, 'match' => ['provider.bookings.pending']],
                ['route' => 'provider.earnings.index', 'label' => 'รายได้', 'icon' => 'cash', 'match' => ['provider.earnings.index']],
                ['route' => 'provider.settings.index', 'label' => 'ตั้งค่า', 'icon' => 'gear', 'match' => ['provider.settings.index', 'provider.profile.edit']],
            ],
        };
    }
}
