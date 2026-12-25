<?php

namespace App\Services\Eve;

use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\User;
use App\Services\ConsumerTreeReadService;
use App\Services\Eve\Concerns\FormatsForPrompt;
use App\Services\ManagementTreeService;
use App\Support\GpPayoutLedger;
use Illuminate\Support\Facades\Schema;

/**
 * 🌳 สมองเรื่อง "สายงานและผัง" ของน้อง Eve — ตอบตัวเลขจริงของสมาชิกคนที่กำลังคุย
 *
 * ระบบมี 2 ผัง: ผังผู้บริโภค (PV 5 ชั้น) และผังผู้บริหาร (ค่าบริหารจาก GP 20 ชั้น เฉพาะนักธุรกิจ)
 * ตัวเลขทั้งหมดมาจาก service ตัวเดียวกับหน้าเว็บ/แอป → คำตอบของ Eve ตรงกับหน้าที่ลูกค้าเปิดดูเสมอ
 *
 * 🔒 ข้อมูลของสมาชิกคนอื่น:
 *   - ให้ได้เฉพาะคนที่อยู่ "ใต้สายของลูกค้าคนนี้" (service ค้นจากสายล่างของเขาเท่านั้น) + คนที่แนะนำเขาโดยตรง
 *   - มีแค่ ชื่อ / รหัสสมาชิก / ชั้น / PV เดือนนี้ / สถานะรักษายอด / ประเภท — ห้ามมีเบอร์ อีเมล หรือรายได้
 *   - ดึงชื่อคนอื่นเข้า prompt เฉพาะตอนที่ลูกค้าถามถึงคนนั้น หรือถามว่ามีใครบ้าง
 */
class EveNetworkBrain
{
    use FormatsForPrompt;

    /** สายล่างใหญ่กว่านี้ไม่ไล่เทียบชื่อจากประโยค (ให้พิมพ์รหัสสมาชิกแทน) กันคำขอเดียวกินเครื่อง */
    private const NAME_SCAN_LIMIT = 5000;

    /** จำนวนคนสูงสุดที่บอกได้ต่อหนึ่งคำตอบ */
    private const MAX_PEOPLE = 3;

    /** จำนวนชื่อสูงสุดเวลาถามว่า "ในทีมมีใครบ้าง" */
    private const MAX_ROSTER = 10;

    /** ชื่อที่ตรงกับคำทั่วไปของระบบ — ห้ามตีความว่าเป็นชื่อคน */
    private const NOT_A_NAME = ['สายงาน', 'ทีมงาน', 'สมาชิก', 'ลูกทีม', 'แม่ทีม', 'ผู้แนะนำ', 'นักธุรกิจ', 'ผู้บริโภค', 'ค่าคอม', 'admin', 'test', 'user', 'member'];

    private const RETENTION_TH = ['ok' => 'รักษายอดแล้ว', 'warn' => 'อยู่ในช่วงผ่อนผัน', 'bad' => 'ยังไม่ถึงเกณฑ์รักษายอด'];

    public function __construct(
        private readonly ConsumerTreeReadService $consumerTree,
        private readonly ManagementTreeService $managementTree,
    ) {}

    /**
     * ภาพรวมสายงานของลูกค้าคนนี้ (ไม่ขึ้นกับข้อความ → แคชได้)
     *
     * @return array<int,string>
     */
    public function summaryLines(User $user): array
    {
        if (! Schema::hasTable('mlm_members')) {
            return [];
        }

        $me = $this->memberOf($user);
        if (! $me) {
            return [
                'สายงาน: บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน (ยังไม่มีรหัสสมาชิก) จึงยังไม่มีผังและยังรับคอมมิชชั่นสายงานไม่ได้ '
                    .'→ แนะนำให้แจ้งทีมงานผ่านตั๋วช่วยเหลือให้เปิดรหัสสมาชิก',
            ];
        }

        $lines = [sprintf(
            'สายงานของลูกค้า: รหัสสมาชิก %s · ประเภท %s · สถานะ %s',
            $this->safeText($me->member_code, 30),
            $me->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค',
            $me->status === 'active' ? 'ใช้งานอยู่' : 'ไม่ได้ใช้งาน'
        )];

        $sponsor = $me->originalSponsor ?: $me->sponsor;
        $lines[] = $sponsor
            ? sprintf('ผู้แนะนำของลูกค้า: %s (รหัส %s)', $this->safeText($sponsor->user?->name) ?: 'ไม่มีชื่อ', $this->safeText($sponsor->member_code, 30))
            : 'ผู้แนะนำของลูกค้า: ไม่มี (อยู่บนสุดของสาย)';

        return array_merge($lines, $this->consumerLines($me), $this->managementLines($me));
    }

