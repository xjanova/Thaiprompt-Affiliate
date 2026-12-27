<?php

namespace App\Http\Controllers\OrderChat;

use App\Http\Controllers\Controller;
use App\Models\OrderConversationMessage;
use App\Services\Moderation\PartyCatalog;
use App\Services\OrderChat\OrderChatMediaStorage;
use App\Services\OrderChat\OrderChatResolver;
use App\Services\OrderChat\OrderChatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * หน้าเว็บประกอบของแชทออเดอร์: ลิงก์จากการแจ้งเตือน · ไฟล์สื่อ · หน้าเครื่องโทรสำหรับ WebView ของแอป
 */
class OrderChatPageController extends Controller
{
    /**
     * GET /order-chat/{type}/{order}/open — เด้งไปหน้าออเดอร์ของบทบาทผู้ใช้ แล้วให้หน้าเปิดแชทเอง (?chat=1)
     */
    public function open(Request $request, OrderChatResolver $resolver, string $type, int $order): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $context = $resolver->context($type, $order);

        if (! $context || ! $context->isParticipant($userId)) {
            return redirect('/')->with('error', 'ไม่พบห้องแชทของออเดอร์นี้ หรือคุณไม่ได้อยู่ในออเดอร์นี้แล้ว');
        }

        $path = match ($context->roleOf($userId)) {
            PartyCatalog::ROLE_RIDER => $context->riderJob ? '/rider/jobs/'.$context->riderJob->id : '/rider',
            PartyCatalog::ROLE_PROVIDER => '/provider/bookings/'.$order,
            PartyCatalog::ROLE_STORE => $type === 'shop' ? '/seller/orders/'.$order : '/taladsod/seller/orders/'.$order,
            default => match ($type) {
                'shop' => '/orders/'.$order,
                'service' => '/user/bookings/'.$order,
                default => '/taladsod/orders/'.$order,
            },
        };

        return redirect($path.'?chat=1');
    }

    /**
     * GET /order-chat/media/{message} (ลิงก์ลงชื่อ) — เปิดไฟล์ที่เก็บในเครื่อง (ไฟล์บน R2 ใช้ลิงก์ของ R2 โดยตรง)
     */
    public function media(int $message): Response
    {
        $row = OrderConversationMessage::query()->find($message);
        if (! $row || ! $row->hasMedia() || $row->media_disk !== OrderChatMediaStorage::DISK_LOCAL) {
            abort(404);
        }

        $disk = Storage::disk('local');
        if (! $disk->exists((string) $row->media_path)) {
            abort(404);
        }

        return response()->file($disk->path((string) $row->media_path), [
            'Content-Type' => (string) $row->media_mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * GET /order-chat/call-engine — หน้าเครื่องโทรเปล่าๆ (ไม่มีข้อมูลผู้ใช้)
     * แอปเปิดใน WebView: แอปทำ signaling ผ่าน API เอง ส่งคำสั่ง/รับเหตุการณ์ WebRTC ทาง postMessage
     */
    public function callEngine(OrderChatSettings $settings): View
    {
        return view('order-chat.call-engine', [
            'callsEnabled' => $settings->callsEnabled(),
        ]);
    }
}
