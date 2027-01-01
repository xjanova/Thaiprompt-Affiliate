<?php

namespace App\Services\Rider;

use App\Exceptions\RiderJobException;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class VehicleDocuments
{
    public const EXPIRY_COLUMNS = [
        'vehicle_insurance' => 'vehicle_insurance_expires_at',
        'vehicle_tax' => 'vehicle_tax_expires_at',
    ];

    /** @return array<string, mixed> */
    public static function proof(string $type, string $path, ?string $expiresAt): array
    {
        $proof = [$type.'_image' => $path];
        if (isset(self::EXPIRY_COLUMNS[$type])) {
            $date = $expiresAt ? DateTimeImmutable::createFromFormat('!Y-m-d', $expiresAt) : false;

            if (! $date || $date->format('Y-m-d') !== $expiresAt || $expiresAt < today()->toDateString()) {
                throw new RiderJobException(
                    'INVALID_DOCUMENT_EXPIRY',
                    'กรุณาระบุวันหมดอายุที่ยังใช้ได้ (ปี ค.ศ.)',
                    422,
                );
            }

            $proof[self::EXPIRY_COLUMNS[$type]] = $expiresAt;
        }

        return $proof;
    }

    public static function valid(Model $owner, string $type): bool
    {
        $date = self::expiresAt($owner, $type);

        return (bool) $owner->getAttribute($type.'_image')
            && ($date !== null && $date >= today()->toDateString());
    }

    public static function expiresAt(Model $owner, string $type): ?string
    {
        $column = self::EXPIRY_COLUMNS[$type] ?? null;
        $value = $column ? $owner->getAttribute($column) : null;

        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
    }

    public static function eligible(Builder $query): void
    {
        $today = today()->toDateString();

        $query->whereNotIn('vehicle_type', ['motorcycle', 'car'])
            ->orWhereNull('vehicle_type')
            ->orWhere(function (Builder $motor) use ($today) {
                $motor->whereNotNull('vehicle_insurance_image')
                    ->where('vehicle_insurance_image', '!=', '')
                    ->where('vehicle_insurance_expires_at', '>=', $today)
                    ->where(function (Builder $registration) use ($today) {
                        $registration->where('vehicle_registration_image', '!=', '')
                            ->orWhere(function (Builder $tax) use ($today) {
                                $tax->where('vehicle_tax_image', '!=', '')
                                    ->where('vehicle_tax_expires_at', '>=', $today);
                            });
                    });
            });
    }

    /** @return list<string> */
    public static function missing(Model $owner): array
    {
        $missing = [];
        if (! $owner->getAttribute('vehicle_registration_image') && ! self::valid($owner, 'vehicle_tax')) {
            $missing[] = 'vehicle_registration';
        }
        if (! self::valid($owner, 'vehicle_insurance')) {
            $missing[] = 'vehicle_insurance';
        }

        return $missing;
    }
}
