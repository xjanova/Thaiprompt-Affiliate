<?php

namespace App\Services\Eve;

use App\Support\DirectPayment;
use App\Support\UserManual;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 🎓 คลังบทสอนการใช้งานของน้อง Eve (สปอตไลต์ทีละขั้น)
 *
 * แหล่งความจริงเดียวของ "บทสอน" ทั้งเว็บและแอป — ไฟล์ JSON ใน resources/eve-tours/<กลุ่ม>/<id>.json
 *   - เว็บ: วิดเจ็ต Eve อ่านผ่าน forRoute() แล้วฝังลงหน้า (ไม่เรียก AI เลย)
 *   - แอป: ดึงผ่าน GET /api/v1/eve/tours?platform=app แล้วชี้เป้าด้วย target.app
 *
 * โครงไฟล์ 1 บทสอน:
 *   id, group (คีย์ใน GROUPS = ชื่อโฟลเดอร์), title, summary,
 *   pages: { web: [ชื่อ route], app: [ชื่อจอในแอป] },
 *   steps: [{ id, title, body, target: {web: "<data-tour>", app: "<tourTarget>"},
 *             action: info|input|select|click, require, navigates, optional, platforms, override: {app: {title, body}},
 *             training: {role: seller|rider|any, title, body, app: {title, body}} }]  ← ข้อความที่ใช้แทนเมื่อบังคับสอบก่อนเริ่มงาน (EveTrainingRule)
 *
 * ⚠️ ข้อความทุกขั้นห้ามมีอีโมจิ (เจ้าของสั่ง 2026-12-20) — มีเทสต์ตรวจทุกไฟล์
 */
class EveTourCatalog
{
    public const PLATFORMS = ['web', 'app'];

    public const ACTIONS = ['info', 'input', 'select', 'click'];

    /**
     * เริ่มสอนเองเมื่อเปิดหน้า (เจ้าของสั่ง 2026-12-20: หน้าสมัครที่มาจากลิงก์แนะนำ น้อง Eve ต้องสอนเสมอ แต่กดยกเลิกได้)
     *   always   = ทุกครั้งที่เปิดหน้า (ยกเว้นผู้ใช้กดยกเลิก/เรียนจบแล้วในรอบเบราว์เซอร์นี้)
     *   referral = เฉพาะเมื่อมาจากลิงก์แนะนำ (?ref= หรือมีรหัสผู้ชวนค้างใน session)
     */
    public const AUTOSTART = ['always', 'referral'];

    /** ชื่อกลุ่ม (ลำดับนี้ = ลำดับที่แสดงในเมนู) */
    public const GROUPS = [
        'signup' => 'การสมัคร',
        'order' => 'การสั่งซื้อสินค้า',
        'market' => 'ตลาดไทยพร้อม',
        'member' => 'บัญชีและความปลอดภัย',
        'wallet' => 'กระเป๋าเงิน',
        'service' => 'บริการและการจอง',
        'learn' => 'ช่วยเหลือและเรียนรู้',
        'network' => 'สายงานและคอมมิชชั่น',
        'marketing' => 'เครื่องมือการตลาด',
        'crypto' => 'คริปโตและเหรียญ',
        'shop' => 'ร้านค้า',
        'market-shop' => 'ร้านตลาดไทยพร้อม',
        'rider' => 'ไรเดอร์',
        'provider' => 'รับงานช่างและบริการ',
        'site' => 'หน้าเว็บทั่วไป',
    ];

    private ?array $memo = null;

    /** @var array<string,bool> */
    private array $examActive = [];

    public function __construct(private ?string $dir = null)
    {
        $this->dir = $dir ?? resource_path('eve-tours');
    }

