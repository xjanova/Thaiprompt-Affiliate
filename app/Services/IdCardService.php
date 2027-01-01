<?php

namespace App\Services;

use App\Models\IdCard;
use App\Models\IdCardSetting;
use App\Models\MlmMember;
use App\Models\Rank;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * บัตรสมาชิกและบัตรไรเดอร์
 *
 * - แบบบัตร: แอดมินเลือกและปรับได้เท่านั้น (ผู้ใช้เปลี่ยนไม่ได้) ค่าเริ่มต้นอยู่ใน config/id_cards.php
 * - ข้อมูลบนบัตรอ่านสดทุกครั้ง ไม่ทำสำเนา · ห้ามใส่เลขบัตรประชาชน เบอร์โทร หรือที่อยู่ลงบัตร
 * - QR เปิดหน้าตรวจสอบบัตร บัญชีถูกระงับ/ลบ/ออกรหัสใหม่ บัตรใบเดิมจะขึ้นว่าใช้ไม่ได้ทันที
 */
class IdCardService
{
    public const MEMBER = 'member';

    public const RIDER = 'rider';

    /** โฟลเดอร์ภาพพื้นหลังที่แอดมินอัปโหลด (public disk) */
    public const UPLOAD_DIR = 'id-card-backgrounds';

    private const PHOTO_DIR = 'id-cards/riders';

    private const COLORS = ['base', 'accent', 'name', 'sub'];

    private const MAX_RULES = 5;

    public function __construct(
        private readonly BusinessCardService $cards,
        private readonly RiderAccountService $riders,
    ) {}

    /* ── แบบบัตร ───────────────────────────────────────────── */

    /**
     * ขนาดบัตรและตำแหน่งเริ่มต้นขององค์ประกอบ ให้ตัววาดใช้
     *
     * @return array{type: string, label: string, size: array<string, float>, elements: array<string, array<string, mixed>>}
     */
    public function spec(string $type): array
    {
        $config = config("id_cards.{$type}");

        return ['type' => $type, 'label' => $config['label'], 'size' => $config['size'], 'elements' => $config['elements']];
    }

    /**
     * พื้นหลังที่เลือกได้ของบัตรประเภทนี้
     *
     * @return array<string, array<string, mixed>>
     */
    public function arts(string $type): array
    {
        $arts = [];
        foreach (config("id_cards.{$type}.arts") as $id => $art) {
            $file = "images/id-cards/{$type}-{$id}.webp";
            $path = public_path($file);
            $arts[$id] = $art + ['id' => $id, 'url' => asset($file).'?v='.(is_file($path) ? filemtime($path) : 1)];
        }

        return $arts;
    }

    /**
     * ค่าแบบบัตรที่ใช้จริง = ค่าที่แอดมินปรับ หรือแบบเริ่มต้นของระดับนั้น
     *
     * @return array<string, mixed>
     */
    public function settings(string $type, int $level = 0): array
    {
        $design = $this->rowQuery($type, $level)->whereNotNull('design')->first()?->design;

        return $this->clean($type, $level, is_array($design) ? $design : []);
    }

    /**
     * แบบบัตรพร้อมวาด (ใส่ URL ภาพพื้นหลังแล้ว)
     *
     * @param  array<string, mixed>|null  $settings  ไม่ส่ง = ค่าที่บันทึกไว้
     * @return array<string, mixed>
     */
    public function design(string $type, int $level = 0, ?array $settings = null): array
    {
        $settings ??= $this->settings($type, $level);

        return ['art' => $settings['upload'] ? asset('storage/'.$settings['upload']) : $this->arts($type)[$settings['artId']]['url']] + $settings;
    }

    /**
     * ทุกอย่างที่ตัววาดต้องใช้ (ชุดเดียวกันทุกหน้า)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function bundle(string $type, int $level, array $data): array
    {
        return ['spec' => $this->spec($type), 'design' => $this->design($type, $level), 'data' => $data, 'base' => ['logos' => $this->cards->logos()]];
    }

    /**
     * บัตรสมาชิกของเจ้าของบัญชี พร้อมวาด (หน้าบัตรและแดชบอร์ดใช้ชุดเดียวกัน)
     *
     * @return array<string, mixed>
     */
    public function memberBundle(User $user): array
    {
        return $this->bundle(self::MEMBER, (int) $user->currentRank?->level, $this->memberData($user, route('user.ranks.id-card.photo')));
    }