    /**
     * คำตอบที่ขึ้นกับข้อความ: ถามถึงคนในสายเป็นรายคน หรือถามว่าในทีมมีใครบ้าง
     *
     * @return array<int,string>
     */
    public function peopleLines(User $user, string $message): array
    {
        if (! Schema::hasTable('mlm_members')) {
            return [];
        }

        $me = $this->memberOf($user);
        if (! $me) {
            return [];
        }

        $codes = $this->codesIn($message, (string) $me->member_code);
        if ($codes !== []) {
            return $this->linesForCodes($me, $codes);
        }

        $named = $this->linesForNames($me, $message);
        if ($named !== []) {
            return $named;
        }

        return $this->asksWho($message) ? $this->rosterLines($me, $message) : [];
    }

    /**
     * ค่าบริหารสายงาน (ส่วนแบ่งจาก GP) ที่จ่ายเข้ากระเป๋าแล้ว — บัญชีเดียวกับหน้าผังผู้บริหาร
     *
     * @return array{month: float, all: float}
     */
    public function managementPayout(int $userId): array
    {
        $sum = fn (bool $thisMonth): float => (float) GpPayoutLedger::query(fn ($q) => $q
            ->where('user_id', $userId)
            ->where('role', GpSplitPayout::ROLE_MANAGEMENT)
            ->where('status', GpSplitPayout::STATUS_PAID)
            ->when($thisMonth, fn ($w) => $w->where('created_at', '>=', now()->startOfMonth())))
            ->sum('amount');

        return ['month' => round($sum(true), 2), 'all' => round($sum(false), 2)];
    }

    /**
     * 🛍️ ผังผู้บริโภค (PV)
     *
     * @return array<int,string>
     */
    private function consumerLines(MlmMember $me): array
    {
        $s = $this->consumerTree->summary($me);
        $direct = $this->consumerTree->directStats($me);

        $perLevel = [];
        foreach ($s['level_counts'] as $level => $count) {
            $perLevel[] = "ชั้น {$level} มี {$count} คน";
        }

        return [
            sprintf('ผังผู้บริโภค (PV): ในสาย %d คน (%s)', $s['team_total'], implode(' · ', $perLevel)),
            sprintf(
                'ลูกทีมตรง (ชั้น 1): ทั้งหมด %d คน · ใช้งานอยู่ %d · ไม่ได้ใช้งาน %d · เข้าใหม่เดือนนี้ %d',
                $direct['total'], $direct['active'], $direct['inactive'], $direct['this_month']
            ),
            sprintf(
                'PV เดือนนี้: ของตัวเอง %s · ของทีม %s · คอมมิชชั่นจากผังนี้เดือนนี้ %s',
                $this->num($s['personal_pv']), $this->num($s['team_pv']), $this->baht($s['commission_month'])
            ),
            $this->retentionLine($s['retention']),
        ];
    }

