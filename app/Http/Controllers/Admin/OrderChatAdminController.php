<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderCall;
use App\Models\OrderConversation;
use App\Models\OrderConversationMessage;
use App\Services\Moderation\PartyCatalog;
use App\Services\OrderChat\OrderChatMediaStorage;
use App\Services\OrderChat\OrderChatResolver;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\OrderChat\TurnCredentialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 💬📞 หลังบ้าน: ตั้งค่าแชท/โทรระหว่างออเดอร์ + ดูห้องแชทของออเดอร์ (อ่านอย่างเดียว)
 */
class OrderChatAdminController extends Controller
{
    /**
     * GET /admin/order-chat/settings
     */
    public function settings(OrderChatSettings $settings, OrderChatMediaStorage $media, TurnCredentialService $turn): View
    {
        $stats = ['conversations' => 0, 'messages_7d' => 0, 'calls_7d' => 0, 'call_minutes_7d' => 0, 'media_files' => 0];
        try {
            $since = now()->subDays(7);
            $stats = [
                'conversations' => OrderConversation::query()->count(),
                'messages_7d' => OrderConversationMessage::query()->where('created_at', '>=', $since)->count(),
                'calls_7d' => OrderCall::query()->where('created_at', '>=', $since)->count(),
                'call_minutes_7d' => (int) round(((int) OrderCall::query()->where('created_at', '>=', $since)->sum('duration_seconds')) / 60),
                'media_files' => OrderConversationMessage::query()->whereNotNull('media_path')->whereNull('media_deleted_at')->count(),
            ];
        } catch (\Throwable) {
            // ยังไม่ได้รัน migration
        }

        return view('admin.order-chat.settings', [
            'pageTitle' => 'แชท & โทรระหว่างออเดอร์',
            'values' => $settings->all(),
            'mediaDisk' => $media->preferredDisk(),
            'recordingReady' => $media->r2Configured(),
            'ownRelay' => $turn->ownRelayConfigured(),
            'cloudflareTurn' => $turn->cloudflareConfigured(),
            'stats' => $stats,
        ]);
    }

    /**
     * POST /admin/order-chat/settings
     */
    public function saveSettings(Request $request, OrderChatSettings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'calls_enabled' => 'required|boolean',
            // ฟอร์มที่เปิดค้างไว้ก่อนมีสวิตช์นี้ไม่ส่งค่ามา = คงค่าเดิม
            'shop_calls_enabled' => 'sometimes|boolean',
            'media_retention_days' => 'required|integer|min:1|max:365',
            'max_call_minutes' => 'required|integer|min:1|max:120',
            'read_only_after_hours' => 'required|integer|min:1|max:168',
            'call_recording_enabled' => 'sometimes|boolean',
            'call_recording_days' => 'sometimes|integer|min:1|max:7',
        ], [], [
            'media_retention_days' => 'จำนวนวันเก็บรูป/เสียง',
            'max_call_minutes' => 'เวลาโทรสูงสุด',
            'read_only_after_hours' => 'ปิดห้องหลังออเดอร์จบ',
            'call_recording_days' => 'จำนวนวันเก็บเสียงสาย',
        ]);

        $settings->save($validated);

        return redirect()->route('admin.order-chat.settings')->with('success', 'บันทึกการตั้งค่าแชท/โทรแล้ว');
    }

    /**
     * GET /admin/order-chat/{type}/{order} — ห้องแชทของออเดอร์ (รวมข้อความที่ถูกซ่อน + บันทึกการโทร)
     */
    public function thread(Request $request, OrderChatResolver $resolver, OrderChatMediaStorage $media, string $type, int $order): View
    {
        $conversation = OrderConversation::query()->where('order_type', $type)->where('order_id', $order)->first();
        $orderModel = $resolver->loadOrder($type, $order);
        abort_if(! $conversation && ! $orderModel, 404);

        $context = $orderModel ? $resolver->context($type, $order) : null;

        $messages = $conversation
            ? $conversation->messages()->orderByDesc('id')->paginate(100)->withQueryString()
            : null;

        $senderIds = $messages ? $messages->getCollection()->pluck('sender_user_id')->filter()->unique()->values()->all() : [];
        $names = $senderIds ? DB::table('users')->whereIn('id', $senderIds)->pluck('name', 'id')->all() : [];

        $calls = $conversation
            ? OrderCall::query()->with('recordings')->where('conversation_id', $conversation->id)->latest('id')->limit(50)->get()
            : collect();

        $orderUrl = $type === 'service' ? route('admin.service-bookings.show', $order) : ($type === 'shop'
            ? route('admin.ecommerce.orders.show', $order)
            : route('admin.fresh-market.orders.show', $order));

        return view('admin.order-chat.thread', [
            'pageTitle' => 'แชทออเดอร์',
            'type' => $type,
            'orderId' => $order,
            'orderNumber' => $context?->orderNumber() ?? ($orderModel?->getAttribute('order_number') ?: '#'.$order),
            'orderUrl' => $orderUrl,
            'conversation' => $conversation,
            'context' => $context,
            'messages' => $messages,
            'names' => $names,
            'calls' => $calls,
            'mediaUrl' => fn (OrderConversationMessage $m) => $media->url($m),
            'roleLabel' => fn (?string $role) => $role && PartyCatalog::isRole($role) ? PartyCatalog::roleLabel($role) : 'ระบบ',
        ]);
    }
}
