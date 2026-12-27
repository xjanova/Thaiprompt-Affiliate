{{--
 | 📦 ร้านยืนยันเรื่องของคืน หลังไรเดอร์ส่งไม่สำเร็จ (2026-12-27) — ไม่มีงานที่รอยืนยัน = ไม่แสดง
 | order = Order | FreshMarketOrder · action = URL ของ Seller\RiderReturnController
 --}}
@props(['order', 'action'])
@php
    $returnJob = app(\App\Services\Rider\FailureReviewService::class)->awaitingReturnFor($order);
@endphp
@if ($returnJob)
    <form method="POST" action="{{ $action }}" x-data="{ status: '', busy: false }" @submit="busy = true"
          class="my-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-gray-900 dark:border-amber-700 dark:bg-gray-800 dark:text-gray-100">
        @csrf
        <input type="hidden" name="job_id" value="{{ $returnJob->id }}">
        <div class="font-bold">📦 ไรเดอร์ส่งไม่สำเร็จ — ได้ของคืนแล้วหรือยัง?</div>
        <p class="mb-3 mt-1 text-xs text-gray-600 dark:text-gray-300">
            งาน #{{ $returnJob->job_number }} · {{ \App\Models\RiderJob::FAILURE_REASONS[$returnJob->failure_reason] ?? 'ส่งไม่สำเร็จ' }}
            — กดหลังตรวจของแล้วเท่านั้น คำตอบนี้ใช้ตัดสินค่าวิ่งของไรเดอร์ และแก้ทีหลังไม่ได้
        </p>
        @foreach (['received' => 'ได้รับของคืนแล้ว สภาพเรียบร้อย', 'not_needed' => 'ไม่ต้องนำมาคืน (เช่น อาหารสดที่ขายต่อไม่ได้)', 'problem' => 'ของไม่กลับมา หรือเสียหาย'] as $value => $label)
            <label class="flex min-h-[44px] items-center gap-2">
                <input type="radio" name="return_status" value="{{ $value }}" x-model="status" required> <span>{{ $label }}</span>
            </label>
        @endforeach
        <textarea name="return_note" rows="2" maxlength="500" x-show="status === 'problem'" x-cloak :required="status === 'problem'"
                  placeholder="เล่าสั้นๆ ว่าเกิดอะไรขึ้น"
                  class="mt-2 w-full rounded-lg border border-gray-300 bg-white p-2 text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"></textarea>
        <button type="submit" :disabled="busy || status === ''"
                class="mt-3 min-h-[44px] w-full rounded-xl bg-amber-600 px-5 py-2 font-semibold text-white disabled:opacity-50 md:w-auto">บันทึก</button>
    </form>
@endif