    /**
     * บทสอนดิบทั้งหมด (ยังไม่กรองแพลตฟอร์ม) เรียงตามกลุ่มแล้วตามชื่อไฟล์
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $files = $this->files();
        $stamp = md5(implode('|', array_map(fn ($f) => $f.':'.@filemtime($f), $files)));

        try {
            $tours = Cache::remember('eve:tours:'.$stamp, 600, fn () => $this->load($files));
        } catch (Throwable $e) {
            $tours = $this->load($files);   // แคชล่ม → อ่านไฟล์ตรง (บทสอนต้องไม่หาย)
        }

        return $this->memo = $tours;
    }

    /**
     * บทสอนที่ใช้ได้บนแพลตฟอร์มนี้ — ตัดขั้นของอีกแพลตฟอร์มออก + แปะข้อความเฉพาะแพลตฟอร์ม
     * target กลายเป็น string (ชื่อเป้าของแพลตฟอร์มนี้) หรือ null = การ์ดกลางจอ
     *
     * @return array<int,array<string,mixed>>
     */
    public function forPlatform(string $platform): array
    {
        if (! in_array($platform, self::PLATFORMS, true)) {
            return [];
        }

        $out = [];
        $closed = $platform === 'web' ? DirectPayment::hiddenPages() : [];
        foreach ($this->all() as $tour) {
            // คู่มือแบบเก่าที่ปิดอยู่ (UserManual) และรับชำระเงินตรงที่ยังไม่เปิด (DirectPayment) ไม่ต้องสอน
            $pages = array_filter(
                array_diff($tour['pages'][$platform] ?? [], $closed),
                fn (string $page) => ! UserManual::hides($page, $platform)
            );
            if (empty($pages)) {
                continue;
            }

            $steps = [];
            foreach ($tour['steps'] as $step) {
                $platforms = $step['platforms'] ?? self::PLATFORMS;
                if (! in_array($platform, $platforms, true)) {
                    continue;
                }

                $override = [...$step['override'][$platform] ?? [], ...$this->examText($step, $platform)];
                $steps[] = array_filter([
                    'id' => $step['id'],
                    'title' => $override['title'] ?? $step['title'],
                    'body' => $override['body'] ?? $step['body'],
                    'target' => $step['target'][$platform] ?? null,
                    'action' => $override['action'] ?? ($step['action'] ?? 'info'),
                    'require' => (bool) ($step['require'] ?? false),
                    'navigates' => (bool) ($step['navigates'] ?? false),
                    'optional' => (bool) ($step['optional'] ?? false),
                ], fn ($v) => $v !== null);
            }

            if (empty($steps)) {
                continue;
            }

            $out[] = [
                'id' => $tour['id'],
                'group' => $tour['group'],
                'group_label' => self::GROUPS[$tour['group']] ?? $tour['group'],
                'title' => $tour['title'],
                'summary' => $tour['summary'] ?? '',
                'autostart' => $platform === 'web' ? ($tour['autostart'] ?? null) : null,
                'pages' => array_values($pages),
                'steps' => $steps,
            ];
        }

        return $out;
    }

    /**
     * บทสอนของหน้าเว็บนี้ (ตามชื่อ route) — ใช้ฝังลงหน้าให้กดสอนได้ทันทีไม่ต้องยิง API
     *
     * @return array<int,array<string,mixed>>
     */
    public function forRoute(?string $routeName, string $platform = 'web'): array
    {
        if (! $routeName) {
            return [];
        }

        return array_values(array_filter(
            $this->forPlatform($platform),
            fn ($t) => in_array($routeName, $t['pages'], true)
        ));
    }

    /**
     * สารบัญย่อ (ไม่มีขั้นตอน) — ให้เมนู "อยากให้สอนเรื่องไหน" รู้ว่ามีเรื่องอะไรสอนได้บ้างทั้งระบบ
     *
     * @return array<int,array{id:string,group:string,group_label:string,title:string,summary:string}>
     */
    public function index(string $platform = 'web'): array
    {
        return array_map(fn ($t) => [
            'id' => $t['id'],
            'group' => $t['group'],
            'group_label' => $t['group_label'],
            'title' => $t['title'],
            'summary' => $t['summary'],
        ], $this->forPlatform($platform));
    }

