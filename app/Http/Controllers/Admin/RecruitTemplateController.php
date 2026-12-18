<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RecruitCustomization;
use App\Models\RecruitTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin Controller สำหรับจัดการ Recruit Templates
 *
 * แอดมินสามารถ:
 * - สร้าง/แก้ไข/ลบ เทมเพลตหน้า Recruit
 * - กำหนดเทมเพลต default
 * - จัดการข้อมูลพื้นฐาน: คู่มือ, ขั้นตอน, ประโยชน์
 *
 * (2026-12-18) หน้าย้ายมาธีม V4 · ข้อความผิดพลาดไม่ส่ง $e->getMessage() ดิบให้หน้าจออีก
 * (error ฐานข้อมูลมี SQL/ชื่อตาราง) → บันทึก log แล้วแสดงข้อความไทยกลาง
 */
class RecruitTemplateController extends Controller
{
    /**
     * ข้อความผิดพลาดกลางที่แสดงให้แอดมิน (รายละเอียดจริงอยู่ใน log)
     */
    private const ERROR_MESSAGE = 'เกิดข้อผิดพลาด บันทึกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';

    /**
     * แสดงรายการเทมเพลตทั้งหมด
     *
     * สถิติด้านบนนับทั้งตาราง ไม่ใช่เฉพาะหน้าปัจจุบัน
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $templates = RecruitTemplate::withCount('customizations')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total' => RecruitTemplate::count(),
            'active' => RecruitTemplate::where('is_active', true)->count(),
            // แม่ทีมที่ผูกกับแม่แบบที่ยังไม่ถูกลบ
            'leaders' => RecruitCustomization::whereHas('template')->count(),
            'default' => RecruitTemplate::where('is_default', true)->value('title'),
        ];

        return view('admin.recruit-templates.index', [
            'templates' => $templates,
            'stats' => $stats,
            'pageTitle' => 'จัดการเทมเพลตหน้า Recruit',
        ]);
    }

    /**
     * แสดงฟอร์มสร้างเทมเพลตใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('admin.recruit-templates.create', [
            'pageTitle' => 'สร้างเทมเพลตใหม่',
        ]);
    }

    /**
     * บันทึกเทมเพลตใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $this->dropBlankListItems($request);

        // Validate ข้อมูล
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'welcome_message' => 'required|string',
            'pitch_message' => 'nullable|string',
            'benefits' => 'nullable|array',
            'benefits.*' => 'string',
            'instructions' => 'nullable|array',
            'instructions.*' => 'string',
            'required_steps' => 'nullable|array',
            'required_steps.*' => 'string',
            'features' => 'nullable|array',
            'features.*' => 'string',
            'require_line_friend' => 'boolean',
            'show_team_leader_info' => 'boolean',
            'show_statistics' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ]);

        DB::beginTransaction();
        try {
            // ถ้าเป็น default ต้องยกเลิก default อื่นๆ ก่อน
            if ($validated['is_default'] ?? false) {
                RecruitTemplate::where('is_default', true)
                    ->update(['is_default' => false]);
            }

            // สร้างเทมเพลต
            $template = RecruitTemplate::create($validated);

            DB::commit();

            return redirect()
                ->route('admin.recruit-templates.index')
                ->with('success', 'สร้างเทมเพลตสำเร็จ');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to create recruit template', [
                'error' => $e->getMessage(),
                'data' => $validated,
            ]);

            return back()
                ->withInput()
                ->with('error', self::ERROR_MESSAGE);
        }
    }

    /**
     * แสดงรายละเอียดเทมเพลต
     *
     * @return \Illuminate\View\View
     */
    public function show(RecruitTemplate $recruitTemplate)
    {
        $recruitTemplate->loadCount('customizations');

        return view('admin.recruit-templates.show', [
            'template' => $recruitTemplate,
            'pageTitle' => 'รายละเอียดเทมเพลต: '.$recruitTemplate->title,
        ]);
    }

    /**
     * แสดงฟอร์มแก้ไขเทมเพลต
     *
     * @return \Illuminate\View\View
     */
    public function edit(RecruitTemplate $recruitTemplate)
    {
        return view('admin.recruit-templates.edit', [
            'template' => $recruitTemplate,
            'pageTitle' => 'แก้ไขเทมเพลต: '.$recruitTemplate->title,
        ]);
    }

