<?php

namespace App\Http\Controllers\Chatbot;

use App\Http\Controllers\Concerns\SavesBotLineCredentials;
use App\Http\Controllers\Controller;
use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Chatbot Controller
 *
 * Frontend controller สำหรับหน้าจัดการบอท
 */
class ChatbotController extends Controller
{
    use SavesBotLineCredentials;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Dashboard - รายการบอททั้งหมด
     */
    public function index()
    {
        $user = Auth::user();

        $bots = AiBotProfile::where('owner_id', $user->id)
            ->with(['provider', 'model'])
            ->withCount(['activeRentals', 'conversations'])
            ->latest()
            ->paginate(12);

        $stats = [
            'total_bots' => AiBotProfile::where('owner_id', $user->id)->count(),
            'active_bots' => AiBotProfile::where('owner_id', $user->id)->where('is_active', true)->count(),
            'total_rentals' => $user->ownedBotRentals()->count(),
            'total_revenue' => $user->botOwnerEarnings()->sum('net_amount'),
        ];

        return view('chatbot.index', compact('bots', 'stats'));
    }

    /**
     * แสดงฟอร์มสร้างบอทใหม่
     */
    public function create()
    {
        return view('chatbot.create', $this->aiChoices());
    }

    /**
     * บันทึกบอทใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $attributes = $this->validatedBot($request);

        $bot = DB::transaction(function () use ($request, $attributes) {
            $bot = AiBotProfile::create($attributes + ['owner_id' => Auth::id(), 'is_active' => true]);
            $this->saveLineCredentials($request, $bot);

            return $bot;
        });

        return redirect()
            ->route('chatbot.show', $bot->id)
            ->with('success', 'สร้าง Bot สำเร็จ!');
    }

    /**
     * อัปเดตข้อมูลบอท
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        $user = Auth::user();
        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        $attributes = $this->validatedBot($request, $bot);

        DB::transaction(function () use ($request, $bot, $attributes) {
            $bot->update($attributes);
            $this->saveLineCredentials($request, $bot);
        });

        return redirect()
            ->route('chatbot.show', $bot->id)
            ->with('success', 'อัปเดต Bot สำเร็จ!');
    }

    /**
     * ลบบอท
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $user = Auth::user();
        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        // ลบบอท (soft delete)
        $bot->delete();

        return redirect()
            ->route('chatbot.index')
            ->with('success', 'ลบ Bot สำเร็จ!');
    }

    /**
     * แสดงรายละเอียดบอท
     */
    public function show($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)
            ->with(['provider', 'model', 'lineIntegration'])
            ->withCount(['activeRentals', 'conversations'])
            ->findOrFail($id);

