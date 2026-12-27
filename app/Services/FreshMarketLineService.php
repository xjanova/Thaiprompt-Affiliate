<?php

namespace App\Services;

use App\Models\FreshMarketSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FreshMarketLineService - บริการส่งข้อความผ่าน LINE OA ตลาดไทยพร้อม
 *
 * ใช้ credentials แยกจากระบบดูดวง (FreshMarketSetting)
 * ตาม pattern ของ LineFortuneService
 */
class FreshMarketLineService
{
    protected FreshMarketSetting $settings;

    protected string $channelAccessToken;

    protected string $channelSecret;

    /**
     * เก็บ error ล่าสุดเพื่อแสดงให้ admin ดู
     */
    protected string $lastError = '';

    protected const API_ENDPOINT = 'https://api.line.me/v2/bot';

    protected const DATA_API_ENDPOINT = 'https://api-data.line.me/v2/bot';

    public function __construct(?FreshMarketSetting $settings = null)
    {
        $this->settings = $settings ?? FreshMarketSetting::getSettings();
        $this->channelAccessToken = $this->settings->line_channel_access_token ?? '';
        $this->channelSecret = $this->settings->line_channel_secret ?? '';
    }

    /**
     * ดึง error ล่าสุด
     */
    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * ตรวจสอบ Access Token โดยเรียก LINE API /info endpoint
     *
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function verifyToken(): array
    {
        if (empty($this->channelAccessToken)) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'Channel Access Token ยังไม่ได้ตั้งค่า',
            ];
        }

        try {
            // เรียก GET /v2/bot/info เพื่อดึงข้อมูล Bot
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->channelAccessToken}",
            ])->get(self::API_ENDPOINT.'/info');

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                    'error' => null,
                ];
            }

            $body = $response->json();
            $errorMsg = $body['message'] ?? 'Unknown error';

            return [
                'success' => false,
                'data' => null,
                'error' => "LINE API ตอบกลับ HTTP {$response->status()}: {$errorMsg}",
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'ไม่สามารถเชื่อมต่อ LINE API: '.$e->getMessage(),
            ];
        }
    }

    // ===== Signature Verification =====

    /**
     * ตรวจสอบลายเซ็น LINE Webhook
     */
    public function verifySignature(string $body, string $signature): bool
    {
        if (empty($this->channelSecret)) {
            Log::warning('FreshMarketLine: Channel secret ไม่ได้ตั้งค่า');

            return false;
        }

        $hash = base64_encode(hash_hmac('sha256', $body, $this->channelSecret, true));

        return hash_equals($hash, $signature);
    }

    // ===== Messaging =====

    /**
     * ตอบกลับข้อความ (Reply)
     */
    public function replyMessage(string $replyToken, array $messages): bool
    {
        return $this->callApi('/message/reply', [
            'replyToken' => $replyToken,
            'messages' => $messages,
        ]);
    }

    /**
     * แสดง loading animation ("กำลังพิมพ์...") ระหว่างรอ AI คิดคำตอบ
     *
     * ฟรี ไม่กินโควตา push และไม่กิน replyToken (คนละ endpoint) — ดู .claude/LINE_MESSAGING_RULES.md
     * ล้มเหลวได้เงียบๆ (เป็นแค่ตัวบอกสถานะ ต้องไม่ทำให้การตอบจริงพัง)
     *
     * @param  int  $loadingSeconds  5-60 วินาที (LINE บังคับให้หาร 5 ลงตัว) — หายเองเมื่อข้อความตอบกลับไปถึง
     */
    public function showLoadingAnimation(string $userId, int $loadingSeconds = 20): bool
    {
        if (empty($this->channelAccessToken) || $userId === '') {
            return false;
        }

        $loadingSeconds = max(5, min(60, (int) (round($loadingSeconds / 5) * 5)));

        try {
            return Http::withToken($this->channelAccessToken)
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::API_ENDPOINT.'/chat/loading/start', [
                    'chatId' => $userId,
                    'loadingSeconds' => $loadingSeconds,
                ])
                ->successful();
        } catch (\Throwable $e) {
            Log::debug('FreshMarketLine: loading animation ล้มเหลว', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ส่งข้อความแบบ Push
     */
    public function pushMessage(string $userId, array $messages): bool
    {
        return $this->callApi('/message/push', [
            'to' => $userId,
            'messages' => $messages,
        ]);
    }

    /**
     * ส่งข้อความ Text
     */
    public function sendText(string $userId, string $text): bool
    {
        return $this->pushMessage($userId, [
            ['type' => 'text', 'text' => $text],
        ]);
    }

    /**
     * ส่ง Flex Message
     */
    public function sendFlexMessage(string $userId, array $flexContent, string $altText = 'ตลาดไทยพร้อม'): bool
    {
        return $this->pushMessage($userId, [
            [
                'type' => 'flex',
                'altText' => $altText,
                'contents' => $flexContent,
            ],
        ]);
    }

    /**
     * ตอบกลับด้วย Flex Message
     */
    public function replyFlexMessage(string $replyToken, array $flexContent, string $altText = 'ตลาดไทยพร้อม'): bool
    {
        return $this->replyMessage($replyToken, [
            [
                'type' => 'flex',
                'altText' => $altText,
                'contents' => $flexContent,
            ],
        ]);
    }

    // ===== User Profile =====

    /**
     * ดึงโปรไฟล์ผู้ใช้ LINE (cache 24 ชม.)
     */
    public function getUserProfile(string $userId): ?array
    {
        $cacheKey = "fm_line_profile:{$userId}";

        // ตรวจสอบ cache ก่อน — ไม่ cache null เพื่อให้ retry ได้
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->channelAccessToken}",
            ])
                ->connectTimeout(3)
                ->timeout(5)
                ->get(self::API_ENDPOINT."/profile/{$userId}");

            if ($response->successful()) {
                $profile = $response->json();
                Cache::put($cacheKey, $profile, 86400); // cache 24 ชม.

                return $profile;
            }

            Log::warning('FreshMarketLine: ไม่สามารถดึงโปรไฟล์ได้', [
                'user_id' => $userId,
                'status' => $response->status(),
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('FreshMarketLine: Error ดึงโปรไฟล์', [
                'error' => $e->getMessage(),
                'user_id' => $userId,
            ]);

            return null;
        }
    }

    // ===== Content API =====

    /**
     * ดาวน์โหลดเนื้อหาข้อความ (รูปภาพ, เสียง, วิดีโอ)
     */
    public function getMessageContent(string $messageId): ?string
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->channelAccessToken}",
            ])->connectTimeout(5)->timeout(15)->get(self::DATA_API_ENDPOINT."/message/{$messageId}/content");

            if ($response->successful()) {
                return $response->body();
            }

            Log::warning('FreshMarketLine: ไม่สามารถดาวน์โหลดเนื้อหาได้', [
                'message_id' => $messageId,
                'status' => $response->status(),
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('FreshMarketLine: Error ดาวน์โหลดเนื้อหา', [
                'error' => $e->getMessage(),
                'message_id' => $messageId,
            ]);

            return null;
        }
    }

    // ===== Flex Message Builders =====

    /**
     * จำนวนเงินที่แสดงให้ผู้ซื้อ — มีเศษสตางค์ต้องเห็นสตางค์ (ยอดที่กดยืนยันต้องเท่ากับยอดที่หักจริง)
     */
    public static function baht(float|int|string|null $amount): string
    {
        $satang = (int) round((float) $amount * 100);

        return '฿'.number_format($satang / 100, $satang % 100 === 0 ? 0 : 2);
    }

    /**
     * รูปที่ LINE รับได้ในการ์ด: URL เต็ม https และเป็น JPEG/PNG เท่านั้น — ใช้ไม่ได้คืน null (การ์ดไม่มีรูปดีกว่า LINE ปฏิเสธทั้งข้อความ)
     *
     * รูปในระบบเก็บเป็น path สั้น (/storage/...) และบางรูปเป็น .webp ซึ่ง LINE ไม่รับ
     */
    public static function flexImageUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        $clean = (string) parse_url($path, PHP_URL_PATH);
        if (! preg_match('/\.(?:jpe?g|png)$/i', $clean)) {
            return null;
        }

        $url = preg_match('~^https?://~i', $path) ? $path : url($path);
        // ชื่อไฟล์ภาษาไทย/เว้นวรรค ต้องเข้ารหัสก่อน
        $url = (string) preg_replace_callback('/[^\x21-\x7E]+/', static fn (array $m): string => rawurlencode($m[0]), $url);

        return str_starts_with($url, 'https://') && strlen($url) <= 2000 ? $url : null;
    }

    /**
     * สร้าง Flex Message สินค้า
     *
     * distance = null → ไม่แสดงระยะทาง · can_order = false (ร้านปิด) → ไม่มีปุ่มสั่งซื้อ
     */
    public function buildListingFlex(array $listing): array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $distance = $listing['distance'] ?? null;
        $shopName = mb_substr($listing['shop_name'] ?? 'ร้านค้า', 0, 20);
        $title = mb_substr($listing['title'] ?? 'สินค้า', 0, 30);
        $priceText = self::baht($listing['price'] ?? 0).'/'.($listing['unit'] ?? 'ชิ้น');
        $image = self::flexImageUrl($listing['image'] ?? null);
        $canOrder = (bool) ($listing['can_order'] ?? true);
        $hasDistance = $distance !== null && $distance !== '';

        $hero = $image === null ? null : [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => array_values(array_filter([
                [
                    'type' => 'image',
                    'url' => $image,
                    'size' => 'full',
                    'aspectRatio' => '4:3',
                    'aspectMode' => 'cover',
                ],
                // Badge ระยะทาง (ซ้อนทับรูป)
                $hasDistance ? [
                    'type' => 'box',
                    'layout' => 'horizontal',
                    'position' => 'absolute',
                    'offsetTop' => '8px',
                    'offsetEnd' => '8px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "📍 {$distance} กม.",
                            'size' => 'xxs',
                            'color' => '#FFFFFF',
                        ],
                    ],
                    'backgroundColor' => '#00000088',
                    'cornerRadius' => '12px',
                    'paddingAll' => '4px',
                    'paddingStart' => '8px',
                    'paddingEnd' => '8px',
                ] : null,
            ])),
            'paddingAll' => '0px',
        ];

        $shopLine = "🏪 {$shopName}"
            .($image === null && $hasDistance ? " · 📍 {$distance} กม." : '')
            .($canOrder ? '' : ' · ร้านปิดอยู่');

        return array_filter([
            'type' => 'bubble',
            'size' => 'kilo',
            'hero' => $hero,
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'paddingAll' => '12px',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $title,
                        'weight' => 'bold',
                        'size' => 'md',
                        'wrap' => true,
                        'maxLines' => 2,
                    ],
                    [
                        'type' => 'text',
                        'text' => $priceText,
                        'color' => $primaryColor,
                        'weight' => 'bold',
                        'size' => 'lg',
                    ],
                    [
                        'type' => 'text',
                        'text' => $shopLine,
                        'size' => 'xs',
                        'color' => '#888888',
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'horizontal',
                'spacing' => 'sm',
                'paddingAll' => '10px',
                'contents' => array_values(array_filter([
                    $canOrder ? [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '🛒 สั่งซื้อ',
                            'data' => 'action=order&listing_id='.($listing['id'] ?? 0),
                            'displayText' => 'สั่งซื้อ '.$title,
                        ],
                    ] : null,
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'uri',
                            'label' => '📋 ดูเพิ่ม',
                            // route() เข้ารหัส slug ภาษาไทยให้ — LINE ปฏิเสธลิงก์ที่มีอักษรไทยดิบ
                            'uri' => ! empty($listing['slug']) ? route('taladsod.listing', $listing['slug']) : route('taladsod.home'),
                        ],
                    ],
                ])),
            ],
        ], static fn ($part): bool => $part !== null);
    }

    /**
     * สร้าง Flex Carousel สินค้าหลายรายการ
     */
    public function buildListingsCarousel(array $listings): array
    {
        $bubbles = [];

        // จำกัด 5 bubbles เพื่อไม่เกิน LINE 50KB limit (kilo size ~8KB/bubble)
        foreach (array_slice($listings, 0, 5) as $listing) {
            $bubbles[] = $this->buildListingFlex($listing);
        }

        // ตรวจสอบขนาด — ถ้าเกิน 50KB ลด bubble ลง
        $carousel = ['type' => 'carousel', 'contents' => $bubbles];
        $size = strlen(json_encode($carousel));
        if ($size > 49000) {
            $carousel['contents'] = array_slice($bubbles, 0, 3);
            Log::warning('FreshMarketLine: Carousel ใหญ่เกิน 50KB ลดเหลือ 3 bubbles', ['size' => $size]);
        }

        return $carousel;
    }

    /**
     * สร้าง Flex สรุปออเดอร์
     */
    public function buildOrderSummaryFlex(array $order): array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $title = $order['title'] ?? 'สินค้า';
        $quantity = $order['quantity'] ?? 1;
        $unitPrice = $order['unit_price'] ?? 0;
        $subtotal = $order['subtotal'] ?? ($unitPrice * $quantity);
        $deliveryFee = $order['delivery_fee'] ?? 0;
        $total = $order['total'] ?? ($subtotal + $deliveryFee);
        $deliveryLabel = $order['delivery_type_label'] ?? '🏪 นัดรับเอง';
        $unit = $order['unit'] ?? 'ชิ้น';
        // รหัสของใบสรุปนี้ — ปุ่มใช้ได้เฉพาะใบล่าสุดที่ยังไม่ได้กด (การ์ดเก่าในแชทกดแล้วไม่สั่ง/ไม่ยกเลิกอย่างอื่น)
        $reviewToken = '&r='.urlencode((string) ($order['review_token'] ?? ''));

        // สร้างรายละเอียดราคา
        $priceRows = [
            $this->buildFlexRow("📦 {$title}", "x{$quantity} {$unit}"),
            $this->buildFlexRow('💵 ราคา/หน่วย', self::baht($unitPrice)),
            $this->buildFlexRow('🛒 ค่าสินค้า', self::baht($subtotal)),
        ];

        if ($deliveryFee > 0) {
            $priceRows[] = $this->buildFlexRow('🚚 ค่าจัดส่ง', self::baht($deliveryFee));
        }

        $priceRows[] = ['type' => 'separator', 'margin' => 'md'];
        $priceRows[] = [
            'type' => 'box',
            'layout' => 'horizontal',
            'margin' => 'md',
            'contents' => [
                ['type' => 'text', 'text' => '💰 รวมทั้งหมด', 'weight' => 'bold', 'size' => 'md', 'flex' => 0],
                ['type' => 'text', 'text' => self::baht($total), 'weight' => 'bold', 'size' => 'lg', 'color' => $primaryColor, 'align' => 'end'],
            ],
        ];
        $priceRows[] = [
            'type' => 'text',
            'text' => "📍 {$deliveryLabel}",
            'size' => 'sm',
            'color' => '#888888',
            'margin' => 'md',
        ];

        return [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🧾 สรุปคำสั่งซื้อ',
                        'weight' => 'bold',
                        'size' => 'xl',
                        'color' => '#333333',
                    ],
                    ['type' => 'separator', 'margin' => 'md'],
                    [
                        'type' => 'box',
                        'layout' => 'vertical',
                        'margin' => 'lg',
                        'spacing' => 'sm',
                        'contents' => $priceRows,
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'horizontal',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '✅ ยืนยันสั่งซื้อ',
                            'data' => 'action=confirm_order&order_id='.($order['id'] ?? 0).$reviewToken,
                            'displayText' => 'ยืนยัน',
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '❌ ยกเลิก',
                            'data' => 'action=cancel_order&order_id='.($order['id'] ?? 0).$reviewToken,
                            'displayText' => 'ยกเลิก',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * สร้าง Flex row แสดงราคา (label + value)
     */
    protected function buildFlexRow(string $label, string $value): array
    {
        return [
            'type' => 'box',
            'layout' => 'horizontal',
            'margin' => 'sm',
            'contents' => [
                ['type' => 'text', 'text' => $label, 'size' => 'sm', 'color' => '#555555', 'flex' => 0],
                ['type' => 'text', 'text' => $value, 'size' => 'sm', 'color' => '#333333', 'align' => 'end'],
            ],
        ];
    }

    /**
     * สร้าง Flex Message แจ้งสั่งซื้อสำเร็จ (สวยงาม พร้อมปุ่มติดตาม)
     */
    public function buildOrderConfirmationFlex(array $order): array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $orderNumber = $order['order_number'] ?? 'TSD-NEW';
        $title = $order['title'] ?? 'สินค้า';
        $quantity = $order['quantity'] ?? 1;
        $unit = $order['unit'] ?? 'ชิ้น';
        $total = $order['total'] ?? 0;
        $deliveryLabel = $order['delivery_type_label'] ?? '🏪 นัดรับเอง';

        return [
            'type' => 'bubble',
            'styles' => [
                'header' => ['backgroundColor' => $primaryColor],
            ],
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    ['type' => 'text', 'text' => '✅ สั่งซื้อสำเร็จ!', 'color' => '#FFFFFF', 'weight' => 'bold', 'size' => 'lg'],
                    ['type' => 'text', 'text' => "หมายเลข: {$orderNumber}", 'color' => '#FFFFFFCC', 'size' => 'sm', 'margin' => 'sm'],
                ],
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'md',
                'contents' => [
                    $this->buildFlexRow("📦 {$title}", "x{$quantity} {$unit}"),
                    $this->buildFlexRow('💰 ยอดรวม', self::baht($total)),
                    $this->buildFlexRow('📍 วิธีรับ', $deliveryLabel),
                    ['type' => 'separator', 'margin' => 'md'],
                    [
                        'type' => 'text',
                        'text' => '⏳ รอผู้ขายรับออเดอร์ครับ',
                        'size' => 'sm',
                        'color' => '#FF8C00',
                        'margin' => 'md',
                        'weight' => 'bold',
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
                        'color' => $primaryColor,
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '📦 เช็คสถานะออเดอร์',
                            'data' => 'action=track_order&order_id='.($order['id'] ?? 0),
                            'displayText' => 'สถานะ',
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'height' => 'sm',
                        'action' => [
                            'type' => 'postback',
                            'label' => '🛒 สั่งเพิ่ม',
                            'data' => 'action=menu&choice=buy',
                            'displayText' => 'อยากซื้อ',
                        ],
                    ],
                ],
            ],
        ];
    }

    // ===== Listing Review Flex =====

    /**
     * สร้าง Flex Message สรุปสินค้าก่อนลงขาย (ยืนยัน/แก้ไข/ยกเลิก)
     */
    public function buildListingReviewFlex(array $listing): ?array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $title = $listing['title'] ?? 'สินค้า';
        $price = number_format($listing['price'] ?? 0, 0);
        $unit = $listing['unit'] ?? 'ชิ้น';
        $imageCount = $listing['image_count'] ?? 0;
        $description = $listing['description'] ?? '';
        // รูปเก็บเป็น path สั้น (/storage/...) — LINE ปฏิเสธทั้งการ์ดถ้าไม่ใช่ URL เต็ม
        $heroImage = self::flexImageUrl($listing['images'][0] ?? null);

        $bodyContents = [
            [
                'type' => 'text',
                'text' => "📦 {$title}",
                'weight' => 'bold',
                'size' => 'lg',
                'wrap' => true,
            ],
            [
                'type' => 'text',
                'text' => "฿{$price} / {$unit}",
                'color' => $primaryColor,
                'weight' => 'bold',
                'size' => 'xl',
                'margin' => 'sm',
            ],
            [
                'type' => 'box',
                'layout' => 'vertical',
                'margin' => 'md',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => "📸 {$imageCount} รูป",
                        'size' => 'sm',
                        'color' => '#888888',
                    ],
                    [
                        'type' => 'text',
                        'text' => '📍 มีพิกัดร้าน',
                        'size' => 'sm',
                        'color' => '#888888',
                        'margin' => 'xs',
                    ],
                ],
            ],
        ];

        if ($description) {
            $bodyContents[] = [
                'type' => 'text',
                'text' => $description,
                'size' => 'sm',
                'color' => '#666666',
                'margin' => 'md',
                'wrap' => true,
                'maxLines' => 2,
            ];
        }

        $bubble = [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => $bodyContents,
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            'type' => 'postback',
                            'label' => '✅ ยืนยันลงขาย',
                            'data' => 'action=confirm_listing',
                        ],
                    ],
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'spacing' => 'sm',
                        'contents' => [
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'action' => [
                                    'type' => 'postback',
                                    'label' => '✏️ แก้ไข',
                                    'data' => 'action=edit_listing',
                                ],
                            ],
                            [
                                'type' => 'button',
                                'style' => 'secondary',
                                'action' => [
                                    'type' => 'message',
                                    'label' => '❌ ยกเลิก',
                                    'text' => 'ยกเลิก',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        // เพิ่ม hero image ถ้ามี
        if ($heroImage) {
            $bubble['hero'] = [
                'type' => 'image',
                'url' => $heroImage,
                'size' => 'full',
                'aspectRatio' => '4:3',
                'aspectMode' => 'cover',
            ];
        }

        return $bubble;
    }

    /**
     * สร้าง Flex Message ลงขายสำเร็จ (ดูรายการ/ลงขายเพิ่ม)
     */
    public function buildListingSuccessFlex(array $listing): array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $title = $listing['title'] ?? 'สินค้า';
        $price = number_format($listing['price'] ?? 0, 0);
        $unit = $listing['unit'] ?? 'ชิ้น';

        return [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '🎉 ลงขายสำเร็จ!',
                        'weight' => 'bold',
                        'size' => 'lg',
                        'color' => $primaryColor,
                    ],
                    ['type' => 'separator', 'margin' => 'md'],
                    [
                        'type' => 'box',
                        'layout' => 'vertical',
                        'margin' => 'md',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => "📦 {$title}",
                                'size' => 'md',
                                'weight' => 'bold',
                            ],
                            [
                                'type' => 'text',
                                'text' => "💰 ฿{$price}/{$unit}",
                                'color' => $primaryColor,
                                'size' => 'md',
                                'margin' => 'sm',
                            ],
                        ],
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'horizontal',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            'type' => 'postback',
                            'label' => '📸 ลงขายเพิ่ม',
                            'data' => 'action=sell_more',
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'secondary',
                        'action' => [
                            'type' => 'uri',
                            'label' => '📋 ดูรายการ',
                            'uri' => url('/taladsod/seller-dashboard'),
                        ],
                    ],
                ],
            ],
        ];
    }

    // ===== Rider Dispatch Flex Messages =====

    /**
     * สร้าง Flex Message แจ้งงานให้ไรเดอร์ (ปุ่มเดียว: เปิดแอปเพื่อรับงาน)
     *
     * (2026-10-13) owner ตัดสิน: ไรเดอร์รับงานผ่านแอปเท่านั้น — การ์ดนี้ห้ามมีปุ่มรับ/ปฏิเสธใน LINE อีก
     * (ตอนนี้ไม่มีโค้ดส่งการ์ดนี้ · ถ้าจะส่งต้องเป็น reply เท่านั้น ห้าม push — โควต้า OA 300 ครั้ง/เดือน)
     *
     * @param  array  $job  ข้อมูลงาน: job_id, job_number, title, pickup_address, delivery_address,
     *                      distance_km, total_fee, rider_earnings, dispatch_type
     * @return array Flex Bubble
     */
    public function buildRiderJobOfferFlex(array $job): array
    {
        $primaryColor = $this->settings->line_flex_primary_color ?? '#22C55E';
        $earnings = number_format($job['rider_earnings'] ?? 0);
        $totalFee = number_format($job['total_fee'] ?? 0);
        $distance = number_format($job['distance_km'] ?? 0, 1);
        $isBroadcast = ($job['dispatch_type'] ?? 'auto') === 'broadcast';

        return [
            'type' => 'bubble',
            'size' => 'mega',
            'header' => [
                'type' => 'box',
                'layout' => 'vertical',
                'backgroundColor' => $isBroadcast ? '#F59E0B' : $primaryColor,
                'paddingAll' => 'lg',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $isBroadcast ? '📢 งาน Broadcast' : '🛵 งานใหม่สำหรับคุณ!',
                        'color' => '#FFFFFF',
                        'weight' => 'bold',
                        'size' => 'lg',
                    ],
                    [
                        'type' => 'text',
                        'text' => $job['job_number'] ?? '',
                        'color' => '#FFFFFFCC',
                        'size' => 'xs',
                        'margin' => 'sm',
                    ],
                ],
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'md',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => $job['title'] ?? 'ส่งของตลาดไทยพร้อม',
                        'weight' => 'bold',
                        'size' => 'md',
                        'wrap' => true,
                    ],
                    [
                        'type' => 'separator',
                        'margin' => 'md',
                    ],
                    // จุดรับ
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'spacing' => 'sm',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => '📍 รับ',
                                'size' => 'sm',
                                'color' => '#888888',
                                'flex' => 2,
                            ],
                            [
                                'type' => 'text',
                                'text' => mb_substr($job['pickup_address'] ?? '-', 0, 40),
                                'size' => 'sm',
                                'wrap' => true,
                                'flex' => 5,
                            ],
                        ],
                    ],
                    // จุดส่ง
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'spacing' => 'sm',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => '📦 ส่ง',
                                'size' => 'sm',
                                'color' => '#888888',
                                'flex' => 2,
                            ],
                            [
                                'type' => 'text',
                                'text' => mb_substr($job['delivery_address'] ?? '-', 0, 40),
                                'size' => 'sm',
                                'wrap' => true,
                                'flex' => 5,
                            ],
                        ],
                    ],
                    [
                        'type' => 'separator',
                        'margin' => 'md',
                    ],
                    // ระยะทาง + ค่าส่ง
                    [
                        'type' => 'box',
                        'layout' => 'horizontal',
                        'spacing' => 'sm',
                        'contents' => [
                            [
                                'type' => 'text',
                                'text' => "🛣️ {$distance} กม.",
                                'size' => 'sm',
                                'color' => '#888888',
                                'flex' => 3,
                            ],
                            [
                                'type' => 'text',
                                'text' => "💰 รายได้ ฿{$earnings}",
                                'size' => 'md',
                                'weight' => 'bold',
                                'color' => $primaryColor,
                                'flex' => 4,
                                'align' => 'end',
                            ],
                        ],
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'horizontal',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            // รับงานในแอปเท่านั้น → ปุ่มเปิดหน้าดาวน์โหลด/เปิดแอป (ไม่มี postback รับงาน)
                            'type' => 'uri',
                            'label' => '📲 รับงานในแอป',
                            'uri' => url((string) config('rider.app_download_path', '/app/download')),
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * สร้าง Flex Message แจ้งไรเดอร์ว่างานถูกรับแล้วโดยคนอื่น (สำหรับ broadcast)
     */
    public function buildJobTakenFlex(string $jobNumber): array
    {
        return [
            'type' => 'bubble',
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => '⚠️ งานถูกรับแล้ว',
                        'weight' => 'bold',
                        'size' => 'md',
                    ],
                    [
                        'type' => 'text',
                        'text' => "งาน {$jobNumber} มีไรเดอร์คนอื่นรับไปแล้ว ขอบคุณที่สนใจ!",
                        'size' => 'sm',
                        'color' => '#888888',
                        'wrap' => true,
                        'margin' => 'md',
                    ],
                ],
            ],
        ];
    }

    // ===== Internal API Call =====

    /**
     * เรียก LINE Messaging API
     */
    protected function callApi(string $path, array $data): bool
    {
        if (empty($this->channelAccessToken)) {
            $this->lastError = 'Channel Access Token ยังไม่ได้ตั้งค่า';
            Log::warning('FreshMarketLine: Channel access token ไม่ได้ตั้งค่า');

            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->channelAccessToken}",
                'Content-Type' => 'application/json',
            ])
                ->connectTimeout(5)
                ->timeout(10)
                ->post(self::API_ENDPOINT.$path, $data);

            if (! $response->successful()) {
                $body = $response->json() ?? [];
                $errorMsg = $body['message'] ?? mb_substr($response->body(), 0, 500);
                $this->lastError = "LINE API HTTP {$response->status()}: {$errorMsg}";

                Log::warning('FreshMarketLine: API call ล้มเหลว', [
                    'path' => $path,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            $this->lastError = '';

            return true;
        } catch (\Exception $e) {
            $this->lastError = 'ไม่สามารถเชื่อมต่อ LINE API: '.$e->getMessage();

            Log::error('FreshMarketLine: Exception calling API', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
