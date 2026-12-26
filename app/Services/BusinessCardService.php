<?php

namespace App\Services;

use App\Models\MemberBusinessCard;
use App\Models\MlmMember;
use App\Models\User;
use App\Support\AccountEmail;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * บัตรแนะนำตัวอิเล็กทรอนิกส์ของสมาชิก
 *
 * กติกาความเป็นส่วนตัว: ทุกอย่างที่ออกไปนอกหน้าแก้ไขของเจ้าของบัตร ต้องมาจาก publicPayload() เท่านั้น
 * ช่องที่ปิดจะไม่มีคีย์อยู่ในข้อมูลเลย จึงไม่หลุดไปใน HTML, JSON, รูป หรือ PDF
 * QR ใช้ลิงก์ต่อสายงานตัวจริงของระบบ (ReferralShareService::linkFor) ซึ่งมีรหัสผู้แนะนำอยู่ในลิงก์เสมอ
 */
class BusinessCardService
{
    /** ช่องที่เปิด/ปิดได้ => ค่าเริ่มต้น (เบอร์โทรและอีเมลปิดไว้ก่อน — เจ้าของสั่ง 2026-12-22) */
    public const FIELDS = [
        'photo' => true,
        'title' => true,
        'phone' => false,
        'line' => true,
        'email' => false,
        'code' => true,
        'province' => false,
    ];

    public const PREVIEW_WIDTH = 1200;

    public const PREVIEW_HEIGHT = 720;

    /** รูปโปรไฟล์จากภายนอกที่ยอมดึงมาวาดบนบัตร (รูปจาก LINE / Google / Facebook ตอนล็อกอิน) */
    private const PHOTO_HOSTS = ['line-scdn.net', 'googleusercontent.com', 'fbcdn.net', 'fbsbx.com'];

    private const PHOTO_MAX_BYTES = 10 * 1024 * 1024;

    private const PHOTO_MAX_PIXELS = 40_000_000;

    private const DIR = 'business-cards';

    /** ข้อความเพิ่มเติมที่ลากวางเองได้ */
    public const MAX_TEXTS = 5;

    public const MAX_TEXT_LENGTH = 80;

    private const TEXT_COLORS = ['name', 'accent', 'sub'];

    public function __construct(private readonly ReferralShareService $referral) {}

    /**
     * แบบบัตรทั้งหมดพร้อมที่อยู่ไฟล์พื้นหลัง สำหรับส่งให้ตัววาดในเบราว์เซอร์
     *
     * @return array<string, array<string, mixed>>
     */
    public function designs(): array
    {
        $designs = [];
        foreach (config('business_cards.designs', []) as $id => $design) {
            $designs[$id] = ['id' => $id] + $design + [
                'art' => [
                    'front' => $this->artUrl("{$id}-front.webp"),
                    'back' => $this->artUrl("{$id}-back.webp"),
                ],
            ];
        }

        return $designs;
    }

    /**
     * โลโก้ Thai Promptสำหรับพื้นสว่างและพื้นเข้ม
     *
     * @return array{light: string, dark: string}
     */
    public function logos(): array
    {
        return [
            'light' => asset('images/brand/thaiprompt-logo-light.png'),
            'dark' => asset('images/brand/thaiprompt-logo-dark.png'),
        ];
    }

    /**
     * ลิงก์ฟอนต์ของแบบบัตร (โหลดเฉพาะตระกูลที่ใช้)
     *
     * @param  array<string, array<string, mixed>>  $designs
     */
    public function fontsUrl(array $designs): string
    {
        $families = collect($designs)->flatMap(fn ($d) => [$d['fonts']['head'], $d['fonts']['body']])->unique()->sort()
            ->map(fn ($f) => 'family='.str_replace(' ', '+', $f).':wght@400;500;600');

        return 'https://fonts.googleapis.com/css2?'.$families->implode('&').'&display=swap';
    }

    private function artUrl(string $file): string
    {
        $path = public_path('images/business-cards/'.$file);

        return asset('images/business-cards/'.$file).'?v='.(is_file($path) ? filemtime($path) : 1);
    }

    /**
     * สมาชิกสายงานของ user ที่ยังใช้รหัสชวนได้ (ถูกระงับหรือไม่ได้อยู่ในสายงาน = null)
     */
    public function memberFor(?User $user): ?MlmMember
    {
        if (! $user || $user->blocked_at) {
            return null;
        }

        $member = MlmMember::where('user_id', $user->id)->first();

        return $member && $member->member_code && $member->canSponsorNewMembers() ? $member : null;
    }

