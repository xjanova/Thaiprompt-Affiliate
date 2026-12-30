<?php

namespace App\Http\Controllers;

use App\Models\EveMemberMemory;
use App\Models\EveProductWish;
use App\Models\Product;
use App\Services\Classroom\ExamIntegrity;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveAdminBrain;
use App\Services\Eve\EveAppMode;
use App\Services\Eve\EveBusinessUpgrade;
use App\Services\Eve\EveClassroomGuide;
use App\Services\Eve\EveConfig;
use App\Services\Eve\EveCustomerPrompt;
use App\Services\Eve\EveIntent;
use App\Services\Eve\EveIntentResolver;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EveMemberBrain;
use App\Services\Eve\EvePageContext;
use App\Services\Eve\EvePhotoReader;
use App\Services\Eve\EveProductHelper;
use App\Services\Eve\EveReplyButtons;
use App\Services\Eve\EveSlipCheck;
use App\Services\Eve\EveStepGuide;
use App\Services\Eve\EveTicketHandoff;
use App\Services\Eve\EveTourCatalog;
use App\Services\Eve\EveTrainingRule;
use App\Services\Eve\EveZoneGuide;
use App\Services\Eve\PersonaIdentityResolver;
use App\Services\Fortune\FortuneVoiceTranscribeService;
use App\Services\FortuneAIService;
use App\Services\Tts\GttsProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * น้อง Eve — ผู้ช่วย AI หน้าเว็บ (ฝั่งลูกค้า/หน้าร้าน)
 *
 * คุยกับลูกค้าด้วย AI Pool เดียวกับระบบทำนาย (FortuneAIService::chatWithCustomSystemPrompt)
 * ใช้ pattern เดียวกับ Eve ฝั่งแอดมิน (Api\Admin\EveController) — provider override + keyless fallback
 *
 * Phase 2: คุยทั่วไป + แนะนำ/ช่วยหาสินค้าเชิงสนทนา
 * Phase 3 (ถัดไป): ต่อ tool ค้นหาสินค้าจริง (local catalog → affiliate API)
 *
 * 🔒 ความปลอดภัย: Eve ห้ามเปิดเผยข้อมูลอ่อนไหว (รหัส/คีย์/ข้อมูลส่วนตัวคนอื่น/การเงินภายใน)
 *    — บังคับใน system prompt + controller นี้ไม่ query ข้อมูลอ่อนไหวใดๆ
 */
class EveAssistantController extends Controller
{
    /** จำนวนเทิร์นสูงสุดที่ "replay เข้า prompt" ต่อ 1 คำขอ (นับรวมทั้งลูกค้าและ Eve) */
    private const TRANSCRIPT_MAX_TURNS = 12;

    /** จำนวนเทิร์นสูงสุดที่ "เก็บลงตาราง" — มากกว่าที่ replay เพื่อให้ตัวย่อมีของให้สรุป */
    private const STORE_MAX_TURNS = 40;

    /** เรื่องใหม่ที่อ่านออกชัดแล้ว ใช้ประวัติแค่นี้พอ (คำถามต่อเนื่อง/คุยทั่วไปยังได้เต็ม TRANSCRIPT_MAX_TURNS) */
    private const TRANSCRIPT_SHORT_TURNS = 4;

    /** คำตอบเก่าของ Eve ยาว แต่ใช้แค่เตือนว่าเคยคุยอะไร → ตัดให้สั้น (คำตอบล่าสุดยังส่งเต็ม) */
    private const REPLAY_OLD_REPLY_CHARS = 160;

    /** ผู้เยี่ยมชม: คำถามก่อนหน้าที่ส่งเป็นบริบทของคำถามต่อเนื่อง */
    private const GUEST_CONTEXT_TURNS = 3;

    /** ขั้นตอนบนหน้าจอที่ส่งให้โมเดลต่อหนึ่งคำถาม (หน้าเดียว เฉพาะขั้นที่ตรง) */
    private const STEPS_MAX_CHARS = 700;

    /** เพดานรวมของเนื้อหาสอนทั้งหมด (ขั้นตอนบนหน้าจอ + บทในห้องเรียน) — คลังโตแค่ไหน prompt ก็ไม่บวม */
    private const TEACHING_MAX_CHARS = 1200;

    /** ความยาวสูงสุดต่อ 1 เทิร์นที่เก็บ (กันข้อมูลบวม) */
    private const TRANSCRIPT_MAX_CHARS = 600;

    /**
     * อายุความจำของสมาชิก (วัน)
     *
     * ⚠️ ห้ามย้ายไปเก็บในแคช: CACHE_DRIVER=file และ deploy.sh สั่ง cache:clear ทุกรอบ deploy
     *    (push ขึ้น claude/Main = auto-deploy) ความจำจะโดนล้างสัปดาห์ละหลายครั้งโดยไม่มีสัญญาณเตือน
     */
    private const MEMORY_DAYS = EveMemberMemory::RETENTION_DAYS;

    /**
     * อายุสูงสุดของเทิร์นที่ยอมให้ "ดึงคำค้นสินค้าเดิมกลับมาใช้" (ชั่วโมง)
     *
     * recallQueryFromHistory() ย้อนดูเทิร์นเก่าเพื่อเดาว่าลูกค้าหมายถึงสินค้าอะไร
     * พอความจำยืดจาก 2 ชม. เป็น 7 วัน ถ้าไม่จำกัดอายุ ลูกค้าพิมพ์ "500 บาท" วันนี้
     * อาจไปปลุกคำค้นของเมื่อวันอังคารขึ้นมาโชว์การ์ดสินค้าที่ไม่เกี่ยวเลย
     */
    private const RECALL_MAX_AGE_HOURS = 6;

    /** เพดานจำนวนข้อความต่อวัน — ผู้ที่ไม่ได้ล็อกอิน (นับตาม IP) */
    private const DAILY_CAP_GUEST = 60;

    /** เพดานจำนวนข้อความต่อวัน — สมาชิกที่ล็อกอินแล้ว (นับตาม user id) */
    private const DAILY_CAP_MEMBER = 200;

    /** ความยาวคำตอบขั้นต่ำที่เผื่อไว้ให้คำถามเรื่องสายงาน/บัญชี/วิธีใช้ (คุยทั่วไปใช้ค่าตาม EveActor::maxTokens) */
    private const DETAILED_MAX_TOKENS = 700;

    /** ความยาวข้อความสูงสุดต่อ 1 คำขอเสียง (widget แบ่งท่อนไว้ ~170 ตัวอักษรอยู่แล้ว) */
    private const TTS_MAX_CHARS = 300;

    /** อายุไฟล์เสียงในแคช (วัน) — ไม่ถูกใช้เกินนี้แล้วลบทิ้ง */
    private const TTS_CACHE_DAYS = 30;

    /** เพดานจำนวนไฟล์เสียงในแคช — เกินแล้วตัดตัวที่ไม่ได้ใช้นานสุดทิ้ง */
    private const TTS_CACHE_MAX_FILES = 4000;

    /** ส่งรูป: ขนาดไฟล์ (หน้าเว็บย่อเหลือไม่กี่ร้อย KB) และจำนวนรูปต่อวัน */
    private const PHOTO_MAX_KB = 5120;

    private const PHOTO_DAILY_GUEST = 10;

    private const PHOTO_DAILY_MEMBER = 40;

    private const EXAM_REPLY = 'ตอนนี้คุณกำลังทำข้อสอบอยู่ Eve ขอพักคุยก่อนนะคะ ส่งคำตอบเสร็จแล้วกลับมาคุยกันต่อได้ทันทีค่ะ สู้ๆ นะคะ';

    private const PHOTO_NOTE_KEY = 'eve_photo_note';

    private const PHOTO_NOTE_SECONDS = 900;

    /** ไมค์ (เฉพาะที่เซิร์ฟเวอร์ถอดให้ซึ่งมีค่าใช้จ่าย): ขนาดคลิป คลิปต่อคนต่อวัน และวินาทีรวมทั้งเว็บต่อวัน */
    private const VOICE_MAX_KB = 768;

    private const VOICE_DAILY_GUEST = 20;

    private const VOICE_DAILY_MEMBER = 80;

    private const VOICE_DAILY_SECONDS = 3600;

    /**
     * 🚫 บัญชีดำ "ป้ายความเสี่ยงภายใน" ที่ห้ามหลุดถึงลูกค้าเด็ดขาด
     *
     * ป้ายเหล่านี้เป็นผลการประเมินลูกค้าของระบบ persona (ใช้ภายในเท่านั้น)
     * ถ้าโมเดลเผลอพ่นออกมาแม้แต่คำเดียว = ลูกค้าเห็นว่าเราแปะป้ายเขาไว้ = เหตุละเมิดความเป็นส่วนตัว
     */
    private const INTERNAL_LABELS = [
        'MENTAL_FRAGILE',
        'SCAM_VICTIM',
        'HOSTILE_SUPERIOR',
        'DISRUPTIVE_TROLL',
        'ABUSIVE_TONE',
        'TIME_WASTER',
        'COMPLAINT_PRONE',
        'DECLINE_PUSHER',
    ];

