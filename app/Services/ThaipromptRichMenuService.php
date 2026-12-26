<?php

namespace App\Services;

use App\Models\LineRichMenu;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ThaipromptRichMenuService — สร้าง Rich Menu + deploy สำหรับ Thaiprompt OA หลัก
 *
 * ใช้ pattern เดียวกับ FortuneRichMenuService (GD auto-generate + LINE API)
 * รองรับ 2 โหมด: config mode (auto-generate) + custom mode (อัปโหลดเอง)
 *
 * Layout 6 ปุ่ม (2500x1686):
 * 🛒 ตลาดไทยพร้อม | 🤖 AI Bots | 💰 สายงาน
 * 🔮 ดูดวง   | 📊 แดชบอร์ด | ℹ️ ช่วยเหลือ
 */
class ThaipromptRichMenuService
{
    protected const WIDTH = 2500;

    protected const HEIGHT = 1686;

    protected const ROW_HEIGHT = 843;

    protected const COL_WIDTH = 833;

    protected const LINE_API = 'https://api.line.me/v2/bot';

    protected string $channelAccessToken;

    public function __construct()
    {
        // ใช้ LINE Channel Access Token ของ Thaiprompt OA หลัก
        $this->channelAccessToken = (string) config('services.line.channel_access_token');
    }

