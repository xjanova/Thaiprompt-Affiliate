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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * หน้าแอดมิน "แบ่งค่า GP" (admin.pricing.gp-split)
 *
 * ตั้ง % ของ แพลตฟอร์ม / CEO / ฝ่ายบริหาร / ค่าบริหารสายงาน (รวม 100%),
 * ไอดี CEO, ไอดีฝ่ายบริหาร (แบ่งเท่ากัน), % ต่อชั้นของผังบริหารสายงาน (ไม่เกิน 20 ชั้น เป็นสัดส่วน ระบบหารด้วยผลรวม)
 * ทุกการแก้บันทึกประวัติผ่าน SettingAuditService
 *
 * (2026-12-18) เลือก CEO / ฝ่ายบริหารด้วยช่องค้นหา (searchUsers) แทนการพิมพ์ไอดีเอง
 * ฟอร์มยังส่ง ceo_user_id (ไอดีเดียวหรือว่าง) และ keymen_user_ids (ไอดีคั่นจุลภาค) ผ่าน hidden input เหมือนเดิม
 */
class GpSplitSettingsController extends Controller
{
    /**
     * คอลัมน์ users ที่ตัวเลือกผู้รับใช้ (ห้ามเพิ่มรหัสผ่าน/โทเคน)
     */
    private const PICKER_COLUMNS = ['id', 'name', 'email', 'phone', 'blocked_at'];

