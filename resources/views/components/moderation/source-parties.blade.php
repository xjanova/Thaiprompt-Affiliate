{{--
    กล่อง "คนที่เกี่ยวข้องกับออเดอร์/งานนี้" — แสดงทุกฝ่ายอื่นในธุรกรรม พร้อมคะแนน + ปุ่มรายงาน/บล็อก

    ใช้:  <x-moderation.source-parties source-type="shop" :source-id="$order->id" />
          source-type = shop | fresh-market | rider-job

    ผู้ซื้อเห็นร้าน + ไรเดอร์ · ร้านเห็นผู้ซื้อ + ไรเดอร์ · ไรเดอร์เห็นผู้ซื้อ + ร้าน
    ไม่ใช่ฝ่ายในธุรกรรม / ยังไม่มีอีกฝ่าย = ไม่แสดงอะไร
--}}
@props([
    'sourceType',
    'sourceId',
    'title' => 'ความน่าไว้ใจ & รายงานปัญหา',
])

@php
    $spMe = auth()->user();
    $spOthers = [];
    if ($spMe && \Illuminate\Support\Facades\Route::has('user.moderation.reports.store')) {
        try {
            $spResolver = app(\App\Services\Moderation\PartyResolver::class);
            $spSource = $spResolver->loadSource($sourceType, $sourceId);
            if ($spSource) {
                $spParties = $spResolver->partiesFor($spSource);
                $spIsParty = collect($spParties)->contains(fn ($p) => $p['user_id'] === (int) $spMe->id);
                if ($spIsParty) {
                    foreach (collect($spParties)->reject(fn ($p) => $p['user_id'] === (int) $spMe->id)->groupBy('role') as $spRole => $spGroup) {
                        $spNames = $spResolver->displayNames($spGroup->pluck('user_id')->all(), (string) $spRole);
                        foreach ($spGroup as $spParty) {
                            $spOthers[] = $spParty + [
                                'name' => $spNames[$spParty['user_id']] ?? \App\Services\Moderation\PartyCatalog::roleLabel((string) $spRole),
                                'role_label' => \App\Services\Moderation\PartyCatalog::roleLabel((string) $spRole),
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // กล่องเสริม — พังแล้วต้องไม่ทำให้หน้าออเดอร์พัง
            \Illuminate\Support\Facades\Log::warning('Moderation panel failed', ['source' => $sourceType, 'id' => $sourceId, 'error' => $e->getMessage()]);
            $spOthers = [];
        }
    }
@endphp

@if($spOthers !== [])
    <section {{ $attributes->merge(['class' => 'rounded-2xl bg-white/80 p-4 shadow-lg ring-1 ring-black/5 backdrop-blur dark:bg-gray-800/80 dark:ring-white/10']) }}
             aria-label="{{ $title }}">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 class="text-base font-bold text-gray-900 dark:text-white">🛡️ {{ $title }}</h2>
            <a href="{{ route('user.moderation.index') }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-300">รายชื่อที่บล็อก</a>
        </div>
        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            @foreach($spOthers as $spOther)
                <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
                    <div class="flex items-center gap-2">
                        <span class="rounded-md bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">{{ $spOther['role_label'] }}</span>
                        <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ $spOther['name'] }}</span>
                    </div>
                    <x-moderation.party-actions
                        :target-user-id="$spOther['user_id']"
                        :target-role="$spOther['role']"
                        :source-type="$sourceType"
                        :source-id="$sourceId"
                        :target-name="$spOther['name']" />
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">คะแนนเริ่ม 100 · หักเมื่อทีมงานยืนยันรายงาน · ทุกฝ่ายเห็นว่าโดนเรื่องอะไรบ้าง แต่ไม่เห็นว่าใครรายงาน</p>
    </section>
@endif
