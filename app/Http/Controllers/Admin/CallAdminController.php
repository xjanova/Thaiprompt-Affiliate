<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\CallStats;
use App\Services\OrderChat\OrderCallService;
use App\Services\OrderChat\OrderChatException;
use App\Services\OrderChat\OrderChatSettings;
use App\Support\Analytics\Csv;
use App\Support\Analytics\Metric;
use App\Support\Analytics\Period;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 📞 หลังบ้าน: สถิติ สายที่กำลังโทรอยู่ และประวัติสายโทรในระบบ
 *
 * เห็นเฉพาะข้อมูลของสาย ฟังสดไม่ได้ — เสียงที่บันทึกไว้อยู่ที่ CallRecordingAdminController
 */
class CallAdminController extends Controller
{
    public function __construct(private readonly CallStats $stats) {}

    /**
     * GET /admin/calls — สถิติ + สายสด
     */
    public function index(Request $request, OrderChatSettings $settings): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $now = $this->stats->totals($period);

        if ($request->query('export') === 'csv') {
            return Csv::download('calls', $period, [Csv::bucketTitle($period), 'สายทั้งหมด', 'ได้คุย', 'นาทีที่คุย'],
                array_map(fn ($key, $b) => [$key, $b['calls'], $b['talked'], $b['minutes']], array_keys($now['buckets']), $now['buckets']));
        }

        $before = $this->stats->totals($period, true);
        $hours = $this->stats->byHour($period);

        return view('admin.calls.index', [
            'pageTitle' => 'สถิติการโทรในระบบ',
            'period' => $period,
            'now' => $now,
            'before' => $before,
            'live' => $this->stats->live(),
            'types' => $this->stats->byType($period),
            'reasons' => $this->stats->byReason($period),
            'hours' => $hours,
            'unanswered' => $this->stats->mostUnanswered($period),
            'callsEnabled' => $settings->callsEnabled(),
            'metrics' => [
                Metric::make('สายทั้งหมด', $now['calls'], $before['calls'], 'count', note: 'ได้คุย '.number_format($now['talked']).' สาย'),
                Metric::make('อัตรารับสาย', $now['answer_rate'] ?? 0.0, $before['answer_rate'], 'percent', note: $now['answer_rate'] === null ? 'ยังไม่มีสายที่รู้ผล' : 'ไม่ได้รับ '.number_format($now['unanswered']).' สาย'),
                Metric::make('นาทีที่คุยรวม', $now['minutes'], $before['minutes'], 'count'),
                Metric::make('คุยเฉลี่ยต่อสาย (วินาที)', $now['avg_seconds'] ?? 0, $before['avg_seconds'], 'count', note: $now['wait_seconds'] === null ? null : 'รอรับสายเฉลี่ย '.number_format($now['wait_seconds']).' วินาที'),
                Metric::make('ต่อไม่ติดหรือหลุด', $now['trouble'], $before['trouble'], 'count', false, $now['trouble_rate'] === null ? null : number_format($now['trouble_rate'], 1).'% ของสายที่จบแล้ว'),
            ],
            'insights' => $this->insights($now, $hours, $period),
        ]);
    }

    /**
     * GET /admin/calls/live — สายที่กำลังดัง/กำลังคุย (หน้าสถิติดึงซ้ำเอง)
     */
    public function live(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->stats->live()])->header('Cache-Control', 'no-store');
    }

    /**
     * GET /admin/calls/history — ประวัติสาย ค้นหา/กรอง/ส่งออก
     */
    public function history(Request $request): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $text = fn (string $key) => is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, 100) : null;
        $group = in_array($text('group'), CallStats::GROUPS, true) ? $text('group') : null;
        $filters = ['type' => $text('type'), 'q' => $text('q')];

        if ($request->query('export') === 'csv') {
            $query = $this->stats->history($period, $filters + ['group' => $group]);

            return Csv::download('call-history', $period,
                ['เลขที่สาย', 'เวลาโทร', 'ที่มา', 'เรื่อง', 'ผู้โทร', 'บทบาทผู้โทร', 'ผู้รับ', 'บทบาทผู้รับ', 'สถานะ', 'เหตุที่จบ', 'เวลาคุย (วินาที)'],
                (function () use ($query) {
                    foreach ($query->lazyByIdDesc(500)->chunk(500) as $chunk) {
                        foreach ($this->stats->rows($chunk->collect()) as $r) {
                            yield [$r['id'], $r['started_at'], $r['type_label'], $r['subject'], $r['caller'], $r['caller_role'], $r['callee'], $r['callee_role'], $r['status_text'], $r['reason'], $r['seconds']];
                        }
                    }
                })());
        }

        $calls = $this->stats->history($period, $filters + ['group' => $group])->latest('id')->paginate(30)->withQueryString();
        $counts = ['all' => $this->stats->history($period, $filters)->count()];
        foreach (CallStats::GROUPS as $key) {
            $counts[$key] = $this->stats->history($period, $filters + ['group' => $key])->count();
        }

        return view('admin.calls.history', [
            'pageTitle' => 'ประวัติการโทร',
            'period' => $period,
            'calls' => $calls,
            'rows' => $this->stats->rows($calls->getCollection()),
            'group' => $group,
            'counts' => $counts,
        ]);
    }

    /**
     * POST /admin/calls/{call}/end — แอดมินวางสายที่มีปัญหา (จดชื่อแอดมินไว้กับสาย)
     */
    public function end(Request $request, OrderCallService $calls, int $call): JsonResponse
    {
        try {
            $ended = $calls->endByAdmin($request->user(), $call);
        } catch (OrderChatException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'message' => $ended->end_reason === 'admin_ended' ? 'วางสายแล้ว' : 'สายนี้จบไปก่อนแล้ว',
            'data' => $this->stats->live(),
        ]);
    }

    /**
     * สิ่งที่ควรทำต่อ (กติกาตายตัว สายน้อยเกินไปไม่สรุป)
     *
     * @return array<int, array<string, string>>
     */
    private function insights(array $now, array $hours, Period $period): array
    {
        if ($now['settled'] < CallStats::MIN_CALLS) {
            return [];
        }

        $out = [];
        if ($now['answer_rate'] < CallStats::LOW_ANSWER) {
            $missed = array_column($hours, 'unanswered');
            $worst = (int) array_search(max($missed), $missed, true);
            $out[] = ['tone' => 'bad', 'icon' => 'fa-phone-slash', 'title' => 'มีคนรับสายแค่ '.number_format($now['answer_rate'], 1).'%',
                'why' => 'ไม่ได้รับ '.number_format($now['unanswered']).' สาย มากสุดช่วง '.sprintf('%02d:00', $worst).' น. ดูว่าร้านหรือไรเดอร์คนไหนพลาดสายบ่อยแล้วติดต่อไปช่วยแก้',
                'action' => 'ดูสายที่ไม่ได้รับ', 'href' => route('admin.calls.history', ['group' => 'unanswered'] + $period->query())];
        }
        if ($now['trouble_rate'] > CallStats::HIGH_TROUBLE) {
            $out[] = ['tone' => 'warn', 'icon' => 'fa-signal', 'title' => 'สายต่อไม่ติดหรือหลุด '.number_format($now['trouble_rate'], 1).'%',
                'why' => 'มี '.number_format($now['trouble']).' สายที่เสียงต่อไม่ติดหรือหลุดกลางคัน ตรวจตัวช่วยต่อสาย (รีเลย์) ว่ายังทำงานอยู่',
                'action' => 'ดูสถานะรีเลย์', 'href' => route('admin.order-chat.settings')];
        }

        return $out;
    }
}
