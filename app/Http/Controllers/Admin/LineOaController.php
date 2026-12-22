<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LineOaSetting;
use App\Models\User;
use App\Services\LineService;
use Illuminate\Http\Request;

class LineOaController extends Controller
{
    /**
     * ค่าเชื่อมต่อ LINE — แก้ได้เฉพาะ Super Admin (gate manage-login-security)
     */
    private const CONNECTION_FIELDS = [
        'login_channel_id', 'channel_secret', 'clear_channel_secret', 'redirect_uri',
        'mobile_login_channel_id', 'mobile_login_channel_secret', 'clear_mobile_login_channel_secret',
        'messaging_channel_id', 'channel_access_token', 'clear_channel_access_token',
    ];

    /**
     * Show LINE OA settings page
     */
    public function index()
    {
        $settings = LineOaSetting::first() ?? new LineOaSetting;

        return view('admin.line-oa.index', compact('settings'));
    }

    /**
     * Update LINE OA settings
     */
    public function update(Request $request)
    {
        // 🔒 หน้าจอของแอดมินธรรมดาไม่ส่งช่องกลุ่มนี้มา (ช่องที่ไม่ส่ง = คงค่าเดิม) · ส่งมา = ต้องเป็น Super Admin
        if ($request->hasAny(self::CONNECTION_FIELDS)) {
            $this->authorize('manage-login-security');
        }

        $validated = $request->validate([
            'login_channel_id' => ['nullable', 'string', 'max:255'],
            'channel_secret' => ['nullable', 'string', 'max:255'],
            'redirect_uri' => ['nullable', 'url', 'max:500'],
            // Mobile LINE Login
            'mobile_login_channel_id' => ['nullable', 'string', 'max:255'],
            'mobile_login_channel_secret' => ['nullable', 'string', 'max:255'],
            // Messaging API
            'messaging_channel_id' => ['nullable', 'string', 'max:255'],
            'channel_access_token' => ['nullable', 'string'],
            'liff_id' => ['nullable', 'string', 'max:255'],
            // Custom LINE OA Name
            'custom_oa_name' => ['nullable', 'string', 'max:255'],
            'require_line_registration' => ['boolean'],
            'enable_line_messaging' => ['boolean'],
            'welcome_message' => ['nullable', 'string'],
            'registration_success_message' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        // หน้าเว็บไม่พิมพ์รหัสลับเดิมกลับมา: เว้นว่าง = คงค่าเดิม · จะลบต้องติ๊กสั่งลบ
        foreach (['channel_secret', 'mobile_login_channel_secret', 'channel_access_token'] as $secret) {
            if ($request->boolean('clear_'.$secret)) {
                $validated[$secret] = null;
            } elseif (! $request->filled($secret)) {
                unset($validated[$secret]);
            }
        }

        $settings = LineOaSetting::first();

        if ($settings) {
            $settings->update($validated);
        } else {
            $settings = LineOaSetting::create($validated);
        }

        // Clear cache
        LineOaSetting::clearCache();

        return redirect()->route('admin.line-oa.index')
            ->with('success', 'บันทึกการตั้งค่า LINE OA เรียบร้อยแล้ว');
    }

    /**
     * Test LINE messaging
     */
    public function testMessage(Request $request)
    {
        $request->validate([
            'line_user_id' => ['required', 'string'],
            'message' => ['required', 'string'],
        ]);

        $lineService = new LineService;

        if (! $lineService->isConfigured()) {
            return back()->with('error', 'LINE OA ยังไม่ได้ตั้งค่า');
        }

        $success = $lineService->sendPushMessage(
            $request->line_user_id,
            $request->message
        );

        if ($success) {
            return back()->with('success', 'ส่งข้อความทดสอบสำเร็จ');
        }

        return back()->with('error', 'ไม่สามารถส่งข้อความได้ กรุณาตรวจสอบ Channel Access Token');
    }

    /**
     * Show LINE login logs
     */
    public function logs(Request $request)
    {
        $query = \App\Models\LineLoginLog::with('user')
            ->orderBy('created_at', 'desc');

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('line_user_id', 'like', '%'.$request->search.'%')
                    ->orWhereHas('user', function ($q) use ($request) {
                        $q->where('name', 'like', '%'.$request->search.'%')
                            ->orWhere('email', 'like', '%'.$request->search.'%');
                    });
            });
        }

        $logs = $query->paginate(50)->withQueryString();

        return view('admin.line-oa.logs', compact('logs'));
    }

    /**
     * Test LINE API connection
     */
    public function testConnection()
    {
        $lineService = new LineService;
        $results = $lineService->testConnection();

        return response()->json($results);
    }

    /**
     * สร้างข้อความแจ้งเตือนตามการเปลี่ยนแปลง
     */
    private function generateQuickUpdateMessage(array $changes): string
    {
        $messages = [];

        if (isset($changes['is_active'])) {
            $messages[] = $changes['is_active']
                ? '🟢 เปิดใช้งานระบบ LINE OA'
                : '⚫ ปิดใช้งานระบบ LINE OA';
        }

        if (isset($changes['enable_line_messaging'])) {
            $messages[] = $changes['enable_line_messaging']
                ? '💬 เปิดใช้งาน LINE Messaging'
                : '🔇 ปิดใช้งาน LINE Messaging';
        }

        if (isset($changes['require_line_registration'])) {
            $messages[] = $changes['require_line_registration']
                ? '✅ บังคับลงทะเบียนผ่าน LINE'
                : '⭕ ไม่บังคับลงทะเบียนผ่าน LINE';
        }

        return implode(' | ', $messages) ?: 'อัพเดทสำเร็จ';
    }

    /**
     * Get users with LINE User ID
     */
    public function getLineUsers(Request $request)
    {
        $query = User::whereNotNull('line_user_id')
            ->where('line_user_id', '!=', '')
            ->select('id', 'name', 'email', 'line_user_id', 'line_display_name', 'line_verified')
            ->orderBy('name', 'asc');

        // Search filter
        if ($request->has('search') && ! empty($request->search)) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('line_display_name', 'like', "%{$search}%")
                    ->orWhere('line_user_id', 'like', "%{$search}%");
            });
        }

        $users = $query->get();

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }
}
