<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;

class NotificationManagementController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Display all notifications
     */
    public function index(Request $request)
    {
        $query = Notification::with('user')
            ->orderBy('created_at', 'desc');

        // Filter by type
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Filter by broadcast
        if ($request->filled('is_broadcast')) {
            $query->where('is_broadcast', $request->is_broadcast);
        }

        // Filter by priority
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        $notifications = $query->paginate(20)->withQueryString();

        return view('admin.notifications.index', compact('notifications'));
    }

    /**
     * Show create notification form
     */
    public function create()
    {
        $users = User::select('id', 'name', 'email')->get();

        // ปุ่ม "ใช้เทมเพลตนี้" ในหน้าเทมเพลตส่ง ?template=ID มา → เติมฟอร์มให้
        $prefill = request()->filled('template')
            ? NotificationTemplate::find(request()->integer('template'))
            : null;

        return view('admin.notifications.create', compact('users', 'prefill'));
    }

    /**
     * Store new notification
     */
    public function store(Request $request)
    {
        $request->validate([
            'recipient_type' => 'required|in:single,multiple,all',
            'user_ids' => 'required_if:recipient_type,single,multiple|array',
            'user_ids.*' => 'exists:users,id',
            'type' => 'required|string|max:50',
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'action_url' => 'nullable|string|max:255',
            'action_text' => 'nullable|string|max:100',
            'priority' => 'required|in:low,normal,high,urgent',
            'is_important' => 'boolean',
            'show_immediately' => 'boolean',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:50',
            'expires_at' => 'nullable|date',
            'scheduled_at' => 'nullable|date|after:now',
        ]);

        try {
            $data = [
                'sent_by_admin' => auth()->id(),
                'sent_at' => now()->toDateTimeString(),
            ];

            $scheduledAt = $request->scheduled_at ? \Carbon\Carbon::parse($request->scheduled_at) : null;
            $isScheduled = $scheduledAt && $scheduledAt->isFuture();

            if ($request->recipient_type === 'all') {
                // Send to all users
                $count = $this->notificationService->broadcast(
                    $request->type,
                    $request->title,
                    $request->message,
                    $data,
                    $request->action_url,
                    $request->action_text,
                    $request->priority,
                    $request->boolean('is_important'),
                    $request->boolean('show_immediately'),
                    $request->icon,
                    $request->color,
                    null,
                    $scheduledAt
                );

                $message = $isScheduled
                    ? "กำหนดการส่งการแจ้งเตือนถึง {$count} ผู้ใช้ในวันที่ ".$scheduledAt->format('d/m/Y H:i')
                    : "ส่งการแจ้งเตือนถึง {$count} ผู้ใช้เรียบร้อยแล้ว";

                return redirect()
                    ->route('admin.notifications.index')
                    ->with('success', $message);
            } else {
                // Send to specific users
                $userIds = $request->user_ids;
                $count = $this->notificationService->broadcast(
                    $request->type,
                    $request->title,
                    $request->message,
                    $data,
                    $request->action_url,
                    $request->action_text,
                    $request->priority,
                    $request->boolean('is_important'),
                    $request->boolean('show_immediately'),
                    $request->icon,
                    $request->color,
                    $userIds,
                    $scheduledAt
                );

                $message = $isScheduled
                    ? "กำหนดการส่งการแจ้งเตือนถึง {$count} ผู้ใช้ในวันที่ ".$scheduledAt->format('d/m/Y H:i')
                    : "ส่งการแจ้งเตือนถึง {$count} ผู้ใช้เรียบร้อยแล้ว";

                return redirect()
                    ->route('admin.notifications.index')
                    ->with('success', $message);
            }
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', AdminErrorText::from($e, 'เกิดข้อผิดพลาดในการส่งการแจ้งเตือน'));
        }
    }

    /**
     * Show notification details
     */
    public function show($id)
    {
        $notification = Notification::with('user')->findOrFail($id);

        return view('admin.notifications.show', compact('notification'));
    }

    /**
     * Delete notification
     */
    public function destroy($id)
    {
        $notification = Notification::findOrFail($id);
        $notification->delete();

        return redirect()
            ->route('admin.notifications.index')
            ->with('success', 'ลบการแจ้งเตือนเรียบร้อยแล้ว');
    }

    /**
     * Delete multiple notifications
     */
    public function bulkDelete(Request $request)
    {
        $request->validate([
            'notification_ids' => 'required|array',
            'notification_ids.*' => 'exists:notifications,id',
        ]);

        Notification::whereIn('id', $request->notification_ids)->delete();

        return redirect()
            ->route('admin.notifications.index')
            ->with('success', 'ลบการแจ้งเตือนที่เลือกเรียบร้อยแล้ว');
    }

    /**
     * Get notification statistics
     */
    public function statistics()
    {
        $stats = [
            'total' => Notification::count(),
            'unread' => Notification::unread()->count(),
            'read' => Notification::read()->count(),
            'broadcast' => Notification::broadcast()->count(),
            'immediate' => Notification::immediate()->count(),
            'by_type' => Notification::selectRaw('type, COUNT(*) as count')
                ->groupBy('type')
                ->get(),
            'by_priority' => Notification::selectRaw('priority, COUNT(*) as count')
                ->groupBy('priority')
                ->get(),
            'recent' => Notification::with('user')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(),
            'today' => Notification::whereDate('created_at', today())->count(),
            'this_week' => Notification::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'this_month' => Notification::whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(), // ระบุปีด้วย
            'read_rate' => Notification::count() > 0
                ? round((Notification::read()->count() / Notification::count()) * 100, 2)
                : 0,
        ];

        return view('admin.notifications.statistics', compact('stats'));
    }
}
