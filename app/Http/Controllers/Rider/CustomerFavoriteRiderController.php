<?php

namespace App\Http\Controllers\Rider;

use App\Exceptions\RiderSocialException;
use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Services\Rider\CustomerRiderLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * 💛 ไรเดอร์คนโปรดของลูกค้า + ตัวเลือกล็อกไรเดอร์ตอนสั่ง (2026-12-20)
 *
 * ใช้ทั้งเว็บ (session — /user/favorite-riders/*) และแอป (Sanctum — /api/v1/riders/*) ตอบ JSON รูปแบบเดียวกัน
 *   GET  my-favorites                         { favorites[], recent[], lock_seconds }
 *   POST {riderId}/favorite  { favorite }     { rider_id, is_favorite }   (409 FAVORITE_NOT_ALLOWED)
 *   GET  lock-options?source=&store_id=       { lock_seconds, store, riders[] (availability + eta) }
 *
 * ❗ ไม่ส่งพิกัดจริง / เบอร์ / ทะเบียนเต็มของไรเดอร์ · ไม่ส่งข้อความ exception ดิบ
 */
class CustomerFavoriteRiderController extends Controller
{
    use SellerAppResponses;

    public function __construct(private readonly CustomerRiderLockService $locks) {}

    /**
     * หน้าจัดการไรเดอร์คนโปรด (เว็บ)
     */
    public function index(Request $request): View
    {
        $data = ['favorites' => [], 'recent' => [], 'lock_seconds' => 60];

        try {
            $data = $this->locks->manageList($request->user());
        } catch (\Throwable $e) {
            Log::error('CustomerFavoriteRider: index failed', ['user_id' => $request->user()->id, 'error' => $e->getMessage()]);
        }

        return view('user.favorite-riders.index', array_merge($data, ['pageTitle' => 'ไรเดอร์คนโปรด']));
    }

    /**
     * รายการคนโปรด + ไรเดอร์ที่เคยส่งให้
     */
    public function list(Request $request): JsonResponse
    {
        return $this->guard('list', fn () => $this->ok($this->locks->manageList($request->user()), 'ดึงไรเดอร์คนโปรดสำเร็จ'));
    }

    /**
     * เพิ่ม/เอาออกจากคนโปรด · body: { favorite: bool }
     */
    public function toggle(Request $request, int $riderId): JsonResponse
    {
        $data = $this->validateOrFail($request, ['favorite' => ['required', 'boolean']], [
            'favorite.required' => 'กรุณาระบุว่าจะเพิ่มหรือเอาออก',
            'favorite.boolean' => 'ค่าที่ส่งมาไม่ถูกต้อง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard('toggle', function () use ($request, $riderId, $data) {
            $on = $this->locks->setFavorite($request->user(), $riderId, filter_var($data['favorite'], FILTER_VALIDATE_BOOL));

            return $this->ok(
                ['rider_id' => $riderId, 'is_favorite' => $on],
                $on ? 'เพิ่มเป็นไรเดอร์คนโปรดแล้ว 💛 ล็อกไรเดอร์คนนี้ตอนสั่งได้เมื่อเขาว่าง' : 'เอาออกจากไรเดอร์คนโปรดแล้ว'
            );
        });
    }

    /**
     * ไรเดอร์คนโปรดที่ล็อกกับร้านนี้ได้ + สถานะว่าง/เวลาที่น่าจะว่าง (หน้าชำระเงิน)
     */
    public function lockOptions(Request $request): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'source' => ['required', 'in:shop,fresh-market'],
            'store_id' => ['required', 'integer', 'min:1'],
        ], [
            'source.required' => 'กรุณาระบุประเภทร้าน',
            'source.in' => 'ประเภทร้านไม่ถูกต้อง',
            'store_id.required' => 'กรุณาระบุร้าน',
            'store_id.integer' => 'ร้านไม่ถูกต้อง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        return $this->guard('lock-options', fn () => $this->ok(
            $this->locks->lockOptions($request->user(), (string) $data['source'], (int) $data['store_id']),
            'ดึงไรเดอร์ที่ล็อกได้สำเร็จ'
        ));
    }

    /**
     * @param  callable(): JsonResponse  $callback
     */
    private function guard(string $action, callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (RiderSocialException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), $e->httpStatus, $e->data);
        } catch (\Throwable $e) {
            Log::error('CustomerFavoriteRider: '.$action.' failed', ['user_id' => auth()->id(), 'error' => $e->getMessage()]);

            return $this->fail('SERVER_ERROR', 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง', 500);
        }
    }
}
