<?php

namespace App\Http\Controllers\Api\Admin\Finance;

use App\Http\Controllers\Admin\WalletTopupSlipController;
use App\Http\Controllers\Api\Admin\Finance\Concerns\ReviewsMoney;
use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Services\Payment\CompanyBankAccount;
use App\Services\PaymentGatewayService;
use App\Support\SafeLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * 💵 แอปแอดมิน: ตรวจสลิปเติมเงินที่ระบบตัดสินเองไม่ได้ (/api/admin/finance/topup-slips)
 *
 * - ปุ่มทุกปุ่มเรียกเมธอดของหน้าเว็บ (WalletTopupSlipController) ตรง ๆ → กฎเงินมีที่เดียว ล็อกแถวเหมือนกัน
 * - บิลหนึ่งใบมีได้หลายสลิป: ใบล่าสุดอยู่ที่ slip_path / slip_check · ใบก่อนหน้าอยู่ใน slip_history (ถ้ามี)
 *   ไฟล์นี้อ่านได้ทั้งบิลแบบใบเดียวและหลายใบ
 * - slips_key = ลายนิ้วมือของสลิปที่แอดมินเห็น · ลูกค้าแนบใบใหม่ระหว่างดู → 409 NEW_SLIP ให้ดูใบใหม่ก่อน
 */
class TopupSlipsController extends Controller
{
    use ReviewsMoney;

    public const TABS = ['pending', 'overpaid', 'recent'];

    private const DECISIONS = [
        'approved' => 'ผ่านครบ',
        'review' => 'รอคนตรวจ',
        'duplicate' => 'สลิปซ้ำ',
    ];

    private const STATUSES = [
        'pending' => 'รอตรวจ', 'processing' => 'รอตรวจ', 'completed' => 'เติมเงินแล้ว', 'failed' => 'ปฏิเสธแล้ว',
    ];

