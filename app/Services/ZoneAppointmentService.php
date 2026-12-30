<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * หนังสือแต่งตั้งผู้จัดการเขต + ใบประกาศ (เจ้าของสั่ง 2026-12-18)
 *
 * - ผู้มีสิทธิ์ออก/เพิกถอน: ไอดี CEO (gp_split.ceo_user_id) และซูเปอร์แอดมิน เท่านั้น
 * - ผู้ได้รับแต่งตั้ง: คีย์แมนที่ลงทะเบียนผู้จัดการเขตบนแผนที่แล้ว (สอดคล้องกับหน้าสมัคร /user/zone-map)
 * - เขตรับผิดชอบ = อำเภอที่คนนั้นจองไว้บนแผนที่ ณ วันออก (เก็บเป็นภาพถ่ายในหนังสือ)
 * - ขอบเขตงานเริ่มต้นตามเอกสารแนบท้าย 2 ของ MOU (เงื่อนไขของบริษัทสำหรับผู้จัดการเขต)
 */
class ZoneAppointmentService
{
    /** ชื่อผู้ลงนามที่พิมพ์บนเอกสาร */
    /**
     * disk เก็บลายเซ็น (private, ไม่มี URL สาธารณะ) → storage/app/zone-appointments/{signatures,issued}/
     * deploy.sh ย้ายโฟลเดอร์นี้ออกนอก git tree (persist_private_storage_dir) — ไม่งั้น git clean ลบทุก deploy
     */
    public const DISK = 'local';

    public const KEY_SIGNER_NAME = 'zone_appointment.signer_name';

    /** ตำแหน่งผู้ลงนาม */
    public const KEY_SIGNER_TITLE = 'zone_appointment.signer_title';

    /** ไฟล์ลายเซ็นปัจจุบัน (disk local) */
    public const KEY_SIGNATURE_PATH = 'zone_appointment.signature_path';

    public const DEFAULT_SIGNER_TITLE = 'ประธานเจ้าหน้าที่บริหาร (CEO) Thaiprompt Platform';

    public const DEFAULT_POSITION = 'ผู้จัดการเขต';

