{{--
    ป้ายคะแนนความน่าไว้ใจของฝ่ายหนึ่ง (ผู้ซื้อ · ร้าน · ไรเดอร์)

    ใช้:  <x-moderation.reputation-badge :user-id="$id" role="rider" />
          <x-moderation.reputation-badge :summary="$summary" />          (ส่งผลของ PartyReputationService มาเอง)
          <x-moderation.reputation-badge :user-id="$id" role="store" :detail="true" />  (แสดง "โดนเรื่องอะไร กี่ครั้ง")

    ไม่เปิดเผยผู้รายงาน — เห็นแค่หมวดและจำนวน
--}}
@props([
    'userId' => null,
    'role' => null,
    'summary' => null,
    'detail' => false,
])

@php
    $repSummary = $summary;
    if ($repSummary === null && $userId && \App\Services\Moderation\PartyCatalog::isRole($role)) {
        $repSummary = app(\App\Services\Moderation\PartyReputationService::class)->summaryFor((int) $userId, (string) $role);
    }
    $repLevel = $repSummary['level'] ?? 'good';
    $repTone = match ($repLevel) {
        'risk' => 'bg-rose-100 text-rose-700 ring-rose-200 dark:bg-rose-900/40 dark:text-rose-300 dark:ring-rose-800',
        'watch' => 'bg-amber-100 text-amber-800 ring-amber-200 dark:bg-amber-900/40 dark:text-amber-300 dark:ring-amber-800',
        default => 'bg-emerald-100 text-emerald-700 ring-emerald-200 dark:bg-emerald-900/40 dark:text-emerald-300 dark:ring-emerald-800',
    };
    // หลังบ้านใช้ป้ายของธีมกรมท่า-ทอง หน้าฝั่งสมาชิก/ร้านคงสีเดิม
    $inAdmin = request()->is('admin/*');
    $repIcon = match ($repLevel) { 'risk' => '⚠️', 'watch' => '🟡', default => '🛡️' };
@endphp

@if($repSummary)
    <span {{ $attributes->merge(['class' => 'inline-flex flex-col gap-1']) }}>
        <span class="{{ $inAdmin ? 'tr-pill self-start '.match ($repLevel) { 'risk' => 'is-danger', 'watch' => 'is-warning', default => 'is-success' } : 'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 '.$repTone }}"
              title="คะแนนความน่าไว้ใจ {{ $repSummary['score'] }}/100 · รายงานที่นับ {{ $repSummary['reports_total'] }} ครั้ง">
            @if($inAdmin)<i class="fas {{ $repLevel === 'good' ? 'fa-shield-halved' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i>@else<span aria-hidden="true">{{ $repIcon }}</span>@endif
            <span>{{ $repSummary['score'] }}</span>
            <span class="font-normal">· {{ $repSummary['label_th'] }}</span>
        </span>
        @if($detail)
            @if(($repSummary['reports_total'] ?? 0) === 0)
                <span class="text-xs {{ $inAdmin ? 'text-tr-muted' : 'text-gray-500 dark:text-gray-400' }}">ยังไม่มีรายงาน</span>
            @else
                <span class="flex flex-wrap gap-1">
                    @foreach($repSummary['by_category'] as $repLabel => $repCount)
                        <span class="{{ $inAdmin ? 'tr-pill' : 'rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-700 dark:bg-gray-700 dark:text-gray-200' }}">{{ $repLabel }} × {{ $repCount }}</span>
                    @endforeach
                </span>
            @endif
        @endif
    </span>
@endif
