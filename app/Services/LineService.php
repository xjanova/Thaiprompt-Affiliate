<?php

namespace App\Services;

use App\Models\LineOaSetting;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * LINE Service
 *
 * จัดการการเชื่อมต่อและส่งข้อความผ่าน LINE Official Account API
 *
 * Features:
 * - LINE Login/OAuth integration
 * - Push messaging (text, flex, template, image)
 * - User profile management
 * - Auto-retry on failure (integrated with LineAutoRetryService)
 * - Connection testing
 */
class LineService
{
    private ?LineOaSetting $settings;

    private const LINE_API_BASE = 'https://api.line.me';

    private const LINE_OAUTH_BASE = 'https://access.line.me/oauth2/v2.1';

    /**
     * LINE OAuth Token API endpoint
     * ⚠️ Token exchange ต้องใช้ api.line.me ไม่ใช่ access.line.me
     */
    private const LINE_TOKEN_API = 'https://api.line.me/oauth2/v2.1';

    /**
     * Auto-retry enabled flag
     *
     * เมื่อเป็น true จะบันทึกข้อความที่ล้มเหลวและทำ auto-retry
     */
    private bool $autoRetryEnabled;

    /**
     * Constructor
     *
     * @param  bool  $autoRetryEnabled  เปิดใช้งาน auto-retry หรือไม่
     */
    public function __construct(bool $autoRetryEnabled = true)
    {
        $this->settings = LineOaSetting::getActive();
        $this->autoRetryEnabled = $autoRetryEnabled;
    }

    /**
     * Get LINE Login authorization URL
     *
     * @param  array<string, string|int>  $extraParams  พารามิเตอร์เพิ่ม เช่น prompt, nonce, max_age (ทับค่าหลักไม่ได้)
     */
    public function getAuthorizationUrl(string $state, ?string $redirectUri = null, array $extraParams = []): string
    {
        if (! $this->settings) {
            throw new Exception('LINE OA settings not configured');
        }

        // Use custom redirect_uri from settings if available, otherwise use route
        $redirectUri = $redirectUri ?? $this->settings->redirect_uri ?? route('line.callback');

        $params = [
            'response_type' => 'code',
            'client_id' => $this->settings->login_channel_id,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => 'profile openid email',
        ];

        // เพิ่ม bot_prompt เฉพาะเมื่อเชื่อมกับ LINE OA แล้ว และเปิดสวิตช์ไว้
        // ⚠️ LINE ชวนเพิ่ม OA ที่ผูกกับ Login channel ใน LINE Developers (ไม่ใช่ OA ของ token นี้)
        // prod 2026-12-17 ผูกอยู่กับ OA จันทรา → ปิดไว้ (services.line.login_bot_prompt)
        // ผู้สมัครใหม่ได้ปุ่มเพิ่มเพื่อน OA Thaiprompt ที่แดชบอร์ดแทน (getOaAddFriendUrl)
        $withBotPrompt = ! empty($this->settings->channel_access_token)
            && (bool) config('services.line.login_bot_prompt', false);
        if ($withBotPrompt) {
            $params['bot_prompt'] = 'aggressive';
        }

        // Log สำหรับ debug
        Log::info('LINE Login authorization URL generated', [
            'client_id' => $this->settings->login_channel_id,
            'redirect_uri' => $redirectUri,
            'has_bot_prompt' => $withBotPrompt,
        ]);

        return self::LINE_OAUTH_BASE.'/authorize?'.http_build_query($params + $extraParams);
    }

