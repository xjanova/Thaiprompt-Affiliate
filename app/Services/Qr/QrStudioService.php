<?php

namespace App\Services\Qr;

use App\Models\QrBarcode;
use App\Models\QrBarcodeScan;
use App\Models\User;
use App\Support\PendingReferral;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Jenssegers\Agent\Agent;

/**
 * คลัง QR ของสมาชิก + ลิงก์ติดตาม /q/{รหัส}
 *
 * ภาพ QR วาดในเบราว์เซอร์ทั้งหมด (public/theme-nova/member/qr-art.js) ที่นี่เก็บแค่เนื้อหาและค่าการแต่ง
 */
class QrStudioService
{
    public function __construct(private readonly QrSourceService $sources) {}

    /**
     * สร้าง QR ใหม่ในคลัง
     *
     * @param  array<string, mixed>  $data  ค่าที่ผ่าน validate แล้ว
     */
    public function create(User $user, array $data): QrBarcode
    {
        if (QrBarcode::where('user_id', $user->id)->count() >= (int) config('qr_studio.max_saved')) {
            throw ValidationException::withMessages(['content' => 'คลังเต็มแล้ว ลบ QR ที่ไม่ใช้ออกก่อนนะคะ']);
        }

        $code = new QrBarcode(['is_public' => false]);
        $code->user_id = $user->id;
        $code->type = $data['type'];
        $this->applyContent($code, $user, $data);
        $this->applyDetails($code, $user, $data);
        $code->save();

        return $code;
    }

    /**
     * แก้ QR ในคลัง — ชนิดและ "ลิงก์ติดตามหรือไม่" เปลี่ยนไม่ได้ เพราะป้ายที่พิมพ์ไปแล้วจะใช้ไม่ได้
     *
     * @param  array<string, mixed>  $data
     */
    public function update(QrBarcode $code, User $user, array $data): QrBarcode
    {
        if (array_key_exists('content', $data) || array_key_exists('source_type', $data)) {
            if (! $code->is_dynamic) {
                throw ValidationException::withMessages(['content' => 'QR แบบฝังข้อมูลตรงแก้ปลายทางไม่ได้ ให้สร้าง QR ใหม่แทนค่ะ']);
            }
            // เดิมผูกกับสินค้า/ร้าน แล้วเปลี่ยนเป็นลิงก์ที่พิมพ์เอง → ชนิดต้องเปลี่ยนเป็นลิงก์ด้วย
            $format = empty($data['source_type']) && in_array($code->format, QrContent::SOURCE_FORMATS, true) ? 'url' : $code->format;
            $this->applyContent($code, $user, ['type' => $code->type, 'format' => $data['format'] ?? $format, 'is_dynamic' => true] + $data);
        }
        $this->applyDetails($code, $user, $data);
        $code->save();

        return $code;
    }

    /**
     * สร้าง QR ลิงก์ติดตามของสินค้าหลายชิ้นพร้อมกัน — ชิ้นที่เคยมีลิงก์ติดตามแล้วใช้ของเดิม (ยอดสแกนไม่กระจาย)
     *
     * @param  array<int, array{type: string, id: int}>  $items
     * @param  array<string, mixed>  $settings
     * @return array<int, QrBarcode>
     */
    public function batch(User $user, array $items, array $settings, bool $withReferral): array
    {
        $codes = [];
        foreach ($items as $item) {
            $source = $this->sources->resolve($user, $item['type'], (int) $item['id']);
            if ($source === null) {
                continue;
            }

            $existing = QrBarcode::where('user_id', $user->id)->where('is_dynamic', true)->where('is_active', true)
                ->where('source_type', $source['type'])->where('source_id', $source['id'])->latest('id')->first();

            $codes[] = $existing ?? $this->create($user, [
                'type' => 'qrcode', 'format' => 'product', 'source_type' => $source['type'], 'source_id' => $source['id'],
                'title' => $source['label'], 'settings' => $settings, 'is_dynamic' => true, 'with_referral' => $withReferral,
            ]);
        }

        return $codes;
    }

