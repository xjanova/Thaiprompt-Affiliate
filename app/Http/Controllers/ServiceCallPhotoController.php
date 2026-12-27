<?php

namespace App\Http\Controllers;

use App\Models\ServiceBooking;
use App\Services\ServiceTrades\BookingIntakePresenter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * เปิดรูปที่ลูกค้าแนบตอนเรียกบริการ — ลิงก์ลงชื่ออายุสั้น ออกให้เฉพาะคู่งานผ่าน BookingIntakePresenter
 */
class ServiceCallPhotoController extends Controller
{
    public function __invoke(ServiceBooking $booking, int $index, BookingIntakePresenter $presenter): Response
    {
        $path = $presenter->photoPath($booking, $index);
        abort_if($path === null, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