    /**
     * GET ?tab=pending|overpaid|recent&page=&per_page=
     */
    public function index(Request $request, CompanyBankAccount $company): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, ['tab' => 'nullable|in:'.implode(',', self::TABS)] + $this->pagingRules());
        $tab = $data['tab'] ?? 'pending';

        $query = $this->bills()->with('user:id,name,member_number');
        match ($tab) {
            'pending' => $query->whereIn('status', ['pending', 'processing'])->oldest()->oldest('id'),
            'overpaid' => $query->whereKey($this->overpaidIds())->latest()->latest('id'),
            'recent' => $query->whereIn('status', ['completed', 'failed'])->latest('updated_at')->latest('id'),
        };
        $page = $query->paginate((int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (PaymentTransaction $t) => $this->row($t))->all(), [
            'counts' => [
                'pending' => $this->bills()->whereIn('status', ['pending', 'processing'])->count(),
                'overpaid' => $tab === 'overpaid' ? $page->total() : count($this->overpaidIds()),
            ],
            'company_account' => $this->companyAccount($company),
        ]);
    }

    /**
     * GET /{id}
     */
    public function show(Request $request, CompanyBankAccount $company, int $id): JsonResponse
    {
        $this->authorizeMoney($request);
        $bill = $this->bills()->with('user:id,name,member_number')->find($id);

        return $bill === null
            ? $this->notFound('ไม่พบบิลเติมเงินนี้')
            : $this->ok($this->row($bill, detail: true) + ['company_account' => $this->companyAccount($company)]);
    }

    /**
     * GET /{id}/slips/{no} — รูปสลิป (มีชื่อ/เลขบัญชีผู้โอน ห้าม cache สาธารณะ)
     */
    public function image(Request $request, int $id, int $no): Response
    {
        $this->authorizeMoney($request);
        $slip = self::slips($this->bills()->find($id)?->metadata)[$no - 1] ?? null;
        $disk = $slip === null ? null : Storage::disk($slip['disk']);

        if ($disk === null || $slip['path'] === '' || ! $disk->exists($slip['path'])) {
            return $this->notFound('ไม่พบรูปสลิป');
        }

        return $disk->response($slip['path'], null, [
            'Content-Type' => $disk->mimeType($slip['path']) ?: 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * POST /{id}/approve  body: { slips_key, credit_amount? } — เติมเงินเข้ากระเป๋าลูกค้า
     */
    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->act($request, $id, 'approve', ['credit_amount' => 'nullable|numeric|min:1'], needsKey: true);
    }

    /**
     * POST /{id}/reject  body: { slips_key, reason } — ลูกค้าเห็นเหตุผล
     */
    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->act($request, $id, 'reject', ['reason' => 'required|string|min:3|max:500'], needsKey: true);
    }

    /**
     * POST /{id}/recheck — ส่งสลิปใบล่าสุดให้ SlipOK ตรวจอีกรอบ (ผ่านครบ = เติมเงินเอง)
     */
    public function recheck(Request $request, int $id): JsonResponse
    {
        return $this->act($request, $id, 'recheck', []);
    }

    /**
     * POST /{id}/resolve-overpay  body: { note? } — จัดการส่วนที่โอนเกินนอกระบบแล้ว
     */
    public function resolveOverpay(Request $request, int $id): JsonResponse
    {
        return $this->act($request, $id, 'resolveOverpay', ['note' => 'nullable|string|max:300']);
    }

    /**
     * ส่งต่อให้หน้าเว็บทำจริง แล้วแปลงข้อความ flash เป็นคำตอบของแอป
     *
     * @param  array<string, string>  $rules
     */
    private function act(Request $request, int $id, string $action, array $rules, bool $needsKey = false): JsonResponse
    {
        $this->authorizeMoney($request);
        $data = $this->validateInput($request, $rules + ($needsKey ? ['slips_key' => 'required|string|size:64'] : []), [
            'slips_key.*' => 'ข้อมูลหน้าตรวจไม่ครบ กรุณาเปิดบิลนี้ใหม่',
            'reason.*' => 'กรุณาระบุเหตุผล 3–500 ตัวอักษร (ลูกค้าเห็นข้อความนี้)',
            'credit_amount.*' => 'ยอดเติมต้องเป็นตัวเลขอย่างน้อย 1 บาท',
        ]);

        $bill = $this->bills()->find($id);
        if ($bill === null) {
            return $this->notFound('ไม่พบบิลเติมเงินนี้');
        }

        $slips = self::slips($bill->metadata);
        if ($needsKey && ! hash_equals(self::slipsKey($slips), $data['slips_key'])) {
            return $this->fail('ลูกค้าเพิ่งแนบสลิปใบใหม่ ดูใบใหม่ก่อนตัดสิน', 'NEW_SLIP', 409, $this->row($bill->load('user:id,name,member_number'), detail: true));
        }
        // หน้าเว็บรุ่นที่รองรับหลายสลิปเช็คซ้ำในล็อกอีกชั้นด้วยจำนวนนี้
        $request->merge(['slips_seen' => count($slips)]);

        app('session.store')->forget(['success', 'info', 'error']); // กันข้อความของคำขอก่อนหน้า (worker ที่ใช้ซ้ำ)
        try {
            $response = app()->call([app(WalletTopupSlipController::class), $action], ['request' => $request, 'id' => $id]);
        } catch (ValidationException $e) {
            return $this->fail((string) collect($e->errors())->flatten()->first(), 'VALIDATION_ERROR', 422, null, $e->errors());
        } catch (\Throwable $e) {
            return $this->serverError('topup_slip_'.$action, $e, ['bill_id' => $id]);
        }

        $flash = $response instanceof RedirectResponse ? $response->getSession() : null;
        $fresh = $this->row($this->bills()->with('user:id,name,member_number')->findOrFail($id), detail: true);
        Log::info('AdminApp money: topup slip '.$action, ['bill_id' => $id, 'admin_id' => $request->user()->id, 'status' => $fresh['status']]);

        foreach (['success', 'info'] as $kind) {
            if (($message = $flash?->get($kind)) !== null) {
                return $this->ok($fresh, (string) $message);
            }
        }
        if (($message = $flash?->get('error')) !== null) {
            return $this->fail((string) $message, 'NOT_ALLOWED', 409, $fresh);
        }

        return $this->serverError('topup_slip_'.$action, new \RuntimeException('web action returned no message'), ['bill_id' => $id]);
    }

    /**
     * สลิปทุกใบของบิล เก่า → ใหม่ (รูปแบบเดียวกับที่หน้าเว็บเก็บ)
     *
     * @param  array<string, mixed>|null  $meta
     * @return list<array{path: string, disk: string, attached_at: string|null, check: array<string, mixed>}>
     */
    private static function slips(?array $meta): array
    {
        $rows = array_values(array_filter((array) ($meta['slip_history'] ?? []), 'is_array'));
        if (! empty($meta['slip_path']) || ! empty($meta['slip_check'])) {
            $rows[] = [
                'path' => $meta['slip_path'] ?? '', 'disk' => $meta['slip_disk'] ?? 'local',
                'attached_at' => $meta['slip_attached_at'] ?? null, 'check' => $meta['slip_check'] ?? [],
            ];
        }

        return array_map(fn (array $r) => [
            'path' => (string) ($r['path'] ?? ''),
            'disk' => (string) ($r['disk'] ?? 'local'),
            'attached_at' => $r['attached_at'] ?? null,
            'check' => (array) ($r['check'] ?? []),
        ], $rows);
    }

    /**
     * @param  list<array{path: string, disk: string, attached_at: string|null, check: array<string, mixed>}>  $slips
     */
    private static function slipsKey(array $slips): string
    {
        return hash('sha256', implode("\x1F", array_column($slips, 'path')));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PaymentTransaction $t, bool $detail = false): array
    {
        $meta = $t->metadata ?? [];
        $slips = self::slips($meta);
        $latest = $slips === [] ? [] : $slips[count($slips) - 1]['check'];
        $requested = round((float) data_get($meta, 'original_amount', $t->amount), 2);
        $open = in_array($t->status, ['pending', 'processing'], true);
        $overpay = (float) data_get($meta, 'overpay.amount', 0);

        $row = [
            'id' => (int) $t->id,
            'code' => (string) $t->transaction_id,
            'user' => $this->personRef($t->user),
            'amount' => $requested,
            'slip_amount' => isset($latest['slip_amount']) ? round((float) $latest['slip_amount'], 2) : null,
            'status' => $t->status,
            'status_label' => self::STATUSES[$t->status] ?? $t->status,
            'check' => $this->check($latest),
            'slips_count' => count($slips),
            'created_at' => $this->iso($t->created_at),
            'updated_at' => $this->iso($t->updated_at),
            'waiting_minutes' => $open ? $this->minutesSince($t->created_at) : null,
            'overpay' => $overpay > 0 || (int) data_get($meta, 'overpay.other_slips', 0) > 0 ? [
                'amount' => round($overpay, 2),
                'other_slips' => (int) data_get($meta, 'overpay.other_slips', 0),
                'resolved' => ! empty(data_get($meta, 'overpay.resolved_at')),
            ] : null,
            'decided_by' => data_get($meta, 'admin_approval.name') ?? data_get($meta, 'rejected.name'),
            'reject_reason' => data_get($meta, 'rejected.reason'),
        ];
        if (! $detail) {
            return $row;
        }

        return $row + [
            'slips_key' => self::slipsKey($slips),
            // เพดานที่ใส่เองได้ (หน้าเว็บตรวจซ้ำอีกครั้งตอนอนุมัติ)
            'credit_max' => $this->creditCap($meta, $requested),
            'slips' => array_map(fn (int $i, array $s) => [
                'no' => $i + 1,
                'image_url' => $s['path'] === '' ? null : route('api.admin.finance.topup-slips.image', ['id' => $t->id, 'no' => $i + 1]),
                'attached_at' => $s['attached_at'],
                'check' => $this->check($s['check']),
            ], array_keys($slips), $slips),
            'actions' => [
                'can_decide' => $open,
                'can_recheck' => $open && $slips !== [],
                'can_resolve_overpay' => $t->status === 'completed' && ! empty($meta['overpay']) && empty(data_get($meta, 'overpay.resolved_at')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function creditCap(array $meta, float $requested): float
    {
        // คลาสนี้มาพร้อมบิลหลายสลิป — ยังไม่มี = บิลใบเดียว ใช้กฎเดิมของหน้าเว็บ
        $many = 'App\\Support\\Wallet\\TopupSlips';

        return class_exists($many)
            ? (float) $many::creditCap($meta, $requested)
            : max($requested, round((float) data_get($meta, 'slip_check.slip_amount', 0), 2));
    }

    /**
     * @param  array<string, mixed>  $check
     * @return array<string, mixed>|null null = ระบบยังไม่ได้ตรวจ
     */
    private function check(array $check): ?array
    {
        if (empty($check['decision'])) {
            return null;
        }

        return [
            'decision' => (string) $check['decision'],
            'label' => self::DECISIONS[$check['decision']] ?? 'รอคนตรวจ',
            'reason' => $check['reason'] ?? null,
            'amount' => isset($check['slip_amount']) ? round((float) $check['slip_amount'], 2) : null,
            'sender_name' => $check['sender_name'] ?? null,
            'receiver_name' => $check['receiver_name'] ?? null,
            'receiver_account' => $check['receiver_account'] ?? null,
            'reference' => $check['trans_ref'] ?? null,
            'transferred_at' => $check['trans_timestamp'] ?? null,
            'checked_at' => $check['checked_at'] ?? null,
        ];
    }

    /**
     * บัญชีบริษัทที่เงินต้องเข้า — ให้แอดมินเทียบกับสลิป
     *
     * @return array<string, mixed>|null
     */
    private function companyAccount(CompanyBankAccount $company): ?array
    {
        try {
            $a = $company->resolve();
        } catch (\Throwable $e) {
            Log::warning('AdminApp money: อ่านบัญชีบริษัทไม่ได้', ['error' => SafeLog::exceptionMessage($e)]);

            return null;
        }

        return $a === null ? null : [
            'bank_name' => $a['bank_name'] ?? null,
            'account_number' => $a['account_number'] ?? null,
            'account_name' => $a['account_name'] ?? null,
        ];
    }

    /**
     * เติมแล้วแต่มีส่วนเกินที่ยังไม่มีใครจัดการ (นิยามเดียวกับหน้าเว็บ: 90 วันล่าสุด กรองใน PHP)
     *
     * @return array<int, int>
     */
    private function overpaidIds(): array
    {
        return $this->bills()
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(90))
            ->latest()
            ->limit(300)
            ->get(['id', 'metadata'])
            ->filter(fn (PaymentTransaction $t) => empty(data_get($t->metadata, 'overpay.resolved_at'))
                && ((float) data_get($t->metadata, 'overpay.amount', 0) >= 1 || (int) data_get($t->metadata, 'overpay.other_slips', 0) > 0))
            ->pluck('id')->all();
    }

    /**
     * @return Builder<PaymentTransaction>
     */
    private function bills(): Builder
    {
        return PaymentTransaction::query()
            ->where('type', 'wallet_topup')
            ->where('payment_method', PaymentGatewayService::BANK_SLIP_METHOD);
    }
}