    /**
     * บัตรไรเดอร์ของเจ้าของบัญชี พร้อมวาด — ผู้เรียกต้องเช็กว่าอนุมัติแล้วก่อน
     *
     * @return array<string, mixed>
     */
    public function riderBundle(Rider $rider): array
    {
        return $this->bundle(self::RIDER, 0, $this->riderData($rider, route('user.rider.card.photo')));
    }

    /** ฟอนต์ที่ใช้บนบัตร */
    public function fontsUrl(): string
    {
        return $this->cards->fontsUrl([['fonts' => ['head' => 'Kanit', 'body' => 'Sarabun']], ['fonts' => ['head' => 'IBM Plex Mono', 'body' => 'Sarabun']]]);
    }

    /** แอดมินเคยปรับแบบนี้ไหม */
    public function isCustomised(string $type, int $level): bool
    {
        return $this->rowQuery($type, $level)->whereNotNull('design')->exists();
    }

    /**
     * จัดค่าให้อยู่ในขอบเขตเสมอ — ใช้ทั้งตอนบันทึกและตอนอ่าน ไม่เชื่อตัวเลขจากเบราว์เซอร์
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function clean(string $type, int $level, array $input): array
    {
        $config = config("id_cards.{$type}");
        $fallback = $config['defaults'][$level] ?? $config['defaults'][max(array_keys($config['defaults']))];
        $artId = is_string($input['artId'] ?? null) && isset($config['arts'][$input['artId']]) ? $input['artId'] : $fallback;
        $art = $config['arts'][$artId];
        $list = static fn (string $key): array => is_array($input[$key] ?? null) ? $input[$key] : [];
        $number = static fn (mixed $v, float $min, float $max, float $default): float => is_numeric($v) && is_finite((float) $v)
            ? round(min($max, max($min, (float) $v)), 2) : $default;

        $colors = [];
        foreach (self::COLORS as $key) {
            $value = $list('colors')[$key] ?? null;
            $colors[$key] = is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtoupper($value) : $art['colors'][$key];
        }

        $place = [];
        foreach ($list('place') as $id => $p) {
            $el = $config['elements'][$id] ?? null;
            if ($el && is_array($p)) {
                $place[$id] = [
                    'x' => $number($p['x'] ?? null, 0, $config['size']['w'] - 2, $el['x']),
                    'y' => $number($p['y'] ?? null, 0, $config['size']['h'] - 2, $el['y']),
                    's' => $number($p['s'] ?? null, $id === 'qr' ? 0.85 : 0.5, 2, 1),
                ];
            }
        }

        $show = [];
        foreach ([...array_keys($config['elements']), ...($type === self::MEMBER ? ['barcode'] : [])] as $id) {
            $show[$id] = filter_var($list('show')[$id] ?? true, FILTER_VALIDATE_BOOLEAN);
        }

        $texts = $config['texts'];
        foreach (['label' => 40, 'site' => 40, 'rules_title' => 40] as $key => $max) {
            if (isset($texts[$key]) && is_string($list('texts')[$key] ?? null)) {
                $texts[$key] = $this->text($list('texts')[$key], $max);
            }
        }
        if (is_array($list('texts')['rules'] ?? null)) {
            $texts['rules'] = array_slice(array_values(array_filter(array_map(
                fn ($r) => is_string($r) ? $this->text($r, 90) : '', $list('texts')['rules']
            ), 'strlen')), 0, self::MAX_RULES);
        }

        return [
            'artId' => $artId,
            'upload' => $this->uploadPath($input['upload'] ?? null),
            'tone' => in_array($input['tone'] ?? null, ['dark', 'light'], true) ? $input['tone'] : $art['tone'],
            'veil' => $number($input['veil'] ?? null, 0, 100, $art['veil']),
            'colors' => $colors,
            'place' => $place,
            'show' => $show,
            'texts' => $texts,
        ];
    }

    private function text(string $text, int $max): string
    {
        return mb_substr(trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $text) ?? ''), 0, $max);
    }

    /** ใช้ได้เฉพาะไฟล์ที่อัปโหลดผ่านหน้านี้และยังมีอยู่จริง */
    private function uploadPath(mixed $path): ?string
    {
        return is_string($path) && preg_match('#^'.self::UPLOAD_DIR.'/[A-Za-z0-9]{40}\.webp$#', $path) && Storage::disk('public')->exists($path) ? $path : null;
    }