    /**
     * ตรวจรูปแบบไฟล์ 1 บทสอน — คืนรายการปัญหา (ว่าง = ใช้ได้)
     * ใช้ทั้งตอนโหลด (ไฟล์เสียถูกข้าม ไม่ทำให้ทั้งระบบพัง) และในเทสต์
     *
     * @return array<int,string>
     */
    public static function problems(array $tour): array
    {
        $p = [];
        foreach (['id', 'group', 'title'] as $k) {
            if (! is_string($tour[$k] ?? null) || trim($tour[$k]) === '') {
                $p[] = "missing {$k}";
            }
        }
        if (isset($tour['group']) && ! array_key_exists($tour['group'], self::GROUPS)) {
            $p[] = 'unknown group '.$tour['group'];
        }
        if (isset($tour['autostart']) && ! in_array($tour['autostart'], self::AUTOSTART, true)) {
            $p[] = 'bad autostart';
        }
        if (! is_array($tour['pages'] ?? null) || empty(array_filter($tour['pages']))) {
            $p[] = 'pages empty';
        }
        if (! is_array($tour['steps'] ?? null) || empty($tour['steps'])) {
            $p[] = 'steps empty';

            return $p;
        }

        $ids = [];
        foreach ($tour['steps'] as $i => $s) {
            $label = 'step '.($s['id'] ?? $i);
            if (! is_string($s['id'] ?? null) || $s['id'] === '') {
                $p[] = "{$label}: missing id";
            } elseif (isset($ids[$s['id']])) {
                $p[] = "{$label}: duplicate id";
            } else {
                $ids[$s['id']] = true;
            }
            foreach (['title', 'body'] as $k) {
                if (! is_string($s[$k] ?? null) || trim($s[$k]) === '') {
                    $p[] = "{$label}: missing {$k}";
                }
            }
            $action = $s['action'] ?? 'info';
            if (! in_array($action, self::ACTIONS, true)) {
                $p[] = "{$label}: bad action {$action}";
            }
            if ($action !== 'info' && empty($s['target'])) {
                $p[] = "{$label}: action {$action} needs a target";
            }
            if (isset($s['training']) && (! in_array($s['training']['role'] ?? null, [...EveTrainingRule::ROLES, EveTrainingRule::ANY], true)
                || ! is_string($s['training']['body'] ?? null) || trim($s['training']['body']) === '')) {
                $p[] = "{$label}: bad training";
            }
            foreach ($s['platforms'] ?? [] as $pf) {
                if (! in_array($pf, self::PLATFORMS, true)) {
                    $p[] = "{$label}: bad platform {$pf}";
                }
            }
        }

        return $p;
    }

    /**
     * ข้อความของขั้นนี้ตอนที่บังคับสอบก่อนเปิดร้าน/รับงาน (ปิดกฎเมื่อไร กลับไปใช้ข้อความเดิมเอง)
     *
     * @param  array<string,mixed>  $step
     * @return array<string,string>
     */
    private function examText(array $step, string $platform): array
    {
        $role = $step['training']['role'] ?? null;
        if ($role === null) {
            return [];
        }
        $this->examActive[$role] ??= app(EveTrainingRule::class)->active($role);

        return $this->examActive[$role]
            ? array_intersect_key([...$step['training'], ...$step['training'][$platform] ?? []], ['title' => 1, 'body' => 1])
            : [];
    }

    /** @return array<int,string> */
    private function files(): array
    {
        if (! is_dir($this->dir)) {
            return [];
        }

        $files = glob($this->dir.'/*/*.json') ?: [];
        sort($files);

        return $files;
    }

    /**
     * @param  array<int,string>  $files
     * @return array<int,array<string,mixed>>
     */
    private function load(array $files): array
    {
        $tours = [];
        $seen = [];
        foreach ($files as $file) {
            $tour = json_decode((string) @file_get_contents($file), true);
            if (! is_array($tour)) {
                Log::warning('EveTourCatalog: invalid JSON', ['file' => basename($file)]);

                continue;
            }
            $problems = self::problems($tour);
            if ($problems || isset($seen[$tour['id']])) {
                Log::warning('EveTourCatalog: skipped tour', ['file' => basename($file), 'problems' => $problems ?: ['duplicate id']]);

                continue;
            }
            $seen[$tour['id']] = true;
            $tours[] = $tour;
        }

        $order = array_flip(array_keys(self::GROUPS));
        usort($tours, fn ($a, $b) => ($order[$a['group']] ?? 99) <=> ($order[$b['group']] ?? 99));

        return $tours;
    }
}
