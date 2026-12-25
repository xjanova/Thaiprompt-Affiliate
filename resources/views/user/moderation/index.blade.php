{{--
    รายชื่อที่บล็อก & รายงาน (user.moderation.index)
    ตัวแปร: blocks (array จาก PartyBlockService::listFor), myReports, targetNames, againstMe, pageTitle

    - ปลดบล็อกผ่าน JSON user.moderation.blocks.destroy (กดยืนยันก่อน)
    - รายงานที่ฉันโดน: เห็นหัวข้อ/สถานะ ไม่เห็นผู้รายงาน
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle)

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modStatusTone = [
        'open' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
        'upheld' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-200',
        'dismissed' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
        'voided' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200',
    ];
    $modMyRoles = collect([
        ['role' => 'buyer', 'show' => true],
        ['role' => 'store', 'show' => app(\App\Services\Moderation\PartyResolver::class)->hasRole((int) auth()->id(), 'store')],
        ['role' => 'rider', 'show' => app(\App\Services\Moderation\PartyResolver::class)->hasRole((int) auth()->id(), 'rider')],
    ])->where('show', true)->pluck('role');
@endphp

<div class="mx-auto w-full max-w-4xl space-y-6 px-4 py-6"
     x-data="{
        blocks: @js($blocks),
        busyId: null,
        error: '',
        async unblock(b) {
            if (this.busyId !== null) return;
            if (! confirm('ปลดบล็อก ' + b.target_name + ' ?')) return;
            this.busyId = b.id;
            this.error = '';
            try {
                const res = await fetch(@js(route('user.moderation.blocks.destroy')), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ actor_role: b.my_role, target_user_id: b.target_user_id, target_role: b.target_role }),
                });
                let json = null;
                try { json = await res.json(); } catch (e) {}
                if (! res.ok || ! json || json.success !== true) throw new Error((json && json.message) || 'ปลดบล็อกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
                this.blocks = this.blocks.filter(x => x.id !== b.id);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busyId = null;
            }
        },
     }">

    <header class="rounded-2xl bg-gradient-to-br from-indigo-600 via-purple-600 to-rose-500 p-6 text-white shadow-xl">
        <h1 class="text-2xl font-bold">🚩 บล็อก & รายงาน</h1>
        <p class="mt-1 text-sm text-white/85">บล็อกแล้วระบบจะไม่จับคู่คุณกับคนนั้นอีก · รายงานจะถูกทีมงานตรวจก่อนหักคะแนน</p>
    </header>

    {{-- คะแนนของฉันในแต่ละบทบาท --}}
    <section data-tour="member.moderation.score" class="rounded-2xl bg-white/80 p-5 shadow-lg ring-1 ring-black/5 backdrop-blur dark:bg-gray-800/80 dark:ring-white/10">
        <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">คะแนนความน่าไว้ใจของฉัน</h2>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach($modMyRoles as $modRole)
                <div class="rounded-xl bg-gray-50 p-3 dark:bg-gray-900/50">
                    <p class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400">ในฐานะ{{ $modCatalog::roleLabel($modRole) }}</p>
                    <x-moderation.reputation-badge :user-id="auth()->id()" :role="$modRole" :detail="true" />
                </div>
            @endforeach
        </div>
    </section>

    {{-- รายชื่อที่บล็อก --}}
    <section class="rounded-2xl bg-white/80 p-5 shadow-lg ring-1 ring-black/5 backdrop-blur dark:bg-gray-800/80 dark:ring-white/10">
        <h2 data-tour="member.moderation.blocks" class="mb-3 text-lg font-bold text-gray-900 dark:text-white">รายชื่อที่บล็อก</h2>
        <p x-show="error" x-text="error" class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-200"></p>

        <template x-if="blocks.length === 0">
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">ยังไม่ได้บล็อกใคร</p>
        </template>

        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            <template x-for="b in blocks" :key="b.id">
                <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                            <span class="mr-1 rounded-md bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200" x-text="b.target_role_label"></span>
                            <span x-text="b.target_name"></span>
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400" x-show="b.reason" x-text="b.reason"></p>
                    </div>
                    <button type="button"
                            class="min-h-[40px] rounded-lg px-4 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 transition hover:bg-gray-50 disabled:opacity-60 dark:text-gray-200 dark:ring-gray-600 dark:hover:bg-gray-700"
                            :disabled="busyId !== null" @click="unblock(b)">
                        <span x-text="busyId === b.id ? 'กำลังปลด...' : 'ปลดบล็อก'"></span>
                    </button>
                </li>
            </template>
        </ul>
    </section>

    {{-- รายงานที่ฉันส่ง --}}
    <section class="rounded-2xl bg-white/80 p-5 shadow-lg ring-1 ring-black/5 backdrop-blur dark:bg-gray-800/80 dark:ring-white/10">
        <h2 data-tour="member.moderation.sent" class="mb-3 text-lg font-bold text-gray-900 dark:text-white">รายงานที่ฉันส่ง</h2>
        @forelse($myReports as $modReport)
            <div class="flex flex-col gap-1 border-b border-gray-100 py-3 last:border-0 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                        {{ $modCatalog::roleLabel($modReport->target_role) }} {{ $targetNames[$modReport->target_role][$modReport->target_user_id] ?? '' }}
                        · {{ $modReport->category_label }}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $modReport->created_at?->format('d/m/Y H:i') }}</p>
                </div>
                <span class="w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $modStatusTone[$modReport->status] ?? '' }}">{{ $modReport->status_label }}</span>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">ยังไม่เคยส่งรายงาน</p>
        @endforelse
    </section>

    {{-- รายงานที่ฉันโดน --}}
    <section class="rounded-2xl bg-white/80 p-5 shadow-lg ring-1 ring-black/5 backdrop-blur dark:bg-gray-800/80 dark:ring-white/10">
        <h2 data-tour="member.moderation.received" class="mb-1 text-lg font-bold text-gray-900 dark:text-white">รายงานที่ฉันโดน</h2>
        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">ไม่แสดงชื่อผู้รายงาน · ถ้าคิดว่าไม่เป็นธรรม ติดต่อทีมงานเพื่อขอปลดคะแนน</p>
        @forelse($againstMe as $modReport)
            <div class="flex flex-col gap-1 border-b border-gray-100 py-3 last:border-0 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                        ในฐานะ{{ $modCatalog::roleLabel($modReport->target_role) }} · {{ $modReport->category_label }}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $modReport->created_at?->format('d/m/Y H:i') }} · หัก {{ $modReport->penalty_points }} คะแนน{{ $modReport->status === 'open' ? ' (รอตรวจ นับครึ่งเดียว)' : '' }}</p>
                </div>
                <span class="w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $modStatusTone[$modReport->status] ?? '' }}">{{ $modReport->status_label }}</span>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">ไม่มีรายงานถึงคุณ 🎉</p>
        @endforelse
    </section>
</div>
@endsection
