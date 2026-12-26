{{--
    🔁 (2026-12-26) บัญชี ElevenLabs ในพูล — ชุดเดียวกับหน้า "คีย์ AI ทั้งหมด" (แก้ที่ไหนก็เห็นตรงกัน)
    รับ $pool จาก FortuneCharacterVoiceController::poolView() และ $voiceGaps
--}}
<div class="tr-card p-5 md:p-6 mb-6" x-data="elevenLabsPool()">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div>
            <h2 class="text-lg font-bold text-tr-ink"><i class="fas fa-key" aria-hidden="true"></i> บัญชี ElevenLabs</h2>
            <p class="text-xs text-tr-muted mt-1">
                ใส่ได้หลายบัญชี ระบบหมุนใช้ให้เอง · บัญชีไหนเครดิตไม่พอหรือใช้ไม่ได้ จะสลับไปบัญชีถัดไปทันที ลูกค้าไม่ต้องกดใหม่
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(($pool['totals']['balance'] ?? null) !== null)
                <span class="tr-pill {{ $pool['totals']['balance'] > 0 ? 'is-success' : 'is-danger' }}">
                    เหลือรวม {{ number_format($pool['totals']['balance']) }} เครดิต{{ $pool['totals']['unknown'] ? ' + '.$pool['totals']['unknown'].' บัญชีที่ไม่ทราบยอด' : '' }}
                </span>
            @endif
            <a href="{{ route('admin.ai-api-keys.provider', 'elevenlabs') }}" class="tr-btn tr-btn-sm"><i class="fas fa-sliders" aria-hidden="true"></i> จัดการในหน้าคีย์ AI</a>
        </div>
    </div>

    @if($pool['legacy'])
        <p class="mb-4 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft text-tr-warning text-sm">
            กำลังใช้คีย์เดิม <code class="font-mono">{{ $pool['legacy'] }}</code> ที่ยังไม่ได้ย้ายเข้าพูล — เพิ่มบัญชีด้านล่างเมื่อไร ระบบจะใช้เฉพาะบัญชีในพูล ถ้ายังต้องการคีย์นี้ให้เพิ่มด้วย
        </p>
    @endif

    @if($pool['keys'])
        <div class="flex flex-wrap items-end gap-3 mb-4">
            <div class="grow max-w-md">
                <label class="tr-label" for="el-mode">วิธีหมุนบัญชี</label>
                <select id="el-mode" class="tr-select w-full" x-model="mode" @change="saveMode()" :disabled="savingMode">
                    @foreach($pool['modes'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <p class="text-xs text-tr-muted pb-2">เลือกแล้วบันทึกทันที มีผลกับเสียงที่สร้างครั้งถัดไป</p>
        </div>

        <div class="tr-table-wrap rounded-lg border border-tr-border">
            <table class="tr-table">
                <thead>
                    <tr><th>บัญชี</th><th>สถานะ</th><th>เครดิตเหลือ</th><th class="num">ความสำคัญ</th><th class="num">ใช้วันนี้</th><th>ใช้ล่าสุด</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @foreach($pool['keys'] as $key)
                        <tr>
                            <td data-label="บัญชี">
                                <span class="font-semibold text-tr-ink">{{ $key['name'] }}</span>
                                <span class="block text-xs font-mono text-tr-muted">••••{{ substr($key['masked_key'], -4) }}</span>
                            </td>
                            <td data-label="สถานะ">
                                <span class="flex flex-wrap gap-1">
                                    @if($key['is_critical'])
                                        <span class="tr-pill is-danger" title="{{ $key['last_error'] }}">คีย์ใช้ไม่ได้ — แก้คีย์</span>
                                    @elseif(! $key['is_active'])
                                        <span class="tr-pill">ปิดอยู่</span>
                                    @elseif(! $key['is_tested'])
                                        <span class="tr-pill is-warning">ยังไม่ผ่านการทดสอบ</span>
                                    @elseif(! $key['is_available'])
                                        <span class="tr-pill is-warning">{{ $key['disabled_until'] ? 'พัก — กลับมา '.$key['disabled_until'] : 'ถึงเพดานที่ตั้งไว้' }}</span>
                                    @elseif($key['credit']['tone'] === 'danger')
                                        <span class="tr-pill is-danger">เครดิตหมด — ใช้เป็นคิวท้าย</span>
                                    @else
                                        <span class="tr-pill is-success">พร้อมใช้</span>
                                    @endif
                                    @if($key['id'] === $pool['next'] && $key['credit']['tone'] !== 'danger')
                                        <span class="tr-pill is-info">คิวถัดไป</span>
                                    @endif
                                    @if(in_array($key['id'], $pool['twins'], true))
                                        <span class="tr-pill is-warning" title="ใช้เครดิตก้อนเดียวกัน หมุนสลับแล้วเครดิตไม่ได้เพิ่ม">บัญชีซ้ำกัน</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="เครดิตเหลือ">@include('admin.ai-api-keys._credit', ['key' => $key])</td>
                            <td data-label="ความสำคัญ" class="num">{{ $key['priority'] }}</td>
                            <td data-label="ใช้วันนี้" class="num">{{ number_format($key['tokens_used_today']) }}<span class="block text-xs text-tr-muted">{{ number_format($key['requests_today']) }} ครั้ง</span></td>
                            <td data-label="ใช้ล่าสุด" class="text-sm text-tr-muted">{{ $key['last_used_at'] ?? 'ยังไม่เคยใช้' }}</td>
                            <td class="act">
                                <button type="button" class="tr-btn tr-btn-sm" :disabled="busy" @click="act({{ $key['id'] }}, 'toggle')">{{ $key['is_active'] ? 'ปิดใช้' : 'เปิดใช้' }}</button>
                                @component('admin.users._row-menu')
                                    <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" @click="act({{ $key['id'] }}, 'test')"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบคีย์</button>
                                    <a href="{{ route('admin.ai-api-keys.edit', $key['id']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข / เปลี่ยนคีย์</a>
                                    <a href="{{ route('admin.ai-api-keys.key.logs', $key['id']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติการใช้</a>
                                    <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger" @click="remove({{ $key['id'] }}, @js($key['name']))"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                @endcomponent
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @foreach($voiceGaps as $gap)
        <p class="mt-3 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft text-tr-warning text-sm">
            เสียงของ <b>{{ $gap['persona'] }}</b> ไม่มีใน "{{ $gap['accounts'] }}" — ระบบจะข้ามบัญชีนี้เมื่อพูดด้วยเสียงนี้ ถ้าอยากให้หมุนใช้ได้ ให้เพิ่มเสียงเดียวกันเข้า My Voices ของบัญชีนั้น
        </p>
    @endforeach

    {{-- เพิ่มบัญชี --}}
    <form method="POST" action="{{ route('admin.fortune.character-voices.keys.store') }}" class="mt-5 pt-4 border-t border-tr-border space-y-3" @submit="adding = true">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        <div>
            <label class="tr-label" for="el-name">ชื่อบัญชี</label>
            <input id="el-name" type="text" name="name" maxlength="100" value="{{ old('name') }}" placeholder="เช่น บัญชีสำรอง 1" class="tr-input w-full">
        </div>
        <div class="md:col-span-2">
            <label class="tr-label" for="el-key">API key</label>
            <input id="el-key" type="password" name="elevenlabs_api_key" required autocomplete="new-password" data-lpignore="true" data-1p-ignore spellcheck="false" placeholder="sk_…" class="tr-input w-full font-mono">
        </div>
        <div>
            <label class="tr-label" for="el-priority">ความสำคัญ (0–100)</label>
            <input id="el-priority" type="number" name="priority" min="0" max="100" value="{{ old('priority', 50) }}" class="tr-input w-full">
        </div>
        </div>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="adding"><i class="fas fa-plus" aria-hidden="true"></i> <span x-text="adding ? 'กำลังทดสอบ…' : 'เพิ่มบัญชี'">เพิ่มบัญชี</span></button>
        <p class="text-xs text-tr-muted m-0">
            สร้าง key ที่ <a href="https://elevenlabs.io/app/developers/api-keys" target="_blank" rel="noopener" class="text-tr-info underline">elevenlabs.io → Developers → API Keys</a>
            เปิดสิทธิ์ Text to Speech, Speech to Text, Voices (Read), Models (Read) และ User (Read) เพื่อให้เห็นเครดิตคงเหลือ · ระบบทดสอบก่อนบันทึก ไม่เสียเครดิต · เก็บแบบเข้ารหัส
        </p>
    </form>
</div>

@include('admin.ai-api-keys._credit-script')
@push('scripts')
<script>
function elevenLabsPool() {
    const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    const send = async (url, method, body) => {
        const response = await fetch(url, {
            method,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: body ? JSON.stringify(body) : undefined,
        });
        return response.json();
    };

    return {
        ...aiKeyCredits(@json((object) collect($pool['keys'])->mapWithKeys(fn ($k) => [$k['id'] => $k['credit']])->all())),
        mode: @json($pool['mode']),
        savedMode: @json($pool['mode']),
        savingMode: false,
        busy: false,
        adding: false,

        async saveMode() {
            this.savingMode = true;
            try {
                const data = await send(@js(route('admin.ai-api-keys.provider.settings', 'elevenlabs')), 'PUT', { rotation_mode: this.mode });
                if (!data.success) throw new Error(data.message);
                this.savedMode = this.mode;
                say('success', 'เปลี่ยนวิธีหมุนบัญชีแล้ว');
                setTimeout(() => window.location.reload(), 900); // ป้าย "คิวถัดไป" เปลี่ยนตามโหมด
            } catch (e) {
                this.mode = this.savedMode;
                say('error', 'บันทึกวิธีหมุนไม่สำเร็จ ใช้วิธีเดิมต่อ');
            } finally {
                this.savingMode = false;
            }
        },

        async act(id, action) {
            if (this.busy) return;
            this.busy = true;
            try {
                const data = await send(`/admin/ai-api-keys/${id}/${action}`, 'POST');
                say(data.success ? 'success' : 'error', data.message || 'ทำรายการไม่สำเร็จ');
                setTimeout(() => window.location.reload(), data.success ? 1000 : 3500);
            } catch (e) {
                say('error', 'เชื่อมต่อไม่สำเร็จ ลองใหม่อีกครั้ง');
            } finally {
                this.busy = false;
            }
        },

        async remove(id, name) {
            if (! await trAsk(`ลบบัญชี "${name}" ออกจากพูลใช่ไหมคะ? ไฟล์เสียงที่สร้างไว้แล้วยังเล่นได้`, { title: 'ลบบัญชี ElevenLabs', ok: 'ลบ', tone: 'danger' })) return;
            try {
                const data = await send(`/admin/ai-api-keys/${id}`, 'DELETE');
                if (!data.success) throw new Error(data.message);
                window.location.reload();
            } catch (e) {
                say('error', 'ลบไม่สำเร็จ ลองใหม่อีกครั้ง');
            }
        },
    };
}
</script>
@endpush
