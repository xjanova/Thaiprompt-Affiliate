<?php

namespace App\Services\Wallet;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Support\TableSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * รายชื่อกระเป๋าเงินฝั่งแอดมิน (อ่านอย่างเดียว) — มองได้ 2 แบบ: รวมต่อสมาชิก และแยกรายใบ
 *
 * บัญชีที่ลบแล้วยังแสดง (withTrashed) — เงินและประวัติของเขายังอยู่ในระบบ
 */
class AdminWalletDirectory
{
    /** ตัวกรอง "เรื่องที่ต้องดู" */
    public const ATTENTION = [
        'withdrawal' => 'มีคำขอถอนค้าง',
        'debt' => 'มีหนี้ค้างชำระ',
        'restricted' => 'ล็อก/ระงับ/ติด PIN',
    ];

    public const MEMBER_SORTS = [
        'balance' => ['ยอดรวม', 'w.w_total', 'number'],
        'moved' => ['เคลื่อนไหวล่าสุด', 'w.w_moved_at', 'date'],
        'income' => ['รายรับสะสม', 'w.w_income', 'number'],
        'expense' => ['รายจ่ายสะสม', 'w.w_expense', 'number'],
        'pending' => ['ยอดรอถอน', 'pending_withdrawal', 'number'],
        'debt' => ['หนี้ค้าง', 'active_debt', 'number'],
        'name' => ['ชื่อ', 'users.name', 'text'],
        'joined' => ['วันสมัคร', 'users.created_at', 'date'],
    ];

    public const WALLET_SORTS = [
        'balance' => ['ยอดคงเหลือ', 'wallets.balance', 'number'],
        'moved' => ['เคลื่อนไหวล่าสุด', 'wallets.last_transaction_at', 'date'],
        'income' => ['รายรับสะสม', 'wallets.total_income', 'number'],
        'expense' => ['รายจ่ายสะสม', 'wallets.total_expense', 'number'],
        'pending' => ['ยอดรอถอน', 'pending_withdrawal', 'number'],
        'name' => ['ชื่อเจ้าของ', 'users.name', 'text'],
        'created' => ['วันที่สร้าง', 'wallets.created_at', 'date'],
    ];

    /**
     * หนึ่งแถวต่อสมาชิก: ยอดรวมทุกใบ + ยอดและ id ของแต่ละชนิด
     *
     * @param  array<string, string|null>  $filters  search, type, status, attention, min_balance, max_balance (ยอดรวมทุกใบ)
     */
    public function members(array $filters, TableSort $sort): Builder
    {
        $perMember = Wallet::query()
            ->select('user_id')
            ->selectRaw('COUNT(*) as w_count, SUM(balance) as w_total, SUM(total_income) as w_income, SUM(total_expense) as w_expense, MAX(last_transaction_at) as w_moved_at')
            ->selectRaw("SUM(CASE WHEN status <> 'active' OR locked_until > ? THEN 1 ELSE 0 END) as w_restricted", [now()])
            ->groupBy('user_id');
        foreach (Wallet::TYPES as $type) {
            $perMember->selectRaw("SUM(CASE WHEN type = ? THEN balance END) as w_{$type}", [$type])
                ->selectRaw("MAX(CASE WHEN type = ? THEN id END) as w_{$type}_id", [$type]);
        }

        $query = User::withTrashed()
            ->joinSub($perMember, 'w', 'w.user_id', '=', 'users.id')
            ->select(['users.id', 'users.name', 'users.email', 'users.phone', 'users.member_number', 'users.created_at', 'users.deleted_at', 'users.blocked_at', 'w.*'])
            ->selectSub($this->openWithdrawals()->whereColumn('withdrawal_requests.user_id', 'users.id')->selectRaw('COALESCE(SUM(amount), 0)'), 'pending_withdrawal')
            ->selectSub($this->activeDebts()->whereColumn('wallet_debts.user_id', 'users.id')->selectRaw('COALESCE(SUM(remaining_amount), 0)'), 'active_debt');

        // ชนิดกับสถานะต้องเป็นของใบเดียวกัน
        if ($this->type($filters) || $this->status($filters)) {
            $query->whereExists($this->walletsMatching($filters)->whereColumn('wallets.user_id', 'users.id')->selectRaw('1')->toBase());
        }
        $this->betweenBalance($query, 'w.w_total', $filters);

        if ($term = $this->term($filters)) {
            $query->where(fn ($q) => $this->matchUser($q, $term)
                ->orWhereExists(Wallet::query()->whereColumn('wallets.user_id', 'users.id')->where('wallet_address', 'like', $term)->selectRaw('1')->toBase()));
        }

        match ($filters['attention'] ?? null) {
            'withdrawal' => $query->whereExists($this->openWithdrawals()->whereColumn('withdrawal_requests.user_id', 'users.id')->selectRaw('1')->toBase()),
            'debt' => $query->whereExists($this->activeDebts()->whereColumn('wallet_debts.user_id', 'users.id')->selectRaw('1')->toBase()),
            'restricted' => $query->where('w.w_restricted', '>', 0),
            default => null,
        };

        return $sort->apply($query, 'users.id');
    }

