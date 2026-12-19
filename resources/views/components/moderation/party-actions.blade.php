{{--
    ปุ่มรายงาน + บล็อก + ป้ายคะแนน ของอีกฝ่ายในธุรกรรมเดียวกัน (ผู้ซื้อ · ร้าน · ไรเดอร์)

    ใช้:  <x-moderation.party-actions :target-user-id="$riderUserId" target-role="rider" source-type="shop" :source-id="$order->id" />
    props:
      target-user-id / target-role  อีกฝ่าย
      source-type                   shop | fresh-market | rider-job
      source-id                     id ของธุรกรรม
      target-name (ไม่บังคับ)       ชื่อที่แสดงในหัวกล่องรายงาน
      actor-role (ไม่บังคับ)        บทบาทของฉัน — ไม่ส่ง = หาเองจากธุรกรรม (ไรเดอร์ → ร้าน → ผู้ซื้อ)
      show-badge (ค่าเริ่ม true)    แสดงป้ายคะแนนของอีกฝ่าย

    เรียก JSON ของ user.moderation.* (session) · ไม่ใช่ฝ่ายในธุรกรรม = ไม่แสดงอะไร
--}}
@props([
    'targetUserId',
    'targetRole',
    'sourceType',
    'sourceId',
    'targetName' => null,
    'actorRole' => null,
    'showBadge' => true,
])

@php
    $paMe = auth()->user();
    $paState = null;

    if ($paMe && (int) $paMe->id !== (int) $targetUserId && \App\Services\Moderation\PartyCatalog::isRole($targetRole)
        && \Illuminate\Support\Facades\Route::has('user.moderation.reports.store')) {
        $paResolver = app(\App\Services\Moderation\PartyResolver::class);
        $paSource = $paResolver->loadSource($sourceType, $sourceId);

        if ($paSource) {
            $paParties = $paResolver->partiesFor($paSource);
            $paMine = array_map(fn ($p) => $p['role'], array_filter($paParties, fn ($p) => $p['user_id'] === (int) $paMe->id));
            $paRole = $actorRole && in_array($actorRole, $paMine, true) ? $actorRole : null;
            foreach ([\App\Services\Moderation\PartyCatalog::ROLE_RIDER, \App\Services\Moderation\PartyCatalog::ROLE_STORE, \App\Services\Moderation\PartyCatalog::ROLE_BUYER] as $paCandidate) {
                $paRole ??= in_array($paCandidate, $paMine, true) ? $paCandidate : null;
            }
            $paTargetIsParty = collect($paParties)->contains(fn ($p) => $p['user_id'] === (int) $targetUserId && $p['role'] === $targetRole);

            if ($paRole && $paTargetIsParty) {
                $paState = [
                    'actorRole' => $paRole,
                    'targetUserId' => (int) $targetUserId,
                    'targetRole' => $targetRole,
                    'targetLabel' => \App\Services\Moderation\PartyCatalog::roleLabel($targetRole),
                    'targetName' => $targetName ?: ($paResolver->displayNames([(int) $targetUserId], $targetRole)[(int) $targetUserId] ?? \App\Services\Moderation\PartyCatalog::roleLabel($targetRole)),
                    'sourceType' => $sourceType,
                    'sourceId' => (int) $sourceId,
                    'blocked' => \App\Models\PartyBlock::where([
                        'blocker_user_id' => $paMe->id, 'blocker_role' => $paRole,
                        'blocked_user_id' => (int) $targetUserId, 'blocked_role' => $targetRole,
                    ])->exists(),
                    'reported' => \App\Models\PartyReport::where([
                        'reporter_user_id' => $paMe->id, 'reporter_role' => $paRole,
                        'target_user_id' => (int) $targetUserId, 'target_role' => $targetRole,
                        'source_type' => $paSource->getMorphClass(), 'source_id' => (int) $paSource->getKey(),
                    ])->exists(),
                    'categories' => \App\Services\Moderation\PartyCatalog::categoriesFor($targetRole),
                    'urls' => [
                        'report' => route('user.moderation.reports.store'),
                        'block' => route('user.moderation.blocks.store'),
                        'unblock' => route('user.moderation.blocks.destroy'),
                    ],
                    'csrf' => csrf_token(),
                ];
            }
        }
    }
