<?php

namespace App\Http\Controllers\Api\Admin\Finance;

use App\Http\Controllers\Api\Admin\Approvals\Concerns\ApprovalResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\WalletResource;
use App\Http\Resources\Admin\WalletTransactionResource;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletAdminAdjustment;
use App\Models\WalletDebt;
use App\Models\WalletLog;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\AdminWalletDirectory;
use App\Services\WalletService;
use App\Support\TableSort;
use App\Support\Wallet\AdminWalletAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 👛 แอปแอดมิน: ศูนย์รวมกระเป๋าเงิน (/api/admin/finance/wallets/directory | members | adjustments | logs)
 *
 * อ่านอย่างเดียว ข้อมูลชุดเดียวกับหน้าเว็บ /admin/wallet/all และ /admin/wallet/member (AdminWalletDirectory)
 * ปรับยอด/ล็อก/ระงับ อยู่ที่ WalletController เหมือนเดิม
 */
class WalletHubController extends Controller
{
    use ApprovalResponses;

    public function __construct(
        private readonly AdminWalletDirectory $directory,
        private readonly WalletService $wallets,
    ) {}

    /**
     * GET directory?view=members|wallets&search=&type=&status=&attention=&min_balance=&max_balance=&sort=&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeWallets($request);
        $filters = $this->validateInput($request, [
            'view' => 'nullable|in:members,wallets',
            'search' => 'nullable|string|max:100',
            'type' => 'nullable|in:'.implode(',', Wallet::TYPES),
            'status' => 'nullable|in:active,locked,suspended',
            'attention' => 'nullable|in:'.implode(',', array_keys(AdminWalletDirectory::ATTENTION)),
            'min_balance' => 'nullable|numeric',
            'max_balance' => 'nullable|numeric',
            'sort' => 'nullable|string|max:30',
        ] + $this->pagingRules());

        $byMember = ($filters['view'] ?? 'members') === 'members';
        $sort = TableSort::from($request, $byMember ? AdminWalletDirectory::MEMBER_SORTS : AdminWalletDirectory::WALLET_SORTS, '-balance');
        $page = ($byMember ? $this->directory->members($filters, $sort) : $this->directory->wallets($filters, $sort))
            ->paginate((int) ($filters['per_page'] ?? 20));

        // ตัวเลขบนหัวใช้เฉพาะหน้าแรก (เลื่อนโหลดต่อไม่ต้องนับใหม่ทุกครั้ง)
        $extra = $page->currentPage() > 1 ? [] : [
            'sort' => $sort->value(),
            'sorts' => $this->options($sort->options()),
            'attentions' => $this->options(AdminWalletDirectory::ATTENTION),
            'status_counts' => (object) $this->directory->statusCounts($byMember, $filters['type'] ?? null),
            'by_type' => collect($this->directory->totalsByType())
                ->map(fn (array $total, string $type) => ['type' => $type, 'label' => Wallet::typeLabel($type)] + $total)->values()->all(),
        ];

        return $this->paged($page, $page->getCollection()
            ->map(fn ($row) => $byMember ? $this->memberRow($row) : $this->walletRow($request, $row))->all(), $extra);
    }

    /**
     * GET members/{user} — ทุกเรื่องเงินของสมาชิกหนึ่งคน (รวมบัญชีที่ลบแล้ว เพราะเงินและประวัติยังอยู่)
     */
    public function member(Request $request, int $user): JsonResponse
    {
        $this->authorizeWallets($request);
        $member = User::withTrashed()->with('roleModel')->find($user);
        if (! $member) {
            return $this->notFound('ไม่พบสมาชิกคนนี้');
        }

        $data = $this->directory->overview($member);
        $admin = $request->user();
        $isMine = (int) $admin->id === (int) $member->id;

        return $this->ok([
            'member' => [
                'id' => (int) $member->id,
                'name' => (string) $member->name,
                'member_number' => $member->member_number,
                'email' => $member->email,
                'phone' => $member->phone,
                'role_label' => $member->getRoleDisplayName(),
                'is_blocked' => $member->blocked_at !== null,
                'is_deleted' => $member->deleted_at !== null,
            ],
            'stats' => [
                'total' => round((float) $data['wallets']->sum(fn (Wallet $w) => (float) $w->balance), 2),
                'pending_withdrawal' => round((float) $data['wallets']->sum(fn (Wallet $w) => (float) $w->pending_withdrawal), 2),
                'open_withdrawals' => (int) $data['openWithdrawals'],
                'active_debt' => (float) $data['activeDebt'],
                'adjustments' => WalletAdminAdjustment::where('user_id', $member->id)->count(),
            ],
            'wallets' => $data['wallets']->map(fn (Wallet $w) => $this->walletRow($request, $w))->all(),
            'transactions' => WalletTransactionResource::collection($data['transactions'])->resolve($request),
            'withdrawals' => $data['withdrawals']->map(fn (WithdrawalRequest $w) => [
                'id' => (int) $w->id,
                'request_id' => $w->request_id,
                'amount' => (float) $w->amount,
                'net_amount' => (float) $w->net_amount,
                'status' => $w->status,
                'status_label' => $w->status_label,
                'is_open' => $w->isOpen(),
                'wallet_label' => $w->wallet_label,
                'created_at' => $this->iso($w->created_at),
            ])->all(),
            'payout_accounts' => $data['payoutAccounts']->map(fn (PaymentMethod $m) => [
                'id' => (int) $m->id,
                'bank' => $m->bank_name ?: $m->type_label,
                'account_name' => $m->account_name,
                'account_masked' => $m->masked_account_number,
                'wallets_label' => $m->wallet_types_label,
                'state' => $m->is_verified ? 'verified' : $m->verification_state,
                'state_label' => $m->verification_label,
            ])->all(),
            'debts' => WalletDebt::where('user_id', $member->id)->active()->latest('id')->limit(20)->get()->map(fn (WalletDebt $d) => [
                'id' => (int) $d->id,
                'remaining' => (float) $d->remaining_amount,
                'original' => (float) $d->original_amount,
                'reason' => $d->reason,
                'created_at' => $this->iso($d->created_at),
            ])->all(),
            'can' => [
                // WalletService ห้ามแอดมินแตะยอดของตัวเอง (รวม super admin) — บอกแอปให้ซ่อนปุ่มตั้งแต่แรก
                'adjust' => ! $isMine,
                'review_withdrawals' => $admin->hasPermission('approve_withdrawals'),
                'reset_pin' => $admin->isSuperAdmin() && $member->deleted_at === null,
            ],
        ]);
    }

