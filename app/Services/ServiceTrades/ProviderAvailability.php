<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceBooking;
use App\Models\ServiceProvider;

/**
 * เปิด/ปิดรับงานของผู้รับงานช่างและบริการ — แอปและเว็บใช้กติกาเดียวกัน
 */
class ProviderAvailability
{
    public function __construct(private readonly WorkHours $hours) {}

    /**
     * @return array{ok: bool, code: ?string, message: string, http: int, status: string}
     */
    public function set(ServiceProvider $provider, bool $online, ?float $latitude = null, ?float $longitude = null): array
    {
        if ($provider->verification_status !== 'approved' || ! $provider->is_active) {
            return $this->refuse($provider, 'NOT_APPROVED', match (true) {
                $provider->verification_status === 'rejected' => 'ใบสมัครไม่ผ่านการอนุมัติ ติดต่อทีมงานเพื่อสมัครใหม่',
                $provider->verification_status === 'approved' => 'บัญชีรับงานของคุณถูกปิดไว้ กรุณาติดต่อทีมงาน',
                default => 'บัญชีช่างของคุณยังรอการอนุมัติ',
            }, 403);
        }

        if ($latitude !== null && $longitude !== null) {
            $provider->updateLocation($latitude, $longitude);
        }

        $hasActive = $this->hasActiveJob($provider);

        if (! $online && $hasActive) {
            return $this->refuse($provider, 'HAS_ACTIVE_JOB', 'มีงานที่ยังไม่เสร็จ ปิดรับงานได้หลังจบงานนี้', 422);
        }

        if (! $online) {
            $provider->setOffline();
            $message = 'ปิดรับงานแล้ว';
        } elseif ($hasActive) {
            // มีงานค้างอยู่ = ยังไม่ว่าง (ระบบจะคืนสถานะว่างเองเมื่อจบงาน)
            $provider->setBusy();
            $message = 'เปิดรับงานแล้ว (มีงานที่ทำอยู่ จะได้งานใหม่หลังจบงานนี้)';
        } else {
            $provider->setAvailable();
            // เปิดสวิตช์นอกเวลาที่ตั้งไว้ = งานด่วนยังไม่มา ต้องบอกตรงนี้ ไม่งั้นจะรองานเก้อ
            $next = $this->hours->present($provider)['next_shift_text'];
            $message = $next === null
                ? 'เปิดรับงานแล้ว'
                : "เปิดรับงานแล้ว แต่ตอนนี้อยู่นอกเวลาทำงานที่ตั้งไว้ งานด่วนจะเริ่มส่งให้{$next}";
        }

        return ['ok' => true, 'code' => null, 'message' => $message, 'http' => 200, 'status' => (string) $provider->fresh()->status];
    }

    public function hasActiveJob(ServiceProvider $provider): bool
    {
        return $provider->bookings()
            ->whereIn('status', array_merge(ServiceBooking::AWAITING_PROVIDER_STATUSES, ServiceBooking::COMPLETABLE_STATUSES))
            ->exists();
    }

    /**
     * @return array{ok: bool, code: string, message: string, http: int, status: string}
     */
    private function refuse(ServiceProvider $provider, string $code, string $message, int $http): array
    {
        return ['ok' => false, 'code' => $code, 'message' => $message, 'http' => $http, 'status' => (string) $provider->status];
    }
}