    /** ตัวอักษรของรหัสตรวจสอบ — ตัดตัวที่สับสนง่าย (0 O 1 I L) */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneManagerQualification $qualification,
    ) {}

    /**
     * ไอดี CEO ที่ตั้งไว้ในหน้าแบ่ง GP (null = ยังไม่ตั้ง)
     */
    public function ceoUserId(): ?int
    {
        $ceo = Setting::get(GpSplitService::KEY_CEO_USER_ID);

        return is_numeric($ceo) && (int) $ceo > 0 ? (int) $ceo : null;
    }

    /**
     * ผู้ใช้คนนี้ออก/เพิกถอนหนังสือแต่งตั้งได้หรือไม่ (CEO หรือซูเปอร์แอดมิน)
     */
    public function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $ceo = $this->ceoUserId();

        return $ceo !== null && (int) $user->id === $ceo;
    }

    /**
     * ผู้ลงนาม: ชื่อ ตำแหน่ง และลายเซ็นปัจจุบัน
     *
     * @return array{name: string, title: string, signature_path: ?string}
     */
    public function signer(): array
    {
        $name = trim((string) Setting::get(self::KEY_SIGNER_NAME, ''));
        if ($name === '') {
            $ceo = $this->ceoUserId();
            $name = $ceo ? (string) (User::find($ceo)?->name ?? '') : '';
        }

        $title = trim((string) Setting::get(self::KEY_SIGNER_TITLE, '')) ?: self::DEFAULT_SIGNER_TITLE;
        $path = (string) Setting::get(self::KEY_SIGNATURE_PATH, '');

        return [
            'name' => $name,
            'title' => $title,
            'signature_path' => $path !== '' && Storage::disk(self::DISK)->exists($path) ? $path : null,
        ];
    }

    /**
     * บันทึกชื่อ/ตำแหน่งผู้ลงนาม และลายเซ็นใหม่ (PNG bytes) ถ้ามี
     */
    public function saveSigner(string $name, string $title, ?string $pngBytes = null): void
    {
        Setting::set(self::KEY_SIGNER_NAME, trim($name), 'string', 'zone_appointment');
        Setting::set(self::KEY_SIGNER_TITLE, trim($title), 'string', 'zone_appointment');

        if ($pngBytes !== null) {
            $path = 'zone-appointments/signatures/signer-'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)).'.png';
            Storage::disk(self::DISK)->put($path, $pngBytes);
            Setting::set(self::KEY_SIGNATURE_PATH, $path, 'string', 'zone_appointment');
        }
    }

    /**
     * ลบลายเซ็นปัจจุบัน (ใบที่ออกไปแล้วยังมีสำเนาของตัวเองอยู่)
     */
    public function clearSignature(): void
    {
        Setting::set(self::KEY_SIGNATURE_PATH, '', 'string', 'zone_appointment');
    }

    /**
     * ขอบเขตความรับผิดชอบเริ่มต้น — ตามเอกสารแนบท้าย 2 ของ MOU และสิ่งที่หน้าแผนที่ผู้จัดการเขตให้ทำ
     *
     * @return array<int, string>
     */
    public static function defaultResponsibilities(): array
    {
        return [
            'หาและดูแลร้านค้า สมาชิก และไรเดอร์ในเขตที่รับผิดชอบ ให้ใช้งานแพลตฟอร์ม Thaiprompt ได้อย่างถูกต้อง',
            'ดูแลข้อมูลผู้จัดการเขตบนแผนที่เขตให้เป็นปัจจุบัน ได้แก่ ชื่อ รูป พื้นที่ที่จองไว้ และหมุดออฟฟิศ',
            'ตอบข้อความและให้คำแนะนำแก่สมาชิกที่ติดต่อผ่านแชทผู้จัดการเขตโดยเร็ว',
            'รายงานผลการดำเนินงานในเขตต่อ CEO เป็นประจำทุกเดือน',
            'ไม่รับเงินจากร้านค้า สมาชิก หรือลูกค้าเข้าบัญชีส่วนตัว เงินทุกจำนวนต้องผ่านช่องทางชำระเงินของแพลตฟอร์มหรือบัญชีบริษัทเท่านั้น',
            'ให้ข้อมูลตามความจริง ไม่สัญญารายได้หรือผลตอบแทนเกินจริง และปฏิบัติตามกฎหมายที่เกี่ยวข้อง รวมถึงกฎหมายขายตรงและกฎหมายคุ้มครองข้อมูลส่วนบุคคล',
            'ปฏิบัติตามระเบียบ ประกาศ และเงื่อนไขของบริษัท และไม่ทำการใดในนามบริษัทเกินกว่าที่ได้รับมอบหมาย',
        ];
    }

    /**
     * เขตรับผิดชอบปัจจุบันของผู้ใช้ จัดกลุ่มตามจังหวัด
     *
     * @return array{territory: array<int, array{pro_code: string, province: string, amphoes: array<int, string>}>, count: int}
     */
    public function territoryFor(int $userId): array
    {
        $index = $this->zones->amphoeIndex();
        $codes = ZoneClaim::where('user_id', $userId)->orderBy('amp_code')->pluck('amp_code')->all();

        $byProvince = [];
        foreach ($codes as $code) {
            $row = $index[$code] ?? null;
            if (! $row) {
                continue;
            }
            [$amp, $proCode, $proName] = [$row[0], $row[1], $row[2]];
            $byProvince[$proCode] ??= ['pro_code' => $proCode, 'province' => $proName, 'amphoes' => []];
            $byProvince[$proCode]['amphoes'][] = $amp;
        }

        ksort($byProvince);

        return ['territory' => array_values($byProvince), 'count' => count($codes)];
    }

    /**
     * รายชื่อผู้ที่ออกหนังสือแต่งตั้งได้: คีย์แมนที่ลงทะเบียนผู้จัดการเขตแล้ว
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(): array
    {
        $ids = $this->zones->keymanIds();
        if ($ids === []) {
            return [];
        }

        $profiles = ZoneManagerProfile::with('user')->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $counts = ZoneClaim::whereIn('user_id', $ids)->selectRaw('user_id, COUNT(*) c')->groupBy('user_id')->pluck('c', 'user_id');
        $active = ZoneManagerAppointment::whereIn('user_id', $ids)
            ->where('status', ZoneManagerAppointment::STATUS_ACTIVE)
            ->latest('id')->get()->groupBy('user_id');
        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        $checks = ZoneManagerQualification::enabled() ? $this->qualification->evaluate($ids) : [];

        $rows = [];
        foreach ($ids as $id) {
            $user = $users->get($id);
            if (! $user) {
                continue;
            }
            /** @var ZoneManagerProfile|null $profile */
            $profile = $profiles->get($id);
            $current = $active->get($id)?->first(fn (ZoneManagerAppointment $a) => $a->isValid());
            $rows[] = [
                'user_id' => $id,
                'name' => (string) $user->name,
                'display_name' => $profile?->display_name,
                'photo' => $profile?->photoUrl() ?: (string) ($user->profile_picture_url ?? ''),
                'registered' => $profile !== null,
                'amphoe_count' => (int) ($counts[$id] ?? 0),
                'current' => $current,
                // null = ไม่ได้เปิดใช้เกณฑ์
                'qualification' => $checks[$id] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * ออกหนังสือแต่งตั้ง
     *
     * @param  array{appointee_name: string, position_title?: ?string, effective_date: string, end_date?: ?string, responsibilities: array<int, string>}  $data
     *
     * @throws \RuntimeException เมื่อผู้รับไม่ใช่คีย์แมน ยังไม่ลงทะเบียน ยังไม่มีเขต หรือคุณสมบัติยังไม่ครบ
     */
    public function issue(User $issuer, User $appointee, array $data): ZoneManagerAppointment
    {
        if (! $this->zones->isKeyman($appointee)) {
            throw new \RuntimeException('ผู้ใช้นี้ไม่อยู่ในรายชื่อผู้จัดการเขตที่บริษัทกำหนด จึงแต่งตั้งไม่ได้');
        }

        if (! ZoneManagerProfile::where('user_id', $appointee->id)->exists()) {
            throw new \RuntimeException('ผู้ใช้นี้ยังไม่ได้ลงทะเบียนผู้จัดการเขตบนแผนที่');
        }

        $terr = $this->territoryFor((int) $appointee->id);
        if ($terr['count'] === 0) {
            throw new \RuntimeException('ผู้ใช้นี้ยังไม่ได้จองอำเภอบนแผนที่ จึงยังไม่มีเขตรับผิดชอบ');
        }

        if (ZoneManagerQualification::enabled()) {
            $check = $this->qualification->for((int) $appointee->id);
            if (! $check['passed']) {
                throw new \RuntimeException('คุณสมบัติยังไม่ครบ จึงออกหนังสือแต่งตั้งไม่ได้: '.implode(' · ', $check['missing']));
            }
        }

        $signer = $this->signer();
        if ($signer['name'] === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งชื่อผู้ลงนาม');
        }

        $responsibilities = array_values(array_filter(array_map(
            fn ($r) => trim((string) $r),
            $data['responsibilities'] ?? []
        ), fn ($r) => $r !== ''));

        return DB::transaction(function () use ($issuer, $appointee, $data, $terr, $signer, $responsibilities) {
            $effective = Carbon::parse($data['effective_date']);
            $no = $this->nextNumber($effective);

            // สำเนาลายเซ็นไว้กับหนังสือฉบับนี้ — เปลี่ยนลายเซ็นทีหลังไม่กระทบใบที่ออกไปแล้ว
            $sigCopy = null;
            if ($signer['signature_path']) {
                $sigCopy = 'zone-appointments/issued/'.Str::slug(str_replace('/', '-', $no)).'-'.Str::lower(Str::random(6)).'.png';
                Storage::disk(self::DISK)->copy($signer['signature_path'], $sigCopy);
            }

            return ZoneManagerAppointment::create([
                'user_id' => $appointee->id,
                'appointment_no' => $no,
                'verify_code' => $this->newVerifyCode(),
                'appointee_name' => trim($data['appointee_name']),
                'position_title' => trim((string) ($data['position_title'] ?? '')) ?: self::DEFAULT_POSITION,
                'territory' => $terr['territory'],
                'amphoe_count' => $terr['count'],
                'responsibilities' => $responsibilities ?: self::defaultResponsibilities(),
                'effective_date' => $effective->toDateString(),
                'end_date' => ! empty($data['end_date']) ? Carbon::parse($data['end_date'])->toDateString() : null,
                'issued_by' => $issuer->id,
                'signer_name' => $signer['name'],
                'signer_title' => $signer['title'],
                'signature_path' => $sigCopy,
                'status' => ZoneManagerAppointment::STATUS_ACTIVE,
            ]);
        });
    }

    /**
     * เพิกถอนหนังสือแต่งตั้ง (ใบประกาศออนไลน์จะขึ้นว่าเพิกถอนแล้ว)
     */
    public function revoke(ZoneManagerAppointment $appointment, User $by, string $reason): ZoneManagerAppointment
    {
        if ($appointment->status === ZoneManagerAppointment::STATUS_REVOKED) {
            return $appointment;
        }

        $appointment->update([
            'status' => ZoneManagerAppointment::STATUS_REVOKED,
            'revoked_at' => now(),
            'revoke_reason' => trim($reason),
            'revoked_by' => $by->id,
        ]);

        return $appointment->fresh();
    }

    /**
     * เลขที่หนังสือถัดไปของปี พ.ศ. นั้น เช่น ZM-2569/0007
     * ล็อกแถวล่าสุดของปีไว้กันสองคนกดพร้อมกันได้เลขซ้ำ (คอลัมน์ unique กันอีกชั้น)
     */
    public function nextNumber(Carbon $date): string
    {
        $prefix = 'ZM-'.($date->year + 543).'/';
        $last = ZoneManagerAppointment::where('appointment_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('appointment_no')
            ->value('appointment_no');

        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * QR Code (SVG) ของลิงก์ใบประกาศออนไลน์ — สร้างฝั่ง server ด้วย BaconQrCode พิมพ์คมทุกขนาด
     */
    public function qrSvg(string $url, int $size = 240): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd
        );

        $svg = (new \BaconQrCode\Writer($renderer))->writeString($url);

        // ตัดหัว XML ออก เพื่อฝังลงใน HTML ได้ตรงๆ
        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }

    /**
     * รหัสตรวจสอบแบบสุ่ม รูปแบบ XXXX-XXXX-XXXX (เดาไม่ได้ อ่านออกเสียง/พิมพ์ตามได้ง่าย)
     */
    public function newVerifyCode(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 12; $i++) {
                $chars .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = implode('-', str_split($chars, 4));
        } while (ZoneManagerAppointment::where('verify_code', $code)->exists());

        return $code;
    }
}