    /**
     * จำนวนผลค้นหาสูงสุดต่อครั้ง
     */
    private const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly GpSplitService $service,
        private readonly SettingAuditService $audit,
        private readonly ManagementTreeService $tree,
    ) {}

    /**
     * หน้าตั้งค่า + สรุปยอดที่แบ่งแล้ว + ยอดกระเป๋ากลาง
     */
    public function index(Request $request)
    {
        $config = $this->service->config();

        // ค่าเริ่มของตัวเลือก CEO / ฝ่ายบริหาร: เพิ่งบันทึกไม่ผ่าน → ใช้ค่าที่เลือกค้างไว้ (old input) ไม่งั้นใช้ค่าตั้งปัจจุบัน
        $ceoRaw = $request->old('ceo_user_id', $config['ceo_user_id']);
        $ceoId = is_numeric($ceoRaw) && (int) $ceoRaw > 0 ? (int) $ceoRaw : null;
        // ไม่ cast เป็น string — old input อาจเป็น array (ฟอร์มถูกแก้) normalizeUserIds รับได้ทั้งสองแบบ
        $keymenIds = GpSplitService::normalizeUserIds($request->old('keymen_user_ids', implode(', ', $config['keymen_user_ids'])));

        $pickerIds = array_values(array_unique(array_filter(array_merge([$ceoId], $keymenIds))));
        $rows = $pickerIds === [] ? [] : $this->pickerRows(User::whereIn('id', $pickerIds)->get(self::PICKER_COLUMNS));

        // ไอดีที่หาผู้ใช้ไม่เจอ (ลบไปแล้ว/พิมพ์ผิดในค่าเก่า) → ชิป "ไม่พบผู้ใช้" ให้แอดมินเอาออกเอง
        $toRow = fn (int $id): array => $rows[$id] ?? [
            'id' => $id,
            'name' => null,
            'email' => null,
            'phone' => null,
            'member_code' => null,
            'member_type' => null,
            'blocked' => false,
            'found' => false,
        ];
        $pickerInit = [
            'ceo' => $ceoId ? $toRow($ceoId) : null,
            'keymen' => array_map($toRow, $keymenIds),
        ];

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
            'pickerInit' => $pickerInit,
            'totals' => $totals,
            'centralBalance' => round((float) GpSplitService::centralWallet()->balance, 2),
            'recent' => GpSplitPayout::with(['order:id,order_number', 'user:id,name'])->latest('id')->paginate(30),
            'configErrors' => GpSplitService::validateConfig($config),
            'maxLevels' => GpSplitService::MAX_LEVELS,
            'pageTitle' => 'แบ่งค่า GP',
        ]);
    }

    /**
     * ค้นหาผู้ใช้สำหรับตัวเลือก CEO / ฝ่ายบริหาร (AJAX · admin.pricing.gp-split.users)
     *
     * GET /admin/pricing/gp-split/users?q=คำค้น
     * ค้นจาก ชื่อ / อีเมล / เบอร์โทร (LIKE), ไอดีผู้ใช้ (ตรงตัว), รหัสสมาชิก mlm_members.member_code (LIKE)
     * และรหัสแนะนำเก่า users.referral_code (ตรงตัว) · คำค้นสั้นกว่า 2 ตัวอักษร → รายการว่าง
     *
     * @return JsonResponse {success: true, data: [{id, name, email, phone, member_code, member_type, blocked}]}
     *                      สูงสุด 10 คน ไอดีตรงตัว/อีเมล/เบอร์/รหัสแนะนำตรงตัวขึ้นก่อน · ไม่คืนรหัสผ่าน/โทเคน
     */
    public function searchUsers(Request $request): JsonResponse
    {
        // q ต้องเป็นสตริงเท่านั้น (กัน ?q[]=x ทำให้ 500)
        $raw = $request->query('q');
        $q = is_string($raw) ? trim($raw) : '';
        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $q = mb_substr($q, 0, 100);

        // escape ตัวพิเศษของ LIKE เพื่อให้ % _ \ ที่แอดมินพิมพ์เป็นตัวอักษรธรรมดา
        $like = '%'.addcslashes($q, '%_\\').'%';
        $exactId = ctype_digit($q) && strlen($q) <= 18 ? (int) $q : 0;
        // เบอร์ที่พิมพ์มีขีด/เว้นวรรค (081-234-5678) → ค้นแบบตัวเลขล้วนด้วย
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $phoneDigits = strlen($digits) >= 3 && $digits !== $q ? '%'.$digits.'%' : null;

        $users = User::query()
            ->where(function ($w) use ($q, $like, $exactId, $phoneDigits) {
                $w->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('referral_code', $q)
                    ->orWhereIn('id', MlmMember::query()->select('user_id')->where('member_code', 'like', $like));
                if ($exactId > 0) {
                    $w->orWhere('id', $exactId);
                }
                if ($phoneDigits !== null) {
                    $w->orWhere('phone', 'like', $phoneDigits);
                }
            })
            // ตรงตัวขึ้นก่อน (ไอดี → อีเมล/เบอร์/รหัสแนะนำ) กันคนที่ตั้งใจหาโดนตัดทิ้งเพราะเกิน 10 แถว
            ->orderByRaw('CASE WHEN id = ? THEN 0 WHEN email = ? OR phone = ? OR referral_code = ? THEN 1 ELSE 2 END', [$exactId, $q, $q, $q])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get(self::PICKER_COLUMNS);

        return response()->json([
            'success' => true,
            'data' => array_values($this->pickerRows($users)),
        ]);
    }

    /**
     * แปลงผู้ใช้เป็นแถวของตัวเลือก [id => {id, name, email, phone, member_code, member_type, blocked}]
     * (เรียงตามลำดับที่ส่งเข้ามา) · รหัสสมาชิกใช้แถว mlm_members ล่าสุดของคนนั้น เหมือน User::mlmMember()
     *
     * @param  Collection<int, User>  $users  ผู้ใช้ที่ดึงด้วย PICKER_COLUMNS
     * @return array<int, array<string, mixed>>
     */
    private function pickerRows(Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $members = MlmMember::query()
            ->whereIn('user_id', $users->pluck('id')->all())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'user_id', 'member_code', 'member_type'])
            ->unique('user_id')
            ->keyBy('user_id');

        $rows = [];
        foreach ($users as $user) {
            $member = $members->get($user->id);
            $type = $member?->member_type;

            $rows[(int) $user->id] = [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'member_code' => $member?->member_code,
                'member_type' => in_array($type, MlmMember::TYPES, true) ? $type : null,
                'blocked' => $user->isSuspended(),
            ];
        }

        return $rows;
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
            // ผู้ใช้ที่ถูกลบรับเงินไม่ได้ (ตอนแบ่งใช้ User::find → ส่วน CEO ตกกระเป๋ากลางเงียบๆ) — กติกาเดียวกับคีย์แมนด้านล่าง
            'ceo_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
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