    /**
     * หนึ่งแถวต่อกระเป๋า
     *
     * @param  array<string, string|null>  $filters  เหมือน members() แต่ช่วงยอดเป็นของใบนั้น
     */
    public function wallets(array $filters, TableSort $sort): Builder
    {
        $query = $this->walletsMatching($filters)
            ->leftJoin('users', 'users.id', '=', 'wallets.user_id')
            ->select('wallets.*')
            ->selectSub($this->openWithdrawals()->whereColumn('withdrawal_requests.wallet_id', 'wallets.id')->selectRaw('COALESCE(SUM(amount), 0)'), 'pending_withdrawal')
            ->with(['user' => fn ($q) => $q->withTrashed()]);

        $this->betweenBalance($query, 'wallets.balance', $filters);

        if ($term = $this->term($filters)) {
            $query->where(fn ($q) => $this->matchUser($q, $term)->orWhere('wallets.wallet_address', 'like', $term));
        }

        match ($filters['attention'] ?? null) {
            'withdrawal' => $query->whereExists($this->openWithdrawals()->whereColumn('withdrawal_requests.wallet_id', 'wallets.id')->selectRaw('1')->toBase()),
            'debt' => $query->whereExists($this->activeDebts()->whereColumn('wallet_debts.user_id', 'wallets.user_id')->selectRaw('1')->toBase()),
            'restricted' => $query->where(fn ($q) => $q->where('wallets.status', '<>', 'active')->orWhere('wallets.locked_until', '>', now())),
            default => null,
        };

        return $sort->apply($query, 'wallets.id');
    }

    /**
     * จำนวนต่อแท็บสถานะ ('' = ทั้งหมด) — นับคนหรือนับใบตามมุมมอง และตามชนิดกระเป๋าที่เลือกอยู่
     *
     * @return array<string, int>
     */
    public function statusCounts(bool $byMember, ?string $type): array
    {
        $count = $byMember ? 'COUNT(DISTINCT user_id)' : 'COUNT(*)';
        $base = fn () => $this->walletsMatching(['type' => $type]);

        return ['' => (int) $base()->selectRaw("{$count} as total")->value('total')]
            + $base()->selectRaw("status, {$count} as total")->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * ยอดรวมและจำนวนใบต่อชนิด
     *
     * @return array<string, array{count: int, balance: float}>
     */
    public function totalsByType(): array
    {
        $rows = Wallet::query()->selectRaw('type, COUNT(*) as total, SUM(balance) as amount')->groupBy('type')->get()->keyBy('type');

        return collect(Wallet::TYPES)->mapWithKeys(fn (string $type) => [$type => [
            'count' => (int) ($rows[$type]->total ?? 0),
            'balance' => round((float) ($rows[$type]->amount ?? 0), 2),
        ]])->all();
    }

    /**
     * กระเป๋าทุกใบของสมาชิก เรียงตามลำดับการ์ดของฝั่งสมาชิก พร้อมยอดรอถอนต่อใบ
     *
     * @return Collection<int, Wallet>
     */
    public function walletsOf(int $userId): Collection
    {
        return Wallet::where('user_id', $userId)
            ->select('wallets.*')
            ->selectSub($this->openWithdrawals()->whereColumn('withdrawal_requests.wallet_id', 'wallets.id')->selectRaw('COALESCE(SUM(amount), 0)'), 'pending_withdrawal')
            ->get()
            ->sortBy(fn (Wallet $wallet) => array_search($wallet->type, Wallet::TYPES, true))
            ->values();
    }

    /**
     * ข้อมูลรวมทุกเรื่องเงินของสมาชิกหนึ่งคน (หน้า admin.wallet.member)
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        return [
            'wallets' => $this->walletsOf($user->id),
            'transactions' => WalletTransaction::where('user_id', $user->id)
                ->with(['wallet', 'relatedWallet.user' => fn ($q) => $q->withTrashed()])
                ->latest()->latest('id')->limit(15)->get(),
            'withdrawals' => WithdrawalRequest::where('user_id', $user->id)->with('wallet')->latest()->latest('id')->limit(5)->get(),
            'openWithdrawals' => WithdrawalRequest::where('user_id', $user->id)->open()->count(),
            'payoutAccounts' => PaymentMethod::where('user_id', $user->id)->active()->orderByDesc('is_default')->latest('id')->get(),
            'activeDebt' => round((float) WalletDebt::where('user_id', $user->id)->active()->sum('remaining_amount'), 2),
        ];
    }

    private function walletsMatching(array $filters): Builder
    {
        return Wallet::query()
            ->when($this->type($filters), fn ($q, $type) => $q->where('wallets.type', $type))
            ->when($this->status($filters), fn ($q, $status) => $q->where('wallets.status', $status));
    }

    private function openWithdrawals(): Builder
    {
        return WithdrawalRequest::query()->open();
    }

    private function activeDebts(): Builder
    {
        return WalletDebt::query()->active();
    }

    private function type(array $filters): ?string
    {
        return in_array($filters['type'] ?? null, Wallet::TYPES, true) ? $filters['type'] : null;
    }

    private function status(array $filters): ?string
    {
        return in_array($filters['status'] ?? null, ['active', 'locked', 'suspended'], true) ? $filters['status'] : null;
    }

    private function term(array $filters): ?string
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $search === '' ? null : '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
    }

    private function matchUser($query, string $term)
    {
        return $query->where('users.name', 'like', $term)
            ->orWhere('users.email', 'like', $term)
            ->orWhere('users.phone', 'like', $term)
            ->orWhere('users.member_number', 'like', $term);
    }

    private function betweenBalance(Builder $query, string $column, array $filters): void
    {
        // 0 เป็นค่าที่ใช้กรองได้จริง (เช่น สูงสุด 0 = กระเป๋าว่างหรือติดลบ)
        foreach (['min_balance' => '>=', 'max_balance' => '<='] as $key => $operator) {
            if (is_numeric($filters[$key] ?? null)) {
                $query->where($column, $operator, (float) $filters[$key]);
            }
        }
    }
}
