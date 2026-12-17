<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use App\Services\ManagementTreeService;
use App\Services\SettingAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * หน้าแอดมิน "แบ่งค่า GP" (admin.pricing.gp-split)
 *
 * ตั้ง % ของ แพลตฟอร์ม / CEO / ฝ่ายบริหาร / ค่าบริหารสายงาน (รวม 100%),
 * ไอดี CEO, ไอดีฝ่ายบริหาร (แบ่งเท่ากัน), % ต่อชั้นของผังบริหารสายงาน (ไม่เกิน 20 ชั้น เป็นสัดส่วน ระบบหารด้วยผลรวม)
 * ทุกการแก้บันทึกประวัติผ่าน SettingAuditService
 */
class GpSplitSettingsController extends Controller
{
    public function __construct(
        private readonly GpSplitService $service,
        private readonly SettingAuditService $audit,
        private readonly ManagementTreeService $tree,
    ) {}

    /**
     * หน้าตั้งค่า + สรุปยอดที่แบ่งแล้ว + ยอดกระเป๋ากลาง
     */
    public function index()
    {
        $config = $this->service->config();

        $userIds = array_values(array_unique(array_filter(array_merge([$config['ceo_user_id']], $config['keymen_user_ids']))));
        $users = User::whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        $totals = GpSplitPayout::query()
            ->where('status', '!=', GpSplitPayout::STATUS_REVERSED)
            ->select('role', DB::raw('SUM(amount) as total'), DB::raw('COUNT(DISTINCT order_id) as orders'))
            ->groupBy('role')
            ->get()
            ->keyBy('role');

        // รากกลางผังผู้บริหาร (สมาชิกใหม่/อัปเกรดที่หานักธุรกิจด้านบนไม่เจอ ต่อใต้คนนี้)
        $rootId = $this->tree->rootMemberId();
        $rootMember = $rootId ? MlmMember::with('user:id,name')->find($rootId) : null;

        return view('admin.pricing.gp-split', [
            'config' => $config,
            'rootMember' => $rootMember,
            'users' => $users,
            'totals' => $totals,
            'centralBalance' => round((float) GpSplitService::centralWallet()->balance, 2),
            'recent' => GpSplitPayout::with(['order:id,order_number', 'user:id,name'])->latest('id')->paginate(30),
            'configErrors' => GpSplitService::validateConfig($config),
            'maxLevels' => GpSplitService::MAX_LEVELS,
            'pageTitle' => 'แบ่งค่า GP',
        ]);
    }

    /**
     * บันทึกค่าตั้ง
     */
    public function update(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'enabled' => ['nullable', 'boolean'],
            'platform_percent' => ['required', 'numeric', 'between:0,100'],
            'ceo_percent' => ['required', 'numeric', 'between:0,100'],
            'keymen_percent' => ['required', 'numeric', 'between:0,100'],
            'management_percent' => ['required', 'numeric', 'between:0,100'],
            'ceo_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'keymen_user_ids' => ['nullable', 'string', 'max:2000'],
            'levels' => ['nullable', 'array', 'max:'.GpSplitService::MAX_LEVELS],
            'levels.*' => ['nullable', 'numeric', 'between:0,100'],
            'management_root_code' => ['nullable', 'string', 'max:64'],
        ], [
            '*.required' => 'กรุณากรอก % ให้ครบทุกส่วน',
            '*.numeric' => 'ต้องเป็นตัวเลข',
            '*.between' => '% ต้องอยู่ระหว่าง 0 ถึง 100',
            'ceo_user_id.exists' => 'ไม่พบผู้ใช้ไอดีนี้ (CEO)',
            'ceo_user_id.integer' => 'ไอดี CEO ต้องเป็นตัวเลข',
            'levels.max' => 'ผังบริหารสายงานตั้งได้ไม่เกิน '.GpSplitService::MAX_LEVELS.' ชั้น',
            'levels.*.between' => '% ต่อชั้นต้องอยู่ระหว่าง 0 ถึง 100',
            'management_root_code.max' => 'รหัสสมาชิกรากกลางยาวเกินไป',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $keymen = GpSplitService::normalizeUserIds((string) $request->input('keymen_user_ids', ''));
        $found = $keymen === [] ? [] : User::whereIn('id', $keymen)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($keymen, $found));
        if ($missing !== []) {
            return back()->withErrors(['keymen_user_ids' => 'ไม่พบผู้ใช้ไอดี '.implode(', ', $missing)])->withInput();
        }

        // ตารางชั้น: ตัดชั้นท้ายที่เป็น 0/ว่างออก (ชั้นกลางที่เป็น 0 = ข้ามชั้นนั้น เงินเข้ากระเป๋ากลาง)
        $levels = [];
        foreach (array_values((array) $request->input('levels', [])) as $i => $pct) {
            $levels[] = ['level' => $i + 1, 'percentage' => is_numeric($pct) ? round((float) $pct, 4) : 0.0];
        }
        while ($levels !== [] && end($levels)['percentage'] <= 0) {
            array_pop($levels);
        }