    private function rowQuery(string $type, int $level): Builder
    {
        return IdCardSetting::where('card_type', $type)->where('rank_level', $level > 0 ? $level : null);
    }

    /**
     * บันทึกแบบที่แอดมินปรับ
     *
     * @param  array<string, mixed>  $input
     * @param  bool  $toAll  ใช้ตำแหน่ง การเปิด/ปิด และข้อความชุดนี้กับบัตรสมาชิกทุกระดับ (สีและภาพคงของเดิม)
     */
    public function save(string $type, int $level, array $input, bool $toAll = false): void
    {
        $settings = $this->clean($type, $level, $input);

        DB::transaction(function () use ($type, $level, $settings, $toAll) {
            $this->store($type, $level, $settings);
            if ($toAll && $type === self::MEMBER) {
                $shared = array_intersect_key($settings, array_flip(['place', 'show', 'texts']));
                foreach (array_diff($this->memberLevels(), [$level]) as $other) {
                    $this->store($type, $other, $shared + $this->settings($type, $other));
                }
            }
        });
    }

    /** @param array<string, mixed> $settings */
    private function store(string $type, int $level, array $settings): void
    {
        $row = $this->rowQuery($type, $level)->first() ?? new IdCardSetting([
            'card_type' => $type,
            'rank_level' => $level > 0 ? $level : null,
            'name' => $type === self::RIDER ? 'Rider ID Card' : ($level ? "Member ID Card {$level}" : 'Default ID Card'),
            'is_default' => $type === self::MEMBER && $level === 0,
        ]);
        $row->design = $settings;
        $row->save();
    }

    /** กลับไปใช้แบบเริ่มต้น */
    public function reset(string $type, int $level): void
    {
        $this->rowQuery($type, $level)->update(['design' => null]);
    }

    /**
     * ระดับที่มีบัตรของตัวเอง (0 = ค่าเริ่มต้น สำหรับสมาชิกที่ยังไม่มีระดับ)
     *
     * @return list<int>
     */
    public function memberLevels(): array
    {
        return [0, ...Rank::active()->byLevel()->pluck('level')->map(fn ($l) => (int) $l)->filter(fn ($l) => $l > 0)->unique()->values()->all()];
    }

    /* ── ข้อมูลบนบัตร ──────────────────────────────────────── */

    /**
     * ข้อมูลบัตรสมาชิก
     *
     * @return array<string, mixed>
     */
    public function memberData(User $user, string $photoUrl): array
    {
        $rank = $user->currentRank;
        $code = $this->memberCode($user);

        return [
            'name' => trim((string) $user->name),
            'code' => trim(chunk_split($code, 4, ' ')),
            'barcode' => $code,
            'rank' => $this->rankLabel($rank),
            'stars' => min(10, max(0, (int) $rank?->stars)),
            'since' => $user->created_at ? 'เป็นสมาชิกตั้งแต่ '.$user->created_at->thaidate('M Y') : null,
            'photo' => $this->photoUrl($photoUrl, $this->cards->photoSignature($user)),
        ] + $this->issued($user, self::MEMBER, $this->cards->photoSignature($user));
    }

    /**
     * ข้อมูลบัตรไรเดอร์
     *
     * @return array<string, mixed>
     */
    public function riderData(Rider $rider, string $photoUrl): array
    {
        return [
            'name' => trim((string) $rider->full_name),
            'code' => $this->riderCode($rider),
            'vehicle' => $rider->vehicle_type_text,
            'plate' => trim((string) $rider->vehicle_plate) ?: null,
            'photo' => $this->photoUrl($photoUrl, $this->riderPhotoSignature($rider)),
        ] + $this->issued($rider->user, self::RIDER, $this->riderPhotoSignature($rider));
    }

