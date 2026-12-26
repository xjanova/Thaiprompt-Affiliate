<?php

namespace App\Http\Controllers;

use App\Services\AdminNotificationSettler;
use App\Services\AdminWorkQueueService;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    protected $notificationService;

    protected $settler;

    public function __construct(NotificationService $notificationService, AdminNotificationSettler $settler)
    {
        $this->notificationService = $notificationService;
        $this->settler = $settler;
    }

    /**
     * Get user's unread notifications
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $this->settler->settle($user);

        // ฝั่งผู้ขายใช้หน้าเดิม (เปลือกผู้ขาย) · ฝั่งสมาชิกใช้หน้าโนวาที่กรอง ยังไม่อ่าน/สำคัญ ได้
        if ($request->routeIs('seller.*')) {
            $notifications = $this->notificationService->getAllNotifications($user, 20);
            $unreadCount = $user->unread_notifications_count;

            return view('notifications.index', compact('notifications', 'unreadCount'));
        }

        $filter = in_array($request->query('filter'), ['unread', 'important'], true) ? $request->query('filter') : null;
        $notifications = $this->notificationService->getAllNotifications($user, 20, $filter)->withQueryString();
        $unreadCount = $user->unread_notifications_count;
        $importantCount = $user->notifications()->active()->notExpired()->important()->count();

        return view('user.notifications.index', compact('notifications', 'unreadCount', 'importantCount', 'filter'));
    }

    /**
     * แจ้งเตือนที่ยังไม่อ่าน (กระดิ่ง)
     *
     * ปิดแจ้งเตือนของงานที่เคลียร์แล้วก่อนนับ · หลังบ้านได้จำนวนงานค้าง (work_counts) ไปอัปเดตป้ายเมนูในรอบเดียวกัน
     */
    public function unread(Request $request)
    {
        $user = $request->user();
        $this->settler->settle($user);

        return response()->json([
            'notifications' => $this->notificationService->getUnreadNotifications($user, 10),
            'unread_count' => $user->unread_notifications_count,
        ] + ($request->routeIs('admin.*') ? ['work_counts' => (object) app(AdminWorkQueueService::class)->badgeCounts()] : []));
    }

    /**
     * Mark notification as read
     */
    public function markAsRead($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $this->notificationService->markAsRead($notification);

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back();
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead()
    {
        $this->notificationService->markAllAsRead(auth()->user());

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'ทำเครื่องหมายอ่านทั้งหมดแล้ว');
    }

    /**
     * Archive notification
     */
    public function archive($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->archive();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'เก็บการแจ้งเตือนเรียบร้อยแล้ว');
    }

    /**
     * Delete notification
     */
    public function destroy($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'ลบการแจ้งเตือนเรียบร้อยแล้ว');
    }

    /**
     * Get immediate notifications (for popup)
     */
    public function immediate()
    {
        // งานที่เคลียร์แล้วไม่ต้องเด้งขึ้นมา
        $this->settler->settle(auth()->user());
        $notifications = $this->notificationService->getImmediateNotifications(auth()->user());

        // Mark notifications as shown
        foreach ($notifications as $notification) {
            $this->notificationService->markAsShown($notification);
        }

        return response()->json([
            'notifications' => $notifications->map(function ($notification) {
                return [
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'icon' => $notification->icon,
                    'color' => $notification->color,
                    'priority' => $notification->priority,
                    'action_url' => $notification->action_url,
                    'action_text' => $notification->action_text,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }),
        ]);
    }

    /**
     * Bulk delete notifications
     */
    public function bulkDelete(Request $request)
    {
        $request->validate([
            'notification_ids' => 'required|array',
            'notification_ids.*' => 'integer',
        ]);

        $count = auth()->user()
            ->notifications()
            ->whereIn('id', $request->notification_ids)
            ->delete();

        if (request()->wantsJson()) {
            // หน้าเว็บ reload หลังได้ JSON — เก็บข้อความไว้ให้ toast ของหน้าที่โหลดใหม่
            session()->flash('success', "ลบการแจ้งเตือน {$count} รายการเรียบร้อยแล้ว");

            return response()->json([
                'success' => true,
                'count' => $count,
                'message' => "ลบการแจ้งเตือน {$count} รายการเรียบร้อยแล้ว",
            ]);
        }

        return redirect()->back()->with('success', "ลบการแจ้งเตือน {$count} รายการเรียบร้อยแล้ว");
    }

    /**
     * Bulk mark as read
     */
    public function bulkMarkAsRead(Request $request)
    {
        $request->validate([
            'notification_ids' => 'required|array',
            'notification_ids.*' => 'integer',
        ]);

        $count = auth()->user()
            ->notifications()
            ->whereIn('id', $request->notification_ids)
            ->unread()
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if (request()->wantsJson()) {
            // หน้าเว็บ reload หลังได้ JSON — เก็บข้อความไว้ให้ toast ของหน้าที่โหลดใหม่
            session()->flash('success', "ทำเครื่องหมายอ่าน {$count} รายการเรียบร้อยแล้ว");

            return response()->json([
                'success' => true,
                'count' => $count,
                'message' => "ทำเครื่องหมายอ่าน {$count} รายการเรียบร้อยแล้ว",
            ]);
        }

        return redirect()->back()->with('success', "ทำเครื่องหมายอ่าน {$count} รายการเรียบร้อยแล้ว");
    }

    /**
     * Delete all read notifications
     */
    public function deleteAllRead()
    {
        $count = auth()->user()
            ->notifications()
            ->read()
            ->delete();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'count' => $count,
                'message' => "ลบการแจ้งเตือนที่อ่านแล้ว {$count} รายการเรียบร้อยแล้ว",
            ]);
        }

        return redirect()->back()->with('success', "ลบการแจ้งเตือนที่อ่านแล้ว {$count} รายการเรียบร้อยแล้ว");
    }
}
