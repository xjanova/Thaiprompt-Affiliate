<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HandoverException;
use App\Exceptions\RiderJobException;
use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Services\Rider\PickupScanService;
use App\Services\RiderAccountService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * 📦 API สแกนรับของที่ร้าน (2026-12-17) · routes/api_v1/rider_r2_pickup.php
 *
 * ร้าน:    GET  /seller/rider-pickup/{source}/{id} — QR หมุนเวียน + รหัส 6 หลัก ให้ไรเดอร์สแกนรับของ ({source} = shop | fresh-market)
 * ไรเดอร์: POST /rider/jobs/{id}/pickup/scan {token?|code?, latitude, longitude} — สแกน QR ของร้าน/กรอกรหัสร้าน → รับของแล้ว
 *
 * ตรรกะทั้งหมดอยู่ที่ PickupScanService — ที่นี่ตรวจข้อมูลเข้า + แปลง error เป็น JSON มาตรฐาน (ข้อความไทย ไม่หลุดข้อความดิบ)
 */
class PickupScanApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(
        private readonly PickupScanService $pickups,
        private readonly RiderAccountService $accounts,
    ) {}

    /**
     * GET /seller/rider-pickup/{source}/{id}
     */
    public function sellerShow(Request $request, string $source, int $id): JsonResponse
    {
        return $this->guard('seller_show', function () use ($request, $source, $id) {
            return $this->ok($this->pickups->sellerView($request->user(), $source, $id), 'ดึงข้อมูลรับของสำเร็จ');
        }, ['source' => $source, 'order_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/pickup/scan
     */
    public function riderScan(Request $request, int $id): JsonResponse
    {
        return $this->guard('rider_scan', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateOrFail($request, [
                'token' => ['nullable', 'string', 'max:200'],
                'code' => ['nullable', 'string', 'max:12', 'required_without:token'],
            ], [
                'code.required_without' => 'กรุณาสแกน QR บนมือถือของร้าน หรือกรอกรหัส 6 หลักที่ร้านแจ้ง',
                'code.max' => 'รหัสต้องเป็นตัวเลข 6 หลัก',
                'code.string' => 'รหัสต้องเป็นตัวเลข 6 หลัก',
                'token.string' => 'QR ไม่ถูกต้อง',
                'token.max' => 'QR ไม่ถูกต้อง',
            ]);
            if ($data instanceof JsonResponse) {
                return $data;
            }

            $payload = $this->pickups->riderScan(
                $rider,
                $this->findJob($id),
                isset($data['token']) ? (string) $data['token'] : null,
                isset($data['code']) ? (string) $data['code'] : null,
                $request->input('latitude'),
                $request->input('longitude'),
            );

            return $this->ok($payload, 'รับของเรียบร้อย นำส่งผู้รับได้เลย');
        }, ['job_id' => $id]);
    }

    // =====================================================
    // ภายใน
    // =====================================================

    private function riderOrFail(Request $request): Rider
    {
        $rider = $this->accounts->findForUser($request->user());

        if (! $rider) {
            throw new HttpResponseException($this->fail('NOT_RIDER', 'กรุณาสมัครเป็นไรเดอร์ก่อน', 403));
        }

        return $rider;
    }

    private function findJob(int $id): RiderJob
    {
        $job = RiderJob::find($id);

        if (! $job) {
            throw RiderJobException::jobNotFound();
        }

        return $job;
    }

    /**
     * ครอบทุก action: error ทางธุรกิจ → JSON {success:false, code, message, data?} · อื่นๆ → log + ข้อความกลาง
     *
     * @param  array<string, mixed>  $context
     */
    private function guard(string $action, callable $callback, array $context = []): JsonResponse
    {
        try {
            return $callback();
        } catch (HandoverException $e) {
            // รวม PickupScanException (สืบทอด HandoverException)
            return response()->json($e->toArray(), $e->httpStatus);
        } catch (RiderJobException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), $e->httpStatus, $e->context);
        } catch (HttpResponseException|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('PickupScanApi: '.$action.' failed', array_merge($context, [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'file' => $e->getFile().':'.$e->getLine(),
            ]));

            return $this->fail('SERVER_ERROR', 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง', 500);
        }
    }
}