    /**
     * ข้อมูลตัวอย่างสำหรับหน้าออกแบบ (บุคคลสมมติ)
     *
     * @return array<string, mixed>
     */
    public function sampleData(string $type, ?Rank $rank = null): array
    {
        $common = [
            'photo' => asset("images/id-cards/sample-{$type}.webp"),
            'qr' => $this->cards->qrMatrix(route('id-card.verify', str_repeat('0', 16))),
        ];

        return $common + ($type === self::RIDER
            ? ['name' => 'ธนากร วงศ์ประเสริฐ', 'code' => 'RD-000128', 'vehicle' => 'มอเตอร์ไซค์', 'plate' => '1กก 1234 เชียงใหม่']
            : ['name' => 'ณัฐธิดา ศรีสุวรรณ', 'code' => 'TP4F 75BC E9', 'barcode' => 'TP4F75BCE9', 'rank' => $this->rankLabel($rank),
                'stars' => min(10, max(0, (int) $rank?->stars)), 'since' => 'เป็นสมาชิกตั้งแต่ ธ.ค. 2568']);
    }

    /** รหัสสายงาน (ตัวเดียวกับลิงก์แนะนำ) · ไม่ได้อยู่ในสายงาน = เลขสมาชิก */
    public function memberCode(User $user): string
    {
        return (string) (MlmMember::where('user_id', $user->id)->value('member_code') ?: $user->member_number ?: $user->id);
    }

    public function riderCode(Rider $rider): string
    {
        return 'RD-'.str_pad((string) $rider->id, 6, '0', STR_PAD_LEFT);
    }

    public function rankLabel(?Rank $rank): string
    {
        return $rank ? implode(' · ', array_unique(array_filter([$rank->name_th, mb_strtoupper((string) $rank->name)]))) : 'สมาชิก';
    }

    private function photoUrl(string $url, ?string $signature): ?string
    {
        return $signature ? $url.(str_contains($url, '?') ? '&' : '?').'v='.substr($signature, 0, 12) : null;
    }

    /* ── รหัสใน QR และการตรวจสอบ ────────────────────────────── */

    /** บัตรของผู้ใช้ (ออกรหัสให้ครั้งแรกที่เปิดดู) */
    public function issue(User $user, string $type): IdCard
    {
        return IdCard::createOrFirst(['user_id' => $user->id, 'type' => $type], ['token' => IdCard::newToken()]);
    }

    /** ออกรหัสใหม่ กรณีบัตรหาย — QR บนบัตรใบเดิมใช้ไม่ได้ทันที */
    public function reissue(User $user, string $type): void
    {
        $this->issue($user, $type)->update(['token' => IdCard::newToken()]);
    }

    /**
     * ส่วนที่เก็บไว้กับบัตร: QR และตำแหน่งรูปที่เจ้าของบัตรปรับเอง (ปรับไว้กับรูปเก่า = ไม่ใช้)
     *
     * @return array{qr: list<string>, url: string, crop: array{z: float, x: float, y: float}|null}
     */
    private function issued(User $user, string $type, ?string $signature): array
    {
        $card = $this->issue($user, $type);
        $url = route('id-card.verify', $card->token);
        $crop = $card->photo_crop;
        $usable = $signature && is_array($crop) && ($crop['photo'] ?? null) === substr($signature, 0, 12);

        return [
            'qr' => $this->cards->qrMatrix($url),
            'url' => $url,
            'crop' => $usable ? ['z' => (float) $crop['z'], 'x' => (float) $crop['x'], 'y' => (float) $crop['y']] : null,
        ];
    }

    /**
     * บันทึกซูมและตำแหน่งรูปบนบัตรของเจ้าของบัญชี (ค่าตรวจแล้วจาก controller) — false = ยังไม่มีรูปให้ปรับ
     *
     * @param  array{z: float|int|string, x: float|int|string, y: float|int|string}  $crop
     */
    public function savePhotoCrop(User $user, string $type, array $crop): bool
    {
        $rider = $type === self::RIDER ? $this->riders->findForUser($user) : null;
        $signature = $rider ? $this->riderPhotoSignature($rider) : $this->cards->photoSignature($user);
        if (! $signature) {
            return false;
        }

        $this->issue($user, $type)->update(['photo_crop' => [
            'z' => round((float) $crop['z'], 3),
            'x' => round((float) $crop['x'], 4),
            'y' => round((float) $crop['y'], 4),
            'photo' => substr($signature, 0, 12),
        ]]);

        return true;
    }