    /**
     * URL เพิ่มเพื่อน LINE OA ของ Thaiprompt (OA เจ้าของ channel_access_token)
     *
     * ดึง basicId จาก GET /v2/bot/info (อ่านข้อมูลบอทเท่านั้น ไม่ใช่การส่งข้อความ ไม่กินโควต้า push)
     * แล้ว cache ไว้ 1 วัน — ใช้ค่าจริงจาก LINE แทน .env ที่เคยตั้งเป็น @thaiprompt (404)
     *
     * @return string|null เช่น https://line.me/R/ti/p/@471wvwud หรือ null ถ้าหาไม่ได้
     */
    public function getOaAddFriendUrl(): ?string
    {
        $token = $this->settings?->channel_access_token;
        if (empty($token)) {
            return null;
        }

        try {
            $basicId = Cache::remember('line_oa_basic_id:'.substr(md5($token), 0, 12), 86400, function () use ($token) {
                $response = Http::withToken($token)->timeout(5)->get(self::LINE_API_BASE.'/v2/bot/info');

                // คืน '' แทน null เพื่อให้ cache เก็บผลลัพธ์ได้ (ไม่ยิง API ซ้ำทุกหน้า)
                return $response->successful() ? (string) ($response->json('basicId') ?? '') : '';
            });
        } catch (\Throwable $e) {
            Log::warning('LINE OA basicId lookup failed', ['error' => $e->getMessage()]);

            return null;
        }

        return $basicId !== '' ? 'https://line.me/R/ti/p/'.rawurlencode($basicId) : null;
    }

    /**
     * Exchange authorization code for access token
     */
    public function getAccessToken(string $code, ?string $redirectUri = null): array
    {
        if (! $this->settings) {
            throw new Exception('LINE OA settings not configured');
        }

        // Use custom redirect_uri from settings if available, otherwise use route
        $redirectUri = $redirectUri ?? $this->settings->redirect_uri ?? route('line.callback');

        $response = Http::asForm()->post(self::LINE_TOKEN_API.'/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $this->settings->login_channel_id,
            'client_secret' => $this->settings->channel_secret,
        ]);

        if (! $response->successful()) {
            Log::error('LINE token exchange failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to exchange LINE authorization code');
        }