    /**
     * สแกนลิงก์ติดตามแล้วไปไหน
     *
     * @return array{state: string, url: ?string, host: ?string, title: ?string}
     *                                                                           state = go (พาไปเลย) / confirm (บอกปลายทางก่อน) / gone (สินค้าปิดขาย) / closed (เจ้าของปิดลิงก์)
     */
    public function destination(QrBarcode $code): array
    {
        $result = ['state' => 'closed', 'url' => null, 'host' => null, 'title' => $code->title];
        $owner = $code->user;
        if (! $code->is_active || $owner === null || $owner->isSuspended()) {
            return $result;
        }

        if ($code->source_type !== null) {
            $target = $this->sources->destination($owner, $code->source_type, $code->source_id !== null ? (int) $code->source_id : null);
            $result['title'] = $target['label'] ?? $code->title;

            return $target['url'] !== null
                ? ['state' => 'go', 'url' => $target['url']] + $result
                : ['state' => 'gone', 'url' => $target['fallback']] + $result;
        }

        $url = in_array($code->format, QrContent::LINK_FORMATS, true) ? QrContent::url($code->content) : null;
        if ($url === null) {
            return $result;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return ['state' => $this->isTrustedHost($host) ? 'go' : 'confirm', 'url' => $url, 'host' => $host] + $result;
    }

    /**
     * นับสแกนหนึ่งครั้ง — นับพลาดต้องไม่ทำให้ลูกค้าเปิดลิงก์ไม่ได้
     */
    public function recordScan(QrBarcode $code, Request $request): void
    {
        try {
            $agent = new Agent;
            $agent->setUserAgent((string) $request->userAgent());
            $agent->setHttpHeaders($request->headers->all());
            if ($agent->isRobot() || $request->isMethod('HEAD')) {
                return; // ตัวดึงพรีวิวลิงก์ของ LINE/Facebook ไม่ใช่คนสแกน
            }

            // เก็บเป็นรหัสย่อที่ย้อนกลับไม่ได้ พอให้นับจำนวนคนไม่ซ้ำ แต่ไม่เก็บ IP จริงของลูกค้า
            $visitor = substr(hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), (string) config('app.key')), 0, 40);
            if (! Cache::add('qr-scan:'.$code->id.':'.$visitor, 1, 10)) {
                return; // เบราว์เซอร์โหลดซ้ำทันที = สแกนครั้งเดียว
            }

            QrBarcodeScan::create([
                'qr_barcode_id' => $code->id,
                'ip_address' => $visitor,
                'user_agent' => null,
                'device_type' => $agent->isTablet() ? 'tablet' : ($agent->isMobile() ? 'mobile' : 'desktop'),
                'browser' => Str::limit((string) $agent->browser(), 60, ''),
                'os' => Str::limit((string) $agent->platform(), 60, ''),
                'referrer' => Str::limit((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST), 190, '') ?: null,
                'scanned_at' => now(),
            ]);
            QrBarcode::withoutTimestamps(fn () => $code->increment('scan_count', 1, ['last_scanned_at' => now()]));
        } catch (\Throwable $e) {
            Log::warning('QrStudioService::recordScan failed', ['code' => $code->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * คนที่ยังไม่มีบัญชีสแกน QR นี้แล้วสมัครภายในเวลาที่ระบบจำรหัสชวน → อยู่ในสายงานของเจ้าของ QR
     * มีรหัสจากลิงก์ชวนของคนอื่นค้างอยู่แล้ว = ไม่แตะ (คนที่ชวนก่อนได้สิทธิ์)
     */
    public function rememberReferral(QrBarcode $code): void
    {
        if (! $code->with_referral || $code->user === null || auth()->check() || PendingReferral::get() !== null) {
            return;
        }

        PendingReferral::remember($this->sources->memberCode($code->user));
    }

    /**
     * สถิติสแกนของ QR หนึ่งอัน (30 วันล่าสุด)
     *
     * @return array{total: int, today: int, week: int, visitors: int, last: ?Carbon, days: array<string, int>, devices: array<string, int>, hours: array<int, int>}
     */
    public function stats(QrBarcode $code): array
    {
        $from = now()->subDays(29)->startOfDay();
        $scans = QrBarcodeScan::where('qr_barcode_id', $code->id)->where('scanned_at', '>=', $from)
            ->orderBy('id')->limit(20000)->get(['scanned_at', 'device_type', 'ip_address']);

        $days = [];
        for ($d = $from->copy(); $d->lte(now()); $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        $hours = array_fill(0, 24, 0);
        foreach ($scans as $scan) {
            $day = $scan->scanned_at->toDateString();
            $days[$day] = ($days[$day] ?? 0) + 1;
            $hours[(int) $scan->scanned_at->format('G')]++;
        }

        return [
            'total' => (int) $code->scan_count,
            'today' => $days[now()->toDateString()] ?? 0,
            'week' => array_sum(array_slice($days, -7)),
            'visitors' => $scans->pluck('ip_address')->filter()->unique()->count(),
            'last' => $code->last_scanned_at,
            'days' => $days,
            'devices' => $scans->groupBy('device_type')->map->count()->sortDesc()->all(),
            'hours' => $hours,
        ];
    }

    /**
     * แถวในคลังที่ส่งให้เบราว์เซอร์ (มีค่าพอวาด QR ซ้ำได้เหมือนเดิม)
     *
     * @return array<string, mixed>
     */
    public function row(QrBarcode $code): array
    {
        return [
            'id' => (int) $code->id,
            'type' => $code->type,
            'format' => $code->format,
            'title' => $code->display_name,
            'content' => $code->content,
            'encoded' => $code->encoded,
            'settings' => $code->settings ?: (object) [],
            'is_dynamic' => (bool) $code->is_dynamic,
            'is_active' => (bool) $code->is_active,
            'is_favorite' => (bool) $code->is_favorite,
            'with_referral' => (bool) $code->with_referral,
            'source_type' => $code->source_type,
            'source_id' => $code->source_id !== null ? (int) $code->source_id : null,
            'scan_count' => (int) $code->scan_count,
            'created' => $this->thaiDate($code->created_at),
            'show_url' => route('qr-barcode.show', $code->id),
        ];
    }

    /**
     * ค่าการแต่งที่รับจากเบราว์เซอร์ — เก็บเฉพาะค่าที่ตัววาดรู้จัก
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function settings(array $raw): array
    {
        $style = is_array($raw['style'] ?? null) ? $raw['style'] : [];
        $card = is_array($raw['card'] ?? null) ? $raw['card'] : [];
        $bar = is_array($raw['bar'] ?? null) ? $raw['bar'] : [];
        $fields = is_array($raw['fields'] ?? null) ? $raw['fields'] : [];
        $cfg = config('qr_studio');

        return [
            'style' => [
                'body' => $this->pick($style['body'] ?? null, $cfg['bodies']),
                'frame' => $this->pick($style['frame'] ?? null, $cfg['frames']),
                'ball' => $this->pick($style['ball'] ?? null, $cfg['balls']),
                'fill' => $this->pick($style['fill'] ?? null, $cfg['fills']),
                'c1' => $this->color($style['c1'] ?? null, '#0d1b3d'),
                'c2' => $this->color($style['c2'] ?? null, '#0d1b3d'),
                'angle' => $this->int($style['angle'] ?? null, 0, 360, 45),
                'eye' => $this->color($style['eye'] ?? null, null),
                'eyeball' => $this->color($style['eyeball'] ?? null, null),
                'bg' => $this->color($style['bg'] ?? null, '#ffffff'),
                'clear' => (bool) ($style['clear'] ?? false),
                'logo' => $this->pick($style['logo'] ?? null, $cfg['logos']),
                'logoData' => $this->logo($style['logoData'] ?? null),
                'logoSize' => $this->int($style['logoSize'] ?? null, 12, 28, 22),
                'plate' => $this->pick($style['plate'] ?? null, $cfg['plates']),
                'ec' => $this->pick($style['ec'] ?? null, ['auto', 'L', 'M', 'Q', 'H']),
            ],
            'card' => [
                'layout' => $this->pick($card['layout'] ?? null, $cfg['layouts']),
                'frame' => $this->pick($card['frame'] ?? null, $cfg['cta_frames']),
                'poster' => $this->pick($card['poster'] ?? null, array_keys($cfg['posters'])),
                'cta' => $this->text($card['cta'] ?? null, 40),
                'headline' => $this->text($card['headline'] ?? null, 80),
                'name' => $this->text($card['name'] ?? null, 120),
                'price' => $this->text($card['price'] ?? null, 40),
                'shop' => $this->text($card['shop'] ?? null, 80),
                'color' => $this->color($card['color'] ?? null, '#0d1b3d'),
                'image' => (bool) ($card['image'] ?? true),
            ],
            'bar' => [
                'color' => $this->color($bar['color'] ?? null, '#141a2b'),
                'height' => $this->int($bar['height'] ?? null, 30, 160, 80),
                'width' => $this->int($bar['width'] ?? null, 1, 4, 2),
                'text' => (bool) ($bar['text'] ?? true),
                'label' => $this->text($bar['label'] ?? null, 60),
            ],
            'fields' => collect($fields)->take(14)
                ->mapWithKeys(fn ($v, $k) => is_string($k) && preg_match('/^[a-z]{1,16}$/i', $k) === 1 && is_scalar($v) ? [$k => $this->text((string) $v, 1200)] : [])
                ->all(),
        ];
    }

    /**
     * เนื้อหาและที่มาของ QR — ลิงก์สินค้า/ร้านสร้างฝั่งเซิร์ฟเวอร์จากของที่เป็นเจ้าของเท่านั้น
     */
    private function applyContent(QrBarcode $code, User $user, array $data): void
    {
        $format = (string) $data['format'];

        if ($code->type === 'barcode') {
            $content = QrContent::barcode($format, $data['content'] ?? null);
            $this->require($content, 'รหัสไม่ตรงกับรูปแบบบาร์โค้ดที่เลือก ตรวจจำนวนหลักอีกครั้งนะคะ');
            $code->fill(['format' => $format, 'content' => $content]);

            return;
        }

        $sourceType = null;
        $sourceId = null;
        if (in_array($format, QrContent::SOURCE_FORMATS, true) || ! empty($data['source_type'])) {
            $source = $this->sources->resolve($user, (string) ($data['source_type'] ?? ''), isset($data['source_id']) ? (int) $data['source_id'] : null);
            $this->require($source, 'ไม่พบสินค้าหรือร้านนี้ในบัญชีของคุณ');
            [$format, $content, $sourceType, $sourceId] = [$source['format'], $source['url'], $source['type'], $source['id']];
        } elseif (in_array($format, QrContent::LINK_FORMATS, true)) {
            $content = QrContent::url($data['content'] ?? null);
            $this->require($content, 'ลิงก์นี้ใช้ไม่ได้ ใส่ลิงก์เว็บเต็ม ๆ เช่น https://example.com');
        } else {
            $content = QrContent::plain($format, $data['content'] ?? null);
            $this->require($content, 'ข้อมูลยังไม่ครบหรือยาวเกินไป ตรวจช่องที่กรอกอีกครั้งนะคะ');
        }

        $code->fill(['format' => $format, 'content' => $content]);
        $code->source_type = $sourceType;
        $code->source_id = $sourceId;
        $code->is_dynamic = (bool) ($data['is_dynamic'] ?? false) && in_array($format, QrContent::LINK_FORMATS, true);
    }

    /**
     * ชื่อ การแต่ง และสวิตช์ต่าง ๆ — แก้เฉพาะช่องที่ส่งมา
     */
    private function applyDetails(QrBarcode $code, User $user, array $data): void
    {
        if (array_key_exists('title', $data)) {
            $code->title = $this->text($data['title'], 120) ?: null;
        }
        if (is_array($data['settings'] ?? null)) {
            $code->settings = $this->settings($data['settings']);
        }
        foreach (['is_active', 'is_favorite'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $code->{$flag} = (bool) $data[$flag];
            }
        }
        if (array_key_exists('with_referral', $data)) {
            // ลิงก์ชวนมีรหัสอยู่ในตัวแล้ว · คนที่ยังไม่อยู่ในสายงานเปิดสวิตช์นี้ไม่ได้
            $code->with_referral = (bool) $data['with_referral'] && $code->is_dynamic
                && $code->source_type !== QrSourceService::REFERRAL && $this->sources->memberCode($user) !== null;
        }
    }

    /** วันที่แบบไทย เช่น 25 ธ.ค. 2569 */
    public function thaiDate(?Carbon $date): string
    {
        return $date ? $date->copy()->locale('th')->translatedFormat('j M ').($date->year + 543) : '';
    }

    private function isTrustedHost(string $host): bool
    {
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $host !== '' && ($host === $own || $host === strtolower(request()->getHost()) || in_array($host, config('qr_studio.trusted_hosts'), true));
    }

    private function require(mixed $value, string $message): void
    {
        if ($value === null) {
            throw ValidationException::withMessages(['content' => $message]);
        }
    }

    private function pick(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    private function color(mixed $value, ?string $default): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) === 1 ? strtolower($value) : $default;
    }

    private function int(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? max($min, min($max, (int) round((float) $value))) : $default;
    }

    private function text(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', $text)), 0, $max);
    }

    /**
     * โลโก้ที่อัปโหลด: ต้องเป็นรูปจริง (PNG/WebP/JPEG) และเล็กพอ — SVG ไม่รับเพราะฝังสคริปต์ได้
     */
    private function logo(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > (int) config('qr_studio.max_logo_chars')
            || preg_match('#^data:image/(png|webp|jpeg);base64,([A-Za-z0-9+/]+=*)$#', $value, $m) !== 1) {
            return null;
        }

        $info = @getimagesizefromstring((string) base64_decode($m[2], true));

        return $info !== false && $info['mime'] === 'image/'.$m[1] && $info[0] <= 600 && $info[1] <= 600 ? $value : null;
    }
}