    /**
     * ผลตรวจบัตรสำหรับหน้าสาธารณะ — บัตรที่ใช้ไม่ได้บอกแค่ประเภทและรหัส ไม่เปิดชื่อ รูป หรือเหตุผล
     *
     * @return array<string, mixed>
     */
    public function verify(IdCard $card, string $photoUrl): array
    {
        $user = $card->user;
        $rider = $card->type === self::RIDER ? $this->riders->findForUser($user) : null;
        $valid = $user && ! $user->trashed() && ! $user->isSuspended()
            && ($card->type === self::RIDER ? $rider?->status === 'approved' : ! $this->memberSuspended($user));
        $result = ['type' => $card->type, 'label' => config("id_cards.{$card->type}.label"), 'valid' => $valid];

        if (! $valid) {
            return $result;
        }

        return $result + ($rider ? [
            'name' => trim((string) $rider->full_name),
            'photo' => $this->photoUrl($photoUrl, $this->riderPhotoSignature($rider)),
            'rows' => array_filter([
                'รหัสไรเดอร์' => $this->riderCode($rider),
                'พาหนะ' => implode(' · ', array_filter([$rider->vehicle_type_text, $rider->vehicle_brand, $rider->vehicle_color ? 'สี'.$rider->vehicle_color : null])),
                'ทะเบียน' => $rider->vehicle_plate,
            ]),
        ] : [
            'name' => trim((string) $user->name),
            'photo' => $this->photoUrl($photoUrl, $this->cards->photoSignature($user)),
            'rows' => array_filter([
                'รหัสสมาชิก' => $this->memberCode($user),
                'ระดับ' => $this->rankLabel($user->currentRank),
                'เป็นสมาชิกตั้งแต่' => $user->created_at?->thaidate('M Y'),
            ]),
        ]);
    }

    public function memberSuspended(User $user): bool
    {
        return MlmMember::where('user_id', $user->id)->where('status', 'suspended')->exists();
    }

    /* ── รูปบนบัตร ─────────────────────────────────────────── */

    /** รูปของเจ้าของบัตรเป็น JPEG ย่อแล้ว ไม่มีข้อมูลแฝง (null = ไม่มีรูป) */
    public function photoJpeg(User $user, string $type): ?string
    {
        $rider = $type === self::RIDER ? $this->riders->findForUser($user) : null;
        $file = $rider ? $this->riderPhotoFile($rider) : null;
        if (! $file) {
            return $this->cards->photoJpeg($user);
        }

        return $this->cards->cachedJpeg(self::PHOTO_DIR.'/'.$rider->id, $this->fileSignature($file), fn () => (string) @file_get_contents($file), $file)
            ?? $this->cards->photoJpeg($user);
    }

    /** ลายนิ้วมือรูปไรเดอร์: รูปถ่ายหน้าตรงที่ส่งตอนสมัคร ไม่มีค่อยใช้รูปโปรไฟล์ */
    private function riderPhotoSignature(Rider $rider): ?string
    {
        $file = $this->riderPhotoFile($rider);

        return $file ? $this->fileSignature($file) : ($rider->user ? $this->cards->photoSignature($rider->user) : null);
    }

    private function fileSignature(string $file): string
    {
        return hash('sha256', $file.'|'.filemtime($file));
    }

    private function riderPhotoFile(Rider $rider): ?string
    {
        $path = (string) $rider->profile_image;
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        foreach ([RiderAccountService::DOCUMENT_DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->path($path);
            }
        }

        return null;
    }

    /** ลบบัญชี → บัตรที่พิมพ์ไปแล้วต้องตรวจสอบไม่ผ่าน และไม่เหลือสำเนารูป */
    public function purge(int $userId): void
    {
        IdCard::where('user_id', $userId)->delete();
        foreach (Rider::withTrashed()->where('user_id', $userId)->pluck('id') as $riderId) {
            Storage::disk('local')->deleteDirectory(self::PHOTO_DIR.'/'.$riderId);
        }
    }
}
