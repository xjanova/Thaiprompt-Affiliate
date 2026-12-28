<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ServiceProvider;
use App\Support\ProviderPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * ด่านของหน้าในแผงผู้รับงานช่างและบริการ (/provider) — ยังไม่สมัคร / รอตรวจ ถูกพาไปหน้าที่ถูกต้องเหมือนกันทุกหน้า
 */
trait ResolvesServiceProvider
{
    /** ใบสมัครของคนที่ล็อกอินอยู่ (ไม่เคยสมัคร = null) */
    protected function currentProvider(): ?ServiceProvider
    {
        return ProviderPanel::providerOf(auth()->user());
    }

    /** ผู้ที่อนุมัติแล้วเท่านั้น (รวมบัญชีที่ถูกปิดไว้ ซึ่งยังดูงานและรายได้เก่าได้) */
    protected function approvedProvider(): ServiceProvider|RedirectResponse
    {
        $provider = $this->currentProvider();

        return match (ProviderPanel::stageOf($provider)) {
            ProviderPanel::STAGE_NONE => redirect()->route('provider.register'),
            ProviderPanel::STAGE_APPLYING => redirect()->route('provider.register.status'),
            default => $provider,
        };
    }

    /**
     * ข้อความที่ให้ผู้ใช้เห็น: กติกาของระบบ (โยนเป็น \Exception / \DomainException ภาษาไทย) แสดงได้
     * ข้อผิดพลาดอื่น เช่นฐานข้อมูล เก็บลง log แล้วแสดงข้อความกลาง
     */
    protected function friendlyError(\Throwable $e): string
    {
        if ($e instanceof \DomainException || $e::class === \Exception::class) {
            return $e->getMessage();
        }

        Log::error('Provider panel action failed', ['user_id' => auth()->id(), 'error' => $e->getMessage()]);

        return 'ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
    }
}
