@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบแคช')

@php
    $drivers = [
        'file' => ['File Cache', 'fa-file', 'เก็บแคชในไฟล์ - เหมาะสำหรับเริ่มต้น'],
        'database' => ['Database Cache', 'fa-database', 'เก็บแคชใน Database - ใช้งานง่าย'],
        'redis' => ['Redis Cache', 'fa-bolt', 'เร็วมาก - แนะนำสำหรับ Production'],
        'memcached' => ['Memcached', 'fa-memory', 'เร็วและมีประสิทธิภาพสูง'],
    ];
    // ค่าที่บริการส่งมาต่างกันตาม driver (เดิมหน้าอ่านชื่อคีย์ผิด เลยขึ้น N/A ตลอด)
    $size = $currentStats['cache_size'] ?? $currentStats['used_memory'] ?? null;
    $items = $currentStats['file_count'] ?? $currentStats['entries_count'] ?? $currentStats['curr_items'] ?? null;
    $current = $driversStatus[$currentDriver] ?? ['status' => false];
@endphp

@section('content')
<div class="space-y-5" x-data="cacheManager()" @keydown.escape.window="guide = null">

    <x-royal.page-header title="ระบบจัดการแคช" icon="fa-database" sub="เลือกและจัดการ Cache Driver เพื่อเพิ่มประสิทธิภาพระบบ">
        <button type="button" class="tr-btn" @click="location.reload()"><i class="fas fa-rotate"></i> รีเฟรช</button>
        <form data-confirm="ต้องการปรับแต่งแคชหรือไม่? ระบบจะ cache config, routes และ views เพื่อเพิ่มความเร็ว" data-confirm-ok="ปรับแต่ง" @submit.prevent="optimize()">
            <button type="submit" class="tr-btn" :disabled="busy"><i class="fas fa-gauge-high"></i> ปรับแต่งแคช</button>
        </form>
        <form data-confirm="ต้องการล้าง Cache ทั้งหมดหรือไม่?" data-confirm-ok="ล้างทั้งหมด" data-confirm-tone="danger" @submit.prevent="clearCache('all')">
            <button type="submit" class="tr-btn tr-btn-danger" :disabled="busy"><i class="fas fa-broom"></i> ล้างแคชทั้งหมด</button>
        </form>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Driver ที่ใช้งาน" :value="strtoupper($currentDriver)" icon="fa-server" />
        <x-royal.kpi label="สถานะ" :value="$current['status'] ? 'พร้อมใช้งาน' : 'ไม่พร้อม'" icon="fa-circle-check" :tone="$current['status'] ? 'success' : 'danger'" />
        <x-royal.kpi label="ขนาดแคช" :value="$size ?? '-'" icon="fa-hard-drive" tone="info" />
        <x-royal.kpi label="จำนวนรายการ" :value="is_numeric($items) ? number_format($items) : ($items ?? '-')" icon="fa-layer-group" tone="info" />
    </div>

    @if(!empty($currentStats['error']))
        <div class="tr-alert is-danger"><i class="fas fa-triangle-exclamation"></i><div>{{ $currentStats['error'] }}</div></div>
    @endif

    <x-royal.card title="เลือก Cache Driver" icon="fa-server">
        <div class="grid md:grid-cols-2 2xl:grid-cols-4 gap-4">
            @foreach($drivers as $key => [$name, $icon, $desc])
                @php
                    $status = $driversStatus[$key] ?? ['status' => false];
                    $isActive = $currentDriver === $key;
                @endphp
                <div class="rounded-lg border p-4 flex flex-col gap-3 {{ $isActive ? 'border-tr-gold-line bg-tr-raised' : 'border-tr-border' }}">
                    <div class="flex items-center gap-3">
                        <i class="fas {{ $icon }} text-2xl text-tr-gold-ink"></i>
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $name }}</div>
                            <div class="tr-hint">{{ $desc }}</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if($isActive)
                            <x-royal.status tone="success" icon="fa-circle-check" label="กำลังใช้งาน" />
                        @endif
                        <span class="tr-pill" :class="ready['{{ $key }}'] ? 'is-success' : 'is-danger'">
                            <i class="fas" :class="ready['{{ $key }}'] ? 'fa-check' : 'fa-xmark'"></i>
                            <span x-text="ready['{{ $key }}'] ? 'พร้อมใช้งาน' : 'ไม่พร้อม'">{{ $status['status'] ? 'พร้อมใช้งาน' : 'ไม่พร้อม' }}</span>
                        </span>
                    </div>
                    @if(!$status['status'])
                        <p class="tr-help" style="color:var(--tr-danger);">{{ preg_replace('/^[^\p{L}\p{N}]+/u', '', $status['message'] ?? 'ไม่สามารถใช้งานได้') }}</p>
                    @endif
                    <div class="flex gap-2 mt-auto">
                        <button type="button" class="tr-btn tr-btn-sm flex-1" @click="test('{{ $key }}')" :disabled="testing === '{{ $key }}'">
                            <i class="fas fa-plug" :class="testing === '{{ $key }}' && 'fa-spin'"></i> ทดสอบ
                        </button>
                        @if($isActive)
                            <button type="button" class="tr-btn tr-btn-sm flex-1" disabled><i class="fas fa-check"></i> กำลังใช้</button>
                        @elseif($status['status'])
                            <form class="flex-1" data-confirm="ต้องการเปลี่ยน Cache Driver เป็น {{ $name }} หรือไม่? ระบบจะล้างแคชเดิมและอัพเดท .env อัตโนมัติ" data-confirm-ok="เปลี่ยน" @submit.prevent="changeDriver('{{ $key }}')">
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary tr-btn-block" :disabled="busy">เลือก</button>
                            </form>
                        @else
                            <button type="button" class="tr-btn tr-btn-sm flex-1" @click="showGuide('{{ $key }}')"><i class="fas fa-book"></i> คู่มือติดตั้ง</button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 items-start">
        <x-royal.card title="ล้างแคชเฉพาะส่วน" icon="fa-broom">
            <div class="grid sm:grid-cols-3 gap-3">
                <button type="button" class="tr-btn" @click="clearCache('config')" :disabled="busy"><i class="fas fa-gear"></i> Config Cache</button>
                <button type="button" class="tr-btn" @click="clearCache('route')" :disabled="busy"><i class="fas fa-route"></i> Route Cache</button>
                <button type="button" class="tr-btn" @click="clearCache('view')" :disabled="busy"><i class="fas fa-eye"></i> View Cache</button>
            </div>
        </x-royal.card>

        <x-royal.card title="คำแนะนำ" icon="fa-lightbulb">
            <ul class="space-y-1 text-tr-muted">
                <li><strong class="text-tr-ink">สำหรับเว็บขนาดเล็ก:</strong> ใช้ File Cache หรือ Database Cache</li>
                <li><strong class="text-tr-ink">สำหรับ Production:</strong> ใช้ Redis Cache (แนะนำ) หรือ Memcached</li>
                <li><strong class="text-tr-ink">ประสิทธิภาพสูงสุด:</strong> Redis Cache พร้อม persistent storage</li>
                <li>ควรล้างแคชทุกครั้งหลังจากเปลี่ยน Cache Driver</li>
            </ul>
        </x-royal.card>
    </div>

    {{-- คู่มือติดตั้ง — ใช้ x-if เพื่อไม่ให้อ่านข้อมูลก่อนโหลด (เดิมขึ้น error .join ทุกครั้งที่เปิดหน้า) --}}
    <template x-if="guide">
        <div class="tr-modal" @click.self="guide = null">
            <div class="tr-modal-box" role="dialog" aria-modal="true">
                <div class="tr-modal-h">
                    <i class="fas fa-book" aria-hidden="true"></i>
                    <h2>คู่มือติดตั้ง <span x-text="guide.title"></span></h2>
                </div>
                <div class="tr-modal-b space-y-3" style="max-height:65vh; overflow:auto;">
                    <div>
                        <div class="font-semibold">สิ่งที่ต้องมี</div>
                        <ul class="list-disc pl-5">
                            <template x-for="(req, index) in guide.requirements" :key="index"><li x-text="req"></li></template>
                        </ul>
                    </div>
                    <div>
                        <div class="font-semibold">ขั้นตอนการติดตั้ง</div>
                        <pre class="tr-code block whitespace-pre-wrap" x-text="(guide.installation_steps || []).join('\n')"></pre>
                    </div>
                    <div>
                        <div class="font-semibold">ตัวอย่างการตั้งค่าใน .env</div>
                        <pre class="tr-code block whitespace-pre-wrap" x-text="guide.env_example"></pre>
                    </div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn tr-btn-primary" @click="guide = null">เข้าใจแล้ว</button>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function cacheManager() {
    const csrf = @js(csrf_token());
    const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body || {}),
    }).then(r => r.json());
    const failed = (e) => say('error', 'เกิดข้อผิดพลาด: ' + e.message);

    return {
        ready: @js(collect($driversStatus)->map(fn ($d) => (bool) $d['status'])),
        busy: false,
        testing: null,
        guide: null,

        test(driver) {
            this.testing = driver;
            post(@js(route('admin.cache.test')), { driver })
                .then(data => { this.ready[driver] = !!data.status; say(data.status ? 'success' : 'error', data.message); })
                .catch(failed)
                .finally(() => { this.testing = null; });
        },

        changeDriver(driver) {
            this.busy = true;
            post(@js(route('admin.cache.change-driver')), { driver })
                .then(data => {
                    say(data.success ? 'success' : 'error', data.message);
                    if (data.success) setTimeout(() => location.reload(), 1500);
                })
                .catch(failed)
                .finally(() => { this.busy = false; });
        },

        clearCache(type) {
            this.busy = true;
            post(@js(route('admin.cache.clear-specific')), { type })
                .then(data => say(data.success ? 'success' : 'error', data.message))
                .catch(failed)
                .finally(() => { this.busy = false; });
        },

        optimize() {
            this.busy = true;
            post(@js(route('admin.cache.optimize')))
                .then(data => say(data.success ? 'success' : 'error', data.message))
                .catch(failed)
                .finally(() => { this.busy = false; });
        },

        showGuide(driver) {
            fetch(@js(route('admin.cache.guide')) + '?driver=' + encodeURIComponent(driver), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => { if (data.success) this.guide = data.data; else say('error', 'ไม่สามารถโหลดคู่มือได้'); })
                .catch(failed);
        },
    };
}
</script>
@endsection
