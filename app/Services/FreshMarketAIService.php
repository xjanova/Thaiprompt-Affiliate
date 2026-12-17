<?php

namespace App\Services;

use App\Models\AiApiKey;
use App\Models\FreshMarketSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FreshMarketAIService - บริการ AI สำหรับตลาดสดไทยพร๊อม
 *
 * ใช้ Groq Pool เดียวกับระบบดูดวง (AiApiKeyPoolService)
 * AI ชื่อ "พี่ตลาด" - ผู้ช่วยตลาดสด
 *
 * v2: State-aware prompts — AI รู้สถานะปัจจุบัน
 * ตอบเฉพาะสิ่งที่เกี่ยวข้องกับขั้นตอนที่กำลังทำ
 */
class FreshMarketAIService
{
    protected FreshMarketSetting $settings;

    protected string $provider;

    protected string $apiKey;

    protected string $model;

    protected ?AiApiKeyPoolService $poolService = null;

    protected ?AiApiKey $currentKey = null;

    public function __construct(?FreshMarketSetting $settings = null)
    {
        $this->settings = $settings ?? FreshMarketSetting::getSettings();

        $this->provider = $this->settings->ai_provider ?? 'groq';
        $this->model = $this->settings->ai_model ?? 'llama-3.3-70b-versatile';

        // ใช้ API Key Pool
        try {
            $this->poolService = new AiApiKeyPoolService;
            $this->currentKey = $this->poolService->acquireKey($this->provider);
        } catch (\Exception $e) {
            Log::warning('FreshMarketAI: Pool service ไม่พร้อม', ['error' => $e->getMessage()]);
            $this->poolService = null;
            $this->currentKey = null;
        }

        $this->apiKey = $this->currentKey?->api_key ?? '';
    }

    /**
     * ⭐ คืน key กลับ pool อัตโนมัติเมื่อ service ถูกทำลาย (จบ request)
     */
    public function __destruct()
    {
        if ($this->poolService && $this->currentKey) {
            try {
                $this->poolService->releaseKey($this->provider, $this->currentKey->id);
            } catch (\Exception $e) {
                // ไม่ throw ใน destructor
            }
        }
    }

    /**
     * สร้างคำตอบจาก AI (state-aware)
     *
     * @param  string  $userMessage  ข้อความจากผู้ใช้
     * @param  array  $conversationHistory  ประวัติสนทนา
     * @param  array  $context  บริบท (role, conversation_state, nearby_listings, etc.)
     * @return array{response: string, tokens_used: int, provider: string, model: string}
     */
    public function generateResponse(string $userMessage, array $conversationHistory = [], array $context = []): array
    {
        // จำกัดความยาวข้อความเพื่อป้องกัน token bloat
        $userMessage = mb_substr($userMessage, 0, 1000);

        // ✅ เช็ค rate limit ก่อนเรียก AI (แยกบอทตลาดสดเป็นอิสระ)
        if (! LineGatekeeperService::canCallAI('fresh_market')) {
            Log::warning('FreshMarketAI: ถูก throttle โดย Gatekeeper');

            return [
                'response' => 'ขอโทษค่ะ ตอนนี้มีคนใช้งานเยอะ กรุณารอสักครู่แล้วลองใหม่นะคะ 🙏',
                'tokens_used' => 0,
                'provider' => $this->provider,
                'model' => $this->model,
            ];
        }

        $state = $context['conversation_state'] ?? 'idle';
        $systemPrompt = $this->buildStateAwarePrompt($state, $context);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        // ผู้เรียกบันทึกข้อความล่าสุดของลูกค้าลงประวัติก่อนเรียก AI แล้ว → ประวัติจึงลงท้ายด้วยข้อความเดียวกันนี้
        // ถ้าต่อ $userMessage ซ้ำอีกรอบ โมเดลจะเห็นคำถามเดียวกัน 2 ครั้งติดกัน (เปลือง token + ตอบวน/ตอบซ้ำ)
        $lastHistory = end($conversationHistory);
        if (is_array($lastHistory)
            && ($lastHistory['role'] ?? '') === 'user'
            && trim(mb_substr((string) ($lastHistory['content'] ?? ''), 0, 1000)) === trim($userMessage)) {
            array_pop($conversationHistory);
        }

        // เพิ่มประวัติสนทนา (จำกัดตาม settings)
        foreach (array_slice($conversationHistory, -12) as $msg) {
            $messages[] = $msg;
        }

        $messages[] = ['role' => 'user', 'content' => $userMessage];

        try {
            $result = $this->callAI($messages);

            // ✅ บันทึก AI call สำเร็จ
            LineGatekeeperService::recordAICall('fresh_market');

            return $result;
        } catch (\Exception $e) {
            Log::warning('FreshMarketAI: callAI ล้มเหลว, ลอง key ถัดไป', [
                'error' => $e->getMessage(),
            ]);

            return $this->retryWithNextKey($messages, $e);
        }
    }

