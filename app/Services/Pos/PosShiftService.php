<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\PosCashMovement;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosStaffAssignment;
use App\Models\PosTransaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * กะการขาย (pos_sessions): เปิดกะ · เงินเข้า-ออกลิ้นชัก · สรุปรายงานกะ
 *
 * กะผูกกับ "เครื่อง + บัญชีที่ล็อกอิน" — ทั้งสองหน้าขายใช้กติกาเดียวกัน
 * (ปิดกะอยู่ที่ PosSession::closeSession ซึ่งล็อกแถวและปิดได้ครั้งเดียว)
 */
class PosShiftService
{
    /**
     * กะที่เปิดค้างอยู่ของบัญชีนี้บนเครื่องนี้
     */
    public function openFor(PosDevice $device, User $user): ?PosSession
    {
        return PosSession::forDevice($device->id)->forUser($user->id)->open()->first();
    }

    /**
     * เปิดกะ — มีกะเปิดค้างอยู่แล้วคืนกะเดิม (ยอดเงินเริ่มต้นเดิมไม่ถูกแก้)
     *
     * @return array{0: PosSession, 1: bool} [กะ, เพิ่งเปิดครั้งนี้หรือไม่]
     */
    public function open(PosDevice $device, User $user, float $openingCash, ?string $notes = null, ?PosStaffAssignment $staff = null): array
    {
        // ล็อกแถวเครื่องก่อนเช็ก — กดปุ่มซ้ำ/เปิดสองแท็บพร้อมกันต้องได้กะเดียว
        return DB::transaction(function () use ($device, $user, $openingCash, $notes, $staff) {
            PosDevice::whereKey($device->id)->lockForUpdate()->first();

            if ($existing = $this->openFor($device, $user)) {
                return [$existing, false];
            }

            return [PosSession::create([
                'pos_device_id' => $device->id,
                'user_id' => $user->id,
                'status' => 'open',
                'opening_cash' => $openingCash,
                'opening_notes' => $notes,
                'opened_at' => now(),
                'opened_staff_assignment_id' => $staff?->id,
            ]), true];
        });
    }

    /**
     * ใส่เงินเข้า / หยิบเงินออกจากลิ้นชักระหว่างกะ
     *
     * @param  string|null  $clientRef  เลขที่หน้าจอสร้าง — ส่งซ้ำได้รายการเดิม
     *
     * @throws PosException
     */
    public function moveCash(PosSession $session, string $type, float $amount, string $reason, User $user, ?PosStaffAssignment $staff = null, ?string $clientRef = null): PosCashMovement
    {
        return DB::transaction(function () use ($session, $type, $amount, $reason, $user, $staff, $clientRef) {
            // ล็อกกะ: กดซ้ำ/กดปิดกะพร้อมกันต้องทำทีละคำขอ
            $session = PosSession::whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($clientRef && $existing = $session->cashMovements()->where('client_ref', $clientRef)->first()) {
                return $existing;
            }

            if (! $session->isOpen()) {
                throw new PosException(PosException::SESSION_CLOSED, 'กะนี้ปิดไปแล้ว บันทึกเงินเข้า-ออกไม่ได้');
            }

            $expected = $session->expectedCash();
            if ($type === PosCashMovement::TYPE_OUT && round($amount, 2) > $expected) {
                throw new PosException(
                    PosException::CASH_NOT_ENOUGH,
                    'เงินในลิ้นชักตามระบบมี '.number_format($expected, 2).' บาท หยิบออกเกินนี้ไม่ได้ ถ้ามีเงินที่ยังไม่ได้บันทึก กรุณาบันทึก "ใส่เงินเข้า" ก่อน',
                );
            }

            return $session->cashMovements()->create([
                'store_id' => PosDevice::withTrashed()->whereKey($session->pos_device_id)->value('store_id'),
                'type' => $type,
                'amount' => round($amount, 2),
                'reason' => $reason,
                'user_id' => $user->id,
                'pos_staff_assignment_id' => $staff?->id,
                'client_ref' => $clientRef,
            ]);
        });
    }

    /**
     * สรุปรายงานกะ
     *
     * ยอดขายนับทุกบิลที่ขายในกะนี้ ส่วนเงินคืนนับเฉพาะที่คืนระหว่างกะนี้
     * → คืนเงินบิลเก่าทีหลังไม่ทำให้รายงานของกะที่ปิดไปแล้วเปลี่ยน
     *
     * @return array{
     *     by_method: Collection<int, array{method: string, label: string, count: int, total: float}>,
     *     by_staff: Collection<int, array{name: string, count: int, total: float, cash: float}>,
     *     refunds: Collection<int, PosTransaction>,
     *     refund_total: float,
     *     refund_cash: float,
     *     net_sales: float,
     *     cash_movements: Collection<int, PosCashMovement>,
     *     cash_in: float,
     *     cash_out: float,
     *     expected_cash: float
     * }
     */
    public function report(PosSession $session): array
    {
        $byMethod = $session->transactions()->toBase()
            ->selectRaw('payment_method, COUNT(*) as cnt, SUM(total_amount) as total')
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'method' => (string) $row->payment_method,
                'label' => PosTransaction::paymentLabel($row->payment_method),
                'count' => (int) $row->cnt,
                'total' => round((float) $row->total, 2),
            ]);

        $staffRows = $session->transactions()->toBase()
            ->selectRaw("pos_staff_assignment_id as staff_id, COUNT(*) as cnt, SUM(total_amount) as total, SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END) as cash")
            ->groupBy('pos_staff_assignment_id')
            ->orderByDesc('total')
            ->get();
        $staff = PosStaffAssignment::withTrashed()->with('employee')
            ->whereIn('id', $staffRows->pluck('staff_id')->filter())
            ->get()->keyBy('id');

        $refunds = $session->refundedTransactions()->with(['refundStaff.employee', 'approvedBy'])->latest('refunded_at')->get();
        $moves = $session->cashMovementTotals();
        $refundTotal = round((float) $refunds->sum('total_amount'), 2);

        return [
            'by_method' => $byMethod,
            'by_staff' => $staffRows->map(fn ($row) => [
                'name' => $row->staff_id
                    ? ($staff->get($row->staff_id)?->staff_name_th ?? 'พนักงานที่ถูกลบ')
                    : 'ไม่ได้ลงเวลา (บัญชีร้าน)',
                'count' => (int) $row->cnt,
                'total' => round((float) $row->total, 2),
                'cash' => round((float) $row->cash, 2),
            ]),
            'refunds' => $refunds,
            'refund_total' => $refundTotal,
            'refund_cash' => round((float) $session->total_refund_amount, 2),
            'net_sales' => round((float) $session->total_sales - $refundTotal, 2),
            'cash_movements' => $session->cashMovements()->with(['staff.employee', 'user'])->latest('id')->get(),
            'cash_in' => $moves['in'],
            'cash_out' => $moves['out'],
            'expected_cash' => $session->expectedCash(),
        ];
    }
}