        // รากกลางผังผู้บริหาร: รหัสสมาชิก (member_code / รหัสเก่า) · ว่าง = ไม่ตั้ง (หาไม่เจอ = บนสุดของผัง)
        $rootCode = trim((string) $request->input('management_root_code', ''));
        $rootMember = null;
        if ($rootCode !== '') {
            $rootMember = $this->tree->memberFromCode($rootCode);
            if (! $rootMember) {
                return back()->withErrors(['management_root_code' => 'ไม่พบสมาชิกรหัส '.$rootCode])->withInput();
            }
            if ($rootMember->status === 'suspended') {
                return back()->withErrors(['management_root_code' => 'สมาชิกรหัสนี้ถูกระงับ ตั้งเป็นรากกลางไม่ได้'])->withInput();
            }
        }

        $new = [
            'enabled' => $request->boolean('enabled'),
            'platform_percent' => round((float) $request->input('platform_percent'), 4),
            'ceo_percent' => round((float) $request->input('ceo_percent'), 4),
            'ceo_user_id' => $request->filled('ceo_user_id') ? (int) $request->input('ceo_user_id') : null,
            'keymen_percent' => round((float) $request->input('keymen_percent'), 4),
            'keymen_user_ids' => $keymen,
            'management_percent' => round((float) $request->input('management_percent'), 4),
            'management_levels' => GpSplitService::normalizeLevels($levels),
        ];

        $errors = GpSplitService::validateConfig($new);
        if ($errors !== []) {
            return back()->withErrors(['split' => $errors[0]])->withInput();
        }

        $current = $this->service->config();
        $current['management_root_member_id'] = $this->tree->rootMemberId();
        $new['management_root_member_id'] = $rootMember ? (int) $rootMember->id : null;
        $specs = [
            'enabled' => [GpSplitService::KEY_ENABLED, 'boolean', 'เปิดการแบ่งค่า GP'],
            'platform_percent' => [GpSplitService::KEY_PLATFORM_PERCENT, 'float', 'ส่วนแบ่ง GP แพลตฟอร์ม'],
            'ceo_percent' => [GpSplitService::KEY_CEO_PERCENT, 'float', 'ส่วนแบ่ง GP CEO'],
            'ceo_user_id' => [GpSplitService::KEY_CEO_USER_ID, 'integer', 'ไอดี CEO'],
            'keymen_percent' => [GpSplitService::KEY_KEYMEN_PERCENT, 'float', 'ส่วนแบ่ง GP ฝ่ายบริหาร'],
            'keymen_user_ids' => [GpSplitService::KEY_KEYMEN_USER_IDS, 'json', 'ไอดีฝ่ายบริหาร'],
            'management_percent' => [GpSplitService::KEY_MANAGEMENT_PERCENT, 'float', 'ส่วนแบ่ง GP ค่าบริหารสายงาน'],
            'management_levels' => [GpSplitService::KEY_MANAGEMENT_LEVELS, 'json', '% ต่อชั้นผังบริหารสายงาน'],
            'management_root_member_id' => [ManagementTreeService::KEY_ROOT_MEMBER_ID, 'integer', 'รากกลางผังผู้บริหาร'],
        ];

        $changed = 0;
        try {
            DB::transaction(function () use ($specs, $new, $current, $request, $rootMember, &$changed) {
                // รากกลางต้องเป็นนักธุรกิจ — ยังเป็นผู้บริโภค → ตั้งเป็นนักธุรกิจบนสุดของผัง (ไม่มีแม่) ให้เลย
                if ($rootMember && ! $rootMember->isBusiness()) {
                    $this->tree->setType($rootMember, MlmMember::TYPE_BUSINESS, null, true);
                }

                foreach ($specs as $field => [$key, $type, $label]) {
                    if ($new[$field] == $current[$field]) {
                        continue;
                    }

                    $stored = match ($type) {
                        'boolean' => $new[$field] ? '1' : '0',
                        'json' => json_encode($new[$field]),
                        'integer' => $new[$field] === null ? '' : (string) $new[$field],
                        default => (string) $new[$field],
                    };
                    $setting = Setting::set($key, $stored, $type === 'integer' ? 'string' : $type, 'gp_split');
                    $this->audit->record(
                        $request->user(),
                        $setting,
                        is_array($current[$field]) ? json_encode($current[$field]) : $current[$field],
                        is_array($new[$field]) ? json_encode($new[$field]) : $new[$field],
                        $label,
                        $request->ip()
                    );
                    $changed++;
                }
            });
        } catch (\Throwable $e) {
            Log::error('GpSplitSettings: save failed', ['admin_id' => $request->user()?->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'บันทึกค่าตั้งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return redirect()->route('admin.pricing.gp-split')
            ->with('success', $changed === 0 ? 'ไม่มีค่าที่เปลี่ยนแปลง' : "บันทึกการแบ่งค่า GP แล้ว ({$changed} รายการ)");
    }
}