    /**
     * สถานะรักษายอดของลูกค้าเอง
     *
     * @param  array<string,mixed>  $r  จาก MlmRetentionHelper::getRetentionStatus
     */
    private function retentionLine(array $r): string
    {
        if (! $r['retention_enabled']) {
            return 'การรักษายอด: ตอนนี้ระบบไม่บังคับรักษายอด';
        }

        $need = $this->num($r['required_pv']);

        return match ($r['status']) {
            'active' => "การรักษายอดเดือนนี้: ผ่านแล้ว (เกณฑ์ {$need} PV ต่อเดือน)",
            'grace_period' => sprintf(
                'การรักษายอดเดือนนี้: อยู่ในช่วงผ่อนผัน %d วันหลังซื้อครั้งล่าสุด ยังขาดอีก %s PV (เกณฑ์ %s PV ต่อเดือน)',
                $r['grace_days'], $this->num($r['remaining_pv']), $need
            ),
            default => ($r['member_status'] !== 'active' || ! $r['is_qualified'])
                ? 'การรักษายอดเดือนนี้: ยังไม่ผ่าน เพราะสถานะสมาชิกไม่ได้ใช้งาน → แนะนำให้แจ้งทีมงานผ่านตั๋วช่วยเหลือ'
                : sprintf(
                    'การรักษายอดเดือนนี้: ยังไม่ผ่าน ขาดอีก %s PV (เกณฑ์ %s PV ต่อเดือน) ช่วงที่ไม่ผ่านจะไม่ได้รับคอมมิชชั่นจากผังผู้บริโภค',
                    $this->num($r['remaining_pv']), $need
                ),
        };
    }

    /**
     * 👑 ผังผู้บริหาร (ค่าบริหารสายงานจาก GP)
     *
     * @return array<int,string>
     */
    private function managementLines(MlmMember $me): array
    {
        if (! $me->isBusiness()) {
            return ['ผังผู้บริหาร: ลูกค้ายังเป็นผู้บริโภค จึงยังไม่มีผังนี้และยังไม่ได้ค่าบริหารสายงาน → อัปเกรดได้ทันทีโดยพิมพ์บอกว่า "อัปเกรดเป็นนักธุรกิจ"'];
        }

        $s = $this->managementTree->summaryFor($me);
        $filled = array_filter($s['levels']);
        $perLevel = [];
        foreach (array_slice($filled, 0, 8, true) as $level => $count) {
            $perLevel[] = "ชั้น {$level} มี {$count} คน";
        }
        if (count($filled) > 8) {
            $perLevel[] = 'ลึกสุดชั้น '.array_key_last($filled);
        }

        $lines = [sprintf(
            'ผังผู้บริหาร: นักธุรกิจในสาย %d คน%s · เป็นนักธุรกิจตั้งแต่ %s',
            $s['total_downline'],
            $perLevel !== [] ? ' ('.implode(' · ', $perLevel).')' : '',
            $this->thaiDate($s['business_since'])
        )];

        if ($s['management_parent']) {
            $lines[] = sprintf(
                'หัวหน้าสายในผังผู้บริหาร: %s (รหัส %s)',
                $this->safeText($s['management_parent']['name']) ?: 'ไม่มีชื่อ',
                $this->safeText($s['management_parent']['member_code'], 30)
            );
        }

        $lines[] = sprintf(
            'ค่าบริหารสายงานที่ได้รับแล้ว: เดือนนี้ %s · รวมทั้งหมด %s',
            $this->baht($s['payouts']['this_month']), $this->baht($s['payouts']['all_time'])
        );

        return $lines;
    }

    /**
     * ถามด้วยรหัสสมาชิก — ไม่พบในสาย = บอกว่าไม่พบ ห้ามบอกว่ารหัสนั้นมีอยู่จริงที่อื่น
     *
     * @param  array<int,string>  $codes
     * @return array<int,string>
     */
    private function linesForCodes(MlmMember $me, array $codes): array
    {
        $lines = [];
        foreach (array_slice($codes, 0, self::MAX_PEOPLE) as $code) {
            $row = collect($this->consumerTree->search($me, $code))
                ->first(fn ($r) => $this->sameCode((string) $r['code'], $code));

            $management = collect($this->managementTree->searchDownline($me, $code))
                ->first(fn ($r) => $this->sameCode((string) $r['member_code'], $code));

            if ($row) {
                $lines[] = $this->personLine($row, $management['level'] ?? null);
            } elseif ($management) {
                $lines[] = sprintf(
                    'สมาชิกที่ถามถึง: %s (รหัส %s) อยู่ในผังผู้บริหารชั้นที่ %d · เป็นนักธุรกิจตั้งแต่ %s',
                    $this->safeText($management['name']) ?: 'ไม่มีชื่อ',
                    $this->safeText($management['member_code'], 30),
                    $management['level'],
                    $this->thaiDate($management['business_since'])
                );
            } else {
                $lines[] = 'รหัส '.$this->safeText($code, 20).' ไม่อยู่ในสายงานของลูกค้าคนนี้ '
                    .'→ บอกว่าไม่พบในสายงานของเขา และข้อมูลของคนนอกสายดูให้ไม่ได้';
            }
        }

        return $lines;
    }