    /**
     * อัพเดทเทมเพลต
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, RecruitTemplate $recruitTemplate)
    {
        $this->dropBlankListItems($request);

        // Validate ข้อมูล
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'welcome_message' => 'required|string',
            'pitch_message' => 'nullable|string',
            'benefits' => 'nullable|array',
            'benefits.*' => 'string',
            'instructions' => 'nullable|array',
            'instructions.*' => 'string',
            'required_steps' => 'nullable|array',
            'required_steps.*' => 'string',
            'features' => 'nullable|array',
            'features.*' => 'string',
            'require_line_friend' => 'boolean',
            'show_team_leader_info' => 'boolean',
            'show_statistics' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ]);

        DB::beginTransaction();
        try {
            // ถ้าเป็น default ต้องยกเลิก default อื่นๆ ก่อน
            if ($validated['is_default'] ?? false) {
                RecruitTemplate::where('is_default', true)
                    ->where('id', '!=', $recruitTemplate->id)
                    ->update(['is_default' => false]);
            }

            // อัพเดทเทมเพลต
            $recruitTemplate->update($validated);

            DB::commit();

            return redirect()
                ->route('admin.recruit-templates.show', $recruitTemplate)
                ->with('success', 'อัพเดทเทมเพลตสำเร็จ');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to update recruit template', [
                'template_id' => $recruitTemplate->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withInput()
                ->with('error', self::ERROR_MESSAGE);
        }
    }

    /**
     * ลบเทมเพลต (Soft Delete)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(RecruitTemplate $recruitTemplate)
    {
        try {
            // ตรวจสอบว่าเป็น default หรือไม่
            if ($recruitTemplate->is_default) {
                return back()->with('error', 'ไม่สามารถลบเทมเพลต default ได้ กรุณาตั้งค่าเทมเพลตอื่นเป็น default ก่อน');
            }

            // ตรวจสอบว่ามีการใช้งานหรือไม่
            $usageCount = $recruitTemplate->customizations()->count();
            if ($usageCount > 0) {
                return back()->with('error', "ไม่สามารถลบได้ เนื่องจากมีแม่ทีม {$usageCount} คนที่ใช้เทมเพลตนี้อยู่");
            }

            // ลบเทมเพลต (Soft Delete)
            $recruitTemplate->delete();

            return redirect()
                ->route('admin.recruit-templates.index')
                ->with('success', 'ลบเทมเพลตสำเร็จ');

        } catch (\Exception $e) {
            \Log::error('Failed to delete recruit template', [
                'template_id' => $recruitTemplate->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'ลบเทมเพลตไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * ตั้งค่าเป็นเทมเพลต default
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function setDefault(RecruitTemplate $recruitTemplate)
    {
        try {
            $recruitTemplate->setAsDefault();

            return back()->with('success', 'ตั้งค่าเป็นเทมเพลต default สำเร็จ');

        } catch (\Exception $e) {
            \Log::error('Failed to set default recruit template', [
                'template_id' => $recruitTemplate->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', self::ERROR_MESSAGE);
        }
    }

    /**
     * Toggle สถานะ active/inactive
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function toggleActive(RecruitTemplate $recruitTemplate)
    {
        try {
            $recruitTemplate->is_active = ! $recruitTemplate->is_active;
            $recruitTemplate->save();

            $status = $recruitTemplate->is_active ? 'เปิด' : 'ปิด';

            return back()->with('success', "{$status}ใช้งานเทมเพลตสำเร็จ");

        } catch (\Exception $e) {
            \Log::error('Failed to toggle recruit template', [
                'template_id' => $recruitTemplate->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', self::ERROR_MESSAGE);
        }
    }

    /**
     * ดูตัวอย่างเทมเพลต
     *
     * @return \Illuminate\View\View
     */
    public function preview(RecruitTemplate $recruitTemplate)
    {
        // จำลองข้อมูล User สำหรับ preview
        $mockUser = new \stdClass;
        $mockUser->id = 0;
        $mockUser->name = 'สมชาย ใจดี';
        $mockUser->email = 'demo@example.com';
        $mockUser->profile_picture_url = 'https://ui-avatars.com/api/?name=S&background=667eea&color=fff&size=200';

        // จำลองข้อมูล MLM Member
        $mockMlmMember = new \stdClass;
        $mockMlmMember->id = 0;
        $mockMlmMember->member_code = 'DEMO001';
        $mockMlmMember->user_id = 0;
        $mockMlmMember->user = $mockUser;

        // จำลองข้อมูล Customization
        $mockCustomization = new \stdClass;
        $mockCustomization->id = 0;
        $mockCustomization->user_id = 0;
        $mockCustomization->template_id = $recruitTemplate->id;
        $mockCustomization->custom_name = 'สมชาย ใจดี';
        $mockCustomization->custom_phone = '081-234-5678';
        $mockCustomization->custom_address = 'กรุงเทพมหานคร ประเทศไทย';
        $mockCustomization->custom_pitch = 'ร่วมทีมกับผม สร้างรายได้แบบไม่จำกัด เริ่มต้นง่าย ไม่มีความเสี่ยง!';
        $mockCustomization->custom_image = 'https://ui-avatars.com/api/?name=S&background=667eea&color=fff&size=200';
        $mockCustomization->is_active = true;
        $mockCustomization->total_views = 1234;
        $mockCustomization->total_leads = 89;
        $mockCustomization->total_conversions = 45;
        $mockCustomization->conversion_rate = 3.65;
        $mockCustomization->template = $recruitTemplate;

        // เพิ่ม mock methods ที่ view ต้องการ
        $mockCustomization->getDisplayName = function () use ($mockCustomization, $mockUser) {
            return $mockCustomization->custom_name ?: $mockUser->name;
        };
        $mockCustomization->getDisplayImage = function () use ($mockCustomization, $mockUser) {
            return $mockCustomization->custom_image ?: $mockUser->profile_picture_url;
        };

        // แปลง stdClass เป็น object ที่เรียก method ได้
        $customizationWrapper = new class($mockCustomization)
        {
            private $data;

            public function __construct($data)
            {
                $this->data = $data;
            }

            public function __get($name)
            {
                return $this->data->$name ?? null;
            }

            public function __isset($name)
            {
                return isset($this->data->$name);
            }

            public function getDisplayName()
            {
                $callable = $this->data->getDisplayName;

                return $callable();
            }

            public function getDisplayImage()
            {
                $callable = $this->data->getDisplayImage;

                return $callable();
            }
        };

        // จำลอง LINE Settings (ไม่มีก็ไม่เป็นไร)
        $mockLineSettings = null;

        // URL สำหรับสมัคร (demo)
        $registerUrl = route('register').'?ref=DEMO001';

        // จำลอง Lead Lock (null เพราะไม่มี tracking ใน preview)
        $leadLock = null;

        return view('recruit.show', [
            'teamLeader' => $mockUser,
            'mlmMember' => $mockMlmMember,
            'customization' => $customizationWrapper,
            'template' => $recruitTemplate,
            'leadLock' => $leadLock,
            'lineSettings' => $mockLineSettings,
            'registerUrl' => $registerUrl,
            'isPreview' => true, // Flag เพื่อปิด tracking
        ]);
    }

    /**
     * ตัดข้อที่ว่างออกจากรายการ (ประโยชน์ / ขั้นตอน / ฟีเจอร์) ก่อน validate
     *
     * ฟอร์มกรองข้อว่างให้แล้ว แต่กันไว้อีกชั้น — ข้อว่าง ('' → null จาก middleware) เคยทำให้
     * validate "benefits.*" ไม่ผ่านทั้งฟอร์ม ทั้งที่แอดมินแค่เว้นแถวไว้
     */
    private function dropBlankListItems(Request $request): void
    {
        foreach (['benefits', 'instructions', 'required_steps', 'features'] as $key) {
            $items = $request->input($key);
            if (is_array($items)) {
                $request->merge([
                    $key => array_values(array_filter($items, fn ($v) => is_string($v) && trim($v) !== '')),
                ]);
            }
        }
    }
}