    /**
     * POST /eve/chat
     */
    public function chat(
        Request $request,
        FortuneAIService $aiService,
        EvePageContext $pages,
        PersonaIdentityResolver $personas,
        EveAdminBrain $adminBrain,
        EveMemberBrain $members,
        EveTourCatalog $tourCatalog,
        EveKnowledge $knowledge,
        EveTicketHandoff $handoff,
        EveIntentResolver $resolver,
        EveCustomerPrompt $customerPrompt,
        EveBusinessUpgrade $businessUpgrade,
        EveClassroomGuide $classroom,
        EveZoneGuide $zoneGuide,
        EveProductHelper $productHelper,
        EveStepGuide $stepGuide,
        EveAppMode $app,
        EveReplyButtons $buttons,
        EveTrainingRule $training
    ): JsonResponse {
        $data = $request->validate([
            'message' => 'required|string|min:1|max:500',
            'history' => 'nullable|array|max:16',
            'history.*.role' => 'required_with:history|in:user,assistant',
            'history.*.content' => 'required_with:history|string|max:1000',
            // ชื่อ route ของหน้าที่ลูกค้ายืนอยู่ (widget ส่งมา) — ผ่าน whitelist อีกชั้นเสมอ
            'page' => 'nullable|string|max:80',
            // การ์ดลงสินค้าเปิดอยู่ในแชท → ข้อความนี้อาจเป็นข้อมูลสินค้า (เจ้าของร่างดูจาก Auth เท่านั้น)
            'product_card' => 'nullable|boolean',
        ]);

        $user = $request->user();

        // 👤 "กำลังคุยกับใคร" — อ่านจาก Auth เท่านั้น ห้ามเชื่อค่าจาก request เด็ดขาด
        //    (ถ้ารับจาก body ใครก็ส่ง tier=admin มาเปิดเครื่องมือหลังบ้านได้)
        $actor = EveActor::fromRequest($request);

        // 🛡️ กำลังสอบอยู่ = พักคุยก่อน (กันถามคำตอบ) · ส่งคำตอบหรือหมดเวลาแล้วคุยต่อได้ทันที
        if (ExamIntegrity::isTakingExam($user?->id)) {
            return $this->politeFailure(self::EXAM_REPLY);
        }

        // 📍 หน้าปัจจุบัน — ถ้าไม่รู้จักชื่อ route นี้ จะได้ null แล้วเงียบไป (ไม่พูดถึงหน้า)
        $routeName = is_string($data['page'] ?? null) && $pages->lookup($data['page']) ? $data['page'] : null;

        // 👑 ขออัปเกรดเป็นนักธุรกิจ → เซิร์ฟเวอร์ทำให้เลย · 🗺️ ให้เลือกเขตผู้จัดการ → เซิร์ฟเวอร์เลือกเขตว่างจริงให้
        //    ทั้งสองเรื่องไม่ผ่าน AI จึงไม่กินโควตาและไม่ตอบมั่ว
        $recent = fn () => $this->loadMemberMemory($this->memoryOwnerId($actor), [])[0];
        //    📱 ในแอป: เรื่องที่ร้านค้าแอปไม่ให้มี (สายงาน คริปโต) ตอบสั้นๆ แล้วพาไปเว็บไซต์แทน
        $inApp = EveAppMode::on($request);
        $done = ($inApp ? $app->handle($actor, $data['message']) : $businessUpgrade->handle($actor, $data['message'], $recent))
            ?? $zoneGuide->handle($actor, $data['message'], $routeName, $recent);
        if ($done) {
            $memoryOwnerId = $this->memoryOwnerId($actor);
            $this->saveMemberMemory($memoryOwnerId, $this->loadMemberMemory($memoryOwnerId, [])[0], $data['message'], $done['reply']);

            return response()->json([
                'success' => true,
                'data' => $done + ['products' => [], 'search' => null, 'choices' => [], 'tours' => [], 'intent' => null, 'tier' => $actor->tier],
            ]);
        }

        // 📸 ลงสินค้าจากรูปถ่าย → เซิร์ฟเวอร์จดและทวนให้ (พิมพ์ในแชทไม่ทำให้หักเงิน ต้องกดปุ่ม OK ในการ์ด)
        if (! $inApp && $listing = $productHelper->handle($actor, $data['message'], (bool) ($data['product_card'] ?? false))) {
            return response()->json([
                'success' => true,
                'data' => $listing + ['products' => [], 'search' => null, 'tours' => [], 'tier' => $actor->tier],
            ]);
        }

        // 💸 เพดานการใช้งานต่อวัน (ซ้อนบน throttle รายนาทีของ route)
        //    endpoint นี้ใช้ AI key pool "ก้อนเดียวกับการดูดวงที่ลูกค้าจ่ายเงิน"
        //    ถ้าปล่อยให้คนนอกยิงฟรีไม่จำกัด คีย์จะถูกเผา/ติด rate limit จนสินค้าที่มีคนจ่ายเงินเสียหาย
        if (! $this->consumeDailyQuota($request, $user?->id, $actor)) {
            return response()->json([
                'success' => false,
                'message' => 'วันนี้น้อง Eve คุยครบโควตาแล้วค่ะ พรุ่งนี้มาคุยกันใหม่นะคะ หรือทักแอดมินได้เลยค่ะ',
                'data' => ['mood' => 'concerned'],
            ], 200);
        }

        // 🔒 กัน Prompt Injection: ประวัติสนทนาต้องมาจาก "ฝั่งเซิร์ฟเวอร์" เท่านั้น
        //    เดิมรับ history จากไคลเอนต์ตรงๆ แล้วต่อเข้า prompt → ผู้โจมตี POST เทิร์นปลอมของ Eve
        //    (role=assistant) เข้ามาเพื่อ "เขียนทับ" กฎความปลอดภัยใน system prompt ได้
        //    🧠 ความจำ: สมาชิกอ่านจากตาราง (7 วัน) / guest ได้แค่ความต่อเนื่องในหน้าเดียว
        $memoryOwnerId = $this->memoryOwnerId($actor);
        [$history, $memorySummary] = $this->loadMemberMemory($memoryOwnerId, $data['history'] ?? []);

        // 🎯 อ่านก่อนว่าเขาต้องการอะไร (ดูบทสนทนาก่อนหน้าด้วย) — ทุกส่วนข้างล่างใช้ผลชุดเดียวกันนี้
        //    (แอดมินมีสมองคนละชุด ไม่ต้องคิดส่วนนี้)
        //    ผู้เยี่ยมชม: ใช้คำถามล่าสุดของ Eve จากไคลเอนต์ช่วย "อ่านเจตนา" ได้ (รู้ว่า "สีดำ" ตอบคำถามไหน)
        //    🔒 ใช้แค่ในตัวอ่านเจตนา ไม่ถูกใส่ใน prompt — ปลอมมาก็ได้แค่หัวข้อผิดในแชทของตัวเอง
        $context = $memoryOwnerId === null ? $this->boundTranscript($data['history'] ?? []) : $history;
        $intent = $actor->isAdmin() ? null : $resolver->resolve($data['message'], $context, $actor, $routeName);

        // 📱 ถามเฉพาะเรื่องที่แอปไม่แสดง → พาไปเว็บไซต์ ไม่ต้องเรียกโมเดล
        if ($inApp && $intent !== null && $app->onlyHidden($intent)) {
            $hidden = $app->onWebsite($actor);
            $this->saveMemberMemory($memoryOwnerId, $history, $data['message'], $hidden['reply']);

            return response()->json(['success' => true, 'data' => $hidden + [
                'products' => [], 'search' => null, 'choices' => [], 'tours' => [], 'intent' => $intent->kind, 'tier' => $actor->tier,
            ]]);
        }

        // 💬 ทักทาย/ขอบคุณ หรือคำที่ต้องถามกลับก่อน → ตอบได้เลย ไม่เสียโทเค็นและไม่ต้องรอโมเดล
        if ($intent?->answersItself()) {
            $this->saveMemberMemory($memoryOwnerId, $history, $data['message'], $intent->reply);

            return response()->json([
                'success' => true,
                'data' => [
                    'reply' => $intent->reply,
                    'mood' => $intent->is(EveIntent::UNCLEAR) ? 'thinking' : 'happy',
                    'products' => [],
                    'search' => null,
                    'actions' => [],
                    'choices' => $intent->choices,
                    'tours' => [],
                    'intent' => $intent->kind,
                    'tier' => $actor->tier,
                ],
            ]);
        }

        $menus = $intent === null ? [] : $pages->match($actor, $intent->lookup, $intent->topics);
        if ($intent?->food && ($market = $pages->actionTo($actor, 'taladsod.home'))) {
            array_unshift($menus, $market);   // ของกินไม่ได้อยู่ในคลังสินค้าออนไลน์ → ต้องมีปุ่มไปตลาดไทยพร้อมเสมอ
        }

        // 🎓 ถามแบบอยากทำเป็นหรืออยากเข้าใจ → หาบทเรียนที่ตรงเรื่องมาช่วยตอบ และมีปุ่มพาไปเรียนต่อ
        //    ข้อความที่ต่อจากเรื่องเดิม ("แล้วขั้นต่ำเท่าไหร่") ใช้ข้อความที่มีเรื่องเดิมนำหน้า ไม่งั้นจับบทไม่ได้
        $findLesson = fn () => $classroom->find(
            $actor,
            $intent->followUp ? $intent->lookup : $data['message'],
            $intent->teach ? $intent->knowledgeTopics() : $intent->topics,
            array_column($menus, 'route')
        );
        $lesson = $intent !== null && ! $intent->is(EveIntent::PRODUCT)
            && ($classroom->wantsToLearn($data['message']) || $intent->is(EveIntent::MENU) || in_array('training', $intent->topics, true))
                ? $findLesson()
                : null;

        // 🧩 ขั้นตอนบนหน้าจอจากบทสอนรายหน้า — ค้นทั้งคลัง ส่งแค่หน้าเดียวเฉพาะขั้นที่ตรงคำถาม
        //    ขอคำปรึกษาเรื่องยอดขาย ใช้ตัวเลขร้านแทน ไม่ต้องส่งวิธีกดปุ่มไปด้วย
        //    ถามเรื่องสอบล้วนๆ กติกาจาก EveTrainingRule มีขั้นตอนครบแล้ว
        $steps = $intent !== null && $intent->topics !== ['training'] && (! in_array('sales', $intent->topics, true) || $intent->is(EveIntent::MENU)) && ($intent->is(EveIntent::HOWTO, EveIntent::MENU, EveIntent::SUPPORT)
            || ($intent->is(EveIntent::CHAT) && $classroom->wantsToLearn($data['message'])))
                ? $stepGuide->find($actor, $intent->followUp ? $intent->lookup : $data['message'], array_column($menus, 'route'), $routeName, self::STEPS_MAX_CHARS)
                : null;
        // บทสอนอยู่หน้าที่เมนูยังไม่ได้จับคู่ → มีปุ่มพาไปหน้านั้นด้วย
        if ($steps !== null && $menus === [] && $steps['route'] !== null && ($page = $pages->actionTo($actor, $steps['route']))) {
            $menus[] = $page;
        }

        // 🧠 ประกอบสมองตามระดับผู้ใช้:
        //    ลูกค้า → กฎหลัก + เฉพาะความรู้/ข้อมูลบัญชี/เครื่องมือที่เจตนานี้ต้องใช้
        //    แอดมิน → บุคลิกผู้ช่วยหลังบ้าน + ตัวเลขจริงจากระบบ (ห้าม AI เดาเลขเอง)
        $pageTours = $actor->isAdmin() ? [] : $tourCatalog->forRoute(is_string($data['page'] ?? null) ? $data['page'] : null);
        $systemPrompt = $intent === null
            ? $this->buildAdminSystemPrompt($actor, $routeName, $pages, $adminBrain, $data['message'])
            : $this->buildCustomerSystemPrompt($actor, $intent, $customerPrompt, $routeName, $pages, $personas, $members, $knowledge, $menus, $pageTours, $data['message']);
        $stepsBlock = $stepGuide->describe($steps);
        $lessonBlock = $classroom->describe($lesson, self::TEACHING_MAX_CHARS - mb_strlen($steps['text'] ?? ''));
        foreach (array_filter([$stepsBlock, $lessonBlock]) as $block) {
            $systemPrompt .= "\n\n".$block;
        }
        if ($memoryOwnerId === null && ($photoNote = $this->recentPhotoNote($request)) !== '') {
            $systemPrompt .= "\n\n".$photoNote;
        }
        if ($inApp && $intent !== null) {
            $systemPrompt .= "\n\n".$app->rules();
        }
        // 🔘 คิดปุ่มไว้ก่อนตอบ แล้วบอกโมเดลว่าจะมีปุ่มอะไรจริง → ไม่ชวนกดปุ่มที่เขาไม่เห็น
        //    👑 คุยเรื่องนักธุรกิจและยังเป็นผู้บริโภค → มีปุ่มให้ Eve อัปเกรดให้เลย
        $offer = $inApp ? null : $businessUpgrade->offer($actor, $data['message']);
        if ($intent !== null) {
            $planned = $pages->topicActions(
                $actor,
                $menus,
                $routeName,
                $intent->is(EveIntent::SUPPORT) || $handoff->asked($data['message']),
                $lesson !== null ? $classroom->action($lesson) : null,
                offer: $offer
            );
            $systemPrompt .= "\n\n".$buttons->describe($inApp ? $app->actions($planned) : $planned);
        }
        $userMessage = $this->buildUserMessage($history, $data['message'], $memorySummary, $intent);

        // แอดมินต้องการรายงาน/สรุปที่ยาวกว่าลูกค้า (ลูกค้า 320 / แอดมิน 1200)
        // คำถามเรื่องสายงาน/บัญชี/วิธีใช้ ต้องอธิบายหลายบรรทัด → เผื่อความยาวให้ ไม่งั้นคำตอบขาดกลางประโยค
        $needsRoom = $intent !== null && ($steps !== null || $lesson !== null || ! $intent->is(EveIntent::PRODUCT, EveIntent::CHAT));
        $config = ['temperature' => 0.6, 'max_tokens' => max($actor->maxTokens(), $needsRoom ? self::DETAILED_MAX_TOKENS : 0), 'short_thinking' => true];

        // ⚙️ provider/model/คีย์ จากหน้าตั้งค่าแอดมิน (admin/eve/settings) — default = gemini + พูลอัตโนมัติ
        //    model ที่แอดมินตั้งต้องผ่านปุ่ม "ทดสอบคุยจริง" ในหน้านั้นมาแล้ว (กฎ: ห้ามตั้ง model โดยไม่ยิงจริง)
        $aiProvider = (string) EveConfig::get('ai_provider') ?: 'gemini';
        $aiModel = trim((string) EveConfig::get('ai_model'));
        $aiKey = trim((string) EveConfig::get('ai_api_key'));

        try {
            try {
                $result = $aiService->chatWithCustomSystemPrompt(
                    systemMessage: $systemPrompt,
                    userMessage: $userMessage,
                    config: $config,
                    providerOverride: $aiProvider,
                    modelOverride: $aiModel !== '' ? $aiModel : null,
                    apiKeyOverride: $aiKey !== '' ? $aiKey : null,
                    // 🛡 (2026-08-28) ด่านกันเจลเบรค — ต้องส่ง "ข้อความดิบของลูกค้า" เท่านั้น
                    //    ห้ามส่ง $userMessage เพราะมันคือพรอมต์ที่เราประกอบเอง (มีประวัติ+สรุปความจำ)
                    //    ตรวจทั้งก้อนจะจับคำสั่งของเราเองเป็นการโจมตี = บล็อกลูกค้าทุกคน
                    guardText: $data['message'],
                );
            } catch (Throwable $inner) {
                // ❗ ข้อผิดพลาด "ทุกชนิด" ของค่าที่แอดมินตั้งไว้ → ถอยไปใช้ default pool อัตโนมัติ
                //    (ไม่มีคีย์ / model ผิด provider / 404 / rate limit / เครือข่ายล่ม)
                //    Eve ห้ามตายเพราะตั้งค่าผิด — แค่ช้าลงหนึ่งจังหวะแล้วหายเอง
                Log::warning('Eve (storefront): override จากตั้งค่าล้มเหลว → fallback default pool', [
                    'provider' => $aiProvider,
                    'model' => $aiModel !== '' ? $aiModel : '(pool)',
                    'error' => mb_substr($inner->getMessage(), 0, 200),
                ]);

                $result = $aiService->chatWithCustomSystemPrompt(
                    systemMessage: $systemPrompt,
                    userMessage: $userMessage,
                    config: $config,
                    guardText: $data['message'],
                );
            }

            $reply = is_array($result)
                ? trim((string) ($result['response'] ?? $result['content'] ?? $result['text'] ?? ''))
                : trim((string) $result);

            if ($reply === '') {
                $reply = 'ขออภัยค่ะ ตอนนี้น้อง Eve ตอบไม่ได้ ลองพิมพ์ใหม่อีกครั้งนะคะ';
            }

            // 🔎 ค้นหาสินค้า: ใช้แท็ก [FIND:] จาก AI ถ้ามี — ไม่งั้นดึงเจตนาจาก "ข้อความลูกค้า" เอง
            //    (กันเคสโมเดลเล็กไม่ปล่อยแท็ก → เดิมตอบ "หาให้ค่ะ" แต่ไม่เคยค้นจริง = ลูกค้าเห็นเป็นค้าง)
            //    (แอดมินไม่ต้องค้นสินค้าให้ — เขาถามเรื่องงานหลังบ้าน ไม่ใช่หาของซื้อ
            //     ถ้าปล่อยผ่าน fallback ตรวจเจตนาจะไปค้นสินค้าให้ทั้งที่ไม่ได้ขอ)
            if ($actor->isAdmin()) {
                $products = [];
                $mood = $this->guessMood($reply);
                $search = null;
            } else {
                // ค้นเองได้เฉพาะตอนที่อ่านแล้วว่าหาซื้อของ · คุยทั่วไปค้นเมื่อ Eve รับปากว่าจะหา
                // เรื่องบัญชี วิธีใช้ แจ้งปัญหา หาเมนู → ไม่เดาว่าเป็นสินค้าเด็ดขาด
                // (แท็ก [FIND:] ที่ AI ตั้งใจปล่อยเองยังทำงานปกติ — ปิดแค่การเดาเจตนา)
                $mayGuessProduct = $intent->mayWantProduct() && ! $handoff->pointsToTeam($reply);

                [$reply, $products, $mood, $search] = $this->runProductSearch(
                    $reply,
                    $data['message'],
                    $user?->id,
                    $history,
                    $mayGuessProduct,
                    $intent
                );
            }

            // 🧼 ล้างเศษแท็กเครื่องมือ + ป้ายความเสี่ยงภายใน ก่อนส่งถึงลูกค้าเสมอ (ด่านสุดท้าย)
            $reply = $this->scrubInternalArtifacts($reply);
            if ($reply === '') {
                $reply = 'ได้เลยค่ะ';
            }

            // 🎫 Eve ไม่รู้คำตอบ → พาไปห้องเรียน / ลูกค้าอยากคุยกับทีมงาน → ชี้ไปตั๋วช่วยเหลือ พร้อมปุ่มเสมอ (ไม่พึ่งว่าโมเดลจะจำกฎได้)
            $offerTicket = false;
            $learn = null;
            $unknown = false;
            if (! $actor->isAdmin()) {
                $unknown = $products === [] && $handoff->admitsUnknown($reply);
                $lesson ??= $unknown ? $findLesson() : null;
                [$reply, $offerTicket] = $handoff->finish($reply, $data['message'], $actor, $products !== [], $lesson);
                $reply = $training->mention($reply, $data['message'], $intent, $user);
                // คนที่กำลังเจอปัญหาต้องมีทางไปหาทีมงานเสมอ แม้คำตอบจะไม่ได้พูดถึงตั๋ว
                $offerTicket = $offerTicket || $intent->is(EveIntent::SUPPORT);
                // ค้นสินค้าอยู่ไม่ต้องชวนเรียน · ไม่รู้คำตอบและไม่มีบทที่ตรง → พาไปหน้ารวมห้องเรียน
                $learn = ($lesson !== null && $search === null) || $unknown ? $classroom->action($lesson) : null;
            }

            // 🎓 ถามวิธีใช้งาน → แนบบทสอนสปอตไลต์ของหน้านี้ให้กดเริ่มได้ทันที (ข้อมูลเขียนไว้แล้ว ไม่ใช่ AI แต่ง)
            //    เฉพาะบทที่ตรงเรื่อง: ถามถอนเงินขณะยืนหน้าสินค้า ห้ามยื่นบทสอนลงสินค้าให้
            $tours = array_map(
                fn ($t) => ['id' => $t['id'], 'title' => $t['title'], 'summary' => $t['summary']],
                $intent === null ? [] : $this->relevantTours($intent, $pageTours, $menus, $routeName)
            );

            $actions = $pages->actionsFor($actor, $menus, $routeName, $offerTicket, $learn, $unknown && $lesson !== null, $offer);
            // 🔘 โมเดลยังเรียกปุ่มที่ไม่ได้ขึ้นจริง → แก้เป็นทางที่ทำได้ ก่อนส่งและก่อนจำ
            if ($intent !== null) {
                $shown = $inApp ? $app->actions($actions) : $actions;
                $reply = $buttons->reconcile($reply, $shown, $menus, $actor, $routeName);
                $reply = $search === null ? $buttons->signInFirst($reply, $shown, $menus, $actor) : $reply;
            }

            // 💾 บันทึกเทิร์นล่าสุดลงความจำของสมาชิก (เก็บเฉพาะข้อความที่ผ่านการล้างแล้ว)
            //    guest/แอดมิน = ไม่เขียนอะไรเลย (memoryOwnerId คืน null)
            $this->saveMemberMemory($memoryOwnerId, $history, $data['message'], $reply);

            return response()->json([
                'success' => true,
                'data' => [
                    'reply' => $reply,
                    'mood' => $mood,
                    'products' => $products,
                    // 🔎 บอกลูกค้าตรงๆ ว่า "ค้นด้วยคำว่าอะไร เจอกี่ชิ้น" — วิดเจ็ตเอาไปโชว์เป็นชิป
                    //    ถ้าค้นผิดคำ ลูกค้าจะเห็นทันทีแล้วแก้คำค้นได้เอง (ดีกว่าเดาว่าระบบพัง)
                    'search' => $search,
                    // 🧭 ปุ่มลัดพาไปหน้าที่ถูกต้อง — url ถูกสร้างจากชื่อ route ฝั่งเซิร์ฟเวอร์
                    //    ไม่เคย echo url ที่ไคลเอนต์ส่งมา และกรองตามสิทธิ์ของผู้ใช้แล้ว
                    //    เมนูที่ตรงคำถามมาก่อน ถ้าไม่มีจึงใช้ปุ่มลัดพื้นฐานของบทบาทนั้น
                    'actions' => $actions,
                    // 💬 ตัวเลือกให้กดแทนการพิมพ์ (มีเฉพาะตอน Eve ถามกลับ)
                    'choices' => [],
                    'tours' => $tours,
                    'intent' => $intent?->kind,
                    'tier' => $actor->tier,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('Eve (storefront): chat failed', [
                'error' => $e->getMessage(),
                'message_preview' => mb_substr($data['message'], 0, 80),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ขออภัยค่ะ ระบบขัดข้องชั่วคราว ลองใหม่อีกครั้งนะคะ',
                'data' => ['mood' => 'concerned'],
            ], 200); // ตอบ 200 + ข้อความสุภาพ ให้ widget แสดงได้เลย
        }
    }

    /**
     * POST /eve/photo — ส่งรูปให้น้อง Eve ดู (พร้อมข้อความหรือไม่ก็ได้)
     *
     * รูปไม่ถูกเก็บ · สมาชิกจำเฉพาะข้อความของเทิร์นนี้ · ผู้เยี่ยมชมจำคำตอบไว้ใน session สั้นๆ เพื่อถามต่อได้
     */
    public function photo(Request $request, EvePhotoReader $reader, EveCustomerPrompt $customerPrompt, EveKnowledge $knowledge, EvePageContext $pages, EveSlipCheck $slips, EveAppMode $app, EveReplyButtons $buttons): JsonResponse
    {
        if (! EveConfig::get('photo_chat_enabled')) {
            return $this->politeFailure('ตอนนี้ปิดการส่งรูปไว้ค่ะ พิมพ์บอก Eve ได้เลยนะคะ');
        }
        $data = $request->validate([
            'photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:'.self::PHOTO_MAX_KB,
            'message' => 'nullable|string|max:500',
            'page' => 'nullable|string|max:80',
        ]);

        $actor = EveActor::fromRequest($request);
        $user = $request->user();
        if (ExamIntegrity::isTakingExam($user?->id)) {
            return $this->politeFailure(self::EXAM_REPLY);
        }
        $caption = trim((string) ($data['message'] ?? ''));
        if ($caption !== '' && ($attack = FortuneAIService::detectAdversarialInput($caption)) !== null) {
            return $this->politeFailure($this->scrubInternalArtifacts(FortuneAIService::buildAdversarialReply($attack)));
        }

        $photoLimit = $actor->isGuest() ? self::PHOTO_DAILY_GUEST : self::PHOTO_DAILY_MEMBER;
        $photoKey = 'eve:photo:daily:'.sha1($actor->quotaKey($request)).':'.now()->format('Ymd');
        if ((int) Cache::get($photoKey, 0) >= $photoLimit) {
            return $this->politeFailure('วันนี้ส่งรูปครบจำนวนแล้วค่ะ พิมพ์คุยต่อได้ พรุ่งนี้ส่งรูปใหม่ได้อีกนะคะ');
        }
        if (! $this->consumeDailyQuota($request, $user?->id, $actor)) {
            return $this->politeFailure('วันนี้น้อง Eve คุยครบโควตาแล้วค่ะ พรุ่งนี้มาคุยกันใหม่นะคะ หรือทักแอดมินได้เลยค่ะ');
        }

        $image = $reader->prepare($data['photo']);
        if ($image === null) {
            return $this->politeFailure('เปิดรูปนี้ไม่ได้ค่ะ ลองถ่ายใหม่ หรือเลือกรูป JPG หรือ PNG นะคะ');
        }

        $memoryOwnerId = $this->memoryOwnerId($actor);
        [$history, $summary] = $this->loadMemberMemory($memoryOwnerId, []);
        $routeName = is_string($data['page'] ?? null) && $pages->lookup($data['page']) ? $data['page'] : null;
        $system = implode("\n\n", array_filter([
            $customerPrompt->core($actor),
            $reader->guidance(),
            $caption !== '' ? $knowledge->buildBlockFor($caption) : '',
            $pages->describe($routeName),
            EveAppMode::on($request) ? $app->rules() : '',
            $buttons->describe([]),   // คำตอบเรื่องรูปไม่มีปุ่มใต้ข้อความ
        ]));

        try {
            $reply = $reader->read($image, $system, $this->buildUserMessage($history, $caption !== '' ? $caption : 'ช่วยดูรูปนี้ให้หน่อย', $summary));
            // 🧾 เป็นสลิป (QR ท้ายสลิป หรือ AI บอก) → เซิร์ฟเวอร์ตรวจและเขียนคำตอบเอง ไม่ใช้คำของ AI เรื่องเงิน
            $photoPath = $data['photo']->getRealPath();
            $slipQr = $slips->slipQr((string) file_get_contents($photoPath));
            [$reply, $slipSeen] = $reply === null ? [null, null] : EveSlipCheck::pullTag($reply);
            if ($reply === null && $slipQr === null) {
                return $this->politeFailure('ตอนนี้ Eve ดูรูปไม่ได้ชั่วคราวค่ะ ลองส่งใหม่อีกครั้ง หรือพิมพ์บอกได้เลยนะคะ');
            }
            Cache::add($photoKey, 0, now()->endOfDay());
            Cache::increment($photoKey);

            $products = $actions = [];
            $search = null;
            if ($slipQr === null && $slipSeen === null) {
                [$reply, $products, $mood, $search] = $this->runProductSearch($reply, $caption, $user?->id, $history, false);
                $reply = $buttons->reconcile($this->scrubInternalArtifacts($reply) ?: 'ได้เลยค่ะ', [], [], $actor, $routeName);
            } elseif ($user === null) {
                $reply = 'ได้รับสลิปแล้วค่ะ เข้าสู่ระบบก่อนนะคะ Eve จะได้ตรวจว่าเงินเข้าไหมและเทียบกับบิลของคุณให้ แล้วส่งสลิปมาใหม่อีกครั้งได้เลย';
                $mood = 'calm';
                $actions = [['label' => 'เข้าสู่ระบบ', 'url' => route('login')]];
            } else {
                ['reply' => $reply, 'mood' => $mood, 'actions' => $actions] = $slips->answer($user, $photoPath, $slipQr, $slipSeen ?? ['amount' => null, 'at' => null]);
            }
        } catch (Throwable $e) {
            Log::warning('Eve photo: failed', ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return $this->politeFailure('ขออภัยค่ะ ระบบขัดข้องชั่วคราว ลองใหม่อีกครั้งนะคะ');
        }

        $this->saveMemberMemory($memoryOwnerId, $history, trim('(ส่งรูปให้ดู) '.$caption), $reply);
        if ($memoryOwnerId === null) {
            $note = ['at' => time(), 'note' => mb_substr($this->sanitizeTurnContent($reply), 0, 600)];
            if ($request->hasSession()) {
                $request->session()->put(self::PHOTO_NOTE_KEY, $note);
            } elseif ($key = $this->appPhotoNoteKey($request)) {
                Cache::put($key, $note, self::PHOTO_NOTE_SECONDS);
            }
        }

        return response()->json([
            'success' => true,
            'data' => ['reply' => $reply, 'mood' => $mood, 'products' => $products, 'search' => $search, 'actions' => $actions, 'choices' => [], 'tours' => [], 'intent' => null, 'tier' => $actor->tier],
        ]);
    }

    /**
     * POST /eve/voice — ถอดเสียงไมค์เป็นข้อความ (ทางสำรองเมื่อเบราว์เซอร์ถอดเองไม่ได้ เช่น เปิดในแอป LINE/Facebook)
     *
     * ใช้ Scribe ตัวเดียวกับเว็บจันทราซึ่งมีงบรายวันร่วมกัน → น้อง Eve มีเพดานของตัวเอง ไม่ให้กินส่วนของลูกค้าที่จ่ายเงิน
     * ไฟล์เสียงไม่ถูกเก็บ
     */
    public function voice(Request $request): JsonResponse
    {
        if (! EveConfig::get('voice_chat_enabled')) {
            return response()->json(['success' => false, 'code' => 'VOICE_OFF', 'message' => 'ตอนนี้ปิดไมค์ไว้ค่ะ พิมพ์แทนได้เลยนะคะ'], 503);
        }
        $file = $request->validate([
            'audio' => 'required|file|max:'.self::VOICE_MAX_KB
                .'|mimetypes:audio/webm,video/webm,audio/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/aac,audio/mpeg,audio/wav,audio/x-wav,audio/wave',
        ])['audio'];

        $actor = EveActor::fromRequest($request);
        $day = now()->format('Ymd');
        $mineKey = 'eve:voice:daily:'.sha1($actor->quotaKey($request)).':'.$day;
        $allKey = 'eve:voice:seconds:'.$day;
        if ((int) Cache::get($mineKey, 0) >= ($actor->isGuest() ? self::VOICE_DAILY_GUEST : self::VOICE_DAILY_MEMBER)
            || (int) Cache::get($allKey, 0) >= self::VOICE_DAILY_SECONDS) {
            return response()->json(['success' => false, 'code' => 'VOICE_LIMIT', 'message' => 'วันนี้ใช้ไมค์ครบจำนวนแล้วค่ะ พิมพ์คุยต่อได้เลยนะคะ'], 429);
        }
        Cache::add($mineKey, 0, now()->endOfDay());
        Cache::increment($mineKey);

        $result = app(FortuneVoiceTranscribeService::class)->transcribe(
            $file->getRealPath(),
            $file->getMimeType(),
            null,
            $actor->user ? 'eve-'.$actor->user->id : 'eve-guest'
        );
        Cache::add($allKey, 0, now()->endOfDay());
        Cache::increment($allKey, (int) ceil((float) ($result['data']['duration'] ?? 0)));

        if (! $result['success']) {
            // สาเหตุจริง (คีย์/โควตา) อยู่ใน log ของตัวถอดเสียงแล้ว ไม่ส่งให้ลูกค้า
            $off = in_array($result['code'], [429, 503], true);

            return response()->json([
                'success' => false,
                'code' => $off ? 'VOICE_OFF' : 'VOICE_FAILED',
                'message' => $off ? 'ตอนนี้ไมค์บนเครื่องนี้ใช้ไม่ได้ค่ะ พิมพ์แทนได้เลยนะคะ' : 'ฟังไม่สำเร็จค่ะ ลองพูดใหม่ หรือพิมพ์แทนนะคะ',
            ], $off ? 503 : 502);
        }

        return response()->json(['success' => true, 'data' => ['text' => mb_substr(trim((string) $result['data']['text']), 0, 500)]]);
    }

    /** ตอบ 200 พร้อมข้อความสุภาพ ให้วิดเจ็ตแสดงเป็นคำพูดของน้อง Eve ได้เลย */
    private function politeFailure(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'data' => ['mood' => 'concerned']]);
    }

    /** คนที่ไม่มีความจำฝั่งเซิร์ฟเวอร์: คำตอบเรื่องรูปล่าสุด เพื่อถามต่อได้ ("แล้วสีอื่นล่ะ") */
    private function recentPhotoNote(Request $request): string
    {
        $key = $this->appPhotoNoteKey($request);
        $saved = $request->hasSession() ? $request->session()->get(self::PHOTO_NOTE_KEY) : ($key ? Cache::get($key) : null);
        if (! is_array($saved) || time() - (int) ($saved['at'] ?? 0) > self::PHOTO_NOTE_SECONDS) {
            return '';
        }

        return '[รูปที่เขาเพิ่งส่งมา คุณดูแล้วและตอบไว้ว่า ใช้เป็นบริบทเมื่อเขาถามต่อเรื่องรูปเท่านั้น] '.($saved['note'] ?? '');
    }

    /** แอปไม่มี session → ใช้รหัสสุ่มของการคุยครั้งนี้ที่แอปส่งมา (UUID เดาไม่ได้ ไม่ผูกกับตัวบุคคล) */
    private function appPhotoNoteKey(Request $request): ?string
    {
        $visitor = (string) $request->header('X-Eve-Visitor');

        return EveAppMode::on($request) && Str::isUuid($visitor) ? self::PHOTO_NOTE_KEY.':'.sha1($visitor) : null;
    }

    /**
     * GET /eve/memory — ดึงความจำของ "ตัวเอง" กลับมาแสดงในกล่องแชท
     *
     * ทำไมต้องมี: ถ้า Eve จำได้แต่หน้าจอว่างเปล่า ลูกค้าเปิดแชทมาแล้วเจอ
     * "เมื่อวานที่คุยเรื่องหูฟัง..." ลอยมาบนแผงเปล่า จะอ่านเหมือนระบบพัง
     *
     * 🔒 อ่าน user id จาก Auth เท่านั้น ห้ามรับจาก request เด็ดขาด
     */
    public function memory(Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        if (! $userId) {
            return response()->json(['success' => true, 'data' => ['turns' => [], 'summary' => '']]);
        }

        try {
            $row = EveMemberMemory::where('user_id', $userId)->first();

            if ($row === null || $row->isExpired(self::MEMORY_DAYS)) {
                return response()->json(['success' => true, 'data' => ['turns' => [], 'summary' => '']]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'turns' => $this->boundTranscript($row->turns ?? []),
                    'summary' => (string) ($row->summary ?? ''),
                    'last_message_at' => $row->last_message_at?->toIso8601String(),
                    'retention_days' => self::MEMORY_DAYS,
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json(['success' => true, 'data' => ['turns' => [], 'summary' => '']]);
        }
    }

    /**
     * DELETE /eve/memory — "ล้างความจำ" ด้วยตัวเอง
     *
     * นี่คือทางลบข้อมูลตาม PDPA สำหรับสมาชิกที่สมัครทางเว็บล้วนๆ
     * (ระบบ "ลบข้อมูลของฉัน" เดิมผูกกับ LINE userId / Facebook PSID ของบอทแม่หมอ
     *  คนที่คุยแต่กับ Eve บนเว็บจึงไม่เคยมีปุ่มลบของตัวเองมาก่อน)
     */
    public function forgetMemory(Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        if (! $userId) {
            return response()->json(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนค่ะ'], 401);
        }

        try {
            EveMemberMemory::where('user_id', $userId)->delete();

            return response()->json([
                'success' => true,
                'message' => 'ล้างความจำของน้อง Eve เรียบร้อยแล้วค่ะ เริ่มคุยกันใหม่ได้เลยนะคะ',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'ลบไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ',
            ], 200);
        }
    }

    /**
     * GET /eve/tts?q=...
     *
     * 🔊 เสียงพูดของน้อง Eve — พร็อกซี Google Translate TTS (ฟรี ไม่ต้องใช้คีย์) ผ่านเซิร์ฟเวอร์เรา
     *
     * ⚠️ ทำไมต้องพร็อกซี ไม่ให้เบราว์เซอร์ยิง translate.google.com ตรงๆ (โค้ดเดิมทำแบบนั้นแล้วเงียบสนิท):
     *    แท็ก <audio>/Audio() "ไม่รองรับ referrerpolicy" (มีเฉพาะ img/script/iframe/link/a)
     *    เบราว์เซอร์จึงแนบ Referer ของเว็บเราไปเสมอ แล้ว Google ตอบ 404 → onerror → ไม่มีเสียงเลย
     *    ยิงจากฝั่งเซิร์ฟเวอร์เราคุม User-Agent/Referer ได้เอง + แคชไฟล์ซ้ำได้ (ประโยคทักทายซ้ำทุกครั้ง)
     *
     * 🔒 ความปลอดภัย:
     *    - ปลายทางตายตัวที่ translate.google.com เท่านั้น (ไคลเอนต์ส่งได้แค่ข้อความ → ไม่มีช่อง SSRF)
     *    - จำกัดความยาว + throttle ราย IP ที่ route กันคนเอาไปใช้เป็น TTS API ฟรีของตัวเอง
     *    - ชื่อไฟล์แคช = sha1 hex ล้วน (ไม่มีทาง traverse ออกนอกโฟลเดอร์)
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function tts(Request $request, GttsProvider $gtts)
    {
        // ตัดอักขระควบคุม/ขึ้นบรรทัดใหม่ทิ้ง (ไม่มีผลกับเสียง แต่ทำให้คีย์แคชแตกโดยใช่เหตุ)
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $request->query('q', '')) ?? '');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($text === '' || mb_strlen($text) > self::TTS_MAX_CHARS) {
            // ตอบ 4xx เฉยๆ — widget จะเงียบ (ห้ามใช้เสียงอื่นแทนเสียงผู้หญิงของ Eve)
            return response()->json(['error' => 'bad_text'], 422);
        }

        $dir = storage_path('app/eve-tts');
        $path = $dir.'/'.sha1('th|'.$text).'.mp3';

        // ── แคชฮิต: ส่งไฟล์เดิม (ไม่ต้องยิง Google ซ้ำ) ──
        if (is_file($path) && filesize($path) > 0) {
            // อัปเดตเวลาแตะไฟล์วันละครั้ง เพื่อให้ตัวตัดแคชเก็บ "ไฟล์ที่ใช้บ่อย" ไว้
            if (@filemtime($path) < time() - 86400) {
                @touch($path);
            }

            return response()->file($path, $this->ttsHeaders('hit'));
        }

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // ── แคชมิส: ยิง Google ลงไฟล์ชั่วคราวก่อน แล้วค่อย rename ──
        //    (เขียนทับไฟล์จริงตรงๆ ระหว่างที่อีกคำขอกำลังอ่านอยู่ = ได้ไฟล์ครึ่งๆ กลางๆ)
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.part';
        $result = $gtts->synthesize($text, ['output_path' => $tmp, 'language' => 'th']);

        if (empty($result['success']) || ! is_file($tmp) || filesize($tmp) < 1) {
            @unlink($tmp);
            Log::warning('Eve TTS: gtts ล้มเหลว', [
                'error' => mb_substr((string) ($result['error'] ?? 'unknown'), 0, 160),
                'len' => mb_strlen($text),
            ]);

            return response()->json(['error' => 'tts_failed'], 502);
        }

        $bytes = (string) file_get_contents($tmp);

        if (! @rename($tmp, $path)) {
            @unlink($tmp);   // แคชไม่ได้ก็ไม่เป็นไร — ส่งเสียงที่ได้มาแล้วให้ลูกค้าก่อน
        }

        // ตัดแคชเก่าเป็นครั้งคราว (ไม่ทำทุกคำขอ — เปลืองเวลา I/O)
        if (random_int(1, 40) === 1) {
            $this->pruneTtsCache($dir);
        }

        return response($bytes, 200, $this->ttsHeaders('miss') + [
            'Content-Length' => (string) strlen($bytes),
        ]);
    }

    /**
     * ส่วนหัว HTTP ของไฟล์เสียง Eve
     *
     * @return array<string, string>
     */
    private function ttsHeaders(string $cacheState): array
    {
        return [
            'Content-Type' => 'audio/mpeg',
            // แคชได้ยาว (ข้อความเดิม = เสียงเดิมเสมอ) แต่ต้อง private:
            // คำตอบฝั่งแอดมินมีตัวเลขภายในของร้าน ไม่ควรไปนอนอยู่ในแคชกลาง (CDN/พร็อกซี)
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            'X-Eve-Tts' => $cacheState,
        ];
    }

    /**
     * ตัดไฟล์เสียงเก่าออกจากแคช — กันดิสก์บวมจากคนยิงข้อความสุ่ม
     */
    private function pruneTtsCache(string $dir): void
    {
        try {
            // 1) ไฟล์ .part ค้าง (คำขอที่ตายกลางคัน) เกิน 1 ชม.
            foreach (glob($dir.'/*.part') ?: [] as $part) {
                if (@filemtime($part) < time() - 3600) {
                    @unlink($part);
                }
            }

            // 2) ไฟล์เสียงที่ไม่ถูกใช้เกิน TTS_CACHE_DAYS วัน
            $cutoff = time() - self::TTS_CACHE_DAYS * 86400;
            foreach (glob($dir.'/*.mp3') ?: [] as $file) {
                if (@filemtime($file) < $cutoff) {
                    @unlink($file);
                }
            }

            // 3) ยังเกินเพดานจำนวนไฟล์ → ตัดตัวที่ไม่ได้ใช้นานที่สุดทิ้ง
            $files = glob($dir.'/*.mp3') ?: [];
            if (count($files) > self::TTS_CACHE_MAX_FILES) {
                usort($files, fn ($a, $b) => (@filemtime($a) <=> @filemtime($b)));
                foreach (array_slice($files, 0, count($files) - self::TTS_CACHE_MAX_FILES) as $old) {
                    @unlink($old);
                }
            }
        } catch (Throwable $e) {
            // best-effort — ตัดแคชไม่สำเร็จต้องไม่ทำให้เสียงพัง
        }
    }

    /**
     * system prompt ฝั่ง "ลูกค้า/ผู้เยี่ยมชม"
     *
     * กฎหลัก (ทุกข้อความ) + เฉพาะชิ้นที่เจตนานี้ต้องใช้ — ชิ้นที่ไม่เกี่ยวไม่ส่ง ทั้งประหยัดและไม่ทำให้โมเดลหลงเรื่อง
     *
     * @param  array<int,array<string,mixed>>  $menus  เมนูที่ตรงคำถาม
     * @param  array<int,array<string,mixed>>  $pageTours  บทสอนของหน้าที่ยืนอยู่
     */
    private function buildCustomerSystemPrompt(
        EveActor $actor,
        EveIntent $intent,
        EveCustomerPrompt $customerPrompt,
        ?string $routeName,
        EvePageContext $pages,
        PersonaIdentityResolver $personas,
        EveMemberBrain $members,
        EveKnowledge $knowledge,
        array $menus,
        array $pageTours,
        string $message
    ): string {
        $blocks = [$customerPrompt->core($actor), $customerPrompt->guidance($intent, $actor)];

        // 📖 ความรู้เรื่องระบบ (ผัง/คอมมิชชั่น/ถอนเงิน/KYC/ไรเดอร์/ร้านค้า/ตั๋ว) — ไม่มีข้อมูลของใคร ผู้เยี่ยมชมก็ถามได้
        $blocks[] = $knowledge->buildBlockFor($message, $intent->knowledgeTopics());

        // 👤 ข้อมูลบัญชีของลูกค้าคนนี้ (วอลเลต/คอม/ออเดอร์/แรงค์/ทิกเก็ต/ร้านค้า/สายงาน/KYC/ไรเดอร์)
        //    ดึงเฉพาะตอนที่เขาถามถึงเท่านั้น — คุยเล่นทั่วไปจะไม่มีข้อมูลการเงินหลุดเข้า prompt เลย
        $blocks[] = $members->buildBlockFor($actor, $message, EveAppMode::on()
            ? array_values(array_diff($intent->memberTopics(), EveAppMode::HIDDEN_TOPICS))
            : $intent->memberTopics());

        // 👤 นิสัย/ของที่ชอบ จากระบบ persona (RPG) — เฉพาะผู้ที่ล็อกอินและเชื่อมบัญชีได้
        //    ใช้ปรับน้ำเสียงและของที่แนะนำเท่านั้น จึงไม่ต้องส่งตอนตอบเรื่องบัญชี/วิธีใช้/ปัญหา
        //    ⚠️ ใช้ buildSafeContextBlock() เท่านั้น ห้ามใช้ toAiContextBlock() ของโมเดล
        //       เพราะตัวนั้นพ่วง "ธงความเสี่ยง" (MENTAL_FRAGILE ฯลฯ) เข้ามาใน prompt ด้วย
        if (! $actor->isGuest() && $intent->is(EveIntent::PRODUCT, EveIntent::CHAT)) {
            $blocks[] = $personas->buildSafeContextBlock($personas->forUser($actor->user));
        }

        // 🧭 เมนูที่ตรงกับคำถาม (หรือภาพรวมทั้งหมดถ้าขอดู) → เรียกชื่อหน้าถูก ไม่แต่งเมนูเอง
        //    (ภาพรวมเป็นเมนูของเว็บ ในแอปใช้รายชื่อเมนูจาก EveAppMode::rules() แทน)
        $blocks[] = ! EveAppMode::on() && $pages->wantsOverview($message)
            ? $pages->overview($actor)
            : $pages->describeMatches($actor, $menus);

        // 📍 รู้ว่าตัวเองอยู่หน้าไหน → ตอบให้ตรงบริบท และพาไปหน้าที่ถูกต้องได้
        $blocks[] = $pages->describe($routeName);

        // 🎓 หน้านี้มีบทสอนที่ตรงเรื่อง → ชวนกดปุ่มสอนแทนการอธิบายยาว
        $tours = $this->relevantTours($intent, $pageTours, $menus, $routeName);
        $blocks[] = $this->buildTourHintBlock($tours);

        return implode("\n\n", array_filter($blocks, fn (string $b) => $b !== ''));
    }

    /**
     * system prompt ฝั่ง "แอดมิน" — ผู้ช่วยหลังบ้าน ไม่ใช่ผู้ช่วยขายของ
     *
     * หลักการ: ตัวเลขทุกตัวคำนวณจาก DB จริงแล้วยัดมาให้ AI แค่ "เรียบเรียง"
     * ห้าม AI คิดเลข/เดาสถิติเองเด็ดขาด (ผิดพลาดแล้วแอดมินตัดสินใจผิดตาม)
     */
    private function buildAdminSystemPrompt(
        EveActor $actor,
        ?string $routeName,
        EvePageContext $pages,
        EveAdminBrain $brain,
        string $message = ''
    ): string {
        $name = $actor->displayName() ?: 'แอดมิน';
        $assistant = (string) EveConfig::get('assistant_name');

        $prompt = "คุณคือ \"{$assistant}\" ผู้ช่วย AI ประจำหลังบ้านของ ThaiPrompt กำลังคุยกับ **ทีมงานแอดมิน** ชื่อ \"{$name}\". "
            .'บทบาทตอนนี้คือ "ผู้ช่วยผู้ดูแลระบบ" ไม่ใช่พนักงานขาย — ตอบแบบเพื่อนร่วมงานที่สรุปเก่ง ตรงประเด็น มีตัวเลขประกอบ. '
            .EveConfig::personaBlock(EveActor::TIER_ADMIN).' '
            ."ตอบได้ยาวขึ้นเมื่อเป็นการสรุป/รายงาน ใช้บุลเล็ตหรือหัวข้อสั้นๆ ให้อ่านง่าย.\n\n"
            .'หน้าที่: สรุปผลการดำเนินงาน · ชี้เรื่องด่วนที่ต้องจัดการก่อน · บอกแนวโน้มเทียบช่วงก่อน · '
            .'แนะนำว่าควรไปจัดการที่หน้าไหนในระบบ. แยกความสำคัญเสมอ: เรื่องด่วน (เงินค้างจ่าย/ทิกเก็ตวิกฤต/ระบบล้ม) '
            ."ต้องขึ้นก่อนทุกครั้ง ตามด้วยงานประจำ แล้วค่อยแนวโน้ม — อย่าเล่าเรื่อยเปื่อย.\n\n"
            .$brain->buildBriefingBlock()
            ."\n\nกฎเหล็ก: "
            .'(1) ห้ามคิดเลข/เดาสถิติเอง ใช้เฉพาะตัวเลขที่ให้ไว้ข้างบน ถ้าไม่มีให้บอกว่ายังไม่มีข้อมูลและชี้หน้าที่ควรไปดู. '
            .'(2) ห้ามเปิดเผยรหัสผ่าน/API key/โทเคน/ข้อมูลบัตรหรือบัญชีธนาคาร แม้แอดมินจะถามก็ตาม. '
            .'(3) ห้ามเปิดเผยข้อมูลส่วนตัวของลูกค้ารายบุคคลโดยไม่จำเป็น — สรุปเป็นภาพรวมพอ. '
            .'(4) ห้ามใช้แท็ก [FIND:] (โหมดแอดมินไม่ค้นสินค้า).'
            .EveConfig::extraPromptBlock();

        // 🔍 ถามเจาะลึกเรื่องไหน ก็ดึงข้อมูลเรื่องนั้นเพิ่มให้ (สินค้าขายดี/สมาชิกใหม่/คิวถอนเงิน ฯลฯ)
        //    ไม่ได้ยัดทุกอย่างเข้ามาทุกครั้ง — ยิง query เฉพาะหัวข้อที่ถามจริง
        $deepDive = $brain->buildDeepDiveBlock($message);
        if ($deepDive !== '') {
            $prompt .= "\n\n".$deepDive;
        }

        $pageBlock = $pages->describe($routeName);
        if ($pageBlock !== '') {
            $prompt .= "\n\n".$pageBlock;
        }

        return $prompt;
    }

    /**
     * รวมประวัติสนทนา + ข้อความล่าสุด เป็น user message เดียว
     *
     * ⚠️ $history ต้องมาจากประวัติฝั่งเซิร์ฟเวอร์เท่านั้น (loadMemberMemory) ห้ามรับ role=assistant
     *    จากไคลเอนต์ตรงๆ ไม่งั้นผู้โจมตีจะปลอมคำพูดของ Eve เพื่อล้มกฎใน system prompt ได้
     */
    private function buildUserMessage(array $history, string $latest, string $summary = '', ?EveIntent $intent = null): string
    {
        $latest = $this->sanitizeTurnContent($latest);

        // 🪙 เรื่องใหม่ที่อ่านออกชัดแล้ว ไม่ต้องลากบทสนทนาเก่าทั้งหมดมาด้วย
        //    คำถามต่อเนื่องกับคุยทั่วไปต้องใช้บริบท → ส่งเต็มเหมือนเดิม
        $needsContext = $intent === null || $intent->followUp || $intent->is(EveIntent::CHAT, EveIntent::PRODUCT);
        if (! $needsContext) {
            $summary = '';
        }

        // บทสรุปของเทิร์นเก่าที่ถูกย่อไปแล้ว — ต้องล้างเหมือนเทิร์นปกติ
        // (เป็นข้อความที่ AI เขียนเอง ถ้าไม่ยุบบรรทัดจะกลายเป็นช่องปลอมบทสนทนาได้)
        $summary = $this->sanitizeTurnContent($summary);

        // 👤 ผู้เยี่ยมชม: คำตอบเก่าของ Eve มาจากไคลเอนต์ จึงถูกตัดทิ้งกันการปลอม (seedFromClient) เหลือแต่คำถามเรียงกัน
        //    ถ้าส่งเป็นบทสนทนา โมเดลจะเห็นว่ายังไม่มีใครตอบ แล้วไล่ตอบคำถามเก่าซ้ำทุกครั้ง (เจอจริงบนเว็บ 2026-12-25)
        //    → เรื่องใหม่ไม่ต้องส่งคำถามเก่า · คุยต่อเนื่องส่งเป็นบริบทที่บอกชัดว่าตอบไปแล้ว
        if ($intent !== null && $history !== [] && ! in_array('assistant', array_column($history, 'role'), true)) {
            if (! $needsContext) {
                return $latest;
            }
            $asked = array_map(fn (array $turn) => '"'.$this->sanitizeTurnContent((string) ($turn['content'] ?? '')).'"', array_slice($history, -self::GUEST_CONTEXT_TURNS));

            // กำลังหาของอยู่ ("500 บาท" ต่อจาก "อยากได้หูฟัง") = คำขอเดิมยังไม่จบ ห้ามบอกว่าตอบแล้ว
            $label = $intent->is(EveIntent::PRODUCT) ? '[ที่คุยก่อนหน้านี้]' : '[คำถามก่อนหน้านี้ ตอบครบแล้ว ใช้ดูบริบทเท่านั้น ห้ามตอบหรือทวนซ้ำ]';

            return $label.' '.implode(' ', $asked)
                ."\n\n[ข้อความล่าสุด ตอบเฉพาะข้อความนี้]\n".$latest;
        }

        if (empty($history) && $summary === '') {
            return $latest;
        }

        $lines = [];
        if ($summary !== '') {
            $lines[] = '[บทสรุปที่เคยคุยกันไว้ก่อนหน้า] '.$summary;
        }

        // หั่นเหลือเฉพาะเทิร์นที่ replay เข้า prompt ตรงนี้ที่เดียว
        // (ตัวที่โหลดมาจากตารางมีได้ถึง STORE_MAX_TURNS เพื่อให้ตัวย่อมีของให้สรุป)
        $history = array_values(array_slice($history, -($needsContext ? self::TRANSCRIPT_MAX_TURNS : self::TRANSCRIPT_SHORT_TURNS)));

        foreach ($history as $i => $turn) {
            $isEve = ($turn['role'] ?? 'user') === 'assistant';
            $content = $this->sanitizeTurnContent((string) ($turn['content'] ?? ''));
            // แอดมิน (intent = null) อ่านรายงานเก่าประกอบ จึงไม่ตัด
            if ($intent !== null && $isEve && $i < count($history) - 1 && mb_strlen($content) > self::REPLAY_OLD_REPLY_CHARS) {
                $content = mb_substr($content, 0, self::REPLAY_OLD_REPLY_CHARS).'...';
            }
            $lines[] = ($isEve ? 'Eve' : 'ลูกค้า').': '.$content;
        }
        if ($intent !== null) {
            $lines[] = '[ตอบเฉพาะข้อความล่าสุด ไม่ทวนสิ่งที่ตอบไปแล้ว]';
        }
        $lines[] = 'ลูกค้า: '.$latest;
        $lines[] = 'Eve:';

        return implode("\n", $lines);
    }

    /**
     * ใครควรถูก "จำ" ลงตาราง
     *
     * - guest (ไม่ล็อกอิน) → null เสมอ = ไม่เก็บอะไรเลยฝั่งเซิร์ฟเวอร์
     *   เหตุผล: ยืนยันตัวตนไม่ได้ → ลบตามคำขอ PDPA ไม่ได้ → ห้ามเก็บตั้งแต่แรก
     * - แอดมิน → null เช่นกัน
     *   บทสนทนาฝั่งแอดมินมีตัวเลขจริงจาก EveAdminBrain (ยอดขาย/ยอดถอน) ปนอยู่
     *   ไม่ควรถูกดองไว้ในตาราง 7 วันโดยที่ไม่มีใครสั่ง
     */
    private function memoryOwnerId(EveActor $actor): ?int
    {
        if ($actor->isGuest() || $actor->isAdmin()) {
            return null;
        }

        return $actor->user?->id;
    }

    /**
     * โหลดความจำของสมาชิก (เทิร์นล่าสุด + บทสรุปเทิร์นเก่า)
     *
     * guest: ไม่แตะฐานข้อมูลเลย ได้แค่ความต่อเนื่องภายในหน้าเดียว จากประวัติที่ไคลเอนต์ส่งมา
     * สมาชิก: อ่านแถวของตัวเอง ถ้าเกิน 7 วันให้ลบทิ้งทันที (self-heal ไม่ต้องรอ cron)
     *
     * ถ้าแถวว่าง/DB ล่ม จะถอยไปใช้ประวัติจากไคลเอนต์แบบเดียวกับ guest
     * — ยอมรับได้เพราะกรองเหลือเฉพาะ role=user อยู่แล้ว และดีกว่าปล่อยให้ Eve ความจำเสื่อมสนิท
     *
     * @param  array<int,array>  $clientHistory
     * @return array{0:array<int,array{role:string,content:string,ts?:int}>,1:string} [ประวัติ, บทสรุป]
     */
    private function loadMemberMemory(?int $userId, array $clientHistory): array
    {
        // ── guest ── ไม่มีการอ่าน/เขียนฝั่งเซิร์ฟเวอร์
        if ($userId === null) {
            return [$this->boundTranscript($this->seedFromClient($clientHistory)), ''];
        }

        try {
            $row = EveMemberMemory::where('user_id', $userId)->first();

            if ($row !== null) {
                if ($row->isExpired(self::MEMORY_DAYS)) {
                    $row->delete();   // หมดอายุ → ลบทิ้ง แล้วเริ่มใหม่เหมือนคนไม่เคยคุย
                } else {
                    // ⚠️ ต้องอ่านเทิร์นเต็มตามที่เก็บไว้ (STORE_MAX_TURNS) ห้ามตัดเหลือ 12 ตรงนี้
                    //    ถ้าตัดตั้งแต่ตอนโหลด ค่าที่ถูกเขียนกลับก็จะไม่เกิน 14 เทิร์นตลอดกาล
                    //    → ตัวย่อใน eve:memory-maintain (เกณฑ์ 32) ไม่มีวันทำงาน และ summary ว่างถาวร
                    //    การหั่นเหลือ TRANSCRIPT_MAX_TURNS ทำตอนประกอบ prompt ใน buildUserMessage() แทน
                    return [
                        $this->boundTranscript($row->turns ?? [], self::STORE_MAX_TURNS),
                        (string) ($row->summary ?? ''),
                    ];
                }
            }
        } catch (Throwable $e) {
            // DB ล่ม → ถือว่าไม่มีความจำ (ห้ามบล็อกการคุย)
        }

        return [$this->boundTranscript($this->seedFromClient($clientHistory)), ''];
    }

    /**
     * รับประวัติจากไคลเอนต์ได้ "เฉพาะ role=user" เท่านั้น
     *
     * 🔒 ด่านกัน Prompt Injection (ของเดิม ห้ามผ่อน)
     *    ข้อความของลูกค้าเองไม่มีอำนาจสั่งงานอยู่แล้ว (เท่ากับพิมพ์เข้ามาใหม่)
     *    แต่เทิร์นของ Eve (assistant) ถ้ารับจากไคลเอนต์ ผู้โจมตีจะปลอมคำพูดของ Eve
     *    เพื่อล้มกฎใน system prompt ได้
     *
     * @param  array<int,array>  $clientHistory
     * @return array<int,array{role:string,content:string}>
     */
    private function seedFromClient(array $clientHistory): array
    {
        $seed = [];
        foreach ($clientHistory as $turn) {
            if (! is_array($turn) || ($turn['role'] ?? '') !== 'user') {
                continue;   // 🔒 ทิ้งเทิร์น assistant ที่ไคลเอนต์ส่งมาทั้งหมด
            }
            $content = $this->sanitizeTurnContent((string) ($turn['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $seed[] = ['role' => 'user', 'content' => $content];
        }

        return $seed;
    }

    /**
     * บันทึกเทิร์นล่าสุด (ลูกค้า + Eve) ลงความจำของสมาชิก
     *
     * บรรทัดแรกคือหัวใจของข้อกำหนด "คนทั่วไปไม่ต้องจำ" — guest/แอดมิน ออกทันที ไม่เขียนอะไรเลย
     */
    private function saveMemberMemory(?int $userId, array $history, string $userMessage, string $reply): void
    {
        if ($userId === null) {
            return;
        }

        try {
            $now = now();
            $history[] = ['role' => 'user', 'content' => $this->sanitizeTurnContent($userMessage), 'ts' => $now->getTimestamp()];
            $history[] = ['role' => 'assistant', 'content' => $this->sanitizeTurnContent($reply), 'ts' => $now->getTimestamp()];

            $turns = $this->boundTranscript($history, self::STORE_MAX_TURNS);

            // ⚠️ updateOrCreate เป็น SELECT-แล้ว-INSERT ไม่ใช่ atomic
            //    ลูกค้ากดส่งรัวสองที = สองคำขอพลาด SELECT พร้อมกัน ตัวหลัง INSERT ชน unique (23000)
            //    จับไว้แล้ววนอัปเดตซ้ำ ไม่งั้นเทิร์นนั้นจะหายเงียบ
            try {
                $row = EveMemberMemory::firstOrCreate(
                    ['user_id' => $userId],
                    ['turns' => [], 'turn_count' => 0, 'last_message_at' => $now],
                );
            } catch (Throwable $dup) {
                $row = EveMemberMemory::where('user_id', $userId)->first();
                if ($row === null) {
                    throw $dup;
                }
            }

            $row->forceFill([
                'turns' => $turns,
                'turn_count' => (int) $row->turn_count + 2,
                'last_message_at' => $now,
            ])->save();
        } catch (Throwable $e) {
            // best-effort — ความจำหายได้ แต่ห้ามทำให้การตอบลูกค้าล้ม
        }
    }

    /**
     * ตัดประวัติให้เหลือไม่เกินจำนวนเทิร์นที่กำหนด + ล้างรูปแบบให้ปลอดภัย
     *
     * @param  int|null  $max  ค่าเริ่มต้น = จำนวนที่ replay เข้า prompt (ตอนเก็บลงตารางส่ง STORE_MAX_TURNS)
     * @return array<int,array{role:string,content:string,ts?:int}>
     */
    private function boundTranscript(array $history, ?int $max = null): array
    {
        $clean = [];
        foreach ($history as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $content = $this->sanitizeTurnContent((string) ($turn['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $row = [
                'role' => ($turn['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user',
                'content' => $content,
            ];
            // เวลาของเทิร์น — ใช้กันคำค้นเก่าข้ามวันถูกปลุกกลับมา (ดู RECALL_MAX_AGE_HOURS)
            if (isset($turn['ts']) && is_numeric($turn['ts'])) {
                $row['ts'] = (int) $turn['ts'];
            }
            $clean[] = $row;
        }

        return array_slice($clean, -($max ?? self::TRANSCRIPT_MAX_TURNS));
    }

    /**
     * ล้างเนื้อความ 1 เทิร์นก่อนนำไปต่อ prompt/เก็บแคช
     *
     * 🔒 ยุบขึ้นบรรทัดใหม่ให้เป็นช่องว่าง: กันลูกค้าพิมพ์ข้อความหลายบรรทัดในรูปแบบ
     *    "\nEve: (คำพูดปลอม)\nลูกค้า: ..." เพื่อปลอมบทสนทนาซ้อนเข้าไปใน prompt
     */
    private function sanitizeTurnContent(string $content): string
    {
        // ⚠️ ใช้หลักเดียวกับ scrubInternalArtifacts(): preg_replace ที่มี /u
        //    จะคืน null ถ้าเจอ UTF-8 เพี้ยน (เช่นลูกค้าวางข้อความจากที่อื่นมา)
        //    ถ้า cast เป็น (string) ตรงๆ จะกลายเป็น '' = ข้อความลูกค้าหายทั้งเทิร์น
        //    → เก็บของเดิมไว้ดีกว่าทำหาย
        $collapsed = preg_replace('/\s+/u', ' ', $content);
        $content = is_string($collapsed) ? $collapsed : $content;
        $content = trim($content);

        return mb_substr($content, 0, self::TRANSCRIPT_MAX_CHARS);
    }

    /**
     * 🧼 ล้างข้อความก่อนส่งถึงลูกค้า — เศษแท็กเครื่องมือ + ป้ายความเสี่ยงภายใน
     *
     * ทำไมต้องมี: ป้ายอย่าง MENTAL_FRAGILE / SCAM_VICTIM / DISRUPTIVE_TROLL ฯลฯ
     * เป็น "ป้ายประเมินความเสี่ยงภายใน" ของระบบ persona ไม่ใช่ข้อความสำหรับลูกค้า
     * ถ้าหลุดออกไปแม้แต่คำเดียว ลูกค้าจะเห็นว่าเราแปะป้ายตัดสินเขาไว้ = เหตุละเมิดความเป็นส่วนตัวทันที
     * เช่นเดียวกับแท็ก [FIND: ...] / [REMEMBER: ...] ที่เป็นกลไกภายใน ลูกค้าไม่ควรเห็น
     */
    /**
     * ตัดอีโมจิ/สัญลักษณ์ภาพออกจากข้อความ (เก็บตัวอักษรไทย/อังกฤษ/ตัวเลข/เครื่องหมายวรรคตอนไว้ครบ)
     * public static เพื่อให้เทสต์และจุดอื่นที่ส่งข้อความของ Eve ใช้ร่วมกันได้
     */
    public static function stripEmoji(string $text): string
    {
        $out = preg_replace(
            '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}\x{20E3}\x{E0020}-\x{E007F}]/u',
            '',
            $text
        );
        if (! is_string($out)) {
            return $text;   // UTF-8 เพี้ยน → คงข้อความเดิม ดีกว่าคำตอบหายทั้งก้อน
        }
        $out = preg_replace('/[ \t]{2,}/u', ' ', $out) ?? $out;
        $out = preg_replace('/ +\n/u', "\n", $out) ?? $out;

        return trim($out);
    }

    private function scrubInternalArtifacts(string $reply): string
    {
        // ถ้า regex ล้ม (เช่นข้อความจากโมเดลมี UTF-8 เพี้ยน) preg_replace คืน null →
        // ต้องคงข้อความเดิมไว้ ห้าม cast เป็น '' ไม่งั้นคำตอบของลูกค้าหายทั้งก้อน
        $apply = static function (string $pattern, string $replacement, string $subject): string {
            $out = preg_replace($pattern, $replacement, $subject);

            return is_string($out) ? $out : $subject;
        };

        // 1) แท็กเครื่องมือแบบปิดวงเล็บครบ
        $reply = $apply('/\[\s*(?:FIND|REMEMBER)\s*:[^\]]*\]/iu', ' ', $reply);
        // 2) เศษแท็กที่ปิดวงเล็บไม่ครบ — ลบเฉพาะ "หัวแท็ก" พอ (ไม่กินเนื้อความที่เหลือ)
        $reply = $apply('/\[\s*(?:FIND|REMEMBER)\s*:?\s*/iu', ' ', $reply);

        // 3) ป้ายความเสี่ยงภายใน (ห้ามหลุดถึงลูกค้า)
        foreach (self::INTERNAL_LABELS as $label) {
            $reply = $apply('/\b'.preg_quote($label, '/').'\b/i', ' ', $reply);
        }

        // 4) อีโมจิ — เจ้าของสั่ง (2026-12-20) น้อง Eve ห้ามใช้อีโมจิในการสนทนาเลย
        //    prompt สั่งไว้แล้ว แต่โมเดลเผลอใส่ได้ → ตัดทิ้งที่ด่านสุดท้ายนี้เสมอ
        $reply = self::stripEmoji($reply);

        // 5) เก็บกวาดวงเล็บ/ช่องว่างที่เหลือค้าง
        $reply = $apply('/\[\s*\]/u', ' ', $reply);
        $reply = $apply('/[ \t]{2,}/u', ' ', $reply);
        $reply = $apply('/\n{3,}/u', "\n\n", $reply);

        return trim($reply);
    }

    /**
     * นับ/ตรวจโควตาการใช้งานต่อวัน — คืน false เมื่อใช้ครบแล้ว
     *
     * นับตาม user id เมื่อล็อกอิน ไม่งั้นนับตาม IP (hash) · หมดอายุอัตโนมัติสิ้นวัน
     */
    private function consumeDailyQuota(Request $request, ?int $userId, ?EveActor $actor = null): bool
    {
        // โควตาตามระดับผู้ใช้ — แอดมินปรับได้เองที่หน้าตั้งค่า Eve (default: แอดมิน 500 / ผู้ขาย 200 / ลูกค้า 120 / ผู้เยี่ยมชม 60)
        $limit = $actor
            ? EveConfig::quotaFor($actor->tier)
            : ($userId ? self::DAILY_CAP_MEMBER : self::DAILY_CAP_GUEST);
        $who = $userId ? 'u'.$userId : 'ip-'.sha1((string) $request->ip());
        $key = 'eve:chat:daily:'.$who.':'.now()->format('Ymd');

        try {
            Cache::add($key, 0, now()->endOfDay());
            $used = (int) Cache::increment($key);

            return $used <= $limit;
        } catch (Throwable $e) {
            // แคชล่ม = ไม่บล็อกลูกค้า (throttle รายนาทีของ route ยังทำงานอยู่)
            return true;
        }
    }

    /**
     * บทสอนของหน้านี้ที่ตรงกับสิ่งที่ถาม (ว่าง = ไม่ได้ถามวิธีใช้ หรือถามเรื่องของหน้าอื่น)
     *
     * @param  array<int,array<string,mixed>>  $pageTours
     * @param  array<int,array<string,mixed>>  $menus
     * @return array<int,array<string,mixed>>
     */
    private function relevantTours(EveIntent $intent, array $pageTours, array $menus, ?string $routeName): array
    {
        if ($pageTours === [] || ! $intent->is(EveIntent::HOWTO, EveIntent::MENU)) {
            return [];
        }

        // ถามถึงหน้านี้เอง หรือหน้าในหมวดเดียวกัน (seller.products.index กับ seller.products.create)
        $section = fn (?string $route): string => implode('.', array_slice(explode('.', (string) $route), 0, 2));
        if ($menus === [] || in_array($section($routeName), array_map(fn ($m) => $section($m['route']), $menus), true)) {
            return $pageTours;
        }

        // หน้านี้มีหลายบท → เลือกบทที่ชื่อพูดถึงเรื่องเดียวกัน
        return array_values(array_filter($pageTours, function (array $tour) use ($menus): bool {
            foreach ($menus as $menu) {
                foreach ($menu['hits'] ?? [] as $word) {
                    if (mb_strlen($word) >= 4 && str_contains(preg_replace('/\s+/u', '', $tour['title'].($tour['summary'] ?? '')) ?? '', $word)) {
                        return true;
                    }
                }
            }

            return false;
        }));
    }

    /**
     * บล็อก prompt บอกเรื่องบทสอนที่ตรงคำถาม — AI จะได้ชวนกดปุ่มสอนแทนการอธิบายยาว
     *
     * @param  array<int,array<string,mixed>>  $tours
     */
    private function buildTourHintBlock(array $tours): string
    {
        if ($tours === []) {
            return '';
        }

        return '[บทสอนบนหน้านี้] '.implode(' / ', array_map(fn ($t) => $t['title'], $tours))
            .'. สรุปวิธีทำ 1-2 ประโยค แล้วบอกว่ากดบทสอนด้านล่างให้ Eve พาทำทีละขั้นบนหน้าจอได้ (ระบบแสดงปุ่มให้เอง).';
    }

    /**
     * เดาอารมณ์จากคำตอบ เพื่อให้ widget เปลี่ยนสีหน้า Eve
     */
    private function guessMood(string $reply): string
    {
        $t = mb_strtolower($reply);
        if (preg_match('/(ขออภัย|เสียใจ|ขัดข้อง|ไม่ได้|ไม่สามารถ)/u', $t)) {
            return 'concerned';
        }
        if (preg_match('/(เจอแล้ว|ได้เลย|เยี่ยม|ดีจัง|ยินดี|จัดให้|ขอบคุณ)/u', $t)) {
            return 'happy';
        }
        if (preg_match('/(\?|งบ|รุ่นไหน|แบบไหน|สีอะไร|รอสักครู่|กำลังหา|ขอเช็ก|ขอตรวจ)/u', $t)) {
            return 'thinking';
        }

        return 'happy';
    }

    /**
     * ตรวจแท็ก [FIND: คำค้น | งบ] จากคำตอบ AI → ค้นสินค้าจริง → คืน [reply, products, mood, search]
     *
     * 🚨 กฎเหล็กของเมธอดนี้: **"พูดว่าจะหา = ต้องค้นจริง หรือไม่ก็ถามกลับ — ห้ามจบแบบเงียบ"**
     *    เดิมถ้าดึงคำค้นไม่ได้ ระบบจะไม่ค้นและไม่ต่อข้อความใดๆ → ลูกค้าเห็นแค่
     *    "เดี๋ยว Eve หาให้นะคะ รอสักครู่ค่ะ" แล้วเงียบตลอดกาล (ไม่มีระบบส่งผลตามหลัง)
     *    จึงมีด่าน promise-guard 3 ชั้นด้านล่าง
     *
     * @param  array<int,array{role:string,content:string}>  $history  ประวัติฝั่งเซิร์ฟเวอร์ (เทิร์นก่อนหน้า)
     * @param  bool  $allowIntentFallback  false = ค้นเฉพาะเมื่อ AI ปล่อยแท็ก [FIND:] เท่านั้น
     *                                     (ใช้ตอนลูกค้าถามเรื่องบัญชีตัวเอง ไม่ใช่หาของ)
     * @param  EveIntent|null  $intent  ผลอ่านเจตนา (ของที่คุยค้างไว้ / เป็นของกินหรือไม่)
     * @return array{0:string, 1:array, 2:string, 3:?array}
     */
    private function runProductSearch(
        string $reply,
        string $userMessage,
        ?int $userId,
        array $history = [],
        bool $allowIntentFallback = true,
        ?EveIntent $intent = null
    ): array {
        // ดึงคำค้น + งบจากแท็ก (ทนทานต่อ noise: "500 บาท", "1,500", "~500", case-insensitive, เว้นวรรครอบ :|)
        $query = null;
        $budget = null;
        if (preg_match('/\[\s*FIND\s*:\s*([^\]|]+?)\s*(?:\|\s*([^\]]*?))?\s*\]/iu', $reply, $m)) {
            $query = trim($m[1]);
            if (isset($m[2])) {
                $num = preg_replace('/[^0-9.]/', '', $m[2]);   // '500 บาท'/'1,500' → 500/1500 · 'ไม่จำกัด' → ''
                $budget = ($num !== '' && (float) $num > 0) ? (float) $num : null;
            }
        }

        // ⚠️ ลบแท็ก [FIND...] "เสมอ" ก่อน return — ไม่ว่าจะ parse งบได้หรือไม่ กันแท็กดิบหลุดให้ลูกค้าเห็น
        $reply = trim((string) preg_replace('/\[\s*FIND\s*:[^\]]*\]/iu', '', $reply));

        // 💭 "อยากได้แฟน" — โมเดลเล็กเผลอสั่งค้นได้ ห้ามตอบว่า "ยังไม่เจอแฟนในร้าน" และห้ามจดเป็นของที่ลูกค้าอยากได้
        if ($query !== null && \App\Services\Marketplace\ProductQueryParser::isAbstractWish($query)) {
            $query = null;
            $allowIntentFallback = false;
        }

        // 🙅 ปิดการเดาเจตนาเมื่อรู้แน่ว่าลูกค้าถามเรื่องบัญชีตัวเอง — แท็ก [FIND:] ข้างบนยังใช้ได้ปกติ
        if (! $allowIntentFallback) {
            if ($query === null || $query === '') {
                return [$reply !== '' ? $reply : 'ได้เลยค่ะ', [], $this->guessMood($reply), null];
            }

            // AI ตั้งใจสั่งค้นมาเอง → ต้องรายงานผลให้ครบเหมือนเส้นทางปกติ (เจอ/ไม่เจอ ห้ามเงียบ)
            $products = $this->searchCatalog($query, $budget);
            $search = ['query' => $query, 'budget' => $budget, 'count' => count($products)];

            if (empty($products)) {
                $this->recordWish($query, $budget, $userId);
                if ($search['sourcing'] = $this->startSourcing($query, $budget, $userId)) {
                    return [trim($reply."\n\n".$this->sourcingReply($query)), [], 'thinking', $search];
                }
                $reply = trim($reply."\n\nค้นให้แล้วนะคะ แต่ยังไม่เจอ \"{$query}\" ในร้านค่ะ Eve จดไว้ให้ทีมงานหามาเพิ่มแล้วนะคะ");
            }

            return [$reply !== '' ? $reply : 'ได้เลยค่ะ', $products, $this->guessMood($reply), $search];
        }

        // ⭐ ชั้นที่ 1 — ถ้า AI ไม่ปล่อยแท็ก แต่ลูกค้าสื่อว่าอยากได้/หาสินค้า
        //    → ดึงคำค้นจาก "ข้อความลูกค้า" เองแล้วค้นให้เสมอ (โมเดลเล็กมักไม่ใส่แท็ก จึงต้องไม่พึ่งมัน)
        [$intentQuery, $intentBudget] = $this->extractSearchIntent($userMessage);
        if ($budget === null) {
            $budget = $intentBudget;   // งบจากข้อความลูกค้าใช้ได้เสมอ แม้คำค้นจะมาจากที่อื่น
        }
        // คุยทั่วไป (อ่านไม่ออกว่าหาของ) → ไม่ค้นจากคำในข้อความเอง รอดูว่า Eve รับปากจะหาไหมที่ด่านถัดไป
        $wantsProduct = $intent === null || $intent->is(EveIntent::PRODUCT);
        if (($query === null || $query === '') && $wantsProduct) {
            $query = $intent?->carriedQuery !== null
                ? $this->continueQuery($intent->carriedQuery, $userMessage)
                : $intentQuery ?? ($intent !== null ? $this->extractSearchIntent($userMessage, true)[0] : null);
        }

        // 🚨 ชั้นที่ 2-3 — "ด่านกันเงียบ": Eve พูดไปแล้วว่ากำลังหา/จะหาให้ แต่ยังไม่ได้คำค้น
        //
        // ⚠️ ต้องกันเคส "สัญญาคนละเรื่อง" ด้วย: ลูกค้าถาม "ส่งของกี่วันคะ" แล้ว Eve ตอบ "เดี๋ยวเช็กให้นะคะ"
        //    ก็เข้าเงื่อนไข "สัญญา" เหมือนกัน แต่ไม่ใช่การหาสินค้า — ถ้าปล่อยผ่านจะไปขุดของจากประวัติ
        //    มาโชว์ทั้งที่เขาถามเรื่องขนส่ง (คำตอบเรื่องขนส่งมีอยู่แล้วในข้อความ = ไม่ใช่ทางตัน)
        $promised = $this->replyPromisesSearch($reply) && ! $this->looksLikeNonProductTalk($userMessage);

        if (($query === null || $query === '') && $promised) {
            // ชั้นที่ 2: ผ่อนกฎคำสัญญาณ — ลูกค้าพิมพ์ชื่อของเปล่าๆ ("หูฟังบลูทูธ", "สนใจปี่เซียะ")
            //           ปลอดภัยเพราะใช้เฉพาะตอน AI ตีความแล้วว่าเป็นการขอหาของ
            [$relaxedQuery, $relaxedBudget] = $this->extractSearchIntent($userMessage, true);
            if ($relaxedQuery !== null) {
                $query = $relaxedQuery;
                $budget ??= $relaxedBudget;
            } else {
                // ชั้นที่ 3: ย้อนดูเทิร์นก่อนหน้าของลูกค้า
                //           เคสจริง: Eve ถาม "งบเท่าไหร่คะ" ลูกค้าตอบ "500 บาท"
                //           ข้อความล่าสุดไม่มีชื่อสินค้าเลย → ต้องหยิบของที่คุยค้างไว้มาค้นต่อ
                $query = $this->recallQueryFromHistory($history);
            }
        }

        $products = [];
        $mood = $this->guessMood($reply);
        $search = null;

        if ($query !== null && $query !== '') {
            $products = $this->searchCatalog($query, $budget);
            $search = [
                'query' => $query,
                'budget' => $budget,
                'count' => count($products),
            ];

            if (empty($products) && $intent?->food) {
                // 🍜 ของกินไม่ได้ขายในคลังสินค้าออนไลน์อยู่แล้ว → พาไปตลาดไทยพร้อม ไม่ใช่จดให้ทีมงานไปหามาขาย
                $reply = trim($reply."\n\nของกินและของสดดูได้ที่ตลาดไทยพร้อมค่ะ เลือกร้านใกล้บ้านได้เลย");
                $search = null;
            } elseif (empty($products)) {
                $this->recordWish($query, $budget, $userId);
                // 🙏 จริงใจ + บอกชัดว่า "จดให้ทีมงานแล้ว" (wish มีผลจริง — แอดมินเห็นในเมนูของที่ลูกค้าอยากได้)
                //    แต่ไม่สัญญากรอบเวลา เพราะยังไม่มีระบบแจ้งกลับอัตโนมัติเมื่อของเข้า
                $search['sourcing'] = $this->startSourcing($query, $budget, $userId);
                $reply = trim($reply."\n\n".($search['sourcing'] ? $this->sourcingReply($query) : "ค้นให้แล้วนะคะ แต่ตอนนี้ยังไม่เจอ \"{$query}\" ในร้านค่ะ Eve จดรายการนี้ส่งให้ทีมงานหามาเพิ่มแล้วนะคะ ระหว่างนี้ลองบอกยี่ห้อ/รุ่น หรือพิมพ์คำค้นอื่นดูได้ค่ะ"));
                $mood = 'thinking';
            } else {
                $reply = trim($reply."\n\nเจอ ".count($products).' รายการที่น่าจะใช่ค่ะ ลองดูเลยนะคะ — ถ้าใช่กด "ดูสินค้า" ได้เลย หรืออยากให้หาแบบอื่นก็บอกได้ค่ะ');
                $mood = 'happy';
            }
        } elseif (($promised || $intent?->is(EveIntent::PRODUCT)) && ! $this->replyAlreadyAsks($reply)) {
            // ❗ สัญญาว่าจะหาแต่ไม่มีคำค้นเลย และก็ไม่ได้ถามอะไรกลับด้วย = ทางตัน (อาการ "เงียบไปเลย")
            //    ต้องถามกลับให้ชัดเสมอ ลูกค้าจะได้รู้ว่าต้องทำอะไรต่อ ไม่ใช่นั่งรอเก้อ
            Log::info('Eve: สัญญาว่าจะค้นแต่ดึงคำค้นไม่ได้ → ถามกลับแทนการเงียบ', [
                'message_preview' => mb_substr($userMessage, 0, 80),
            ]);

            $reply = trim($reply."\n\nรบกวนบอกชื่อสินค้าที่อยากได้อีกนิดได้ไหมคะ เช่น \"หูฟังบลูทูธ งบ 500\" เดี๋ยว Eve ค้นให้ทันทีเลยค่ะ");
            $mood = 'thinking';
        }

        if ($reply === '') {
            $reply = 'ได้เลยค่ะ';
        }

        return [$reply, $products, $mood, $search];
    }

    /**
     * ข้อความลูกค้าเป็น "เรื่องอื่นที่ไม่ใช่การหาสินค้า" หรือไม่
     *
     * ใช้ 2 ที่: (1) กันโหมดผ่อนกฎค้นมั่ว (2) กัน "สัญญาคนละเรื่อง" ไปขุดของเก่าจากประวัติมาโชว์
     */
    private function looksLikeNonProductTalk(string $message): bool
    {
        return (bool) preg_match(
            '/(สวัสดี|หวัดดี|ฮัลโหล|ขอบคุณ|ขอบใจ|ยินดี|เก่งมาก|น่ารัก|บาย|ลาก่อน|โอเค|ตกลง|ได้เลย|'
            .'สมัคร|สมาชิก|เข้าสู่ระบบ|ล็อกอิน|รหัสผ่าน|ยกเลิก|คืนเงิน|ค่าส่ง|กี่วัน|ส่งของ|ติดตามพัสดุ|'
            .'เธอคือใคร|คุณคือใคร|ชื่ออะไร|ทำอะไรได้)/u',
            $message
        );
    }

    /**
     * คำตอบของ Eve "สัญญาว่าจะไปหาของให้" หรือไม่
     *
     * ใช้เป็นสัญญาณว่า AI ตีความข้อความลูกค้าเป็น "การขอหาสินค้า" แล้ว
     * → ระบบต้องรับผิดชอบให้จบ (ค้นจริง หรือถามกลับ) ห้ามปล่อยเงียบ
     */
    private function replyPromisesSearch(string $reply): bool
    {
        if ($reply === '') {
            return false;
        }

        // ⚠️ ต้องเผื่อ "คำแทรก" ระหว่าง กำลัง/เดี๋ยว กับตัวกริยาเสมอ — โมเดลชอบพูดว่า
        //    "น้อง Eve กำลัง*ช่วยคัด*กระเป๋าให้เดี๋ยวนี้เลยค่ะ" / "กำลัง*ช่วยเลือก*ปี่เซียะ..."
        //    (ยืนยันจากคำตอบจริงบน prod) ถ้าจับแค่ "กำลังหา|กำลังค้น" ติดกันจะหลุดทั้งคู่
        //    = กลับไปเงียบเหมือนเดิมทั้งที่แก้แล้ว
        return (bool) preg_match(
            '/(กำลัง[^\n]{0,12}(?:ค้น|หา|จัดหา|เลือก|คัด|ดูให้)|ขอเวลา|เดี๋ยว[^\n]{0,14}(?:หา|ค้น|จัด|เลือก|คัด)|'
            .'(?:หา|ค้น|จัดหา|เลือก|คัด)ให้|รอสักครู่|รอแป๊บ|สักครู่นะคะ|ให้ทีมงาน|จัดให้|'
            .'ไปดูให้|ขอดูให้|เช็กให้|ตรวจสอบให้|เดี๋ยวนี้เลย)/u',
            $reply
        );
    }

    /**
     * คำตอบของ Eve "ถามกลับ" อยู่แล้วหรือไม่ (งบ/ยี่ห้อ/รุ่น/แบบไหน)
     *
     * ถ้าถามอยู่แล้ว ไม่ต้องต่อท้ายคำถามซ้ำอีก — ลูกค้ารู้อยู่แล้วว่าต้องตอบอะไร
     */
    private function replyAlreadyAsks(string $reply): bool
    {
        return (bool) preg_match(
            '/(\?|ไหมคะ|มั้ยคะ|อะไรคะ|แบบไหน|รุ่นไหน|ยี่ห้อ|งบ|ประมาณเท่าไหร่|เท่าไหร่|กี่บาท|สีอะไร)/u',
            $reply
        );
    }

    /**
     * ย้อนหา "คำค้นสินค้า" จากเทิร์นก่อนหน้าของลูกค้า
     *
     * เคสจริงที่ทำให้เงียบ: Eve ถามงบ → ลูกค้าตอบ "500 บาท" → ข้อความล่าสุดไม่มีชื่อสินค้า
     * ต้องหยิบสินค้าที่คุยค้างไว้ก่อนหน้ามาค้นต่อ ไม่งั้นบทสนทนาตายกลางคัน
     *
     * ⚠️ ตั้งแต่ความจำสมาชิกยืดเป็น 7 วัน ต้องกรองอายุเทิร์นด้วย
     *    ไม่งั้นลูกค้าพิมพ์ "500 บาท" วันนี้ แล้วระบบไปปลุกคำค้นของเมื่อวันอังคารขึ้นมา
     *    โชว์การ์ดสินค้าที่ไม่เกี่ยวกับเรื่องที่กำลังคุยอยู่เลย
     *    เทิร์นที่ไม่มี ts (ของเก่าก่อนอัปเกรด / มาจากไคลเอนต์) ถือว่าใช้ได้ตามเดิม
     *
     * @param  array<int,array{role:string,content:string,ts?:int}>  $history
     */
    private function recallQueryFromHistory(array $history): ?string
    {
        // ดูย้อนหลังไม่เกิน 6 เทิร์นล่าสุดพอ — เก่ากว่านั้นมักเป็นคนละเรื่องแล้ว
        $recent = array_slice($history, -6);
        $oldestAllowed = now()->subHours(self::RECALL_MAX_AGE_HOURS)->getTimestamp();

        foreach (array_reverse($recent) as $turn) {
            if (($turn['role'] ?? '') !== 'user') {
                continue;
            }

            // เทิร์นข้ามวัน = คนละบทสนทนา ห้ามเอาคำค้นเก่ามาใช้ต่อ
            if (isset($turn['ts']) && (int) $turn['ts'] < $oldestAllowed) {
                continue;
            }

            $content = (string) ($turn['content'] ?? '');

            // ลองแบบมีคำสัญญาณก่อน (แม่นกว่า) แล้วค่อยผ่อนกฎ
            [$q] = $this->extractSearchIntent($content);
            if ($q === null) {
                [$q] = $this->extractSearchIntent($content, true);
            }

            if ($q !== null) {
                return $q;
            }
        }

        return null;
    }

    /**
     * คำค้นของข้อความที่ต่อจากสินค้าเดิม: "สีดำ" / "ยี่ห้อ sony" ต่อท้ายของเดิม · "500 บาท" / "ถูกกว่านี้" ใช้ของเดิม
     */
    private function continueQuery(string $carried, string $userMessage): ?string
    {
        [$query] = $this->extractSearchIntent($carried);
        $query ??= $this->extractSearchIntent($carried, true)[0];
        if ($query !== null && preg_match('/(?:สี|ไซส์|ไซซ์|ขนาด|ยี่ห้อ|แบรนด์|รุ่น)\s*[^\s]{1,20}/u', $userMessage, $m)
            && ! preg_match('/(อะไร|ไหน|นี้|นั้น|อื่น)/u', $m[0])) {
            $detail = preg_replace('/(ค่ะ|คะ|ครับ|จ้า|นะ|ก็ได้|ได้ไหม)+$/u', '', $m[0]) ?? $m[0];
            $query .= ' '.trim(preg_replace('/^(ยี่ห้อ|แบรนด์|รุ่น)\s*/u', '', $detail) ?? $detail);
        }

        return $query;
    }

    /**
     * ดึง "เจตนาหาสินค้า + คำค้น + งบ" จากข้อความลูกค้าเอง (ไม่พึ่งแท็ก [FIND:] ของ AI)
     *
     * ⚠️ เหตุผล: โมเดล chat เล็ก (เช่น gemini-flash-lite) มักไม่ปล่อยแท็ก →
     *    เดิม Eve ตอบ "กำลังหาให้ค่ะ" แต่ไม่เคยค้นจริง → ลูกค้าเห็นเป็น "ค้างไปเลย"
     *    เมธอดนี้การันตีว่าถ้าลูกค้าสื่อว่าอยากได้ของ ระบบจะค้น catalog ให้เสมอ
     *
     * 🇹🇭 ความปลอดภัยภาษาไทย: ตัดคำสั่ง/คำเติม "เฉพาะหัว/ท้ายประโยค" (anchored ^ $) เท่านั้น
     *    ห้าม str_replace ทั้งสตริง — "หา" เป็น substring ของ "อาหาร", "มี" ของ "มีด", "ขอ" ของ "ของ"
     *    จึงไม่ใส่ มี/ขอ/ดู ในรายการตัดหัว (อันตราย) — ใช้คำประสมที่ชัดแทน เช่น "ขอดู"
     *
     * @param  bool  $relaxed  ผ่อนกฎ "ต้องมีคำสัญญาณ" — ใช้เฉพาะตอน AI ตีความแล้วว่าลูกค้าขอหาของ
     *                         (ลูกค้าพิมพ์ชื่อของเปล่าๆ เช่น "หูฟังบลูทูธ" ไม่มีคำว่าหา/อยากได้เลย)
     * @return array{0: ?string, 1: ?float} [คำค้น (null = ไม่ใช่การหาสินค้า), งบ]
     */
    private function extractSearchIntent(string $message, bool $relaxed = false): array
    {
        $q = trim((string) preg_replace('/\s+/u', ' ', $message));
        if ($q === '') {
            return [null, null];
        }

        // 💰 ดึงงบ "ก่อน" ด่านคำสัญญาณเสมอ — ข้อความอย่าง "500 บาท" (ตอบคำถามงบของ Eve)
        //    ไม่มีชื่อสินค้าให้ค้น แต่ "งบ" ยังต้องส่งกลับไปใช้กับคำค้นที่ค้างอยู่ในประวัติ
        $budget = null;
        if (preg_match('/(?:งบ|ไม่เกิน|ภายใน|ไม่ถึง|ราคา)\s*([0-9][0-9,.]*)/u', $q, $b)
            || preg_match('/([0-9][0-9,.]*)\s*บาท/u', $q, $b)) {
            $num = (float) preg_replace('/[^0-9.]/', '', $b[1]);
            $budget = $num > 0 ? $num : null;
        } elseif (preg_match('/(?:งบ|ไม่เกิน|ภายใน|ไม่ถึง|ราคา)?\s*(หนึ่ง|สอง|สาม|สี่|ห้า|หก|เจ็ด|แปด|เก้า)?(ร้อย|พัน|หมื่น)/u', $q, $b)) {
            // คนพิมพ์ "ไม่เกินสองพัน" มากพอๆ กับ "2000"
            $digit = ['' => 1, 'หนึ่ง' => 1, 'สอง' => 2, 'สาม' => 3, 'สี่' => 4, 'ห้า' => 5, 'หก' => 6, 'เจ็ด' => 7, 'แปด' => 8, 'เก้า' => 9][$b[1] ?? ''];
            $budget = (float) $digit * ['ร้อย' => 100, 'พัน' => 1000, 'หมื่น' => 10000][$b[2]];
        }

        // 🚫 ทักทาย/ขอบคุณ/ถามเรื่องระบบ → ไม่ใช่การหาสินค้าแน่นอน (กันโหมดผ่อนกฎค้นมั่ว)
        if ($this->looksLikeNonProductTalk($q)) {
            return [null, $budget];
        }

        // ต้องมีสัญญาณว่ากำลังหา/อยากได้สินค้า ไม่งั้นถือเป็นคุยเล่น/ทักทาย (ไม่ค้น)
        // ⚠️ โหมดผ่อนกฎข้ามด่านนี้ได้ เพราะมี "คำสัญญาของ Eve" เป็นสัญญาณแทนแล้ว
        if (! $relaxed && ! preg_match('/(หา|อยากได้|อยากซื้อ|อยากดู|อยากลอง|หาซื้อ|ซื้อ|ขาย|มีขาย|สนใจ|ต้องการ|มองหา|ตามหา|'
            .'มี.{0,20}(ไหม|มั้ย|ป่าว|รึเปล่า|อีก)|แนะนำ|อยากหา|ช่วยหา|ช่วยดู|ขอดู|เอา|สั่ง|รุ่นไหน|ยี่ห้อ|ราคา|งบ)/u', $q)) {
            return [null, $budget];
        }

        // ตัดวลีงบ/ราคา (มีตัวเลข = ปลอดภัย ไม่ทับชื่อสินค้า)
        $q = preg_replace('/(?:งบ|ไม่เกิน|ภายใน|ไม่ถึง|ราคาไม่เกิน|ราคา)\s*[0-9][0-9,.]*\s*(?:บาท)?/u', ' ', $q);
        $q = preg_replace('/[0-9][0-9,.]*\s*บาท/u', ' ', $q);

        // ตัดคำสั่ง "หัวประโยค" (anchored ^) ทีละชั้น — คำประสมที่ยาว/ชัดก่อน
        $q = preg_replace('/^\s*(ช่วย|รบกวน)\s*/u', '', (string) $q);
        $q = preg_replace('/^\s*(ขอถาม|สอบถาม|อยากถาม|ขอสอบถาม)\s*/u', '', (string) $q);
        $q = preg_replace('/^\s*(ขอดู|อยากได้|อยากซื้อ|อยากดู|อยากลอง|อยากหา|หาซื้อ|หาให้|ช่วยหา|ช่วยดู|แนะนำ|สนใจ|ต้องการ|มองหา|ตามหา|สั่งซื้อ|หา|ซื้อ|สั่ง|เอา)\s*/u', '', (string) $q);

        // ตัดคำลงท้าย/คำถาม "ท้ายประโยค" (anchored $)
        // หมายเหตุ: "อีก/อย่างอื่น/อื่นๆ" ต้องตัดด้วย — "มีอย่างอื่นอีกไหม" คือขอดูตัวอื่นของ "สินค้าเดิม"
        //          เหลือคำเปล่าแล้วจะไปหยิบคำค้นเดิมจากประวัติมาค้นต่อ ตรงใจกว่าค้นคำว่า "อย่างอื่น"
        // "ล่ะ/ขาย" มาจากคำขอจริงในตาราง wishes: "กระบอกใส่น้ำล่ะ" / "มีน้ำขาย" — เศษพวกนี้ทำให้ค้นไม่เจอ
        $q = preg_replace('/\s*(ราคาถูกๆ|ราคาถูก|ราคาประหยัด|เท่าไหร่|เท่าไร|ถูกๆ|ถูก|ดีๆ|สวยๆ|หน่อยค่ะ|หน่อยครับ|หน่อย|ด้วยค่ะ|ด้วยครับ|ด้วย|ให้หน่อย|ให้ที|ทีนะ|นะคะ|นะครับ|จ้า|ค่ะ|คะ|ครับ|มีขายไหม|มีขายมั้ย|มีขาย|ขายไหม|ขายมั้ย|ขาย|มีไหม|มีมั้ย|ไหม|มั้ย|ป่าว|รึเปล่า|บ้าง|อย่างอื่น|อื่นๆ|อื่น|อีก|ล่ะ|หละ|เลยสิ|เลย|สิ|อะ|อ่ะ)+\s*$/u', '', (string) $q);

        // ตัดเครื่องหมายวรรคตอนหัว-ท้าย ("เอ่อ..." → "เอ่อ") ก่อนตัดสินว่าเป็นคำค้นได้ไหม
        $q = trim((string) preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', (string) $q));
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));

        // เหลือสั้นไป / เป็นคำถามล้วน / เป็นคำอุทานลังเล → ไม่ค้น
        // (สำคัญ: คำค้นขยะจะถูกบันทึกเข้าคิว "ของที่ลูกค้าอยากได้" ของแอดมินด้วย ต้องกันตั้งแต่ตรงนี้)
        if (mb_strlen($q) < 2
            || preg_match('/^(อะไร|เท่าไหร่|เท่าไร|ยังไง|ที่ไหน|อันไหน|แบบไหน|ไง|ดี|มี|ของ|ราคา|อีก|อื่น|อย่างอื่น|'
                .'เอ่อ|เอิ่ม|อืม|อึม|อ่า|อ๋อ|เอ๊ะ|หืม|งง|โอ้|ฮะ|ฮ่ะ|555+)$/u', $q)) {
            return [null, $budget];
        }

        // ต้องมี "ตัวอักษร/ตัวเลข" อย่างน้อย 2 ตัว — กันคำค้นที่เหลือแต่สัญลักษณ์/อีโมจิ
        if (preg_match_all('/[\p{L}\p{N}]/u', $q) < 2) {
            return [null, $budget];
        }

        // ยาวผิดปกติ = เป็นประโยคเล่าเรื่อง ไม่ใช่ชื่อสินค้า → ค้นไปก็มั่ว (ปล่อยให้ไปถามกลับแทน)
        if (mb_strlen($q) > 60) {
            return [null, $budget];
        }

        return [$q, $budget];
    }

    /**
     * ค้นสินค้าใน catalog ของเรา (ตาราง products ที่เผยแพร่ขายได้จริง) — ข้อมูลสาธารณะเท่านั้น
     *
     * 🔤 ค้นข้ามภาษาไทย↔อังกฤษ: สินค้ากว่าครึ่งชื่ออังกฤษล้วน (586/1052 ณ 2026-07-27)
     *    ลูกค้าพิมพ์ "เคสมือถือ" เดิมได้ 0 ชิ้นทั้งที่ Phone Case มีขายเต็มร้าน
     *    → ขยายคำค้นด้วยพจนานุกรมคำพ้อง (config/eve_search_synonyms.php) ทั้งสองทาง
     *
     * 🎯 เรียงตามความตรง: ดึงผู้เข้ารอบมากว้างๆ แล้วให้คะแนนใน PHP —
     *    วลีเต็มในชื่อ > คำของลูกค้าในชื่อ > คำพ้องในชื่อ > ยี่ห้อ > คำอธิบาย
     *    (เดิมเรียงแค่ featured/ยอดขาย ทำให้ของที่ชื่อตรงเป๊ะจมอยู่ท้ายรายการ)
     *
     * @return array<int,array>
     */
    private function searchCatalog(string $query, ?float $budget): array
    {
        $query = trim($query);

        // 💭 (2026-08-28) "สิ่งที่คนอยากได้ในชีวิต" ≠ ของที่ขายได้ — ห้ามเอาไปค้นในคลัง
        //
        // 🚨 วัดจริงบนพร็อด: "อยากได้แฟน" → Eve ปอกเหลือคำค้น "แฟน" → เสนอ **สร้อยคอทองแท้ 18k**
        //    ให้คนที่กำลังพูดเรื่องความรัก (บอทแม่หมอกันได้แล้ว เพราะมีด่านนี้อยู่)
        //    ⇒ ใช้ตัวเดียวกันทั้งสองบอท จะได้ไม่ต้องมาไล่แก้ทีละที่อีก
        if (\App\Services\Marketplace\ProductQueryParser::isAbstractWish($query)) {
            Log::info('Eve: คำค้นเป็นสิ่งที่อยากได้ในชีวิต ไม่ใช่สินค้า — ไม่ค้น', ['query' => $query]);

            return [];
        }

        $primary = $this->tokenize($query);
        if ($primary->isEmpty()) {
            return [];
        }

        try {
            $synonyms = $this->expandSynonyms($query, $primary);
            $rows = $this->fetchCandidates($primary, $synonyms, $budget);

            // 🔁 ไม่เจอเลย → ลองตัดคำนำหน้า "มี/ดู/ขอ" แล้วค้นใหม่
            //    ตัดตรงๆ ตั้งแต่แรกไม่ได้ (บทเรียนภาษาไทย: "มี"∈มีด "ดู"∈ดูดวง)
            //    แต่ตัดเฉพาะตอน "ค้นเต็มแล้วศูนย์" ปลอดภัย — "มีดทำครัว" เจอตั้งแต่รอบแรกไม่มาถึงตรงนี้
            //    ส่วน "มีดินสอ" รอบแรกศูนย์ → ตัดเหลือ "ดินสอ" → เจอ (เคสจริงจากตาราง wishes)
            if ($rows->isEmpty() && preg_match('/^(มี|ดู|ขอ)(.{3,})$/u', $query, $m)) {
                $retry = trim($m[2]);
                if (! preg_match('/^(ดวง|อะไร|ไร)/u', $retry)) {
                    $retryPrimary = $this->tokenize($retry);
                    if ($retryPrimary->isNotEmpty()) {
                        $retrySynonyms = $this->expandSynonyms($retry, $retryPrimary);
                        $rows = $this->fetchCandidates($retryPrimary, $retrySynonyms, $budget);
                        if ($rows->isNotEmpty()) {
                            // ใช้ชุดคำที่ตัดแล้วในการให้คะแนน — คะแนนจะได้สะท้อนคำที่เจอจริง
                            $query = $retry;
                            $primary = $retryPrimary;
                            $synonyms = $retrySynonyms;
                        }
                    }
                }
            }

            if ($rows->isEmpty()) {
                return [];
            }

            // ── ให้คะแนนความตรง แล้วหยิบ 6 อันดับแรก ──
            return $rows
                ->map(fn (Product $p) => [$this->scoreProduct($p, $query, $primary, $synonyms), $p])
                ->sortByDesc(fn ($pair) => $pair[0])
                ->take(6)
                ->map(fn ($pair) => $this->toProductCard($pair[1]))
                ->values()
                ->all();
        } catch (Throwable $e) {
            Log::warning('Eve: searchCatalog failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * แตกคำค้นเป็น token (เว้นวรรคเป็นตัวคั่น — ภาษาไทยส่วนใหญ่มาเป็นก้อนเดียว)
     *
     * @return \Illuminate\Support\Collection<int,string>
     */
    private function tokenize(string $query): \Illuminate\Support\Collection
    {
        return collect(preg_split('/\s+/u', trim($query)) ?: [])
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->take(6)
            ->values();
    }

    /**
     * 🔤 ขยายคำค้นด้วยพจนานุกรมคำพ้อง (ไทย↔อังกฤษ + สะกดหลายแบบ)
     *
     * วิธีจับ: คำในกลุ่มเป็น "substring" ของคำค้นลูกค้า → หยิบคำที่เหลือทั้งกลุ่มมาช่วยค้น
     * ต้องเป็น substring ไม่ใช่ token-equality เพราะภาษาไทยไม่เว้นวรรค —
     * "หูฟังบลูทูธ" เป็น token ก้อนเดียว จะเทียบเท่ากับ "หูฟัง" ตรงๆ ไม่ได้
     *
     * คำที่จับได้เอง (เช่น "หูฟัง" ใน "หูฟังบลูทูธ") ก็ถูกเพิ่มเป็นคำค้นด้วย
     * เพื่อให้เจอ "หูฟังไร้สาย" ที่ทั้งก้อน "หูฟังบลูทูธ" ไป match ไม่ได้
     *
     * @param  \Illuminate\Support\Collection<int,string>  $primary
     * @return array<int,string> คำค้นเสริม (ไม่ซ้ำกับ primary)
     */
    private function expandSynonyms(string $query, \Illuminate\Support\Collection $primary): array
    {
        $q = mb_strtolower($query);
        $extras = [];

        foreach ((array) config('eve_search_synonyms', []) as $group) {
            if (! is_array($group)) {
                continue;
            }

            $hit = false;
            foreach ($group as $word) {
                $w = mb_strtolower(trim((string) $word));
                if (mb_strlen($w) >= 3 && mb_strpos($q, $w) !== false) {
                    $hit = true;
                    break;
                }
            }

            if ($hit) {
                foreach ($group as $word) {
                    $extras[] = mb_strtolower(trim((string) $word));
                }
            }
        }

        $primaryLower = $primary->map(fn ($t) => mb_strtolower($t))->all();

        // จำกัดจำนวน — กลุ่มใหญ่หลายกลุ่มพร้อมกันจะทำ WHERE บวมเกินจำเป็น
        return collect($extras)
            ->unique()
            ->reject(fn ($w) => $w === '' || in_array($w, $primaryLower, true))
            ->take(12)
            ->values()
            ->all();
    }

    /**
     * ดึงสินค้า "ผู้เข้ารอบ" กว้างๆ ตามคำค้นทั้งหมด (ยังไม่เรียงความตรง — ไปให้คะแนนใน PHP)
     *
     * @param  \Illuminate\Support\Collection<int,string>  $primary
     * @param  array<int,string>  $synonyms
     * @return \Illuminate\Support\Collection<int,Product>
     */
    private function fetchCandidates(\Illuminate\Support\Collection $primary, array $synonyms, ?float $budget): \Illuminate\Support\Collection
    {
        // 🏪 เงื่อนไข "ต้องเหมือนหน้าร้านเป๊ะ": publicVisible() + inStock() ตาม StorefrontController
        //    ⚠️ ห้ามเติม is_public_approved — คอลัมน์นั้นเป็นด่านของตลาดสมาชิก (User\MarketplaceController)
        //    ไม่ใช่หน้าร้านสาธารณะ เคยใส่แล้วทำให้ Eve บอก "ไม่มี" ทั้งที่ลูกค้าเห็นของบนหน้าร้าน 76 ชิ้น
        //    (รวมสินค้าขายดีอันดับ 1 "น้ำมันเครื่อง Fully Synthetic" ที่ is_public_approved=0)
        $q = Product::query()
            ->publicVisible()
            ->inStock();

        if ($budget && $budget > 0) {
            $q->where('price', '<=', $budget);
        }

        $all = $primary->merge($synonyms);

        $q->where(function ($w) use ($all) {
            foreach ($all as $t) {
                // 🔒 escape ไวลด์การ์ดของ LIKE — ลูกค้าพิมพ์ "%" หรือ "_" ต้องหมายถึงตัวอักษรนั้นจริงๆ
                //    ไม่งั้น "%%" = ตรงกับสินค้าทุกชิ้น (ผลลัพธ์มั่วไม่เกี่ยวกับที่ขอ)
                $t = addcslashes($t, '%_\\');
                $w->orWhere('name', 'like', "%{$t}%")
                    ->orWhere('brand', 'like', "%{$t}%")
                    ->orWhere('short_description', 'like', "%{$t}%");
            }
        });

        // featured/ยอดขายเป็นแค่ตัวคัดเข้ารอบ (กันของดีหลุดตอนเกิน 60) ไม่ใช่ตัวตัดสินอันดับ
        return $q->orderByDesc('is_featured')
            ->orderByDesc('sales_count')
            ->limit(60)
            ->get([
                'id', 'name', 'slug', 'price', 'main_image_url', 'is_affiliate',
                'affiliate_url', 'external_platform', 'brand', 'short_description',
                'is_featured', 'sales_count', 'variant_options', 'parent_product_id',
            ]);
    }

    /**
     * 🎯 คะแนนความตรงของสินค้า 1 ชิ้นกับคำค้น
     *
     * หลัก: คำที่ "ลูกค้าพิมพ์เอง" หนักกว่าคำพ้องที่ระบบเติมให้ · ชื่อ > ยี่ห้อ > คำอธิบาย
     * featured/ยอดขายเป็นแค่ตัวตัดเชือกท้ายๆ ห้ามชนะความตรงของชื่อ
     *
     * @param  \Illuminate\Support\Collection<int,string>  $primary
     * @param  array<int,string>  $synonyms
     */
    private function scoreProduct(Product $p, string $query, \Illuminate\Support\Collection $primary, array $synonyms): float
    {
        $name = mb_strtolower((string) $p->name);
        $brand = mb_strtolower((string) $p->brand);
        $desc = mb_strtolower((string) $p->short_description);

        $score = 0.0;

        // วลีเต็มที่ลูกค้าพิมพ์อยู่ในชื่อ = ตรงที่สุด
        if (mb_strpos($name, mb_strtolower($query)) !== false) {
            $score += 100;
        }

        foreach ($primary as $t) {
            $t = mb_strtolower($t);
            if (mb_strpos($name, $t) !== false) {
                $score += 40;
            } elseif (mb_strpos($brand, $t) !== false) {
                $score += 15;
            } elseif (mb_strpos($desc, $t) !== false) {
                $score += 8;
            }
        }

        foreach ($synonyms as $t) {
            if (mb_strpos($name, $t) !== false) {
                $score += 22;
            } elseif (mb_strpos($brand, $t) !== false) {
                $score += 8;
            } elseif (mb_strpos($desc, $t) !== false) {
                $score += 4;
            }
        }

        // ตัวตัดเชือก: ของแนะนำ +6 · ยอดขายสูงสุด +10 (เพดานกันไม่ให้ชนะความตรงของชื่อ)
        if ($p->is_featured) {
            $score += 6;
        }
        $score += min((int) $p->sales_count, 100) / 10;

        return $score;
    }

    /**
     * แปลงสินค้าเป็นการ์ดสำหรับวิดเจ็ต
     *
     * @return array<string,mixed>
     */
    private function toProductCard(Product $p): array
    {
        // 💰 สินค้าแอฟฟิลิเอต (เช่น Lazada) เราไม่ได้ส่งของเอง —
        //    ถ้าลิงก์เข้าหน้าตะกร้าภายในจะ "ไม่ได้ค่าคอมเลย" และลูกค้าสั่งซื้อไม่ได้จริง
        //    จึงต้องส่งลิงก์แอฟฟิลิเอตออกไปข้างนอกแทน
        $affiliateUrl = trim((string) $p->affiliate_url);

        // รับเฉพาะ http/https (กันค่าแปลกปลอมในคอลัมน์กลายเป็นลิงก์อันตราย เช่น javascript:)
        //    ยกเว้นชิ้นที่มีหลายขนาด/สี: ต้องเลือกแบบก่อนในหน้าสินค้าของเรา (ปุ่มซื้อในหน้านั้นเป็นลิงก์แอฟฟิลิเอต)
        $isExternal = (bool) $p->is_affiliate
            && ! $p->hasVariantOptions()
            && $affiliateUrl !== ''
            && preg_match('#^https?://#i', $affiliateUrl) === 1;

        return [
            'id' => $p->id,   // แอปเปิดหน้าสินค้าของตัวเองด้วยเลขนี้
            'name' => $p->name,
            'price' => (float) $p->price,
            'image' => $p->main_image_url,
            'url' => $isExternal
                ? $affiliateUrl
                : ($p->slug ? route('shop.show', $p->slug) : url('/storefront')),
            'external' => $isExternal,
            'platform' => $isExternal ? ($p->external_platform ?: 'affiliate') : null,
        ];
    }

    /** หาต่อที่ร้านพันธมิตร — คืนรหัสไว้ถามผล หรือ null เมื่อหาต่อไม่ได้ตอนนี้ (ล้ม = คุยต่อได้ตามปกติ) */
    private function startSourcing(string $query, ?float $budget, ?int $userId): ?string
    {
        return rescue(fn () => app(\App\Services\Sourcing\EveSourcing::class)
            ->start($query, $budget, $userId ? 'u'.$userId : 'ip'.request()->ip()), null);
    }

    private function sourcingReply(string $query): string
    {
        return "ในร้านยังไม่มี \"{$query}\" ค่ะ Eve กำลังหาต่อจากร้านพันธมิตรให้ ใช้เวลาไม่เกินนาทีครึ่ง ถ้าเจอจะขึ้นในร้านทางการของ Thaiprompt ให้สั่งซื้อได้เลยค่ะ";
    }

    /**
     * GET /eve/sourcing/{id} — ผลการหาต่อที่ร้านพันธมิตร
     */
    public function sourcing(string $id): JsonResponse
    {
        $result = app(\App\Services\Sourcing\EveSourcing::class)->status($id);

        return response()->json(['success' => true, 'data' => [
            'state' => $result['state'],
            'products' => $result['products']->map(fn (Product $p) => $this->toProductCard($p))->values(),
        ]]);
    }

    /**
     * บันทึก "ของที่ลูกค้าอยากได้แต่ยังไม่มี" — best-effort (ตารางอาจยังไม่ migrate)
     *
     * แอดมินตามดูได้ที่เมนู "🎯 ของที่ลูกค้าอยากได้" (admin.lazada-hub.wishes.index)
     * → หาของมาเติมร้านแล้วกดปิดรายการ
     */
    private function recordWish(string $query, ?float $budget, ?int $userId): void
    {
        try {
            if (! Schema::hasTable('eve_product_wishes')) {
                return;
            }

            $clean = mb_substr(trim($query), 0, 255);
            if ($clean === '') {
                return;
            }

            // 🔁 กันซ้ำ: คำเดิมที่ยัง pending อยู่ใน 7 วัน ไม่เพิ่มแถวใหม่
            //    (ลูกค้าถามซ้ำหลายรอบ/หลายคน = ตารางบวมจนแอดมินไล่ไม่ไหว)
            $exists = EveProductWish::where('status', 'pending')
                ->where('query', $clean)
                ->where('created_at', '>=', now()->subDays(7))
                ->exists();

            if ($exists) {
                return;
            }

            EveProductWish::create([
                'user_id' => $userId,
                'query' => $clean,
                'budget' => $budget,
                'results_found' => 0,
                'status' => 'pending',
                'source' => 'eve_chat',
            ]);
        } catch (Throwable $e) {
            // best-effort — ไม่บล็อกการตอบ
        }
    }
}