    /**
     * บัตรของ user — ยังไม่เคยบันทึกจะได้ค่าเริ่มต้น (ยังไม่เขียนฐานข้อมูล ยังไม่มีลิงก์แชร์)
     */
    public function cardFor(User $user): MemberBusinessCard
    {
        $card = MemberBusinessCard::where('user_id', $user->id)->first();
        if ($card) {
            return $card;
        }

        $card = new MemberBusinessCard([
            'design' => config('business_cards.default'),
            'visible' => self::FIELDS,
            'is_shared' => false,
        ]);
        $card->user_id = $user->id;

        return $card;
    }

    /**
     * สวิตช์เปิด/ปิดครบทุกช่อง — คีย์ที่ไม่รู้จักถูกตัดทิ้ง คีย์ที่ขาดใช้ค่าเริ่มต้น
     *
     * @return array<string, bool>
     */
    public function visibility(mixed $visible): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $default) {
            $out[$key] = is_array($visible) && array_key_exists($key, $visible) ? (bool) $visible[$key] : $default;
        }

        return $out;
    }

    /**
     * จัดค่าการลากวางให้อยู่ในขอบเขตเสมอ (หน่วยมิลลิเมตร) — ไม่เชื่อตัวเลขที่เบราว์เซอร์ส่งมา
     *
     *   place  ตำแหน่ง/ขนาดกรอบรูป แยกตามแบบบัตร เพราะแต่ละแบบวางรูปคนละที่
     *   crop   ซูมและเลื่อนรูปภายในกรอบ ใช้ร่วมกันทุกแบบ
     *   texts  ข้อความเพิ่มเติม ทั้งหน้าและหลังบัตร
     *
     * @return array{place: array<string, array<string, float>>, crop: array<string, float>, texts: list<array<string, mixed>>}
     */
    public function layout(mixed $layout): array
    {
        $layout = is_array($layout) ? $layout : [];
        $num = static function (mixed $source, string $key, float $min, float $max, float $default): float {
            $value = is_array($source) ? ($source[$key] ?? null) : null;

            return is_numeric($value) && is_finite((float) $value) ? round(min($max, max($min, (float) $value)), 3) : $default;
        };

        $place = [];
        foreach (array_keys(config('business_cards.designs', [])) as $id) {
            $p = is_array($layout['place'] ?? null) ? ($layout['place'][$id] ?? null) : null;
            if (is_array($p) && isset($p['x'], $p['y'])) {
                $place[$id] = ['x' => $num($p, 'x', -40, 90, 0), 'y' => $num($p, 'y', -40, 54, 0), 's' => $num($p, 's', 0.4, 2, 1)];
            }
        }

        $texts = [];
        foreach (array_slice(is_array($layout['texts'] ?? null) ? array_values($layout['texts']) : [], 0, self::MAX_TEXTS) as $t) {
            $text = is_array($t) && is_string($t['t'] ?? null) ? self::cleanText($t['t']) : '';
            if ($text === '') {
                continue;
            }
            $texts[] = [
                't' => $text,
                'x' => $num($t, 'x', 0, 90, 10),
                'y' => $num($t, 'y', 0, 54, 10),
                'size' => $num($t, 'size', 1.8, 9, 3),
                'color' => in_array($t['color'] ?? null, self::TEXT_COLORS, true) ? $t['color'] : 'name',
                'bold' => (bool) ($t['bold'] ?? false),
                'side' => ($t['side'] ?? null) === 'back' ? 'back' : 'front',
            ];
        }

        return [
            'place' => $place,
            'crop' => [
                'z' => $num($layout['crop'] ?? null, 'z', 1, 4, 1),
                'x' => $num($layout['crop'] ?? null, 'x', 0, 1, 0.5),
                'y' => $num($layout['crop'] ?? null, 'y', 0, 1, 0.25),
            ],
            'texts' => $texts,
        ];
    }

    /** ตัดอักขระควบคุมทิ้ง เหลือได้ไม่เกิน 3 บรรทัด */
    private static function cleanText(string $text): string
    {
        $text = preg_replace('/[^\P{C}\n\x{200B}-\x{200D}]/u', '', str_replace(["\r\n", "\r"], "\n", $text)) ?? '';
        $lines = array_slice(array_filter(array_map('trim', explode("\n", $text)), 'strlen'), 0, 3);

        return mb_substr(implode("\n", $lines), 0, self::MAX_TEXT_LENGTH);
    }

    /**
     * ค่าของทุกช่อง (ใช้ในหน้าแก้ไขของเจ้าของบัตรเท่านั้น) — ช่องที่ยังไม่มีข้อมูลเป็น null
     *
     * @return array<string, string|null>
     */
    public function values(User $user, MemberBusinessCard $card, MlmMember $member): array
    {
        return [
            'title' => $card->title ?: $this->defaultTitle($member),
            'phone' => $this->formatPhone($user->phone),
            'line' => $card->line_id ?: null,
            'email' => AccountEmail::isDeliverable($user->email) ? trim($user->email) : null,
            'code' => $member->member_code,
            'province' => filled($user->state) ? trim((string) $user->state) : null,
        ];
    }

    public function defaultTitle(MlmMember $member): string
    {
        return $member->isBusiness() ? 'นักธุรกิจ Thai Prompt' : 'สมาชิก Thai Prompt';
    }

    /**
     * ข้อมูลที่ออกสู่สาธารณะได้ — มีเฉพาะช่องที่เปิดและมีค่า
     *
     * @return array<string, mixed>
     */
    public function publicPayload(MemberBusinessCard $card, User $user, MlmMember $member, string $photoRoute): array
    {
        $visible = $this->visibility($card->visible);
        $payload = ['name' => trim((string) $user->name)];

        foreach ($this->values($user, $card, $member) as $key => $value) {
            if ($visible[$key] && filled($value)) {
                $payload[$key] = $value;
            }
        }
        $layout = $this->layout($card->layout);
        $payload['layout'] = ['texts' => $layout['texts']];
        if ($visible['photo'] && ($signature = $this->photoSignature($user, $card))) {
            $payload['photo'] = $photoRoute.'?v='.substr($signature, 0, 12);
            $payload['layout'] += ['place' => $layout['place'][$card->design] ?? null, 'crop' => $layout['crop']];
        }

        $payload['url'] = $this->inviteUrl($member);
        $payload['qr'] = $this->qrMatrix($payload['url']);

        return $payload;
    }

    /**
     * ลิงก์ต่อสายงานตัวเดียวกับหน้า "ลิงก์แนะนำ" (หน้าสมัครอ่าน ?ref= เป็น member_code)
     */
    public function inviteUrl(MlmMember $member): string
    {
        return (string) $this->referral->linkFor($member->member_code);
    }

    /**
     * ตาราง QR เป็นแถวของ 0/1 ให้เบราว์เซอร์วาดเองคมทุกความละเอียด (ไม่ส่งลิงก์ไปเว็บภายนอก)
     *
     * @return list<string>
     */
    public function qrMatrix(string $text): array
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
        $rows = [];
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = '';
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row .= $matrix->get($x, $y) === 1 ? '1' : '0';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * ลายนิ้วมือของหน้าตาบัตรที่เผยแพร่อยู่ — เปลี่ยนแบบ ปิดช่อง หรือแก้เบอร์ในโปรไฟล์ ค่านี้เปลี่ยนตามทันที
     * ใช้กันรูปพรีวิวเก่าที่ยังมีข้อมูลซึ่งปิดไปแล้ว
     */
    public function contentHash(MemberBusinessCard $card, User $user, MlmMember $member): string
    {
        $payload = $this->publicPayload($card, $user, $member, '');
        unset($payload['qr']);

        return hash('sha256', json_encode([$card->design, $payload], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * ข้อความบนบัตรห้ามอ้างหรือสัญญารายได้ (ยังไม่ได้จดทะเบียนขายตรงกับ สคบ.)
     */
    public static function claimsIncome(string $text): bool
    {
        $plain = preg_replace('/[\s\p{Cf}._\-]+/u', '', mb_strtolower($text)) ?? '';

        return (bool) preg_match('/รายได้|การันตี|ผลตอบแทน|กำไร|ปันผล|รวยเร็ว|รวยไว|เงินล้าน|passiveincome|income|(?<!l)earn|\d[\d,]*(บาท|฿|ล้าน|แสน|หมื่น|พัน|k(?![a-z])|%)|฿\d|(ต่อ|\/)(เดือน|วัน|ปี)/iu', $plain);
    }

    private function formatPhone(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $phone);
        if (preg_match('/^66(\d{9})$/', $digits, $m)) {
            $digits = '0'.$m[1];
        }

        return match (true) {
            $phone === '' => null,
            (bool) preg_match('/^0\d{9}$/', $digits) => substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6),
            default => mb_substr($phone, 0, 20),
        };
    }

    /* ── รูปสมาชิก ─────────────────────────────────────────── */

    /**
     * แหล่งรูปโปรไฟล์ (ลำดับเดียวกับ User::profile_picture_url) — ไฟล์ในเครื่องหรือ URL ที่อนุญาต
     *
     * @return array{file?: string, url?: string}|null
     */
    private function photoSource(User $user): ?array
    {
        $path = (string) $user->profile_picture;

        if ($path !== '' && preg_match('#^https?://#i', $path)) {
            return $this->remotePhoto($user->line_picture_url ?: $path);
        }

        if ($path !== '') {
            foreach ([$path, 'storage/'.$path] as $candidate) {
                $real = realpath(public_path($candidate));
                if ($real && is_file($real) && $this->insidePublicFiles($real)) {
                    return ['file' => $real];
                }
            }
        }

        return $user->line_picture_url ? $this->remotePhoto((string) $user->line_picture_url) : null;
    }

    private function insidePublicFiles(string $real): bool
    {
        foreach ([public_path(), storage_path('app/public')] as $root) {
            $root = realpath($root);
            if ($root && str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{url: string}|null */
    private function remotePhoto(string $url): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }
        foreach (self::PHOTO_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return ['url' => $url];
            }
        }

        return null;
    }

    /**
     * ลายนิ้วมือของรูปปัจจุบัน (null = ไม่มีรูปที่ใช้ได้)
     */
    public function photoSignature(User $user, ?MemberBusinessCard $card = null): ?string
    {
        if ($upload = $this->uploadedPhoto($card)) {
            return hash('sha256', 'upload|'.$upload);
        }
        $source = $this->photoSource($user);

        return $source ? hash('sha256', $source['url'] ?? $source['file'].'|'.filemtime($source['file'])) : null;
    }

    /**
     * รูปสมาชิกเป็น JPEG ย่อแล้ว — เข้ารหัสใหม่เสมอ ข้อมูลแฝงในไฟล์เดิม (พิกัด GPS, รุ่นมือถือ) จึงไม่ติดไป
     */
    public function photoJpeg(User $user, ?MemberBusinessCard $card = null): ?string
    {
        if ($upload = $this->uploadedPhoto($card)) {
            return Storage::disk('local')->get($upload);
        }
        $source = $this->photoSource($user);
        $signature = $source ? $this->photoSignature($user) : null;
        if (! $signature) {
            return null;
        }

        return $this->cachedJpeg(
            self::DIR.'/photos/'.$user->id,
            $signature,
            fn () => isset($source['url']) ? $this->download($source['url']) : (string) @file_get_contents($source['file']),
            $source['file'] ?? null,
        );
    }

    /**
     * รูปที่ย่อและเข้ารหัสใหม่แล้ว เก็บสำเนาไว้ใช้ซ้ำ (โฟลเดอร์ละหนึ่งรูป) — บัตรสมาชิก/ไรเดอร์ใช้ด้วย
     *
     * @param  callable(): string  $read  อ่านไฟล์ต้นฉบับ เรียกเฉพาะตอนยังไม่มีสำเนา
     */
    public function cachedJpeg(string $directory, string $signature, callable $read, ?string $exifFile = null): ?string
    {
        $disk = Storage::disk('local');
        $path = $directory.'/'.substr($signature, 0, 24).'.jpg';
        if ($disk->exists($path)) {
            return $disk->get($path);
        }

        // ดึงหรืออ่านรูปไม่ได้ → พัก 10 นาทีก่อนลองใหม่ ไม่ให้ทุกครั้งที่เปิดบัตรต้องรอเว็บปลายทาง
        $failKey = 'business-card-photo-fail:'.$signature;
        if (Cache::has($failKey)) {
            return null;
        }

        $jpeg = $this->toJpeg($read(), 1200, 1200, $exifFile);
        if ($jpeg === null) {
            Cache::put($failKey, 1, now()->addMinutes(10));

            return null;
        }

        $disk->deleteDirectory($directory); // รูปเปลี่ยน → ทิ้งสำเนาของรูปเก่า
        $disk->put($path, $jpeg);

        return $jpeg;
    }

    private function download(string $url): string
    {
        try {
            $response = Http::timeout(6)->withOptions(['allow_redirects' => false])->get($url);

            return $response->successful() ? $response->body() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * แปลงรูปเป็น JPEG ย่อให้พอดีกรอบ · อ่านไม่ได้หรือใหญ่เกิน = null
     */
    private function toJpeg(string $bytes, int $maxW, int $maxH, ?string $exifFile = null): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::PHOTO_MAX_BYTES || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::PHOTO_MAX_PIXELS) {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        if (! $im) {
            return null;
        }

        // รูปถ่ายจากมือถือเก็บทิศทางไว้ใน EXIF — ต้องหมุนให้ตรง เพราะการเข้ารหัสใหม่จะทิ้งค่านี้
        $angle = 0;
        if ($exifFile && $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($exifFile) ?: [])['Orientation'] ?? 1)] ?? 0;
        }
        if (abs($angle) === 90) {
            [$maxW, $maxH] = [$maxH, $maxW]; // กรอบเป็นของรูปหลังหมุน
        }

        $w = imagesx($im);
        $h = imagesy($im);
        $scale = min(1, $maxW / $w, $maxH / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        unset($im);

        // 🐛 (2026-12-25) หมุนหลังย่อ — เดิมหมุนรูปเต็ม รูป 40 ล้านพิกเซลใช้แรมสองเท่า (320 MB) แล้วล่ม
        if ($angle && ($rotated = imagerotate($out, $angle, 0))) {
            $out = $rotated;
        }

        ob_start();
        imagejpeg($out, null, 90);
        $jpeg = (string) ob_get_clean();

        return $jpeg !== '' ? $jpeg : null;
    }

    private function uploadedPhoto(?MemberBusinessCard $card): ?string
    {
        return $card?->photo_path && Storage::disk('local')->exists($card->photo_path) ? $card->photo_path : null;
    }

    /**
     * ใช้รูปใหม่เฉพาะบัตรใบนี้ (รูปโปรไฟล์ไม่เปลี่ยน) — เข้ารหัสใหม่ก่อนเก็บ อ่านไม่ได้ = false
     */
    public function storeUpload(MemberBusinessCard $card, string $file): bool
    {
        $jpeg = $this->toJpeg((string) @file_get_contents($file), 1600, 1600, $file);
        if ($jpeg === null) {
            return false;
        }

        $old = $card->photo_path;
        $path = self::DIR.'/uploads/'.$card->user_id.'-'.Str::lower(Str::random(16)).'.jpg';
        Storage::disk('local')->put($path, $jpeg);
        $card->forceFill(['photo_path' => $path])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return true;
    }

    /** กลับไปใช้รูปโปรไฟล์ */
    public function removeUpload(MemberBusinessCard $card): void
    {
        $old = $card->photo_path;
        $card->forceFill(['photo_path' => null])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    /* ── รูปพรีวิวของลิงก์แชร์ (LINE / Facebook) ─────────────── */

    private function previewPath(MemberBusinessCard $card): string
    {
        return self::DIR.'/previews/'.$card->id.'.jpg';
    }

    /**
     * เก็บรูปพรีวิวที่เบราว์เซอร์ของเจ้าของบัตรวาดส่งมา (เซิร์ฟเวอร์วาดสระไทยซ้อนเองไม่ได้)
     * ขนาดต้องตรงเป๊ะ และเข้ารหัสใหม่ก่อนเก็บเสมอ
     */
    public function storePreview(MemberBusinessCard $card, string $hash, string $bytes): bool
    {
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] !== self::PREVIEW_WIDTH || $size[1] !== self::PREVIEW_HEIGHT) {
            return false;
        }
        $jpeg = $this->toJpeg($bytes, self::PREVIEW_WIDTH, self::PREVIEW_HEIGHT);
        if ($jpeg === null) {
            return false;
        }

        Storage::disk('local')->put($this->previewPath($card), $jpeg);
        $card->forceFill(['preview_hash' => $hash])->save();

        return true;
    }

    public function previewJpeg(MemberBusinessCard $card): ?string
    {
        $disk = Storage::disk('local');

        return $disk->exists($this->previewPath($card)) ? $disk->get($this->previewPath($card)) : null;
    }

    public function deletePreview(MemberBusinessCard $card): void
    {
        Storage::disk('local')->delete($this->previewPath($card));
        $card->preview_hash = null;
    }

    /**
     * ลบบัตรและไฟล์ทั้งหมดของ user (ใช้ตอนลบบัญชี)
     */
    public function purge(int $userId): void
    {
        $card = MemberBusinessCard::where('user_id', $userId)->first();
        if ($card) {
            Storage::disk('local')->delete(array_filter([$this->previewPath($card), $card->photo_path]));
            $card->delete();
        }
        Storage::disk('local')->deleteDirectory(self::DIR.'/photos/'.$userId);
    }
}