        return view('chatbot.show', compact('bot'));
    }

    /**
     * แสดงฟอร์มแก้ไขบอท
     */
    public function edit($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)->with('lineIntegration')->findOrFail($id);

        return view('chatbot.edit', compact('bot') + $this->aiChoices($bot));
    }

    /**
     * หน้าจัดการ Keywords
     */
    public function keywords($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        return view('chatbot.keywords', compact('bot'));
    }

    /**
     * หน้าจัดการ Platform Integrations
     */
    public function integrations($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        $platforms = [
            'line' => ['name' => 'LINE Official Account', 'icon' => 'fab fa-line'],
            'facebook' => ['name' => 'Facebook Messenger', 'icon' => 'fab fa-facebook'],
            'instagram' => ['name' => 'Instagram DM', 'icon' => 'fab fa-instagram'],
            'telegram' => ['name' => 'Telegram', 'icon' => 'fab fa-telegram'],
            'discord' => ['name' => 'Discord', 'icon' => 'fab fa-discord'],
            'whatsapp' => ['name' => 'WhatsApp', 'icon' => 'fab fa-whatsapp'],
            'twitter' => ['name' => 'Twitter DM', 'icon' => 'fab fa-twitter'],
            'slack' => ['name' => 'Slack', 'icon' => 'fab fa-slack'],
            'web_widget' => ['name' => 'Web Widget', 'icon' => 'fas fa-globe'],
        ];

        return view('chatbot.integrations', compact('bot', 'platforms'));
    }

    /**
     * หน้าจัดการ Auto Content
     */
    public function autoContent($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        return view('chatbot.auto-content', compact('bot'));
    }

    /**
     * หน้า Analytics: ตัวเลขนับเฉพาะช่วงที่เลือก (?days=7|30|90 ค่าอื่นใช้ 30) ยกเว้น Keywords ยอดนิยมที่เป็นยอดสะสม
     */
    public function analytics(Request $request, $id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)->findOrFail($id);

        $periods = [7, 30, 90];
        $days = in_array($request->integer('days'), $periods, true) ? $request->integer('days') : 30;
        // นับเป็นวันเต็มรวมวันนี้ ยอดรวมกับกราฟจึงใช้ช่วงเดียวกัน และแท่งแรกไม่ใช่ข้อมูลครึ่งวัน
        $since = today()->subDays($days - 1);
        $usage = $bot->usageLogs()->where('created_at', '>=', $since);

        $stats = [
            // บทสนทนาเดียวคุยต่อกันได้หลายเดือน จึงนับอันที่มีข้อความในช่วงนี้ ไม่ใช่อันที่เริ่มในช่วงนี้
            'total_conversations' => $bot->conversations()->whereHas('messages', fn ($query) => $query->where('created_at', '>=', $since))->count(),
            'total_messages' => $bot->messages()->where('ai_messages.created_at', '>=', $since)->count(),
            'total_tokens' => $usage->sum('total_tokens'),
            'total_cost' => $usage->sum('cost'),
            'avg_response_time' => $usage->avg('response_time_ms'),
            'success_rate' => ($total = $usage->count())
                ? $usage->clone()->where('status', 'success')->count() / $total * 100
                : null,
        ];

        // created_at บันทึกตามเวลาของแอป (Asia/Bangkok) DATE() จึงตัดวันตรงกับ $since
        $conversations = $bot->messages()->where('ai_messages.created_at', '>=', $since)
            ->selectRaw('DATE(ai_messages.created_at) AS day, COUNT(DISTINCT ai_messages.conversation_id) AS total')
            ->groupBy('day')->pluck('total', 'day');
        $tokens = $usage->clone()->selectRaw('DATE(created_at) AS day, SUM(total_tokens) AS total')
            ->groupBy('day')->pluck('total', 'day');

        // ไล่ทีละวัน วันที่ไม่มีข้อมูลต้องเป็น 0 ไม่ใช่หายไปจากกราฟ
        $daily = collect(range(0, $days - 1))->map(function (int $offset) use ($since, $conversations, $tokens) {
            $day = $since->copy()->addDays($offset);

            return [
                'date' => $day->toDateString(),
                'label' => $day->locale('th')->translatedFormat('j M'),
                'conversations' => (int) $conversations->get($day->toDateString(), 0),
                'tokens' => (int) $tokens->get($day->toDateString(), 0),
            ];
        });

        // usage_count เป็นยอดสะสมตั้งแต่สร้าง แยกตามช่วงเวลาไม่ได้
        $topKeywords = $bot->keywordResponses()->where('usage_count', '>', 0)
            ->orderByDesc('usage_count')->orderBy('id')->limit(5)->get();

        return view('chatbot.analytics', compact('bot', 'stats', 'periods', 'days', 'daily', 'topKeywords'));
    }

    /**
     * หน้าทดสอบบอท
     */
    public function playground($id)
    {
        $user = Auth::user();

        $bot = AiBotProfile::where('owner_id', $user->id)
            ->with(['provider', 'model'])
            ->findOrFail($id);

        return view('chatbot.playground', compact('bot'));
    }

    /**
     * ผู้ให้บริการ AI และโมเดลที่เลือกได้ในฟอร์ม
     *
     * ตัวที่บอทใช้อยู่ยังแสดงแม้ถูกปิดไปแล้ว ไม่อย่างนั้นแก้ช่องอื่นแล้วบันทึกไม่ได้
     */
    private function aiChoices(?AiBotProfile $bot = null): array
    {
        $models = AiModel::where('is_active', true)
            ->when($bot, fn ($query) => $query->orWhere('id', $bot->model_id))
            ->orderBy('display_name')
            ->get();

        $providers = AiProvider::whereIn('id', $models->pluck('provider_id'))
            ->where(fn ($query) => $query->where('is_active', true)
                ->when($bot, fn ($query) => $query->orWhere('id', $bot->provider_id)))
            ->orderBy('display_name')
            ->get();

        // ส่งให้หน้าเว็บเฉพาะที่ใช้แสดง
        $modelOptions = $models->map(fn (AiModel $model) => [
            'id' => (string) $model->id,
            'provider' => (string) $model->provider_id,
            'label' => $model->display_name.($model->is_active ? '' : ' (ปิดใช้งาน)'),
        ])->values()->all();

        return compact('providers', 'modelOptions');
    }

    /**
     * ตรวจฟอร์มบอท แล้วคืนค่าที่พร้อมบันทึกลง ai_bot_profiles
     *
     * ตอนแก้ไข ช่องที่ฟอร์มไม่ได้ส่งมาใช้ค่าเดิมของบอท ไม่รีเซ็ตเป็นค่าเริ่มต้น
     */
    private function validatedBot(Request $request, ?AiBotProfile $bot = null): array
    {
        // บอทที่สร้างผ่าน API หรือหน้าแอดมินมีชื่อภาษาไทย/เว้นวรรคได้ ถ้าไม่ได้เปลี่ยนชื่อก็ต้องบันทึกได้
        $keepsName = $bot && $request->input('name') === trim($bot->name);

        $validated = $request->validate([
            'name' => $keepsName ? 'required|string|max:255' : 'required|string|max:100|regex:/^[a-z0-9\-_]+$/i',
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'provider_id' => 'bail|required|integer|exists:ai_providers,id',
            'model_id' => [
                'bail', 'required', 'integer',
                Rule::exists('ai_models', 'id')->where('provider_id', $request->integer('provider_id')),
            ],
            'system_prompt' => 'nullable|string|max:20000',
            'temperature' => 'nullable|numeric|min:0|max:2',
            // บอทที่ตั้งไว้นอกช่วง 100-8000 (API/แอดมินตั้งได้กว้างกว่า) ต้องแก้ช่องอื่นแล้วบันทึกได้
            'max_tokens' => 'nullable|integer|min:'.min(100, $bot?->max_tokens ?? 100).'|max:'.max(8000, $bot?->max_tokens ?? 8000),
            'top_p' => 'nullable|numeric|min:0|max:1',
            'frequency_penalty' => 'nullable|numeric|min:-2|max:2',
            'presence_penalty' => 'nullable|numeric|min:-2|max:2',
            'is_public' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'enable_knowledge_base' => 'nullable|boolean',
            ...$this->lineCredentialRules($request, $bot),
        ], [
            'name.regex' => 'ชื่อภายในใช้ได้เฉพาะตัวอักษรภาษาอังกฤษ ตัวเลข ขีดกลาง (-) และขีดล่าง (_) ห้ามเว้นวรรค',
            'provider_id.required' => 'กรุณาเลือกผู้ให้บริการ AI',
            'model_id.required' => 'กรุณาเลือกโมเดล AI',
            'model_id.exists' => 'โมเดลที่เลือกไม่ใช่ของผู้ให้บริการ AI นี้ กรุณาเลือกโมเดลใหม่',
            ...$this->lineCredentialMessages(),
        ], [
            'name' => 'ชื่อภายใน',
            'display_name' => 'ชื่อแสดง',
            'description' => 'คำอธิบาย',
            'provider_id' => 'ผู้ให้บริการ AI',
            'model_id' => 'โมเดล AI',
            'system_prompt' => 'คำสั่งประจำตัวบอท',
            'temperature' => 'ความสร้างสรรค์',
            'max_tokens' => 'ความยาวคำตอบสูงสุด',
            'top_p' => 'Top P',
            'frequency_penalty' => 'Frequency Penalty',
            'presence_penalty' => 'Presence Penalty',
            'line_oa_channel_id' => 'LINE Channel ID',
            'line_oa_channel_secret' => 'LINE Channel Secret',
            'line_oa_access_token' => 'LINE Channel Access Token',
        ]);

        $attributes = [
            'name' => $keepsName ? $bot->name : $validated['name'],
            'display_name' => $validated['display_name'],
            'provider_id' => $validated['provider_id'],
            'model_id' => $validated['model_id'],
        ];

        // สองช่องนี้ลบให้ว่างได้ จึงดูว่าฟอร์มส่งมาหรือไม่ ไม่ใช่ดูว่าว่างหรือไม่
        foreach (['description' => null, 'system_prompt' => 'You are a helpful AI assistant.'] as $field => $default) {
            $attributes[$field] = $request->has($field) || ! $bot ? $validated[$field] ?? $default : $bot->{$field};
        }

        foreach (['temperature' => 0.7, 'max_tokens' => 2000, 'top_p' => 1, 'frequency_penalty' => 0, 'presence_penalty' => 0] as $field => $default) {
            $attributes[$field] = $validated[$field] ?? $bot?->{$field} ?? $default;
        }

        foreach (['is_public', 'enable_knowledge_base', ...($bot ? ['is_active'] : [])] as $field) {
            $attributes[$field] = $request->has($field) ? $request->boolean($field) : (bool) $bot?->{$field};
        }

        return $attributes;
    }
}