    /**
     * GET adjustments?user_id=&wallet_id=&action=&search=&page= — แอดมินคนไหนเติม/หักเงินใคร เพราะอะไร
     */
    public function adjustments(Request $request): JsonResponse
    {
        $this->authorizeWallets($request);
        $data = $this->validateInput($request, [
            'user_id' => 'nullable|integer|min:1',
            'wallet_id' => 'nullable|integer|min:1',
            'action' => 'nullable|in:'.implode(',', array_keys(WalletAdminAdjustment::ACTION_LABELS)),
            'search' => 'nullable|string|max:100',
        ] + $this->pagingRules());

        $term = $this->like($data['search'] ?? null);
        $page = WalletAdminAdjustment::query()
            ->with(['wallet:id,type', 'user' => fn ($q) => $q->withTrashed()->select(['id', 'name', 'member_number'])])
            ->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($data['wallet_id'] ?? null, fn ($q, $id) => $q->where('wallet_id', $id))
            ->when($data['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('reason', 'like', $term)
                ->orWhere('admin_name', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', $term))))
            ->latest('id')
            ->paginate((int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (WalletAdminAdjustment $a) => [
            'id' => (int) $a->id,
            'user' => $this->personRef($a->user),
            'wallet_id' => $a->wallet_id === null ? null : (int) $a->wallet_id,
            'wallet_type' => $a->wallet?->type,
            'wallet_label' => $a->wallet?->type_label,
            'action' => $a->action,
            'action_label' => $a->action_label,
            'is_credit' => $a->is_credit,
            'amount' => (float) $a->amount,
            'balance_before' => (float) $a->balance_before,
            'balance_after' => (float) $a->balance_after,
            'reason' => $a->reason,
            'admin_name' => $a->admin_name,
            'created_at' => $this->iso($a->created_at),
        ])->all(), [
            'actions' => $this->options(WalletAdminAdjustment::ACTION_LABELS),
        ]);
    }

    /**
     * GET logs?user_id=&wallet_id=&severity=&search=&page= — ล็อก PIN ผิด เปลี่ยนการตั้งค่า (ไม่ส่ง IP/อุปกรณ์ออกไป)
     */
    public function logs(Request $request): JsonResponse
    {
        $this->authorizeWallets($request);
        $data = $this->validateInput($request, [
            'user_id' => 'nullable|integer|min:1',
            'wallet_id' => 'nullable|integer|min:1',
            'severity' => 'nullable|in:info,warning,critical',
            'search' => 'nullable|string|max:100',
        ] + $this->pagingRules());

        $page = $this->wallets->getAllLogs($data, (int) ($data['per_page'] ?? 20));

        return $this->paged($page, $page->getCollection()->map(fn (WalletLog $log) => [
            'id' => (int) $log->id,
            'user' => $this->personRef($log->wallet?->user),
            'wallet_id' => (int) $log->wallet_id,
            'wallet_label' => $log->wallet?->type_label,
            'action' => $log->action,
            'action_label' => $log->action_label,
            'description' => $log->description,
            'severity' => $log->severity,
            'severity_label' => $log->severity_label,
            'created_at' => $this->iso($log->created_at),
        ])->all());
    }

    private function authorizeWallets(Request $request): void
    {
        if (! AdminWalletAccess::allows($request->user())) {
            throw new HttpResponseException($this->forbidden(AdminWalletAccess::DENIED_MESSAGE));
        }
    }

    /**
     * หนึ่งสมาชิก: ยอดรวม + ยอดของแต่ละใบที่มี (ไม่ส่งอีเมล/เบอร์ในรายการ)
     *
     * @return array<string, mixed>
     */
    private function memberRow(User $row): array
    {
        return [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'member_number' => $row->member_number,
            'is_blocked' => $row->blocked_at !== null,
            'is_deleted' => $row->deleted_at !== null,
            'total' => round((float) $row->w_total, 2),
            'income' => round((float) $row->w_income, 2),
            'expense' => round((float) $row->w_expense, 2),
            'moved_at' => $row->w_moved_at ? $this->iso(\Illuminate\Support\Carbon::parse($row->w_moved_at)) : null,
            'restricted' => (int) $row->w_restricted,
            'pending_withdrawal' => round((float) $row->pending_withdrawal, 2),
            'active_debt' => round((float) $row->active_debt, 2),
            'wallets' => collect(Wallet::TYPES)->filter(fn (string $type) => $row->{"w_{$type}_id"} !== null)->map(fn (string $type) => [
                'id' => (int) $row->{"w_{$type}_id"},
                'type' => $type,
                'type_label' => Wallet::typeLabel($type),
                'balance' => round((float) $row->{"w_{$type}"}, 2),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function walletRow(Request $request, Wallet $wallet): array
    {
        return (new WalletResource($wallet))->resolve($request) + [
            'pending_withdrawal' => round((float) $wallet->pending_withdrawal, 2),
        ];
    }

    private function like(?string $search): ?string
    {
        $search = trim((string) $search);

        return $search === '' ? null : '%'.addcslashes($search, '%_\\').'%';
    }

    /**
     * ตัวเลือกแบบเรียงลำดับได้บนสาย (object ของ JSON ไม่รับประกันลำดับคีย์)
     *
     * @param  array<string, string>  $labels
     * @return array<int, array{key: string, label: string}>
     */
    private function options(array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all();
    }
}