    /**
     * ถามด้วยชื่อ — เทียบ "ชื่อของคนในสาย" กับประโยคที่พิมพ์มา
     *
     * ภาษาไทยไม่เว้นวรรค ตัดชื่อออกจากประโยคตรงๆ ไม่ได้ ("สมชายอยู่ชั้นไหน")
     * จึงไล่กลับด้าน: มีคนในสายคนไหนที่ชื่ออยู่ในประโยคนี้บ้าง (ค้นนอกสายไม่ได้โดยโครงสร้าง)
     *
     * @return array<int,string>
     */
    private function linesForNames(MlmMember $me, string $message): array
    {
        $ids = collect($this->consumerTree->downlineLevels($me))->flatten()->all();
        if ($ids === [] || count($ids) > self::NAME_SCAN_LIMIT) {
            return [];
        }

        $haystack = $this->squash($message);
        $hits = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = MlmMember::query()
                ->join('users', 'users.id', '=', 'mlm_members.user_id')
                ->whereIn('mlm_members.id', $chunk)
                ->get(['mlm_members.member_code', 'users.name as user_name']);

            foreach ($rows as $row) {
                $full = $this->squash((string) $row->user_name);
                $first = $this->firstName((string) $row->user_name);
                if (mb_strlen($full) >= 3 && ! in_array($full, self::NOT_A_NAME, true) && str_contains($haystack, $full)) {
                    $hits[$row->member_code] = 1000 + mb_strlen($full);   // ตรงทั้งชื่อ-นามสกุล ชนะชื่อหน้าอย่างเดียว
                } elseif (mb_strlen($first) >= 3 && ! in_array($first, self::NOT_A_NAME, true) && str_contains($haystack, $first)) {
                    $hits[$row->member_code] = mb_strlen($first);
                }
            }
        }
        if ($hits === []) {
            return [];
        }

        arsort($hits);
        $best = reset($hits);
        $codes = array_keys(array_filter($hits, fn ($score) => $score === $best || $best < 1000));

        $lines = $this->linesForCodes($me, array_map('strval', array_slice($codes, 0, self::MAX_PEOPLE)));
        if (count($codes) > self::MAX_PEOPLE) {
            $lines[] = 'ยังมีคนชื่อคล้ายกันในสายอีก '.(count($codes) - self::MAX_PEOPLE).' คน → ให้ลูกค้าบอกรหัสสมาชิกเพื่อให้ตรงคน';
        }

