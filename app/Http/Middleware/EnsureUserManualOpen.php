<?php

namespace App\Http\Middleware;

use App\Support\UserManual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 📕 คู่มือแบบเก่าปิดอยู่ → พาไปห้องเรียนแทน (ลิงก์ที่คนเคยบันทึกไว้ต้องไม่เจอหน้าเสีย)
 *
 * ใช้ redirect ชั่วคราว (302) เพราะเจ้าของสั่งปิดไว้ก่อน อาจเปิดคืนได้
 */
class EnsureUserManualOpen
{
    private const MESSAGE = 'คู่มือการใช้งานย้ายไปอยู่ในห้องเรียนแล้ว';

    public function handle(Request $request, Closure $next): Response
    {
        if (UserManual::enabled()) {
            return $next($request);
        }

        // ปลายทางข้อมูลของหน้าคู่มือ (หน้าเก่าที่เปิดค้างไว้ยังเรียกอยู่ได้)
        if ($request->expectsJson() || $request->routeIs('wiki.content', 'wiki.search')) {
            return response()->json(['success' => false, 'message' => self::MESSAGE], 404);
        }

        // คู่มือผู้ขายมีฉบับภาพหน้าจอจริงในห้องเรียนอยู่แล้ว → ไปเรื่องเดียวกันเลย
        $target = $request->routeIs('seller.*')
            ? route('user.classroom.guide', 'seller-shop')
            : route('user.classroom.index');

        if ($request->user() === null) {
            // ห้องเรียนต้องเข้าสู่ระบบ → บอกเหตุผลที่หน้าเข้าสู่ระบบ แล้วกลับมาที่ห้องเรียนเอง
            redirect()->setIntendedUrl($target);

            return redirect()->route('login')->with('info', self::MESSAGE.' เข้าสู่ระบบแล้วเรียนได้ฟรี');
        }

        return redirect()->to($target)->with('info', self::MESSAGE);
    }
}