        return $response->json();
    }

    /**
     * ให้ LINE ตรวจ ID token (ลายเซ็น อายุ ช่อง และ nonce) แล้วคืนข้อมูลข้างใน — null = ใช้ไม่ได้
     *
     * @return array<string, mixed>|null sub, amr, auth_time ฯลฯ
     */
    public function verifyIdToken(string $idToken, string $nonce): ?array
    {
        if (! $this->settings || $idToken === '' || $nonce === '') {
            return null;
        }

        $response = Http::asForm()->timeout(10)->post(self::LINE_TOKEN_API.'/verify', [
            'id_token' => $idToken,
            'client_id' => $this->settings->login_channel_id,
            'nonce' => $nonce,
        ]);

        $claims = $response->successful() ? $response->json() : null;

        // ตรวจ nonce ซ้ำเอง: ห้ามพึ่งว่า LINE จะปฏิเสธให้ทุกกรณี
        return is_array($claims) && hash_equals($nonce, (string) ($claims['nonce'] ?? '')) ? $claims : null;
    }

    /**
     * Get user profile from LINE
     */
    public function getUserProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get(self::LINE_API_BASE.'/v2/profile');

        if (! $response->successful()) {
            Log::error('LINE profile fetch failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new Exception('Failed to fetch LINE user profile');
        }

        return $response->json();
    }

    /**
     * Verify LINE access token
     */
    public function verifyToken(string $accessToken): bool
    {
        $response = Http::get(self::LINE_OAUTH_BASE.'/verify', [
            'access_token' => $accessToken,
        ]);

        return $response->successful();
    }

    /**
     * Get user profile by LINE User ID (Bot API)
     *
     * ใช้ Channel Access Token เพื่อดึงข้อมูล profile ของ user
     * ใช้สำหรับกรณีที่ได้รับ userId จาก webhook event
     *
     * @param  string  $lineUserId  LINE User ID
     * @return array Profile data (userId, displayName, pictureUrl, statusMessage)
     *
     * @throws Exception หากดึงข้อมูลล้มเหลว
     */
    public function getProfile(string $lineUserId): array
    {
        if (! $this->settings || empty($this->settings->channel_access_token)) {
            throw new Exception('LINE channel access token not configured');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
            ])->get(self::LINE_API_BASE.'/v2/bot/profile/'.$lineUserId);

            if (! $response->successful()) {
                Log::error('LINE profile fetch failed (Bot API)', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'line_user_id' => $lineUserId,
                ]);
                throw new Exception('Failed to fetch LINE user profile: '.$response->status());
            }

            return $response->json();

        } catch (Exception $e) {
            Log::error('LINE getProfile exception', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);
            throw $e;
        }
    }

    /**
     * Send push message to a user
     *
     * ส่งข้อความไปยัง LINE user
     * รองรับ Auto-Retry เมื่อส่งล้มเหลว
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  string  $message  ข้อความที่จะส่ง
     * @param  array  $additionalMessages  ข้อความเพิ่มเติม
     * @return bool สำเร็จหรือไม่
     */
    public function sendPushMessage(string $lineUserId, string $message, array $additionalMessages = []): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            Log::warning('LINE messaging is disabled');

            return false;
        }

        if (empty($this->settings->channel_access_token)) {
            Log::error('LINE channel access token not configured');

            return false;
        }

        $messages = [
            ['type' => 'text', 'text' => $message],
        ];

        // Add additional messages if provided
        foreach ($additionalMessages as $msg) {
            $messages[] = $msg;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                'Content-Type' => 'application/json',
            ])->post('https://api.line.me/v2/bot/message/push', [
                'to' => $lineUserId,
                'messages' => $messages,
            ]);

            if (! $response->successful()) {
                $errorMessage = 'LINE push message failed: '.$response->status();

                Log::error($errorMessage, [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'line_user_id' => $lineUserId,
                ]);

                // บันทึกความล้มเหลวและทำ auto-retry
                if ($this->autoRetryEnabled) {
                    $this->recordFailureAndRetry(
                        $lineUserId,
                        'text',
                        ['text' => $message, 'additional_messages' => $additionalMessages],
                        new Exception($errorMessage)
                    );
                }

                return false;
            }

            return true;

        } catch (Exception $e) {
            Log::error('LINE push message exception', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);

            // บันทึกความล้มเหลวและทำ auto-retry
            if ($this->autoRetryEnabled) {
                $this->recordFailureAndRetry(
                    $lineUserId,
                    'text',
                    ['text' => $message, 'additional_messages' => $additionalMessages],
                    $e
                );
            }

            return false;
        }
    }

    /**
     * ตอบกลับด้วย replyToken (Reply API)
     *
     * reply ฟรี ไม่จำกัดจำนวน — ต่างจาก push ที่มีโควตารายเดือน (ดู .claude/LINE_MESSAGING_RULES.md)
     * replyToken ใช้ได้ครั้งเดียว และมีอายุสั้น ถ้าส่งไม่สำเร็จเมธอดนี้คืน false เฉยๆ
     * (ไม่บันทึกเข้าคิว auto-retry เพราะโทเคนเดิมใช้ซ้ำไม่ได้) ให้ผู้เรียกตัดสินใจเองว่าจะ push ต่อไหม
     *
     * @param  string  $replyToken  replyToken จาก webhook event
     * @param  array<int, array<string, mixed>>  $messages  ข้อความรูปแบบ LINE สูงสุด 5 ข้อความ
     */
    public function replyMessage(string $replyToken, array $messages): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            return false;
        }

        if (empty($this->settings->channel_access_token) || $replyToken === '' || empty($messages)) {
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                'Content-Type' => 'application/json',
            ])
                ->connectTimeout(5)
                ->timeout(10)
                ->post(self::LINE_API_BASE.'/v2/bot/message/reply', [
                    'replyToken' => $replyToken,
                    'messages' => array_slice(array_values($messages), 0, 5),
                ]);

            if (! $response->successful()) {
                Log::warning('LINE reply message failed', [
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 300),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('LINE reply message exception', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ส่งข้อความตัวอักษรแบบ "reply ก่อน ถ้าไม่ได้ค่อย push"
     *
     * - มี replyToken → ใช้ Reply API (ฟรี) ส่งทุกข้อความในคำขอเดียว
     * - ไม่มี replyToken หรือ reply ไม่สำเร็จ (โทเคนหมดอายุ/ถูกใช้แล้ว) → push (ทางสุดท้าย กินโควตา)
     *
     * @param  array<int, string>  $texts  ข้อความเรียงตามลำดับ (ข้อความว่างถูกข้าม)
     */
    public function sendTextsReplyFirst(string $lineUserId, ?string $replyToken, array $texts): bool
    {
        $texts = array_values(array_filter(
            array_map(fn ($text) => self::fitLineText((string) $text), $texts),
            fn (string $text) => $text !== ''
        ));

        if (empty($texts)) {
            return false;
        }

        if ($replyToken !== null && $replyToken !== '') {
            $messages = array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $texts);
            if ($this->replyMessage($replyToken, $messages)) {
                return true;
            }
        }

        $first = array_shift($texts);

        return $this->sendPushMessage(
            $lineUserId,
            $first,
            array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $texts)
        );
    }

    /**
     * แสดง loading animation ("กำลังพิมพ์...") ระหว่างรอคำตอบ
     *
     * ฟรี ไม่กินโควตา push และไม่กิน replyToken (คนละ endpoint) — หายเองเมื่อข้อความถัดไปไปถึง
     * ล้มเหลวได้เงียบๆ เพราะเป็นแค่ตัวบอกสถานะ ต้องไม่ทำให้การตอบจริงพัง
     *
     * @param  int  $loadingSeconds  5-60 วินาที (LINE บังคับให้หาร 5 ลงตัว)
     */
    public function showLoadingAnimation(string $lineUserId, int $loadingSeconds = 20): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            return false;
        }

        if (empty($this->settings->channel_access_token) || $lineUserId === '') {
            return false;
        }

        $loadingSeconds = max(5, min(60, (int) (round($loadingSeconds / 5) * 5)));

        try {
            return Http::withToken($this->settings->channel_access_token)
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::LINE_API_BASE.'/v2/bot/chat/loading/start', [
                    'chatId' => $lineUserId,
                    'loadingSeconds' => $loadingSeconds,
                ])
                ->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * ตัดข้อความให้ไม่เกินขีดจำกัดของ LINE (5,000 ตัวอักษรต่อข้อความ — เกินแล้ว LINE ปฏิเสธทั้งคำขอ)
     */
    public static function fitLineText(string $text): string
    {
        $text = trim($text);

        return mb_strlen($text) > 4900 ? mb_substr($text, 0, 4890).'…' : $text;
    }

    /**
     * Send Flex Message
     *
     * ส่ง Flex Message (Rich UI) ไปยัง LINE user
     * รองรับ Auto-Retry เมื่อส่งล้มเหลว
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  array  $flexMessage  Flex Message payload
     * @param  array|null  $quickReply  Quick Reply payload
     * @return bool สำเร็จหรือไม่
     */
    public function sendFlexMessage(string $lineUserId, array $flexMessage, ?array $quickReply = null): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            Log::warning('LINE messaging is disabled');

            return false;
        }

        if (empty($this->settings->channel_access_token)) {
            Log::error('LINE channel access token not configured');

            return false;
        }

        $message = $flexMessage;

        // Add quick reply if provided
        if ($quickReply) {
            $message['quickReply'] = $quickReply;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                'Content-Type' => 'application/json',
            ])->post('https://api.line.me/v2/bot/message/push', [
                'to' => $lineUserId,
                'messages' => [$message],
            ]);

            if (! $response->successful()) {
                $errorMessage = 'LINE Flex message failed: '.$response->status();

                Log::error($errorMessage, [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'line_user_id' => $lineUserId,
                ]);

                // บันทึกความล้มเหลวและทำ auto-retry
                if ($this->autoRetryEnabled) {
                    $this->recordFailureAndRetry(
                        $lineUserId,
                        'flex',
                        [
                            'flex_message' => $flexMessage,
                            'quick_reply' => $quickReply,
                        ],
                        new Exception($errorMessage)
                    );
                }

                return false;
            }

            return true;

        } catch (Exception $e) {
            Log::error('LINE Flex message exception', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);

            // บันทึกความล้มเหลวและทำ auto-retry
            if ($this->autoRetryEnabled) {
                $this->recordFailureAndRetry(
                    $lineUserId,
                    'flex',
                    [
                        'flex_message' => $flexMessage,
                        'quick_reply' => $quickReply,
                    ],
                    $e
                );
            }

            return false;
        }
    }

    /**
     * Send welcome message to new user
     */
    public function sendWelcomeMessage(User $user): bool
    {
        if (! $user->line_user_id || ! $this->settings) {
            return false;
        }

        return $this->sendPushMessage(
            $user->line_user_id,
            $this->settings->welcome_message
        );
    }

    /**
     * Send registration success message
     */
    public function sendRegistrationSuccessMessage(User $user): bool
    {
        if (! $user->line_user_id || ! $this->settings) {
            return false;
        }

        $mlmMember = $user->mlmMembers()->first();
        $message = str_replace(
            ['{name}', '{email}', '{referral_code}'],
            [$user->name, $user->email, $mlmMember?->member_code ?? 'N/A'],
            $this->settings->registration_success_message
        );

        return $this->sendPushMessage($user->line_user_id, $message);
    }

    /**
     * Send flex message with user info
     */
    public function sendUserInfoCard(User $user): bool
    {
        if (! $user->line_user_id) {
            return false;
        }

        $flexMessage = [
            'type' => 'flex',
            'altText' => 'ข้อมูลบัญชีของคุณ',
            'contents' => [
                'type' => 'bubble',
                'hero' => [
                    'type' => 'image',
                    'url' => $user->profile_picture ?? 'https://via.placeholder.com/300x200',
                    'size' => 'full',
                    'aspectRatio' => '20:13',
                    'aspectMode' => 'cover',
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => 'ข้อมูลบัญชี',
                            'weight' => 'bold',
                            'size' => 'xl',
                        ],
                        [
                            'type' => 'box',
                            'layout' => 'vertical',
                            'margin' => 'lg',
                            'spacing' => 'sm',
                            'contents' => [
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'spacing' => 'sm',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'ชื่อ',
                                            'color' => '#aaaaaa',
                                            'size' => 'sm',
                                            'flex' => 2,
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $user->name,
                                            'wrap' => true,
                                            'color' => '#666666',
                                            'size' => 'sm',
                                            'flex' => 5,
                                        ],
                                    ],
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'spacing' => 'sm',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'อีเมล',
                                            'color' => '#aaaaaa',
                                            'size' => 'sm',
                                            'flex' => 2,
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $user->email,
                                            'wrap' => true,
                                            'color' => '#666666',
                                            'size' => 'sm',
                                            'flex' => 5,
                                        ],
                                    ],
                                ],
                                [
                                    'type' => 'box',
                                    'layout' => 'baseline',
                                    'spacing' => 'sm',
                                    'contents' => [
                                        [
                                            'type' => 'text',
                                            'text' => 'รหัสแนะนำ',
                                            'color' => '#aaaaaa',
                                            'size' => 'sm',
                                            'flex' => 2,
                                        ],
                                        [
                                            'type' => 'text',
                                            'text' => $user->mlmMembers()->first()?->member_code ?? 'N/A',
                                            'wrap' => true,
                                            'color' => '#666666',
                                            'size' => 'sm',
                                            'flex' => 5,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'เข้าสู่ระบบ',
                                'uri' => route('login'),
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return $this->sendPushMessage(
            $user->line_user_id,
            'ข้อมูลบัญชีของคุณ',
            [$flexMessage]
        );
    }

    /**
     * Check if LINE OA is configured
     */
    public function isConfigured(): bool
    {
        return $this->settings
            && ! empty($this->settings->login_channel_id)
            && ! empty($this->settings->channel_secret)
            && $this->settings->is_active;
    }

    /**
     * Get settings
     */
    public function getSettings(): ?LineOaSetting
    {
        return $this->settings;
    }

    /**
     * Test LINE API connection
     * Returns array with test results
     */
    public function testConnection(): array
    {
        $results = [
            'overall_status' => 'success',
            'tests' => [],
        ];

        // Test 1: Check if settings are configured
        if (! $this->settings) {
            $results['tests']['settings'] = [
                'status' => 'error',
                'message' => 'LINE OA settings not configured',
            ];
            $results['overall_status'] = 'error';

            return $results;
        }

        $results['tests']['settings'] = [
            'status' => 'success',
            'message' => 'LINE OA settings found',
        ];

        // Test 2: Check if required fields are filled
        if (empty($this->settings->login_channel_id) || empty($this->settings->channel_secret)) {
            $results['tests']['credentials'] = [
                'status' => 'error',
                'message' => 'LINE Login Channel ID or Secret is missing',
            ];
            $results['overall_status'] = 'error';

            return $results;
        }

        $results['tests']['credentials'] = [
            'status' => 'success',
            'message' => 'LINE Login Channel ID and Secret are configured',
        ];

        // Test 3: Test messaging API (if access token is configured)
        if (! empty($this->settings->channel_access_token)) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                ])->get('https://api.line.me/v2/bot/info');

                if ($response->successful()) {
                    $botInfo = $response->json();
                    $results['tests']['messaging_api'] = [
                        'status' => 'success',
                        'message' => 'Messaging API connection successful',
                        'bot_info' => [
                            'displayName' => $botInfo['displayName'] ?? 'N/A',
                            'userId' => $botInfo['userId'] ?? 'N/A',
                        ],
                    ];
                } else {
                    $results['tests']['messaging_api'] = [
                        'status' => 'warning',
                        'message' => 'Messaging API connection failed: '.$response->status(),
                        'details' => $response->body(),
                    ];
                    if ($results['overall_status'] === 'success') {
                        $results['overall_status'] = 'warning';
                    }
                }
            } catch (Exception $e) {
                $results['tests']['messaging_api'] = [
                    'status' => 'error',
                    'message' => 'Messaging API test failed: '.$e->getMessage(),
                ];
                $results['overall_status'] = 'error';
            }
        } else {
            $results['tests']['messaging_api'] = [
                'status' => 'warning',
                'message' => 'Channel Access Token not configured (required for messaging)',
            ];
            if ($results['overall_status'] === 'success') {
                $results['overall_status'] = 'warning';
            }
        }

        // Test 4: Verify LINE Login configuration
        try {
            $authUrl = $this->getAuthorizationUrl('test_state_'.time());
            $results['tests']['line_login'] = [
                'status' => 'success',
                'message' => 'LINE Login configuration is valid',
                'auth_url' => substr($authUrl, 0, 100).'...',
            ];
        } catch (Exception $e) {
            $results['tests']['line_login'] = [
                'status' => 'error',
                'message' => 'LINE Login test failed: '.$e->getMessage(),
            ];
            $results['overall_status'] = 'error';
        }

        return $results;
    }

    /**
     * Send Template Message
     *
     * ส่ง Template Message (Buttons, Confirm, Carousel, Image Carousel)
     * รองรับ Auto-Retry เมื่อส่งล้มเหลว
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  array  $templateMessage  Template payload
     * @return bool สำเร็จหรือไม่
     */
    public function sendTemplateMessage(string $lineUserId, array $templateMessage): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            Log::warning('LINE messaging is disabled');

            return false;
        }

        if (empty($this->settings->channel_access_token)) {
            Log::error('LINE channel access token not configured');

            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                'Content-Type' => 'application/json',
            ])->post('https://api.line.me/v2/bot/message/push', [
                'to' => $lineUserId,
                'messages' => [$templateMessage],
            ]);

            if (! $response->successful()) {
                $errorMessage = 'LINE Template message failed: '.$response->status();

                Log::error($errorMessage, [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'line_user_id' => $lineUserId,
                ]);

                // บันทึกความล้มเหลวและทำ auto-retry
                if ($this->autoRetryEnabled) {
                    $this->recordFailureAndRetry(
                        $lineUserId,
                        'template',
                        $templateMessage,
                        new Exception($errorMessage)
                    );
                }

                return false;
            }

            return true;

        } catch (Exception $e) {
            Log::error('LINE Template message exception', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);

            // บันทึกความล้มเหลวและทำ auto-retry
            if ($this->autoRetryEnabled) {
                $this->recordFailureAndRetry(
                    $lineUserId,
                    'template',
                    $templateMessage,
                    $e
                );
            }

            return false;
        }
    }

    /**
     * Send Image Message
     *
     * ส่งรูปภาพไปยัง LINE user
     * รองรับ Auto-Retry เมื่อส่งล้มเหลว
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  string  $originalContentUrl  URL รูปภาพขนาดเต็ม
     * @param  string  $previewImageUrl  URL รูปภาพตัวอย่าง
     * @return bool สำเร็จหรือไม่
     */
    public function sendImageMessage(string $lineUserId, string $originalContentUrl, string $previewImageUrl): bool
    {
        if (! $this->settings || ! $this->settings->enable_line_messaging) {
            Log::warning('LINE messaging is disabled');

            return false;
        }

        if (empty($this->settings->channel_access_token)) {
            Log::error('LINE channel access token not configured');

            return false;
        }

        $imageMessage = [
            'type' => 'image',
            'originalContentUrl' => $originalContentUrl,
            'previewImageUrl' => $previewImageUrl,
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->settings->channel_access_token,
                'Content-Type' => 'application/json',
            ])->post('https://api.line.me/v2/bot/message/push', [
                'to' => $lineUserId,
                'messages' => [$imageMessage],
            ]);

            if (! $response->successful()) {
                $errorMessage = 'LINE Image message failed: '.$response->status();

                Log::error($errorMessage, [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'line_user_id' => $lineUserId,
                ]);

                // บันทึกความล้มเหลวและทำ auto-retry
                if ($this->autoRetryEnabled) {
                    $this->recordFailureAndRetry(
                        $lineUserId,
                        'image',
                        [
                            'originalContentUrl' => $originalContentUrl,
                            'previewImageUrl' => $previewImageUrl,
                        ],
                        new Exception($errorMessage)
                    );
                }

                return false;
            }

            return true;

        } catch (Exception $e) {
            Log::error('LINE Image message exception', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
            ]);

            // บันทึกความล้มเหลวและทำ auto-retry
            if ($this->autoRetryEnabled) {
                $this->recordFailureAndRetry(
                    $lineUserId,
                    'image',
                    [
                        'originalContentUrl' => $originalContentUrl,
                        'previewImageUrl' => $previewImageUrl,
                    ],
                    $e
                );
            }

            return false;
        }
    }

    /**
     * บันทึกความล้มเหลวและเริ่มกระบวนการ Auto-Retry
     *
     * Helper method สำหรับบันทึกข้อความที่ส่งล้มเหลว
     * และ trigger auto-retry mechanism
     *
     * @param  string  $lineUserId  LINE User ID
     * @param  string  $messageType  ประเภทข้อความ
     * @param  array  $messagePayload  ข้อมูลข้อความ
     * @param  Exception  $exception  Exception ที่เกิดขึ้น
     */
    private function recordFailureAndRetry(
        string $lineUserId,
        string $messageType,
        array $messagePayload,
        Exception $exception
    ): void {
        try {
            // สร้าง LineAutoRetryService instance
            $retryService = app(\App\Services\LineAutoRetryService::class);

            // บันทึกความล้มเหลว (service จะ schedule retry อัตโนมัติ)
            $retryService->recordFailure(
                $lineUserId,
                $messageType,
                $messagePayload,
                $exception
            );

            Log::info('LINE message failure recorded for auto-retry', [
                'line_user_id' => $lineUserId,
                'message_type' => $messageType,
            ]);

        } catch (Exception $e) {
            // ถ้าการบันทึกล้มเหลว ให้ log แต่ไม่ throw
            // เพื่อไม่ให้กระทบกับ main application flow
            Log::error('Failed to record LINE message failure', [
                'error' => $e->getMessage(),
                'line_user_id' => $lineUserId,
                'message_type' => $messageType,
            ]);
        }
    }
}