        return $lines;
    }

    /**
     * รายชื่อลูกทีมตรง — เฉพาะตอนถามว่ามีใครบ้าง / ใครยังไม่รักษายอด
     *
     * @return array<int,string>
     */
    private function rosterLines(MlmMember $me, string $message): array
    {
        $members = collect($this->consumerTree->children($me, null)['members'] ?? []);
        if ($members->isEmpty()) {
            return ['ลูกทีมตรงของลูกค้า: ยังไม่มี → แนะนำหน้า "ลิงก์แนะนำเพื่อน" ให้คัดลอกลิงก์ไปชวน'];
        }

        $onlyBehind = (bool) preg_match('/(ยังไม่(รักษา|ถึง|ผ่าน|ซื้อ|active)|ไม่(รักษา|ผ่าน|แอคทีฟ|active)|ขาดยอด|หลุด|ค้างยอด)/iu', $message);
        $shown = $onlyBehind ? $members->filter(fn ($m) => $m['status'] !== 'ok') : $members;
        if ($shown->isEmpty()) {
            return ['ลูกทีมตรงของลูกค้ารักษายอดเดือนนี้ครบทุกคนแล้ว'];
        }

        $names = $shown->take(self::MAX_ROSTER)->map(fn ($m) => sprintf(
            '%s (%s, %s PV, %s)',
            $this->safeText($m['name'], 40) ?: 'ไม่มีชื่อ',
            $this->safeText($m['code'], 30),
            $this->num($m['pv']),
            self::RETENTION_TH[$m['status']] ?? $m['status']
        ))->implode(' · ');

        return [sprintf(
            '%s %d คน%s: %s',
            $onlyBehind ? 'ลูกทีมตรงที่ยังไม่รักษายอดเดือนนี้' : 'ลูกทีมตรงของลูกค้า',
            $shown->count(),
            $shown->count() > self::MAX_ROSTER ? ' (แสดง '.self::MAX_ROSTER.' คนแรก ดูครบได้ที่หน้าทีมของฉัน)' : '',
            $names
        )];
    }

    /**
     * @param  array<string,mixed>  $row  จาก ConsumerTreeReadService::search
     */
    private function personLine(array $row, ?int $managementLevel): string
    {
        $via = array_slice((array) ($row['path'] ?? []), 0, -1);   // ตัวสุดท้ายคือเจ้าตัวเอง

        return sprintf(
            'สมาชิกที่ถามถึง: %s (รหัส %s) อยู่ชั้นที่ %d ในผังผู้บริโภคของลูกค้า%s · ประเภท %s · PV เดือนนี้ %s · %s%s',
            $this->safeText($row['name']) ?: 'ไม่มีชื่อ',
            $this->safeText($row['code'], 30),
            $row['level'],
            $via !== [] ? ' (ต่อผ่านรหัส '.$this->safeText(implode(' > ', $via), 120).')' : ' (ลูกทีมตรง)',
            $row['type'] === 'business' ? 'นักธุรกิจ' : 'ผู้บริโภค',
            $this->num($row['pv']),
            self::RETENTION_TH[$row['status']] ?? $row['status'],
            $managementLevel !== null ? " · อยู่ชั้นที่ {$managementLevel} ในผังผู้บริหาร" : ''
        );
    }

    private function memberOf(User $user): ?MlmMember
    {
        return MlmMember::with(['sponsor.user:id,name', 'originalSponsor.user:id,name'])
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * รหัสสมาชิกที่พิมพ์มาในข้อความ (รับทั้ง MLMxxxxxxxx และแบบตัดคำนำหน้า) — ไม่นับรหัสของตัวเอง
     *
     * @return array<int,string>
     */
    private function codesIn(string $message, string $ownCode): array
    {
        preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9]{6,20}(?![A-Za-z0-9])/', $message, $m);

        return array_values(array_unique(array_filter(
            array_map('strtoupper', $m[0]),
            fn (string $c) => ! $this->sameCode($ownCode, $c)
                && ! ctype_digit($c)   // ตัวเลขล้วน = เบอร์โทร/ยอดเงิน ไม่ใช่รหัสสมาชิก
                && (preg_match('/^MLM[A-Z0-9]+$/', $c) || preg_match('/\d/', $c))
        )));
    }

    private function sameCode(string $stored, string $typed): bool
    {
        $strip = fn (string $c) => preg_replace('/^MLM/', '', strtoupper(trim($c)));

        return $strip($stored) !== '' && $strip($stored) === $strip($typed);
    }

    private function asksWho(string $message): bool
    {
        return (bool) preg_match('/(ใคร|รายชื่อ|คนไหน|ชื่ออะไร|มีชื่อ)/u', $message);
    }

    private function squash(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $text) ?? $text);
    }

    private function firstName(string $name): string
    {
        $name = trim(preg_replace('/^(นางสาว|นาง|นาย|น\.?ส\.?|ด\.?ช\.?|ด\.?ญ\.?|คุณ|mrs?\.?|miss|ms\.?)\s*/iu', '', trim($name)) ?? $name);

        return $this->squash((string) (preg_split('/\s+/u', $name)[0] ?? ''));
    }
}