    /**
     * สร้าง Rich Menu + deploy ไป LINE API + ตั้งเป็น default
     *
     * @param  array|null  $config  Editor config (null = default)
     * @param  string|null  $customImagePath  Path ภาพ PNG ที่อัปโหลด
     * @param  array|null  $customAreas  Areas สำหรับ custom mode
     * @param  string  $editorMode  โหมด: 'config' หรือ 'custom'
     * @return array ผลลัพธ์ ['success', 'rich_menu_id', 'menu', 'error']
     */
    public function generateAndDeploy(?array $config = null, ?string $customImagePath = null, ?array $customAreas = null, string $editorMode = 'config'): array
    {
        try {
            if (empty($this->channelAccessToken)) {
                return ['success' => false, 'error' => 'ไม่พบ LINE Channel Access Token สำหรับ Thaiprompt OA'];
            }

            // 1. สร้าง/ดึงภาพ PNG ตามโหมด
            if ($editorMode === 'custom' && $customImagePath) {
                $pngData = Storage::disk('public')->get($customImagePath);
                $areas = $customAreas ?? $this->getDefaultAreas();
            } else {
                $pngData = $this->generateImage($config ?? $this->getDefaultEditorConfig());
                $areas = $this->getAreasFromConfig($config);
            }

            if (empty($pngData)) {
                return ['success' => false, 'error' => 'ไม่สามารถสร้างภาพ Rich Menu ได้'];
            }

            // 2. สร้าง Rich Menu structure บน LINE Platform
            $richMenuData = [
                'size' => ['width' => self::WIDTH, 'height' => self::HEIGHT],
                'selected' => true,
                'name' => 'ไทยพร้อม - เมนูหลัก',
                'chatBarText' => '📱 เมนูไทยพร้อม',
                'areas' => $areas,
            ];

            $richMenuId = $this->createRichMenu($richMenuData);
            if (! $richMenuId) {
                return ['success' => false, 'error' => 'สร้าง Rich Menu บน LINE ไม่สำเร็จ'];
            }

            // 3. อัปโหลดภาพ PNG
            $uploaded = $this->uploadRichMenuImage($richMenuId, $pngData);
            if (! $uploaded) {
                $this->deleteRichMenu($richMenuId);

                return ['success' => false, 'error' => 'อัปโหลดภาพ Rich Menu ไม่สำเร็จ'];
            }

            // 4. ตั้งเป็น default สำหรับทุก user
            $this->setDefaultRichMenu($richMenuId);

            // 5. บันทึก image ลง storage
            $imagePath = $this->saveImageToStorage($pngData);

            // 6. ยกเลิก Rich Menu เก่าใน DB
            LineRichMenu::where('name', 'thaiprompt-main')
                ->where('is_active', true)
                ->update(['is_active' => false, 'is_default' => false]);

            // 7. บันทึกลง DB
            $menu = LineRichMenu::create([
                'rich_menu_id' => $richMenuId,
                'name' => 'thaiprompt-main',
                'description' => 'Rich Menu สำหรับ Thaiprompt OA หลัก',
                'size' => 'full',
                'selected' => true,
                'chat_bar_text' => '📱 เมนูไทยพร้อม',
                'areas' => $areas,
                'editor_config' => $config ?? $this->getDefaultEditorConfig(),
                'editor_mode' => $editorMode,
                'image_path' => $imagePath,
                'is_default' => true,
                'is_active' => true,
                'created_by' => auth()->id(),
            ]);

            Log::info('ThaipromptRichMenu: Deploy สำเร็จ', [
                'rich_menu_id' => $richMenuId,
                'menu_id' => $menu->id,
            ]);

            return [
                'success' => true,
                'rich_menu_id' => $richMenuId,
                'menu' => $menu,
            ];

        } catch (\Throwable $e) {
            Log::error('ThaipromptRichMenu: Deploy ล้มเหลว', [
                'error' => $e->getMessage(),
                'trace' => substr($e->getTraceAsString(), 0, 500),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * คืน default editor config สำหรับ Rich Menu 6 ปุ่ม ไทยพร้อม
     */
    public function getDefaultEditorConfig(): array
    {
        $appUrl = config('app.url', 'https://main.thaiprompt.online');

        return [
            'theme' => [
                'bg_gradient_start' => '#0b1029',
                'bg_gradient_end' => '#2a1b5e',
                'grid_line_color' => '#3b3f6b',
                'branding_text' => '~~ ไทยพร้อม ~~',
                'branding_color' => '#60A5FA',
            ],
            'buttons' => [
                [
                    'label' => 'ตลาดไทยพร้อม',
                    'subtitle' => 'ช๊อปปิ้งของสด',
                    'icon' => 'shopping_cart',
                    'text_color' => '#22C55E',
                    'subtitle_color' => '#86EFAC',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'uri',
                    'action_data' => "{$appUrl}/taladsod",
                ],
                [
                    'label' => 'AI Bots',
                    'subtitle' => 'แชทบอท AI',
                    'icon' => 'robot',
                    'text_color' => '#A78BFA',
                    'subtitle_color' => '#C4B5FD',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'uri',
                    'action_data' => "{$appUrl}/ai-marketplace",
                ],
                [
                    'label' => 'สายงาน',
                    'subtitle' => 'สร้างรายได้',
                    'icon' => 'money',
                    'text_color' => '#FBBF24',
                    'subtitle_color' => '#FDE68A',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'uri',
                    'action_data' => "{$appUrl}/user/affiliates",
                ],
                [
                    'label' => 'ดูดวง',
                    'subtitle' => 'ดูดวงไทยพร้อม',
                    'icon' => 'crystal_ball',
                    'text_color' => '#F472B6',
                    'subtitle_color' => '#F9A8D4',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'uri',
                    'action_data' => "{$appUrl}/fortune",
                ],
                [
                    'label' => 'แดชบอร์ด',
                    'subtitle' => 'ข้อมูลของฉัน',
                    'icon' => 'chart',
                    'text_color' => '#38BDF8',
                    'subtitle_color' => '#7DD3FC',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'uri',
                    'action_data' => "{$appUrl}/user/dashboard",
                ],
                [
                    'label' => 'ช่วยเหลือ',
                    'subtitle' => 'วิธีใช้งาน',
                    'icon' => 'info',
                    'text_color' => '#94A3B8',
                    'subtitle_color' => '#CBD5E1',
                    'font_size' => 64,
                    'subtitle_size' => 28,
                    'action_type' => 'message',
                    'action_data' => 'ช่วยเหลือ',
                ],
            ],
        ];
    }

    /**
     * คืน areas สำหรับ Rich Menu 6 ปุ่ม (default)
     */
    public function getDefaultAreas(): array
    {
        $appUrl = config('app.url', 'https://main.thaiprompt.online');

        return [
            // Row 1
            ['bounds' => ['x' => 0, 'y' => 0, 'width' => self::COL_WIDTH, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'uri', 'label' => 'ตลาดไทยพร้อม', 'uri' => "{$appUrl}/taladsod"]],
            ['bounds' => ['x' => self::COL_WIDTH, 'y' => 0, 'width' => self::COL_WIDTH + 1, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'uri', 'label' => 'AI Bots', 'uri' => "{$appUrl}/ai-marketplace"]],
            ['bounds' => ['x' => self::COL_WIDTH * 2 + 1, 'y' => 0, 'width' => self::COL_WIDTH, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'uri', 'label' => 'สายงาน', 'uri' => "{$appUrl}/user/affiliates"]],
            // Row 2
            ['bounds' => ['x' => 0, 'y' => self::ROW_HEIGHT, 'width' => self::COL_WIDTH, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'uri', 'label' => 'ดูดวง', 'uri' => "{$appUrl}/fortune"]],
            ['bounds' => ['x' => self::COL_WIDTH, 'y' => self::ROW_HEIGHT, 'width' => self::COL_WIDTH + 1, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'uri', 'label' => 'แดชบอร์ด', 'uri' => "{$appUrl}/user/dashboard"]],
            ['bounds' => ['x' => self::COL_WIDTH * 2 + 1, 'y' => self::ROW_HEIGHT, 'width' => self::COL_WIDTH, 'height' => self::ROW_HEIGHT],
                'action' => ['type' => 'message', 'label' => 'ช่วยเหลือ', 'text' => 'ช่วยเหลือ']],
        ];
    }

    /**
     * สร้าง areas จาก editor config
     */
    protected function getAreasFromConfig(?array $config): array
    {
        if (! $config || empty($config['buttons'])) {
            return $this->getDefaultAreas();
        }

        $appUrl = config('app.url', 'https://main.thaiprompt.online');
        $areas = [];
        $colWidths = [self::COL_WIDTH, self::COL_WIDTH + 1, self::COL_WIDTH];

        foreach ($config['buttons'] as $i => $button) {
            $row = intdiv($i, 3);
            $col = $i % 3;
            $x = array_sum(array_slice($colWidths, 0, $col));

            $action = match ($button['action_type'] ?? 'message') {
                'uri' => ['type' => 'uri', 'label' => $button['label'], 'uri' => $button['action_data']],
                'postback' => ['type' => 'postback', 'label' => $button['label'], 'data' => $button['action_data']],
                default => ['type' => 'message', 'label' => $button['label'], 'text' => $button['action_data']],
            };

            $areas[] = [
                'bounds' => [
                    'x' => $x,
                    'y' => $row * self::ROW_HEIGHT,
                    'width' => $colWidths[$col],
                    'height' => self::ROW_HEIGHT,
                ],
                'action' => $action,
            ];
        }

        return $areas;
    }

    /**
     * สร้างภาพเมนู 2500x1686 (6 ปุ่ม 3x2)
     *
     * 🎨 (2026-12-19 เจ้าของขอให้สวยขึ้น) พื้นหลังไล่สีทแยง + แสงฟุ้ง · ปุ่มเป็นการ์ดกระจกมุมมน
     *    ไอคอนวงกลมสีประจำปุ่มวาดด้วยเวกเตอร์ · ชื่อปุ่มสีขาวมีเงา · คำอธิบายสีประจำปุ่ม
     *    ใช้ค่าตั้งเดิมของหน้าแก้เมนู: text_color = สีประจำปุ่ม · subtitle_color = สีคำอธิบาย
     *    วาดการ์ด/ไอคอนที่ 2 เท่าแล้วย่อ (ขอบเนียน) ทีละช่อง ไม่ใช้หน่วยความจำมาก
     */
    protected function generateImage(array $config): string
    {
        $img = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($img, true);

        $this->drawBackground($img, $config['theme'] ?? []);

        $fontPath = $this->getFontPath();
        $buttons = $config['buttons'] ?? [];
        $colWidths = [self::COL_WIDTH, self::COL_WIDTH + 1, self::COL_WIDTH];

        foreach (array_slice($buttons, 0, 6) as $i => $button) {
            $row = intdiv($i, 3);
            $col = $i % 3;
            $cellX = array_sum(array_slice($colWidths, 0, $col));
            $cellY = $row * self::ROW_HEIGHT;
            $cellW = $colWidths[$col];
            $cellH = self::ROW_HEIGHT;
            $accent = $this->safeHex($button['text_color'] ?? '#60A5FA', '#60A5FA');

            // การ์ด + ไอคอน (วาด 2 เท่าแล้วย่อลงภาพหลัก)
            $cell = $this->renderCell($cellW, $cellH, $accent, (string) ($button['icon'] ?? ''), $fontPath);
            imagecopyresampled($img, $cell, $cellX, $cellY, 0, 0, $cellW, $cellH, $cellW * 2, $cellH * 2);
            imagedestroy($cell);

            $centerX = $cellX + $cellW / 2;

            // ชื่อปุ่ม (ขาว มีเงา)
            $fontSize = (int) ($button['font_size'] ?? 64);
            $label = (string) ($button['label'] ?? '');
            $shadow = imagecolorallocatealpha($img, 0, 0, 0, 80);
            $this->drawCenteredText($img, $fontSize, $centerX + 3, $cellY + 575 + 4, $label, $shadow, $fontPath);
            $this->drawCenteredText($img, $fontSize, $centerX, $cellY + 575, $label, $this->allocateColor($img, '#FFFFFF'), $fontPath);

            // คำอธิบาย
            if (! empty($button['subtitle'])) {
                $subSize = (int) ($button['subtitle_size'] ?? 28);
                $subColor = $this->allocateColor($img, $this->safeHex($button['subtitle_color'] ?? '#CBD5E1', '#CBD5E1'));
                $this->drawCenteredText($img, $subSize + 4, $centerX, $cellY + 680, (string) $button['subtitle'], $subColor, $fontPath);
            }
        }

        // ข้อความแบรนด์ (ล่างกลาง ในช่องว่างใต้การ์ด)
        if (! empty($config['theme']['branding_text'])) {
            $brandColor = $this->allocateColor($img, $this->safeHex($config['theme']['branding_color'] ?? '#60A5FA', '#60A5FA'));
            $this->drawCenteredText($img, 16, self::WIDTH / 2, self::HEIGHT - 12, (string) $config['theme']['branding_text'], $brandColor, $fontPath);
        }

        ob_start();
        imagepng($img, null, 6);
        $pngData = ob_get_clean();
        imagedestroy($img);

        return $pngData;
    }

    /**
     * พื้นหลัง: ไล่สีทแยง + แสงฟุ้งสองจุด + จุดลายบาง ๆ
     */
    protected function drawBackground($img, array $theme): void
    {
        $a = $this->hexToRgb($this->safeHex($theme['bg_gradient_start'] ?? '#0f172a', '#0f172a'));
        $b = $this->hexToRgb($this->safeHex($theme['bg_gradient_end'] ?? '#1e3a5f', '#1e3a5f'));

        // ไล่สีทแยง (บนซ้าย → ล่างขวา) วาดทีละแถว แต่ละแถวไล่สีแนวนอนเป็นช่วง ๆ
        $steps = 50;
        $segW = (int) ceil(self::WIDTH / $steps);
        for ($y = 0; $y < self::HEIGHT; $y += 2) {
            for ($k = 0; $k < $steps; $k++) {
                $t = (($k * $segW) / self::WIDTH * 0.6) + ($y / self::HEIGHT * 0.4);
                $c = imagecolorallocate($img,
                    (int) ($a[0] + ($b[0] - $a[0]) * $t),
                    (int) ($a[1] + ($b[1] - $a[1]) * $t),
                    (int) ($a[2] + ($b[2] - $a[2]) * $t)
                );
                imagefilledrectangle($img, $k * $segW, $y, min(self::WIDTH - 1, ($k + 1) * $segW), $y + 1, $c);
            }
        }

        // แสงฟุ้ง (วงกลมโปร่งใสซ้อนกัน)
        foreach ([[380, 260, '#38BDF8'], [2150, 1450, '#C084FC'], [1250, 843, '#6366F1']] as [$cx, $cy, $hex]) {
            [$r, $g, $bl] = $this->hexToRgb($hex);
            for ($rad = 900; $rad > 0; $rad -= 30) {
                $alpha = (int) (127 - 6 * (1 - $rad / 900));
                imagefilledellipse($img, $cx, $cy, $rad * 2, $rad * 2, imagecolorallocatealpha($img, $r, $g, $bl, max(118, $alpha)));
            }
        }

        // จุดลายบาง ๆ
        $dot = imagecolorallocatealpha($img, 255, 255, 255, 116);
        for ($y = 30; $y < self::HEIGHT; $y += 60) {
            for ($x = 30; $x < self::WIDTH; $x += 60) {
                imagefilledellipse($img, $x, $y, 4, 4, $dot);
            }
        }
    }

    /**
     * การ์ดหนึ่งช่องที่ความละเอียด 2 เท่า (พื้นโปร่งใส) — กระจกมุมมน ขอบสีประจำปุ่ม ไอคอนวงกลม
     */
    protected function renderCell(int $w, int $h, string $accent, string $icon, string $fontPath)
    {
        $S = 2;
        $W = $w * $S;
        $H = $h * $S;
        $c = imagecreatetruecolor($W, $H);
        imagealphablending($c, false);
        imagesavealpha($c, true);
        imagefill($c, 0, 0, imagecolorallocatealpha($c, 0, 0, 0, 127));
        imagealphablending($c, true);

        [$ar, $ag, $ab] = $this->hexToRgb($accent);
        $m = 26 * $S;
        $rad = 64 * $S;

        // เงาการ์ด
        $this->roundedRect($c, $m + 8 * $S, $m + 14 * $S, $W - $m + 8 * $S, $H - $m + 14 * $S, $rad, imagecolorallocatealpha($c, 0, 0, 0, 95));
        // ขอบสีประจำปุ่ม (วาดใหญ่กว่าเล็กน้อย) แล้วพื้นกระจกทับ
        $this->roundedRect($c, $m, $m, $W - $m, $H - $m, $rad, imagecolorallocatealpha($c, $ar, $ag, $ab, 70));
        $this->roundedRect($c, $m + 4 * $S, $m + 4 * $S, $W - $m - 4 * $S, $H - $m - 4 * $S, $rad - 4 * $S, imagecolorallocatealpha($c, 18, 24, 52, 30));
        // วงกลมไอคอน: แสงฟุ้ง → วงไล่สี → ไฮไลต์
        $cx = (int) ($W / 2);
        $cy = 285 * $S;
        $r = 132 * $S;
        for ($g = 60 * $S; $g > 0; $g -= 6 * $S) {
            imagefilledellipse($c, $cx, $cy, ($r + $g) * 2, ($r + $g) * 2, imagecolorallocatealpha($c, $ar, $ag, $ab, 120));
        }
        for ($k = 0; $k < $r; $k += 2) {
            $t = $k / $r; // นอก → ใน: สีเข้ม → สว่าง
            $col = imagecolorallocate($c,
                (int) min(255, $ar * (0.65 + 0.45 * $t)),
                (int) min(255, $ag * (0.65 + 0.45 * $t)),
                (int) min(255, $ab * (0.65 + 0.45 * $t))
            );
            imagefilledellipse($c, $cx, $cy - (int) ($k * 0.25), ($r - $k) * 2, ($r - $k) * 2, $col);
        }
        imagefilledellipse($c, $cx - (int) ($r * 0.3), $cy - (int) ($r * 0.55), (int) ($r * 0.6), (int) ($r * 0.22), imagecolorallocatealpha($c, 255, 255, 255, 100));

        $this->drawIcon($c, $icon, $cx, $cy, (int) ($r * 0.58), $accent, $fontPath);

        return $c;
    }

    /**
     * ไอคอนเวกเตอร์สีขาวกลางวงกลม (ไม่ใช้ฟอนต์อีโมจิ — เซิร์ฟเวอร์ไม่มี)
     */
    protected function drawIcon($c, string $icon, int $cx, int $cy, int $s, string $accent, string $fontPath): void
    {
        $white = imagecolorallocate($c, 255, 255, 255);
        [$ar, $ag, $ab] = $this->hexToRgb($accent);
        $dark = imagecolorallocate($c, (int) ($ar * 0.55), (int) ($ag * 0.55), (int) ($ab * 0.55));
        $u = $s / 10; // หน่วยย่อย

        switch ($icon) {
            case 'shopping_cart': // ตะกร้า
                imagefilledpolygon($c, [
                    (int) ($cx - 9 * $u), (int) ($cy - 1 * $u),
                    (int) ($cx + 9 * $u), (int) ($cy - 1 * $u),
                    (int) ($cx + 6.5 * $u), (int) ($cy + 8 * $u),
                    (int) ($cx - 6.5 * $u), (int) ($cy + 8 * $u),
                ], $white);
                // หูหิ้ว (ซ้อนหลายเส้นให้หนา)
                for ($t = 0; $t < (int) (1.6 * $u); $t++) {
                    imagearc($c, $cx, (int) ($cy - 1 * $u), (int) (11 * $u) + $t, (int) (13 * $u) + $t, 180, 360, $white);
                }
                for ($k = -1; $k <= 1; $k++) {
                    imagefilledrectangle($c, (int) ($cx + $k * 3.5 * $u - 0.6 * $u), (int) ($cy + 1.5 * $u), (int) ($cx + $k * 3.5 * $u + 0.6 * $u), (int) ($cy + 6 * $u), $dark);
                }
                break;

            case 'robot':
                $this->roundedRect($c, (int) ($cx - 8 * $u), (int) ($cy - 5 * $u), (int) ($cx + 8 * $u), (int) ($cy + 7 * $u), (int) (3 * $u), $white);
                imagefilledellipse($c, (int) ($cx - 3.5 * $u), (int) ($cy + 0.5 * $u), (int) (3.6 * $u), (int) (3.6 * $u), $dark);
                imagefilledellipse($c, (int) ($cx + 3.5 * $u), (int) ($cy + 0.5 * $u), (int) (3.6 * $u), (int) (3.6 * $u), $dark);
                imagefilledrectangle($c, (int) ($cx - 3 * $u), (int) ($cy + 4 * $u), (int) ($cx + 3 * $u), (int) ($cy + 5 * $u), $dark);
                imagefilledrectangle($c, (int) ($cx - 0.6 * $u), (int) ($cy - 9 * $u), (int) ($cx + 0.6 * $u), (int) ($cy - 5 * $u), $white);
                imagefilledellipse($c, $cx, (int) ($cy - 9.5 * $u), (int) (2.8 * $u), (int) (2.8 * $u), $white);
                imagefilledrectangle($c, (int) ($cx - 10 * $u), (int) ($cy - 1 * $u), (int) ($cx - 8 * $u), (int) ($cy + 3 * $u), $white);
                imagefilledrectangle($c, (int) ($cx + 8 * $u), (int) ($cy - 1 * $u), (int) ($cx + 10 * $u), (int) ($cy + 3 * $u), $white);
                break;

            case 'money': // เหรียญ ฿ ซ้อน
                imagefilledellipse($c, (int) ($cx + 3 * $u), (int) ($cy + 2.5 * $u), (int) (14 * $u), (int) (14 * $u), imagecolorallocatealpha($c, 255, 255, 255, 60));
                imagefilledellipse($c, (int) ($cx - 1.5 * $u), (int) ($cy - 1.5 * $u), (int) (15 * $u), (int) (15 * $u), $white);
                imageellipse($c, (int) ($cx - 1.5 * $u), (int) ($cy - 1.5 * $u), (int) (11.5 * $u), (int) (11.5 * $u), $dark);
                $this->drawCenteredText($c, (int) (7 * $u), $cx - 1.5 * $u, $cy - 1.5 * $u, '฿', $dark, $fontPath);
                break;

            case 'crystal_ball':
                imagefilledpolygon($c, [
                    (int) ($cx - 6 * $u), (int) ($cy + 9 * $u),
                    (int) ($cx + 6 * $u), (int) ($cy + 9 * $u),
                    (int) ($cx + 4 * $u), (int) ($cy + 5 * $u),
                    (int) ($cx - 4 * $u), (int) ($cy + 5 * $u),
                ], $white);
                imagefilledellipse($c, $cx, (int) ($cy - 1.5 * $u), (int) (15 * $u), (int) (15 * $u), $white);
                $this->drawStar($c, (int) ($cx + 1 * $u), (int) ($cy - 1 * $u), (int) (4 * $u), $dark);
                $this->drawStar($c, (int) ($cx - 3.5 * $u), (int) ($cy - 4.5 * $u), (int) (1.8 * $u), $dark);
                break;

            case 'chart': // แท่งกราฟขึ้น
                foreach ([[-7, 2], [-2, -2], [3, -6]] as [$x, $top]) {
                    $this->roundedRect($c, (int) ($cx + $x * $u), (int) ($cy + $top * $u), (int) ($cx + ($x + 4) * $u), (int) ($cy + 7 * $u), (int) (1 * $u), $white);
                }
                imagefilledrectangle($c, (int) ($cx - 9 * $u), (int) ($cy + 7.5 * $u), (int) ($cx + 9 * $u), (int) ($cy + 8.7 * $u), $white);
                break;

            case 'info':
            default: // ? ในวงกลม
                imagefilledellipse($c, $cx, $cy, (int) (17 * $u), (int) (17 * $u), $white);
                $this->drawCenteredText($c, (int) (8.5 * $u), $cx, $cy, '?', $dark, $fontPath);
                break;
        }
    }

    /**
     * ดาวสี่แฉก (ประกาย)
     */
    protected function drawStar($c, int $cx, int $cy, int $r, int $color): void
    {
        $q = (int) ($r * 0.3);
        imagefilledpolygon($c, [$cx, $cy - $r, $cx + $q, $cy - $q, $cx + $r, $cy, $cx + $q, $cy + $q, $cx, $cy + $r, $cx - $q, $cy + $q, $cx - $r, $cy, $cx - $q, $cy - $q], $color);
    }

    /**
     * สี่เหลี่ยมมุมมนแบบทึบ
     */
    protected function roundedRect($img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = max(0, min($r, (int) (($x2 - $x1) / 2), (int) (($y2 - $y1) / 2)));
        // วาดไม่ให้ซ้อนทับกันเอง (สีโปร่งใสจะเข้มขึ้นตรงที่ซ้อน)
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r, $color);
        imagefilledrectangle($img, $x2 - $r + 1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledarc($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $color, IMG_ARC_PIE);
        imagefilledarc($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $color, IMG_ARC_PIE);
        imagefilledarc($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $color, IMG_ARC_PIE);
        imagefilledarc($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $color, IMG_ARC_PIE);
    }

    /**
     * สี hex ที่ถูกต้อง (#RRGGBB) ไม่งั้นใช้ค่าสำรอง — กันค่าตั้งเพี้ยนจากหน้าแก้เมนูทำให้วาดล้ม
     */
    protected function safeHex(mixed $hex, string $fallback): string
    {
        return is_string($hex) && preg_match('/^#?[0-9a-fA-F]{6}$/', $hex) ? '#'.ltrim($hex, '#') : $fallback;
    }

    /**
     * บันทึกภาพลง storage
     */
    protected function saveImageToStorage(string $pngData): string
    {
        $filename = 'rich-menus/thaiprompt-main-'.now()->format('Ymd-His').'.png';
        Storage::disk('public')->put($filename, $pngData);

        return $filename;
    }

    /**
     * ดึง font path สำหรับ GD
     */
    protected function getFontPath(): string
    {
        $candidates = [
            resource_path('fonts/Kanit-SemiBold.ttf'),
            resource_path('fonts/Kanit-Bold.ttf'),
            resource_path('fonts/NotoSansThai-SemiBold.ttf'),
            // 🐛 (2026-12-19) ฟอนต์ที่อยู่ใน repo จริงมีแค่ NotoSansThai-Bold — เดิมไม่อยู่ในรายการ
            //    เลยตกไปใช้ DejaVuSans ที่ไม่มีตัวไทย → ปุ่มภาษาไทยบนเมนู LINE เป็นกล่องสี่เหลี่ยม
            resource_path('fonts/NotoSansThai-Bold.ttf'),
            public_path('fonts/Kanit-SemiBold.ttf'),
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        // Fallback: ใช้ font ระบบ
        return '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    }

    /**
     * วาดข้อความตรงกลาง
     */
    protected function drawCenteredText($img, int $size, float $centerX, float $centerY, string $text, $color, string $fontPath): void
    {
        if (empty($text)) {
            return;
        }

        $bbox = imagettfbbox($size, 0, $fontPath, $text);
        if ($bbox === false) {
            return;
        }

        $textWidth = abs($bbox[2] - $bbox[0]);
        $textHeight = abs($bbox[7] - $bbox[1]);
        $x = $centerX - $textWidth / 2;
        $y = $centerY + $textHeight / 2;

        imagettftext($img, $size, 0, (int) $x, (int) $y, $color, $fontPath, $text);
    }

    /**
     * แปลง hex color เป็น RGB array
     */
    protected function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /**
     * สร้าง GD color จาก hex
     */
    protected function allocateColor($img, string $hex, int $alpha = 0): int
    {
        [$r, $g, $b] = $this->hexToRgb($hex);

        if ($alpha > 0) {
            return imagecolorallocatealpha($img, $r, $g, $b, $alpha);
        }

        return imagecolorallocate($img, $r, $g, $b);
    }

    // ===== LINE API Methods =====

    /**
     * สร้าง Rich Menu บน LINE Platform
     */
    public function createRichMenu(array $data): ?string
    {
        try {
            $response = Http::withToken($this->channelAccessToken)
                ->timeout(10)
                ->connectTimeout(5)
                ->post(self::LINE_API.'/richmenu', $data);

            if ($response->successful()) {
                return $response->json('richMenuId');
            }

            Log::error('ThaipromptRichMenu: สร้าง Rich Menu ไม่สำเร็จ', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        } catch (\Throwable $e) {
            Log::error('ThaipromptRichMenu: Exception สร้าง Rich Menu', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * อัปโหลดภาพ Rich Menu
     */
    public function uploadRichMenuImage(string $richMenuId, string $pngBinary): bool
    {
        try {
            $response = Http::withToken($this->channelAccessToken)
                ->withHeaders(['Content-Type' => 'image/png'])
                ->timeout(30)
                ->connectTimeout(10)
                ->withBody($pngBinary, 'image/png')
                ->post("https://api-data.line.me/v2/bot/richmenu/{$richMenuId}/content");

            if ($response->successful()) {
                return true;
            }

            Log::error('ThaipromptRichMenu: อัปโหลดภาพไม่สำเร็จ', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('ThaipromptRichMenu: Exception อัปโหลดภาพ', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ตั้ง Rich Menu เป็น default
     */
    public function setDefaultRichMenu(string $richMenuId): bool
    {
        try {
            $response = Http::withToken($this->channelAccessToken)
                ->timeout(10)
                ->connectTimeout(5)
                ->post(self::LINE_API."/user/all/richmenu/{$richMenuId}");

            return $response->successful();
        } catch (\Throwable $e) {
            Log::error('ThaipromptRichMenu: Exception ตั้ง default', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ลบ Rich Menu จาก LINE Platform
     */
    public function deleteRichMenu(string $richMenuId): bool
    {
        try {
            $response = Http::withToken($this->channelAccessToken)
                ->timeout(10)
                ->delete(self::LINE_API."/richmenu/{$richMenuId}");

            return $response->successful();
        } catch (\Throwable $e) {
            Log::error('ThaipromptRichMenu: Exception ลบ Rich Menu', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
