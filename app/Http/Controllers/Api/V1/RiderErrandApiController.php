<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\FreshMarketException;
use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\RiderJob;
use App\Services\BrandErrandService;
use App\Services\RiderAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API ไรเดอร์ของงานฝากซื้อ: แจ้งราคาสินค้า / แจ้งซื้อไม่ได้ (RiderJobException แปลงเป็น JSON เอง)
 */
class RiderErrandApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(
        private readonly BrandErrandService $errands,
        private readonly RiderAccountService $accounts,
    ) {}

    public function price(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'service_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ], ['price.*' => 'กรุณากรอกราคาสินค้าเป็นตัวเลข', 'service_fee.*' => 'กรุณากรอกค่าหิ้วเป็นตัวเลข ถ้าไม่คิดให้ใส่ 0']);

        return $data instanceof JsonResponse ? $data : $this->run($request, $id, 'แจ้งราคาให้ลูกค้าแล้ว รอลูกค้ายืนยันก่อนซื้อ',
            fn ($rider, $job) => $this->errands->proposePrice($rider, $job, (float) $data['price'], (float) ($data['service_fee'] ?? 0)));
    }

    public function unavailable(Request $request, int $id): JsonResponse
    {
        $data = $this->validateOrFail($request, ['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], ['photo.*' => 'กรุณาถ่ายรูปหน้าร้านหรือชั้นวางสินค้า (ไม่เกิน 10 MB)']);

        return $data instanceof JsonResponse ? $data : $this->run($request, $id, 'ปิดงานแล้ว ขอบคุณที่แจ้ง',
            fn ($rider, $job) => $this->errands->reportUnavailable($rider, $job, $data['photo']));
    }

    private function run(Request $request, int $id, string $message, callable $do): JsonResponse
    {
        $rider = $this->accounts->findForUser($request->user());
        $job = RiderJob::find($id);
        if (! $rider || ! $job) {
            return $this->fail('JOB_NOT_FOUND', 'ไม่พบงานนี้', 404);
        }

        try {
            $do($rider, $job);
        } catch (FreshMarketException $e) {
            return $this->fail($e->errorCode(), $e->getMessage(), $e->httpStatus());
        }

        return $this->ok(['job' => $job->fresh()->toApiDetail($rider)], $message);
    }
}
