<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderCall;
use App\Models\OrderCallRecording;
use App\Services\OrderChat\CallRecordingService;
use App\Services\OrderChat\OrderChatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 🎙️ หลังบ้าน: เสียงสายที่บันทึกไว้เป็นหลักฐาน (เฉพาะแอดมิน · จดชื่อคนที่เปิดฟังทุกครั้ง)
 */
class CallRecordingAdminController extends Controller
{
    /**
     * GET /admin/order-chat/recordings?q= (เลขสาย หรือชื่อคู่สาย)
     */
    public function index(Request $request, OrderChatSettings $settings, CallRecordingService $recordings): View
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $calls = OrderCall::query()
            ->with(['recordings', 'conversation'])
            ->whereHas('recordings')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $users = DB::table('users')->select('id')->where('name', 'like', '%'.addcslashes($q, '%_\\').'%');
                    $w->whereIn('caller_user_id', $users)->orWhereIn('callee_user_id', clone $users);
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $rows = $calls->getCollection();
        $userIds = $rows->pluck('caller_user_id')->merge($rows->pluck('callee_user_id'))->unique()->values();
        $listens = DB::table('order_call_recording_listens as l')
            ->join('order_call_recordings as r', 'r.id', '=', 'l.recording_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->whereIn('r.call_id', $rows->pluck('id'))
            ->orderByDesc('l.id')
            ->get(['r.call_id', 'u.name', 'l.listened_at'])
            ->groupBy('call_id');

        return view('admin.order-chat.recordings', [
            'pageTitle' => 'เสียงสายที่บันทึก',
            'calls' => $calls,
            'names' => DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id')->all(),
            'listens' => $listens,
            'q' => $q,
            'days' => $settings->callRecordingDays(),
            'recordingOn' => $recordings->enabled(),
        ]);
    }

    /**
     * GET /admin/order-chat/recordings/{recording}/audio — จดคนฟัง แล้วพาไปลิงก์ R2 อายุ 5 นาที
     */
    public function audio(Request $request, CallRecordingService $recordings, int $recording): RedirectResponse
    {
        $row = OrderCallRecording::query()->findOrFail($recording);
        abort_unless($row->playable(), 404);

        return redirect()->away($recordings->listen($row, (int) $request->user()->id, $request->ip()))
            ->header('Cache-Control', 'no-store, private');
    }
}