@endphp

@if($paState)
    @once
        <script>
            /**
             * ปุ่มรายงาน/บล็อกข้ามฝ่าย (คอมโพเนนต์ x-moderation.party-actions)
             * กดซ้ำระหว่างส่งไม่ได้ (busy) · ข้อความผิดพลาดเป็นภาษาไทยจาก server หรือข้อความกลาง
             */
            window.tpPartyActions = function (cfg) {
                return {
                    cfg: cfg,
                    blocked: cfg.blocked,
                    reported: cfg.reported,
                    open: false,
                    busy: false,
                    category: '',
                    detail: '',
                    alsoBlock: false,
                    error: '',
                    notice: '',
                    async send(url, method, body) {
                        const res = await fetch(url, {
                            method: method,
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.cfg.csrf,
                            },
                            body: JSON.stringify(body),
                        });
                        let json = null;
                        try { json = await res.json(); } catch (e) { json = null; }
                        if (! res.ok || ! json || json.success !== true) {
                            throw new Error((json && json.message) || (res.status === 419 ? 'หน้าเว็บหมดอายุ กรุณารีเฟรชแล้วลองใหม่' : 'ระบบขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง'));
                        }
                        return json;
                    },
                    openReport() {
                        this.error = '';
                        this.open = true;
                    },
                    async submitReport() {
                        if (this.busy) return;
                        if (! this.category) { this.error = 'กรุณาเลือกหัวข้อที่ต้องการรายงาน'; return; }
                        this.busy = true;
                        this.error = '';
                        try {
                            const json = await this.send(this.cfg.urls.report, 'POST', {
                                reporter_role: this.cfg.actorRole,
                                target_user_id: this.cfg.targetUserId,
                                target_role: this.cfg.targetRole,
                                category: this.category,
                                detail: this.detail,
                                source_type: this.cfg.sourceType,
                                source_id: this.cfg.sourceId,
                                also_block: this.alsoBlock,
                            });
                            this.reported = true;
                            if (this.alsoBlock) this.blocked = true;
                            this.open = false;
                            this.notice = json.message;
                        } catch (e) {
                            this.error = e.message;
                        } finally {
                            this.busy = false;
                        }
                    },
                    async toggleBlock() {
                        if (this.busy) return;
                        if (! this.blocked && ! confirm('บล็อก' + this.cfg.targetLabel + ' "' + this.cfg.targetName + '"?\nระบบจะไม่จับคู่คุณกับคนนี้อีก (ปลดบล็อกได้ภายหลัง)')) return;
                        this.busy = true;
                        this.notice = '';
                        try {
                            const body = {
                                actor_role: this.cfg.actorRole,
                                target_user_id: this.cfg.targetUserId,
                                target_role: this.cfg.targetRole,
                            };
                            if (! this.blocked) {
                                body.source_type = this.cfg.sourceType;
                                body.source_id = this.cfg.sourceId;
                            }
                            const json = await this.send(this.blocked ? this.cfg.urls.unblock : this.cfg.urls.block, this.blocked ? 'DELETE' : 'POST', body);
                            this.blocked = ! this.blocked;
                            this.notice = json.message;
                        } catch (e) {
                            this.notice = e.message;
                        } finally {
                            this.busy = false;
                        }
                    },
                };
            };
        </script>
    @endonce

    <div {{ $attributes->merge(['class' => 'flex flex-col gap-2']) }} x-data="tpPartyActions(@js($paState))">
        <div class="flex flex-wrap items-center gap-2">
            @if($showBadge)
                <x-moderation.reputation-badge :user-id="$targetUserId" :role="$targetRole" />
            @endif

            <button type="button"
                    class="inline-flex min-h-[36px] items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold ring-1 transition disabled:cursor-not-allowed disabled:opacity-60 bg-white text-rose-600 ring-rose-200 hover:bg-rose-50 dark:bg-gray-800 dark:text-rose-300 dark:ring-rose-800 dark:hover:bg-rose-900/30"
                    :disabled="busy || reported"
                    @click="openReport()">
                <span aria-hidden="true">🚩</span>
                <span x-text="reported ? 'รายงานแล้ว' : 'รายงาน'">รายงาน</span>
            </button>

            <button type="button"
                    class="inline-flex min-h-[36px] items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold ring-1 transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="blocked
                        ? 'bg-gray-800 text-white ring-gray-700 hover:bg-gray-700 dark:bg-gray-200 dark:text-gray-900 dark:ring-gray-300'
                        : 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-600 dark:hover:bg-gray-700'"
                    :disabled="busy"
                    @click="toggleBlock()">
                <span aria-hidden="true">⛔</span>
                <span x-text="blocked ? 'ปลดบล็อก' : 'บล็อก'">บล็อก</span>
            </button>
        </div>

        <p x-show="notice" x-cloak x-text="notice" class="text-xs text-gray-600 dark:text-gray-300"></p>

        {{-- กล่องรายงาน (teleport ออกนอก container ที่อาจมี transform) --}}
        <template x-teleport="body">
            <div x-show="open" x-cloak
                 class="fixed inset-0 z-[90] flex items-end justify-center bg-black/50 p-0 backdrop-blur-sm sm:items-center sm:p-4"
                 x-transition.opacity
                 @keydown.escape.window="if (! busy) open = false"
                 @click.self="if (! busy) open = false"
                 role="dialog" aria-modal="true">
                <div class="max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white/95 p-5 shadow-2xl ring-1 ring-black/5 dark:bg-gray-900/95 dark:ring-white/10 sm:max-w-md sm:rounded-2xl"
                     x-transition>
                    <div class="mb-4 flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900 dark:text-white">รายงาน<span x-text="cfg.targetLabel"></span></h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400" x-text="cfg.targetName"></p>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-800" @click="open = false" :disabled="busy" aria-label="ปิด">✕</button>
                    </div>

                    <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-200">เกิดอะไรขึ้น?</p>
                    <div class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <template x-for="c in cfg.categories" :key="c.key">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-sm ring-1 transition"
                                   :class="category === c.key
                                        ? 'bg-rose-50 text-rose-700 ring-rose-300 dark:bg-rose-900/30 dark:text-rose-200 dark:ring-rose-700'
                                        : 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700'">
                                <input type="radio" class="sr-only" :name="'pa-cat-' + cfg.targetRole + cfg.targetUserId" :value="c.key" x-model="category">
                                <span x-text="c.label"></span>
                            </label>
                        </template>
                    </div>

                    <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200" :for="'pa-detail-' + cfg.targetRole + cfg.targetUserId">รายละเอียดเพิ่มเติม (ไม่บังคับ)</label>
                    <textarea :id="'pa-detail-' + cfg.targetRole + cfg.targetUserId" rows="3" maxlength="1000" x-model="detail"
                              class="mb-3 w-full rounded-xl border-gray-300 text-sm focus:border-rose-400 focus:ring-rose-400 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
                              placeholder="เล่าสิ่งที่เกิดขึ้นสั้นๆ ช่วยให้ทีมงานตรวจสอบได้เร็วขึ้น"></textarea>

                    <label class="mb-4 flex cursor-pointer items-center gap-2 text-sm text-gray-700 dark:text-gray-200" x-show="! blocked">
                        <input type="checkbox" x-model="alsoBlock" class="rounded border-gray-300 text-rose-600 focus:ring-rose-500 dark:border-gray-600 dark:bg-gray-800">
                        บล็อกคนนี้ด้วย (จะไม่ถูกจับคู่กันอีก)
                    </label>

                    <p x-show="error" x-text="error" class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-200"></p>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" class="min-h-[44px] rounded-xl px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800" @click="open = false" :disabled="busy">ยกเลิก</button>
                        <button type="button"
                                class="min-h-[44px] rounded-xl bg-gradient-to-r from-rose-500 to-red-600 px-5 py-2 text-sm font-semibold text-white shadow-lg transition hover:from-rose-600 hover:to-red-700 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="busy || ! category" @click="submitReport()">
                            <span x-show="! busy">ส่งรายงาน</span>
                            <span x-show="busy" x-cloak>กำลังส่ง...</span>
                        </button>
                    </div>
                    <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">ทีมงานจะตรวจสอบก่อนหักคะแนน · อีกฝ่ายไม่เห็นว่าใครรายงาน</p>
                </div>
            </div>
        </template>
    </div>
@endif