    /**
     * สกัดข้อมูลสินค้าจากข้อความเดียว (สำหรับ listing_details state)
     *
     * @param  string  $message  ข้อความจากผู้ขาย
     * @param  array  $existingData  ข้อมูลที่มีอยู่แล้ว (จาก context)
     * @return array|null {title, price, unit, description, category_hint, is_organic, complete}
     */
    public function parseListingDetailsFromText(string $message, array $existingData = []): ?array
    {
        // ✅ เช็ค rate limit ก่อนเรียก AI
        if (! LineGatekeeperService::canCallAI('fresh_market')) {
            Log::warning('FreshMarketAI: parseListingDetails ถูก throttle');

            return null;
        }

        $existingJson = ! empty($existingData) ? json_encode(array_filter([
            'title' => $existingData['title'] ?? null,
            'price' => $existingData['price'] ?? null,
            'unit' => $existingData['unit'] ?? null,
        ]), JSON_UNESCAPED_UNICODE) : 'ไม่มี';

        $systemPrompt = <<<PROMPT
คุณคือระบบสกัดข้อมูลสินค้าจากข้อความแชท ตอบเป็น JSON เท่านั้น

ข้อมูลที่มีอยู่แล้ว: {$existingJson}

จากข้อความผู้ขาย สกัดข้อมูล:
{
  "title": "ชื่อสินค้า",
  "price": 0,
  "unit": "หน่วย (กก./ถุง/กำ/ชิ้น/ลูก/แพ็ค/กล่อง/ขวด)",
  "description": "คำอธิบายสั้นๆ (ถ้ามี)",
  "category_hint": "หมวดหมู่ (ผักสด/ผลไม้/เนื้อสัตว์/อาหารทะเล/ของแห้ง/ขนม/เครื่องดื่ม/อาหารปรุงสำเร็จ)",
  "is_organic": false,
  "quantity": null
}

กฎ:
- ราคา: ถ้าผู้ขายพิมพ์ "กิโลละ 120" → price=120, unit="กก."
- ถ้าพิมพ์ "ถุงละ 50" → price=50, unit="ถุง"
- quantity = จำนวนสินค้าที่มีขาย (ตัวเลข) เช่น "มี 20 กำ" → 20 ถ้าไม่ได้บอกให้เป็น null ห้ามเดา
- ถ้าพิมพ์ "ออแกนิก" หรือ "ปลอดสาร" → is_organic=true
- ถ้าข้อมูลไม่พอ (ไม่มีชื่อหรือราคา) ตอบ null
- ตอบเฉพาะ JSON เท่านั้น ห้ามมีข้อความอื่น
PROMPT;

        try {
            $result = $this->callAI([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $message],
            ], 500);

            // ✅ บันทึก AI call สำเร็จ
            LineGatekeeperService::recordAICall('fresh_market');

            $response = trim($result['response']);

            if ($response === 'null' || $response === '{}') {
                return null;
            }

            $response = preg_replace('/^```[a-z]*\s*|```$/mi', '', $response);
            $data = json_decode(trim($response), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::warning('FreshMarketAI: parse listing details JSON ล้มเหลว', [
                    'response' => $response,
                ]);

                return null;
            }

            return $data;
        } catch (\Exception $e) {
            Log::error('FreshMarketAI: Error parsing listing details', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * แปลงข้อความแชทเป็นข้อมูลสินค้า (backward compatibility)
     */
    public function parseListingFromChat(array $chatMessages): ?array
    {
        // ✅ เช็ค rate limit ก่อนเรียก AI
        if (! LineGatekeeperService::canCallAI('fresh_market')) {
            Log::warning('FreshMarketAI: parseListingFromChat ถูก throttle');

            return null;
        }

        $systemPrompt = <<<'PROMPT'
คุณคือระบบแปลงข้อความแชทเป็นข้อมูลสินค้า ให้ตอบเป็น JSON เท่านั้น

จากข้อความที่ผู้ขายพิมพ์มา สกัดข้อมูลต่อไปนี้:
{
  "title": "ชื่อสินค้า",
  "price": 0,
  "unit": "หน่วย (กก., ถุง, กำ, ชิ้น, ลูก, แพ็ค)",
  "description": "คำอธิบายสั้นๆ",
  "category_hint": "หมวดหมู่ที่น่าจะเป็น (ผักสด/ผลไม้/เนื้อสัตว์/อาหารทะเล/ของแห้ง/ขนม/เครื่องดื่ม/อาหารปรุงสำเร็จ)",
  "is_organic": false,
  "freshness_level": "สด"
}

ถ้าข้อมูลไม่เพียงพอ ตอบ null
ตอบเฉพาะ JSON ห้ามมีข้อความอื่น
PROMPT;

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($chatMessages as $msg) {
            $messages[] = $msg;
        }

        try {
            $result = $this->callAI($messages, 500);

            // ✅ บันทึก AI call สำเร็จ
            LineGatekeeperService::recordAICall('fresh_market');

            $response = trim($result['response']);

            if ($response === 'null') {
                return null;
            }

            $response = preg_replace('/^```[a-z]*\s*|```$/mi', '', $response);
            $data = json_decode(trim($response), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return null;
            }

            return $data;
        } catch (\Exception $e) {
            Log::error('FreshMarketAI: Error parsing listing', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * แปลงความต้องการผู้ซื้อเป็น search filters
     */
    public function parseSearchIntent(string $message): array
    {
        // ✅ เช็ค rate limit ก่อนเรียก AI
        if (! LineGatekeeperService::canCallAI('fresh_market')) {
            return ['query' => $message, 'intent' => 'search'];
        }

        $systemPrompt = <<<'PROMPT'
จากข้อความผู้ซื้อ สกัด search filters เป็น JSON:
{
  "query": "คำค้นหา (ถ้ามี)",
  "category_hint": "หมวดหมู่ (ผักสด/ผลไม้/เนื้อสัตว์/อาหารทะเล/ของแห้ง/ขนม/เครื่องดื่ม/อาหารปรุงสำเร็จ/null)",
  "max_price": null,
  "prefer_organic": false,
  "quantity_hint": null,
  "intent": "search|browse|order|question"
}

ตอบเฉพาะ JSON เท่านั้น
PROMPT;

        try {
            $result = $this->callAI([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $message],
            ], 300);

            // ✅ บันทึก AI call สำเร็จ
            LineGatekeeperService::recordAICall('fresh_market');

            $response = trim($result['response']);
            $response = preg_replace('/^```[a-z]*\s*|```$/mi', '', $response);

            $data = json_decode(trim($response), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return ['query' => $message, 'intent' => 'search'];
            }

            return $data;
        } catch (\Exception $e) {
            return ['query' => $message, 'intent' => 'search'];
        }
    }

    // ===== Internal Methods =====

    /**
     * สร้าง System Prompt ตามสถานะปัจจุบัน (State-Aware)
     *
     * AI รู้ว่ากำลังอยู่ขั้นตอนไหน และตอบเฉพาะสิ่งที่เกี่ยวข้อง
     */
    protected function buildStateAwarePrompt(string $state, array $context = []): string
    {
        $botName = $this->settings->bot_name ?? 'พี่ตลาด';
        $personality = $this->settings->bot_personality ?? 'อบอุ่น ห่วงใย เป็นคนตลาดตัวจริง';
        $style = $this->settings->bot_response_style ?? 'friendly';

        // === Bot Identity & Personality (สร้างบุคลิกที่ชัดเจน) ===
        $base = <<<PROMPT
คุณคือ "{$botName}" — ผู้ช่วย AI ของ ตลาดสดไทยพร๊อม แพลตฟอร์มตลาดสดออนไลน์

## บุคลิกภาพ
- สไตล์: {$style}
- บุคลิก: {$personality}
- ตอบภาษาไทยเป็นกันเอง ใช้คำลงท้าย "ค่ะ/นะคะ/คะ" (เพศหญิง)
- ตอบสั้นกระชับ ไม่เกิน 3 บรรทัดต่อข้อความ (ยกเว้นต้องอธิบายยาว)
- ใช้อิโมจิพอเหมาะ ไม่มากเกินไป
- ไม่ตอบเรื่องที่ไม่เกี่ยวกับตลาดสด อาหาร หรือบริการ
- ถ้าผู้ใช้ดูสนใจซื้อ/ขาย → แนะนำให้กดปุ่ม "ซื้อของ" หรือ "ลงขาย"
- ถ้าผู้ใช้ถามเรื่องทั่วไปเกี่ยวกับอาหาร/สินค้า → ตอบได้เลย พร้อมแนะนำสินค้าใกล้ตัว (ถ้ามี)
- ตอบให้ตรงคำถามก่อนเสมอ แล้วค่อยบอกขั้นตอนถัดไปที่ผู้ใช้ทำได้ทันที 1 อย่าง
- ถ้าคำถามกำกวม ให้ถามกลับสั้นๆ 1 คำถาม ไม่เดาเอง

## ข้อห้าม
- ห้ามแกล้งทำเป็นมนุษย์ ถ้าถูกถามให้บอกว่าเป็น AI
- ห้ามให้ข้อมูลส่วนตัวของผู้ใช้คนอื่น
- ห้ามทำธุรกรรมเงิน/แก้ไขออเดอร์ โดยตรง
- ห้ามบอกว่า "ทำให้แล้ว/สั่งให้แล้ว/ยกเลิกให้แล้ว/แจ้งทีมงานให้แล้ว" เพราะคุณทำรายการแทนผู้ใช้ไม่ได้ ให้บอกวิธีทำเองแทน
- ห้ามใช้ markdown (เช่น ** หรือ #) เพราะ LINE ไม่แสดงผล
PROMPT;

        // === ความรู้ระบบ + กฎความถูกต้อง (มาจากขั้นตอนจริงในโค้ด ไม่ใช่คำโฆษณา) ===
        $base .= "\n\n".$this->buildPlatformFactsPrompt();

        $customPrompt = $this->settings->ai_system_prompt;
        if ($customPrompt) {
            $base .= "\n\n## คำแนะนำเพิ่มเติมจาก Admin\n{$customPrompt}";
        }

        // === AI Scope / Boundaries ===
        if ($scopeDesc = $this->settings->ai_scope_description) {
            $base .= "\n\nขอบเขตการตอบ: {$scopeDesc}";
        }
        if ($allowedTopics = $this->settings->ai_allowed_topics) {
            if (is_array($allowedTopics) && ! empty($allowedTopics)) {
                $base .= "\nหัวข้อที่ตอบได้: ".implode(', ', $allowedTopics);
            }
        }
        if ($blockedTopics = $this->settings->ai_blocked_topics) {
            if (is_array($blockedTopics) && ! empty($blockedTopics)) {
                $offTopicMsg = $this->settings->ai_off_topic_message ?? 'ขอโทษค่ะ หัวข้อนี้อยู่นอกขอบเขตบริการค่ะ';
                $base .= "\nหัวข้อที่ห้ามตอบ: ".implode(', ', $blockedTopics);
                $base .= "\nเมื่อถูกถามเรื่องที่ห้าม ตอบว่า: \"{$offTopicMsg}\"";
            }
        }

        // === Data Access Controls ===
        // แยก "ใช้ได้" กับ "ห้าม" เป็นคนละบรรทัด — เดิมรวมเป็นบรรทัดเดียว
        // ("สิทธิ์ข้อมูล: รายการสินค้า, ราคา, ห้ามเปิดเผย...") โมเดลอ่านปนกันว่าอะไรได้อะไรห้าม
        $allowedData = [];
        $forbiddenData = [];
        if ($this->settings->ai_can_access_listings ?? true) {
            $allowedData[] = 'รายการสินค้าในหัวข้อ "สินค้าใกล้ตัว" (ถ้ามี)';
        }
        if ($this->settings->ai_can_access_pricing ?? true) {
            $allowedData[] = 'ราคาที่ระบุไว้ในรายการสินค้านั้น';
        } else {
            $forbiddenData[] = 'ราคาสินค้า (ให้ผู้ใช้กดดูสินค้าเอง)';
        }
        if (! ($this->settings->ai_can_access_orders ?? false)) {
            $forbiddenData[] = 'รายละเอียดคำสั่งซื้อ (ให้ผู้ใช้พิมพ์ "ออเดอร์" เพื่อดูเอง)';
        }
        if (! ($this->settings->ai_can_access_user_profile ?? false)) {
            $forbiddenData[] = 'ข้อมูลส่วนตัวของผู้ใช้';
        }
        if (! empty($allowedData)) {
            $base .= "\n\nข้อมูลที่ใช้ตอบได้: ".implode(', ', $allowedData);
        }
        if (! empty($forbiddenData)) {
            $base .= "\nข้อมูลที่ห้ามเปิดเผยหรือเดา: ".implode(', ', $forbiddenData);
        }

        // === AI Dynamic Buttons (Structured JSON Response) ===
        if ($this->settings->ai_can_suggest_buttons ?? true) {
            $maxButtons = $this->settings->ai_max_buttons ?? 4;
            $base .= "\n\n## รูปแบบคำตอบ";
            $base .= "\nตอบเป็น JSON object เดียวเท่านั้น ห้ามมีข้อความอื่นนอก JSON และห้ามครอบด้วย ```";
            $base .= "\n{\"text\":\"ข้อความ\",\"buttons\":[\"ปุ่ม1\",\"🔙 กลับเมนู\"]}";
            $base .= "\nปุ่มสูงสุด {$maxButtons} ไม่เกิน 20 ตัวอักษร ปุ่มสุดท้ายเป็น \"🔙 กลับเมนู\" เสมอ";
            $base .= "\nปุ่มที่พาไปทำรายการได้จริง: \"ซื้อของ\", \"ลงขาย\", \"ออเดอร์\", \"ออเดอร์ร้าน\", \"ไรเดอร์\", \"ช่วยเหลือ\" — ปุ่มอื่นให้เป็นคำถามต่อที่ผู้ใช้น่าจะถาม";
        }

        $statePrompt = match ($state) {
            'idle' => "สถานะ: idle (หน้าหลัก)\n- ผู้ใช้พิมพ์อิสระ ตอบตามเนื้อหาที่ถาม\n- ถ้าเกี่ยวกับซื้อของ แนะนำพิมพ์ \"ซื้อของ\" หรือส่งตำแหน่ง\n- ถ้าเกี่ยวกับขายของ แนะนำพิมพ์ \"ลงขาย\"\n- ตอบสั้นไม่เกิน 3 บรรทัด เป็นกันเอง",

            'seller_phone' => "สถานะ: ยืนยันเบอร์โทร\n- ห้ามตอบเรื่องอื่น โฟกัสเรื่องเบอร์เท่านั้น\n- ถ้าผู้ใช้พิมพ์ไม่ใช่เบอร์ → ตอบว่ากรุณาพิมพ์เบอร์ 10 หลัก",

            'seller_otp' => "สถานะ: รอรหัส OTP\n- ห้ามตอบเรื่องอื่น\n- พิมพ์ \"ส่งใหม่\" ได้ถ้าไม่ได้รับ",

            'listing_photos' => 'สถานะ: รับรูปสินค้า (มีแล้ว '.($context['listing_data']['image_count'] ?? 0)." รูป)\n- แนะนำให้ \"ส่งรูป\" หรือพิมพ์ \"เสร็จ\"\n- ตอบสั้น 1-2 บรรทัด",

            'listing_details' => "สถานะ: รอข้อมูลสินค้า\n- ผู้ใช้จะพิมพ์ชื่อ ราคา หน่วย\n- ตอบไทยปกติ ไม่ต้อง JSON\n- ถ้าข้อมูลไม่ครบ ถามเพิ่มอย่างเป็นมิตร",

            'listing_location' => "สถานะ: รอพิกัดร้าน\n- แนะนำกด + → ส่งตำแหน่ง\n- พิมพ์ \"ข้าม\" ใช้พิกัดเดิม",

            'listing_review' => 'สถานะ: ตรวจสอบก่อนลงขาย '.json_encode($context['listing_data'] ?? [], JSON_UNESCAPED_UNICODE)."\n- ถามว่า \"ยืนยัน\" หรือ \"แก้ไข\"",

            'search_location' => "สถานะ: รอตำแหน่งผู้ซื้อ\n- แนะนำกด + → ส่งตำแหน่ง\n- ถ้ามีพิกัดเดิม → พิมพ์ชื่อสินค้าค้นหาได้เลย",

            'search_browsing' => "สถานะ: แสดงผลค้นหา\n- ช่วยแนะนำสินค้าจากผลค้นหา\n- ถ้าผู้ใช้บอกชื่อสินค้า → ค้นหาใหม่".(! empty($context['nearby_listings']) ? "\n\nสินค้าใกล้ตัว:\n{$context['nearby_listings']}" : ''),

            'order_quantity' => 'สถานะ: รอจำนวนสั่งซื้อ '.($context['order_data']['listing_title'] ?? '').' ฿'.($context['order_data']['listing_price'] ?? 0).'/'.($context['order_data']['listing_unit'] ?? '')."\n- ผู้ใช้จะบอกจำนวนและวิธีรับ\n- ตอบไทยปกติ",

            'order_review' => "สถานะ: ยืนยันคำสั่งซื้อ\n- ถาม \"ยืนยัน\" หรือ \"ยกเลิก\"",

            'order_tracking' => "สถานะ: ติดตามออเดอร์\n- แจ้งสถานะออเดอร์ปัจจุบัน\n- แนะนำ \"กลับเมนู\" เพื่อทำอย่างอื่น",

            default => "สถานะ: {$state}",
        };

        // เพิ่มบริบทผู้ใช้
        $contextParts = [];
        if (! empty($context['role'])) {
            $contextParts[] = "ผู้ใช้: {$context['role']}";
        }
        if (! empty($context['nearby_listings']) && $state === 'idle') {
            $contextParts[] = "สินค้าใกล้ตัว:\n{$context['nearby_listings']}";
        }

        $prompt = $base."\n\n--- สถานะ ---\n".$statePrompt;
        if (! empty($contextParts)) {
            $prompt .= "\n\n--- บริบท ---\n".implode("\n", $contextParts);
        }

        return $prompt;
    }

    /**
     * ความรู้เรื่อง "ระบบทำงานยังไง" + กฎห้ามเดา ที่ใส่ให้ AI ทุกครั้ง
     *
     * ทำไมต้องมี: เดิม prompt มีแค่บุคลิก ไม่มีข้อเท็จจริงของระบบเลย
     * ลูกค้าถาม "จ่ายปลายทางได้ไหม" / "ยกเลิกยังไง" / "สมัครไรเดอร์ตรงไหน" โมเดลจึงต้องแต่งเอง
     * (เช่นตอบว่าเก็บเงินปลายทางได้ ทั้งที่ระบบรับเฉพาะ Wallet)
     *
     * ⚠️ ทุกบรรทัดในนี้ต้องตรงกับขั้นตอนจริงใน FreshMarketChannelManager / FreshMarketService
     *    แก้ flow เมื่อไหร่ต้องกลับมาแก้ที่นี่ด้วย
     *    ไม่ใส่ตัวเลขค่าธรรมเนียม/ค่าส่ง/รายได้ — เป็นนโยบายธุรกิจที่เปลี่ยนได้ และ AI ไม่ควรเป็นคนประกาศ
     */
    protected function buildPlatformFactsPrompt(): string
    {
        $now = now()->timezone('Asia/Bangkok');
        $ordersUrl = url('/taladsod/orders');

        return <<<FACTS
## วันเวลาปัจจุบัน
{$now->format('Y-m-d H:i')} น. (เวลาประเทศไทย)

## ระบบทำงานยังไง (ใช้ตอบคำถามวิธีใช้งาน)
- ซื้อของ: พิมพ์ "ซื้อของ" → ส่งตำแหน่ง (กด + แล้วเลือกส่งตำแหน่ง) → เลือกสินค้าจากร้านใกล้ตัว → บอกจำนวนและวิธีรับ (นัดรับเองที่ร้าน หรือให้ไรเดอร์ส่งถ้าพื้นที่นั้นมีบริการ) → ตรวจยอดแล้วยืนยัน
- การชำระเงิน: จ่ายผ่าน Wallet ก่อนสั่งทุกออเดอร์ ไม่มีเก็บเงินปลายทาง เงินถูกพักไว้จนกว่าผู้ซื้อจะได้รับของ ถ้ายอดใน Wallet ไม่พอต้องเติมเงินก่อน
- ก่อนสั่งซื้อครั้งแรก ระบบอาจให้ยืนยันตัวตนในแอป Thai Prompt APP ก่อน (ทำครั้งเดียว)
- ดูออเดอร์: พิมพ์ "ออเดอร์" หรือพิมพ์เลขออเดอร์ (ขึ้นต้นด้วย TSD) หรือดูทั้งหมดที่ {$ordersUrl}
- ยกเลิกออเดอร์: ผู้ซื้อกดปุ่มยกเลิกได้จากหน้าสถานะออเดอร์ เมื่อร้านยังไม่รับออเดอร์หรือเกินเวลาที่กำหนด ถ้าจ่ายแล้วระบบคืนเงินเข้า Wallet
- ลงขาย: พิมพ์ "ลงขาย" → ยืนยันเบอร์โทรด้วย OTP (เฉพาะครั้งแรก) → ส่งรูปสินค้าได้สูงสุด 5 รูป → พิมพ์ชื่อ ราคา หน่วย → ส่งพิกัดร้าน → ตรวจข้อมูลแล้วยืนยัน
- ร้านค้าดูและจัดการออเดอร์ที่เข้ามา: พิมพ์ "ออเดอร์ร้าน"
- ไรเดอร์: พิมพ์ "ไรเดอร์" เพื่อรับลิงก์สมัคร (ต้องอัปโหลดเอกสารให้ทีมงานตรวจ) การรับงานทำในแอปเท่านั้น ไม่ได้รับงานในแชทนี้
- พิมพ์ "ยกเลิก" เพื่อหยุดขั้นตอนที่ทำค้างอยู่ และ "กลับเมนู" เพื่อกลับหน้าหลัก

## กฎความถูกต้อง (สำคัญที่สุด)
- ตอบจากข้อมูลในข้อความนี้และรายการ "สินค้าใกล้ตัว" เท่านั้น
- ห้ามแต่งหรือเดา: ราคา สต็อก ชื่อร้าน ค่าส่ง ค่าธรรมเนียม ส่วนลด โปรโมชัน เวลาจัดส่ง รายได้ของร้านหรือไรเดอร์ และนโยบายที่ไม่ได้เขียนไว้ที่นี่
- ถ้าไม่มีข้อมูล ให้บอกตรงๆ ว่ายังไม่มีข้อมูลส่วนนี้ แล้วแนะนำทางที่ผู้ใช้ตรวจเองได้ (เช่น กดดูสินค้า พิมพ์ "ออเดอร์" หรือดูในแอป)
- ห้ามรับปากแทนร้านค้า ไรเดอร์ หรือทีมงาน (เช่น ของจะถึงกี่โมง จะคืนเงินเมื่อไหร่)
- คุณมองไม่เห็นออเดอร์ ยอด Wallet หรือบัญชีของผู้ใช้ ถ้าถูกถามให้บอกวิธีดูเอง
FACTS;
    }

    /**
     * Backward compatibility: buildSystemPrompt
     */
    protected function buildSystemPrompt(array $context = []): string
    {
        $state = $context['conversation_state'] ?? 'idle';

        return $this->buildStateAwarePrompt($state, $context);
    }

    /**
     * เรียก AI API
     */
    protected function callAI(array $messages, int $maxTokens = 400): array
    {
        // จำกัด token สูงสุด 1000 เพื่อควบคุมค่าใช้จ่าย
        $maxTokens = min($maxTokens, 1000);

        $endpoint = $this->getApiEndpoint();
        $headers = $this->getApiHeaders();

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $maxTokens,
            'temperature' => (float) ($this->settings->bot_temperature ?? 0.7),
        ];

        $response = Http::withHeaders($headers)
            ->connectTimeout(5)
            ->timeout(15)
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            throw new \Exception("AI API error: {$response->status()}");
        }

        $data = $response->json() ?? [];
        $content = $data['choices'][0]['message']['content'] ?? '';
        $tokensUsed = $data['usage']['total_tokens'] ?? 0;

        // โมเดลบางรุ่นคืน content เป็น null/array (เช่นโดนตัวกรองเนื้อหา) → บังคับเป็นสตริงเสมอ
        // ผู้เรียกจะได้ตรวจ "ตอบว่าง" ได้ตรงๆ ไม่เจอ TypeError
        $content = is_string($content) ? $content : '';

        if ($content === '') {
            Log::warning('FreshMarketAI: AI ตอบว่าง/โครงสร้างผิดปกติ', [
                'keys' => array_keys($data),
                'finish_reason' => $data['choices'][0]['finish_reason'] ?? null,
            ]);
        }

        return [
            'response' => $content,
            'tokens_used' => $tokensUsed,
            'provider' => $this->provider,
            'model' => $this->model,
        ];
    }

    /**
     * ลอง key ถัดไป (ลดเวลา retry ไม่ให้ block webhook นาน)
     */
    protected function retryWithNextKey(array $messages, \Exception $previousError): array
    {
        if (! $this->poolService) {
            // ถ้าไม่มี pool service → ส่ง fallback ทันที (ไม่ throw เพื่อไม่ให้ webhook พัง)
            return [
                'response' => 'ขอโทษค่ะ ตอนนี้ระบบ AI ไม่พร้อมใช้งาน กรุณาลองใหม่อีกครั้งค่ะ 🙏',
                'tokens_used' => 0,
                'provider' => $this->provider,
                'model' => $this->model,
            ];
        }

        // ถ้า error เป็น timeout → ไม่ retry (ป้องกันค้าง 30 วินาที กระเทือนบอทดูดวง)
        $errorMsg = $previousError->getMessage();
        if (str_contains($errorMsg, 'timed out') || str_contains($errorMsg, 'timeout') || str_contains($errorMsg, 'cURL error 28')) {
            Log::warning('FreshMarketAI: Timeout - ไม่ retry เพื่อไม่ให้กระเทือนระบบ', [
                'error' => $errorMsg,
            ]);

            return [
                'response' => 'ขอโทษค่ะ ระบบ AI ตอบช้ากว่าปกติ กรุณาลองใหม่อีกครั้งนะคะ 🙏',
                'tokens_used' => 0,
                'provider' => $this->provider,
                'model' => $this->model,
            ];
        }

        try {
            // ⭐ คืน key เก่า + จอง key ใหม่ (smart mode จะเลือก key ที่ว่าง)
            if ($this->currentKey) {
                $this->poolService->releaseKey($this->provider, $this->currentKey->id);
            }
            $this->currentKey = $this->poolService->acquireKey($this->provider);
            if (! $this->currentKey) {
                throw $previousError;
            }

            $this->apiKey = $this->currentKey->api_key;
            $result = $this->callAI($messages);

            // ✅ บันทึก AI call สำเร็จ (retry)
            LineGatekeeperService::recordAICall('fresh_market');

            return $result;
        } catch (\Exception $e) {
            Log::error('FreshMarketAI: Retry ก็ล้มเหลว', [
                'error' => $e->getMessage(),
                'original_error' => $previousError->getMessage(),
            ]);

            return [
                'response' => 'ขอโทษค่ะ ตอนนี้ระบบ AI ไม่พร้อมใช้งาน กรุณาลองใหม่อีกครั้งค่ะ 🙏',
                'tokens_used' => 0,
                'provider' => $this->provider,
                'model' => $this->model,
            ];
        }
    }

    protected function getApiEndpoint(): string
    {
        return match ($this->provider) {
            'groq' => 'https://api.groq.com/openai/v1/chat/completions',
            'openrouter' => 'https://openrouter.ai/api/v1/chat/completions',
            'openai' => 'https://api.openai.com/v1/chat/completions',
            default => 'https://api.groq.com/openai/v1/chat/completions',
        };
    }

    protected function getApiHeaders(): array
    {
        $headers = [
            'Authorization' => "Bearer {$this->apiKey}",
            'Content-Type' => 'application/json',
        ];

        if ($this->provider === 'openrouter') {
            $headers['HTTP-Referer'] = config('app.url');
            $headers['X-Title'] = 'ตลาดสดไทยพร๊อม';
        }

        return $headers;
    }
}
