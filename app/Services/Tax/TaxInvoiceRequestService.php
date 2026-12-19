<?php

namespace App\Services\Tax;

use App\Models\PlatformVatRecord;
use App\Models\TaxInvoiceRequest;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ระบบขอใบกำกับภาษีที่ชำระแล้ว สำหรับร้านที่จด VAT — เจ้าของสั่ง 2026-12-19
 *
 * แพลตฟอร์มนำส่ง VAT ของยอดขายร้านเสมอ (แม้ร้านไม่จด VAT) — ร้านที่จด VAT ต้องขอเอกสารผ่านระบบนี้
 * กันเคลมซ้ำ: 1 รายการ VAT ผูกได้กับคำขอเดียว · ปฏิเสธ/ยกเลิก = ปล่อยรายการให้ขอใหม่ได้
 * ทุกขั้นที่แตะรายการ VAT ล็อกแถว (lockForUpdate) ใน transaction กันกดซ้ำ/ขอพร้อมกัน
 */
class TaxInvoiceRequestService
{
    /**
     * ร้านของผู้ขาย (ร้านแรก)
     */
    public function storeFor(User $seller): ?VendorStore
    {
        return VendorStore::where('user_id', $seller->id)->orderBy('id')->first();
    }

    /**
     * ร้านจด VAT หรือไม่ — เฉพาะร้านที่จดจึงขอใบกำกับได้
     */
    public function canRequest(?VendorStore $store): bool
    {
        return $store !== null && filter_var($store->getAttribute('vat_registered'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * สรุป VAT ที่ยังไม่ได้ขอใบกำกับ แยกตามเดือนภาษี (ใหม่สุดก่อน)
     *
     * @return Collection<int, array{period: string, label: string, count: int, sale_total: float, base_total: float, vat_total: float}>
     */
    public function unclaimedByPeriod(User $seller): Collection
    {
        return PlatformVatRecord::query()
            ->where('seller_id', $seller->id)
            ->unclaimed()
            ->stillValid()
            ->selectRaw('tax_period, COUNT(*) as cnt, SUM(sale_amount) as sale_total, SUM(base_amount) as base_total, SUM(vat_amount) as vat_total')
            ->groupBy('tax_period')
            ->orderByDesc('tax_period')
            ->get()
            ->map(fn ($row) => [
                'period' => Carbon::parse($row->tax_period)->format('Y-m'),
                'label' => $this->periodLabel(Carbon::parse($row->tax_period)),
                'count' => (int) $row->cnt,
                'sale_total' => round((float) $row->sale_total, 2),
                'base_total' => round((float) $row->base_total, 2),
                'vat_total' => round((float) $row->vat_total, 2),
            ]);
    }

    /**
     * สร้างคำขอจากเดือนภาษีที่เลือก
     *
     * @param  array<int, string>  $periods  เดือนรูปแบบ "YYYY-MM"
     * @param  array{tax_id: string, taxpayer_name: string, taxpayer_address: string, branch?: ?string}  $taxpayer
     *
     * @throws RuntimeException ข้อความภาษาไทยสำหรับแสดงผู้ใช้
     */
    public function createRequest(User $seller, array $periods, array $taxpayer): TaxInvoiceRequest
    {
        $store = $this->storeFor($seller);
        if (! $this->canRequest($store)) {
            throw new RuntimeException('ขอใบกำกับภาษีได้เฉพาะร้านที่จดทะเบียน VAT — แจ้งแอดมินให้ตั้งร้านเป็น "จด VAT" ก่อน');
        }

        $taxId = preg_replace('/\D/', '', (string) ($taxpayer['tax_id'] ?? ''));
        if (strlen($taxId) !== 13) {
            throw new RuntimeException('เลขประจำตัวผู้เสียภาษีต้องมี 13 หลัก');
        }

        $months = collect($periods)
            ->filter(fn ($p) => is_string($p) && preg_match('/^\d{4}-\d{2}$/', $p) === 1)
            ->map(fn ($p) => Carbon::createFromFormat('Y-m-d', $p.'-01')->startOfMonth()->toDateString())
            ->unique()
            ->values();
        if ($months->isEmpty()) {
            throw new RuntimeException('กรุณาเลือกเดือนภาษีอย่างน้อย 1 เดือน');
        }

        return DB::transaction(function () use ($seller, $store, $months, $taxId, $taxpayer) {
            // ล็อกรายการที่ยังไม่ถูกขอ — คำขอพร้อมกันอีกรายการจะรอและเห็นว่าถูกผูกไปแล้ว
            $records = PlatformVatRecord::query()
                ->where('seller_id', $seller->id)
                ->unclaimed()
                ->stillValid()
                ->whereIn('tax_period', $months->all())
                ->lockForUpdate()
                ->get();

            if ($records->isEmpty()) {
                throw new RuntimeException('ไม่มีรายการ VAT ที่ยังไม่ได้ขอใบกำกับในเดือนที่เลือก');
            }

            $request = TaxInvoiceRequest::create([
                'request_number' => $this->nextRequestNumber(),
                'seller_id' => $seller->id,
                'store_id' => $store?->id,
                'period_from' => $months->min(),
                'period_to' => Carbon::parse($months->max())->endOfMonth()->toDateString(),
                'record_count' => $records->count(),
                'sale_total' => round((float) $records->sum('sale_amount'), 2),
                'base_total' => round((float) $records->sum('base_amount'), 2),
                'vat_total' => round((float) $records->sum('vat_amount'), 2),
                'tax_id' => $taxId,
                'taxpayer_name' => trim((string) $taxpayer['taxpayer_name']),
                'taxpayer_address' => trim((string) $taxpayer['taxpayer_address']),
                'branch' => isset($taxpayer['branch']) ? trim((string) $taxpayer['branch']) ?: null : null,
                'status' => TaxInvoiceRequest::STATUS_PENDING,
            ]);

            PlatformVatRecord::whereKey($records->modelKeys())->update(['tax_invoice_request_id' => $request->id]);

            return $request;
        });
    }

    /**
     * แอดมินออกเอกสาร — ได้เลขที่เอกสารลำดับต่อเดือน (TI-YYYYMM-0001)
     *
     * @throws RuntimeException
     */
    public function issue(TaxInvoiceRequest $request, User $admin, ?string $note = null): TaxInvoiceRequest
    {
        return DB::transaction(function () use ($request, $admin, $note) {
            $locked = TaxInvoiceRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== TaxInvoiceRequest::STATUS_PENDING) {
                throw new RuntimeException('คำขอนี้ไม่ได้อยู่ในสถานะรอตรวจสอบแล้ว');
            }

            // รายการขายในคำขอถูกคืนเงิน/ยกเลิกหลังร้านยื่นคำขอ → ห้ามออก (ผู้ซื้อได้ VAT คืนแล้ว)
            // แอดมินกดไม่อนุมัติ แล้วร้านยื่นใหม่ ระบบจะตัดรายการที่ยกเลิกออกให้เอง
            $linked = PlatformVatRecord::where('tax_invoice_request_id', $locked->id)->lockForUpdate()->get();
            $valid = PlatformVatRecord::whereKey($linked->modelKeys())->stillValid()->count();
            if ($valid !== $linked->count()) {
                throw new RuntimeException('มีรายการขาย '.($linked->count() - $valid).' รายการในคำขอนี้ถูกคืนเงินหรือยกเลิกแล้ว — กดไม่อนุมัติ แล้วให้ร้านยื่นคำขอใหม่');
            }

            $locked->forceFill([
                'status' => TaxInvoiceRequest::STATUS_ISSUED,
                'document_number' => $this->nextDocumentNumber(),
                'issued_at' => now(),
                'issued_by' => $admin->id,
                'admin_note' => $note,
            ])->save();

            return $locked;
        });
    }

    /**
     * แอดมินไม่อนุมัติ — ปล่อยรายการ VAT ให้ร้านขอใหม่ได้
     *
     * @throws RuntimeException
     */
    public function reject(TaxInvoiceRequest $request, User $admin, string $reason): TaxInvoiceRequest
    {
        return $this->release($request, TaxInvoiceRequest::STATUS_REJECTED, $reason, $admin);
    }

    /**
     * ร้านยกเลิกคำขอที่ยังรอตรวจสอบ — ปล่อยรายการ VAT ให้ขอใหม่ได้
     *
     * @throws RuntimeException
     */
    public function cancel(TaxInvoiceRequest $request, User $seller): TaxInvoiceRequest
    {
        if ((int) $request->seller_id !== (int) $seller->id) {
            throw new RuntimeException('ไม่พบคำขอนี้');
        }

        return $this->release($request, TaxInvoiceRequest::STATUS_CANCELLED, null, null);
    }

    private function release(TaxInvoiceRequest $request, string $status, ?string $reason, ?User $admin): TaxInvoiceRequest
    {
        return DB::transaction(function () use ($request, $status, $reason, $admin) {
            $locked = TaxInvoiceRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== TaxInvoiceRequest::STATUS_PENDING) {
                throw new RuntimeException('คำขอนี้ไม่ได้อยู่ในสถานะรอตรวจสอบแล้ว');
            }

            PlatformVatRecord::where('tax_invoice_request_id', $locked->id)->update(['tax_invoice_request_id' => null]);

            $locked->forceFill([
                'status' => $status,
                'reject_reason' => $reason,
                'issued_by' => $admin?->id,
            ])->save();

            return $locked;
        });
    }

    /**
     * ชื่อเดือนภาษีภาษาไทย เช่น "ธันวาคม 2569"
     */
    public function periodLabel(Carbon $month): string
    {
        $names = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

        return $names[(int) $month->month].' '.($month->year + 543);
    }

    private function nextRequestNumber(): string
    {
        $prefix = 'TIR-'.now()->format('Ymd').'-';
        $last = TaxInvoiceRequest::where('request_number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('request_number')->value('request_number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function nextDocumentNumber(): string
    {
        $prefix = 'TI-'.now()->format('Ym').'-';
        $last = TaxInvoiceRequest::where('document_number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('document_number')->value('document_number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
