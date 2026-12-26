<?php

namespace App\Http\Controllers\Api\Admin\Finance\Concerns;

use App\Http\Controllers\Api\Admin\Approvals\Concerns\ApprovalResponses;
use App\Support\AdminErrorText;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ตัวช่วยของคิวเงินในแอปแอดมิน (สลิปเติมเงิน / บัญชีรับเงิน / VAT ร้าน / ถอนรายได้บอท)
 *
 * สิทธิ์เดียวกับหน้าเว็บของแต่ละคิว: approve_withdrawals (ทั้งดูและตัดสิน — ทุกหน้ามีเลขบัญชี/เอกสารส่วนตัว)
 */
trait ReviewsMoney
{
    use ApprovalResponses;

    protected function authorizeMoney(Request $request): void
    {
        if (! $request->user()?->hasPermission('approve_withdrawals')) {
            throw new HttpResponseException($this->forbidden('ต้องมีสิทธิ์อนุมัติถอนเงินจึงจะเปิดหน้านี้ได้'));
        }
    }

    /**
     * เรียก service ที่โยน exception ข้อความไทยเมื่อทำไม่ได้ (มีคนตัดสินไปแล้ว / ข้อมูลเปลี่ยน / เป็นของตัวเอง)
     *
     * @param  callable(): mixed  $work
     * @param  array<string, mixed>  $context
     */
    protected function decide(string $action, array $context, callable $work, string $done): JsonResponse
    {
        try {
            $work();
        } catch (\Throwable $e) {
            // ข้อความไทยที่โค้ดเราโยนเอง = เหตุผลที่คนกดต้องรู้ · อย่างอื่นกลายเป็นข้อความกลาง
            return $this->fail(AdminErrorText::from($e), 'NOT_ALLOWED', 409);
        }

        Log::info('AdminApp money: '.$action, $context + ['admin_id' => auth()->id()]);

        return $this->ok($context, $done);
    }
}
