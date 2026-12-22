{{-- คอนเทนต์สายมูอัตโนมัติ — โครง "ฟอร์มและตั้งค่า" + หมวด/หัวข้อ + โพสล่าสุด --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@php
    // ช่วงเวลาโพสเริ่มต้น ถ้ายังไม่เคยตั้ง
    $scheduleSlots = ! empty($settings->mystic_content_schedule) ? $settings->mystic_content_schedule : ['08:00', '20:00'];
@endphp

<x-royal.page-header :title="$pageTitle" icon="fa-moon" sub="โพส Facebook ของแม่หมอจันทรา — สายมู / แก้เคล็ด / สิ่งลี้ลับ ฯลฯ ตาม schedule">
    <x-royal.status :value="$settings->mystic_content_enabled ? 'active' : 'inactive'" :label="$settings->mystic_content_enabled ? 'ระบบเปิดทำงาน' : 'ระบบปิดอยู่'" />
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="mysticContentPage()" @keydown.escape.window="modalOpen = false">
    <x-royal.stats :items="[
        ['label' => 'โพสรวมทั้งหมด', 'value' => number_format($stats['total_posts']), 'icon' => 'fa-layer-group'],
        ['label' => 'โพสสำเร็จวันนี้', 'value' => $stats['posted_today'], 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ล้มเหลววันนี้', 'value' => $stats['failed_today'], 'icon' => 'fa-triangle-exclamation', 'tone' => $stats['failed_today'] > 0 ? 'danger' : null],
        ['label' => 'หมวดที่เปิดใช้งาน', 'value' => $stats['enabled_topics'].'/'.$topics->count(), 'icon' => 'fa-book-open'],
    ]" />

    {{-- ตั้งค่าระบบ --}}
    <form action="{{ route('admin.fortune.mystic.settings.update') }}" method="POST" data-once>
        @csrf
        @method('PUT')
        <section class="tr-card">
            <x-royal.section title="สถานะระบบ" icon="fa-sliders">
                <label class="tr-option">
                    <input type="hidden" name="daily_horoscope_per_day_enabled" value="0">
                    <input type="checkbox" class="tr-switch" name="daily_horoscope_per_day_enabled" value="1" @checked($settings->daily_horoscope_per_day_enabled)>
                    <span>
                        <span class="block font-semibold">ระบบดวงรายวันเกิด (เดิม) — ตี 1-7 โมงเช้า</span>
                        <span class="tr-help block">โพสดวงประจำวันสำหรับคนเกิดวันจันทร์-อาทิตย์ (รายชั่วโมง 01:00-07:00) <b>— ปิดเป็น default หลัง deploy v3</b></span>
                    </span>
                </label>
                <label class="tr-option">
                    <input type="hidden" name="mystic_content_enabled" value="0">
                    <input type="checkbox" class="tr-switch" name="mystic_content_enabled" value="1" @checked($settings->mystic_content_enabled)>
                    <span>
                        <span class="block font-semibold">ระบบคอนเทนต์สายมู (ใหม่)</span>
                        <span class="tr-help block">โพสคอนเทนต์ สายมู / แก้เคล็ด / ปัญหาชีวิต / สิ่งลี้ลับ / รู้หรือไม่ทั่วโลก — สุ่มหัวข้อหมุนเวียน + AI เขียนใหม่จากแหล่งเว็บที่น่าเชื่อถือ</span>
                    </span>
                </label>
            </x-royal.section>

            <x-royal.section title="ตารางเวลาโพส" icon="fa-clock" hint="กำหนดชั่วโมงที่ต้องการโพส (Asia/Bangkok) — โพสได้สูงสุด 6 ครั้ง/วัน เพื่อไม่ให้โดน FB ลด reach">
                <div x-data="{ slots: {{ \Illuminate\Support\Js::from(array_values($scheduleSlots)) }} }" class="space-y-2">
                    <template x-for="(slot, idx) in slots" :key="idx">
                        <div class="flex items-center gap-2">
                            <input type="time" :name="'mystic_content_schedule[' + idx + ']'" x-model="slots[idx]" :aria-label="'เวลาโพสช่วงที่ ' + (idx + 1)" class="tr-input" style="max-width:12rem;">
                            <button type="button" @click="slots.splice(idx, 1)" class="tr-btn tr-btn-danger-outline" title="ลบช่วงเวลา" aria-label="ลบช่วงเวลา"><i class="fas fa-trash" aria-hidden="true"></i></button>
                        </div>
                    </template>
                    <button type="button" @click="if (slots.length < 6) slots.push('12:00')" :disabled="slots.length >= 6" class="tr-btn tr-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม slot (สูงสุด 6 ตัว)</button>
                </div>
            </x-royal.section>

            <x-royal.section title="คุณภาพคอนเทนต์" icon="fa-pen">
                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="tr-label" for="my-min">ความยาวขั้นต่ำ (ตัวอักษร)</label>
                        <input id="my-min" type="number" name="mystic_content_caption_min" value="{{ $settings->mystic_content_caption_min ?? 400 }}" min="100" max="2000" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="my-max">ความยาวสูงสุด (ตัวอักษร)</label>
                        <input id="my-max" type="number" name="mystic_content_caption_max" value="{{ $settings->mystic_content_caption_max ?? 700 }}" min="200" max="3000" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="my-tags">จำนวน Hashtag/โพส</label>
                        <input id="my-tags" type="number" name="mystic_content_hashtag_count" value="{{ $settings->mystic_content_hashtag_count ?? 6 }}" min="0" max="10" class="tr-input">
                        <p class="tr-help">แนะนำ ≤7 (เกินจะโดน FB ลด reach)</p>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="Web Search API" icon="fa-magnifying-glass" hint="AI จะค้นข้อมูลจากเว็บที่น่าเชื่อถือก่อนเขียนบทความ — เลือกอย่างน้อย 1 service หรือใช้ DuckDuckGo ฟรี (ไม่ต้องคีย์)">
                <div>
                    <label class="tr-label" for="my-tavily">Tavily API Key <span class="tr-hint">(แนะนำ — 1000 free/เดือน)</span>
                        @if(! empty($settings->tavily_api_key))
                            <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> บันทึกแล้ว ({{ strlen($settings->tavily_api_key) }} ตัวอักษร)</span>
                        @endif
                    </label>
                    <input id="my-tavily" type="password" name="tavily_api_key" autocomplete="off" class="tr-input" placeholder="{{ $settings->tavily_api_key ? '••••••••••••• (เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน — กรอกใหม่เพื่อแทนที่)' : 'tvly-... (สมัครฟรีที่ tavily.com)' }}">
                    @if(! empty($settings->tavily_api_key))
                        <p class="tr-help"><i class="fas fa-lock" aria-hidden="true"></i> Key ถูกบันทึกในฐานข้อมูลแล้ว — ช่อง input ว่างเป็นเรื่องปกติ (browser ไม่แสดง password ที่บันทึกไว้)</p>
                    @endif
                </div>
                <div>
                    <label class="tr-label" for="my-brave">Brave Search API Key <span class="tr-hint">(fallback — 2000 free/เดือน)</span>
                        @if(! empty($settings->brave_search_api_key))
                            <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> บันทึกแล้ว ({{ strlen($settings->brave_search_api_key) }} ตัวอักษร)</span>
                        @endif
                    </label>
                    <input id="my-brave" type="password" name="brave_search_api_key" autocomplete="off" class="tr-input" placeholder="{{ $settings->brave_search_api_key ? '••••••••••••• (เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน)' : 'BSA... (สมัครที่ brave.com/search/api)' }}">
                </div>
                <div class="tr-alert is-info">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    <span><b>ฟรีเกือบทั้งระบบ:</b> 2 โพส/วัน × 30 วัน = 60 search/เดือน → Tavily ฟรี 1000 หรือ Brave ฟรี 2000 ใช้ไม่หมดแน่นอน หากไม่กรอกคีย์ใดๆ ระบบจะใช้ DuckDuckGo HTML scraping (ฟรีไม่จำกัด)</span>
                </div>
            </x-royal.section>
        </section>
        <x-royal.savebar />
    </form>

    {{-- โพสทันที (ทดสอบ) --}}
    <x-royal.card title="โพสทันที (ทดสอบ)" icon="fa-bolt" hint="โพสตอนนี้เลย ไม่ต้องรอ schedule — ใช้สำหรับทดสอบหรือรันโพสที่พลาด">
        <form action="{{ route('admin.fortune.mystic.publish-now') }}" method="POST" class="flex flex-wrap items-end gap-3" data-once
              data-confirm="ระบบจะสร้างคอนเทนต์และโพสขึ้นเพจ Facebook จริงทันที ถ้าเลือก --force โพสเดิมของช่วงเวลานั้นจะถูกลบก่อน ต้องการทำต่อหรือไม่?"
              data-confirm-title="โพสขึ้นเพจทันที" data-confirm-ok="โพสเลย">
            @csrf
            <div>
                <label class="tr-label" for="my-slot">Slot Hour (0-23)</label>
                <input id="my-slot" type="number" name="slot" value="{{ now('Asia/Bangkok')->hour }}" min="0" max="23" class="tr-input" style="max-width:9rem;">
            </div>
            <label class="tr-option">
                <input type="hidden" name="force" value="0">
                <input type="checkbox" class="tr-check" name="force" value="1">
                <span>--force (ลบของเก่าก่อน)</span>
            </label>
            <button type="submit" class="tr-btn"><i class="fas fa-bolt" aria-hidden="true"></i> โพสทันที</button>
        </form>
    </x-royal.card>

    {{-- หมวดและหัวข้อ --}}
    <x-royal.card title="หมวดและหัวข้อ" icon="fa-book-open" hint="สุ่มหมวด → สุ่ม sub-topic → search web → AI rewrite → โพส (1 บรรทัด = 1 รายการ ใน textarea)">
        <div class="space-y-2">
            @if($topics->isEmpty())
                <x-royal.empty title="ยังไม่มีหมวด" icon="fa-book-open" />
            @endif
            @foreach($topics as $topic)
                <details class="rounded-xl" style="border:1px solid var(--tr-line);">
                    <summary class="flex items-center justify-between gap-3 p-3 cursor-pointer">
                        <span class="flex items-center gap-3 min-w-0">
                            <span style="font-size:1.35rem;" aria-hidden="true">{{ $topic->emoji }}</span>
                            <span class="min-w-0">
                                <span class="block font-semibold">{{ $topic->name_th }}</span>
                                <span class="tr-hint block">{{ count($topic->sub_topic_pool ?? []) }} sub-topics · ใช้ไป {{ $topic->use_count }} ครั้ง @if($topic->last_used_at) · ล่าสุด {{ $topic->last_used_at->diffForHumans() }} @endif</span>
                            </span>
                        </span>
                        <x-royal.status :value="$topic->is_enabled ? 'active' : 'inactive'" :label="$topic->is_enabled ? 'เปิด' : 'ปิด'" />
                    </summary>
                    <form action="{{ route('admin.fortune.mystic.topics.update', $topic) }}" method="POST" class="p-3 space-y-3" style="border-top:1px solid var(--tr-line);" data-once>
                        @csrf
                        @method('PUT')
                        <div class="grid sm:grid-cols-4 gap-3">
                            <div class="sm:col-span-3">
                                <label class="tr-label" for="tp-name-{{ $topic->id }}">ชื่อหมวด</label>
                                <input id="tp-name-{{ $topic->id }}" type="text" name="name_th" value="{{ $topic->name_th }}" class="tr-input">
                            </div>
                            <div>
                                <label class="tr-label" for="tp-emoji-{{ $topic->id }}">Emoji</label>
                                <input id="tp-emoji-{{ $topic->id }}" type="text" name="emoji" value="{{ $topic->emoji }}" maxlength="10" class="tr-input">
                            </div>
                        </div>
                        <div>
                            <label class="tr-label" for="tp-desc-{{ $topic->id }}">คำอธิบาย</label>
                            <input id="tp-desc-{{ $topic->id }}" type="text" name="description_th" value="{{ $topic->description_th }}" class="tr-input">
                        </div>
                        <div class="grid md:grid-cols-2 gap-3">
                            @foreach([
                                'sub_topic_pool_text' => ['Sub-topics (1 บรรทัด/รายการ)', 'sub_topic_pool', 6],
                                'hashtag_pool_text' => ['Hashtags (1 บรรทัด/รายการ — ขึ้นต้นด้วย #)', 'hashtag_pool', 6],
                                'image_keywords_text' => ['Image Keywords (eng — สำหรับ AI image)', 'image_keywords', 4],
                                'search_queries_text' => ['Search Queries (สำหรับ web search)', 'search_queries', 4],
                            ] as $field => [$fieldLabel, $attr, $rows])
                                <div>
                                    <label class="tr-label" for="tp-{{ $field }}-{{ $topic->id }}">{{ $fieldLabel }}</label>
                                    <textarea id="tp-{{ $field }}-{{ $topic->id }}" name="{{ $field }}" rows="{{ $rows }}" class="tr-textarea">{{ implode("\n", $topic->{$attr} ?? []) }}</textarea>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="tr-option">
                                <input type="hidden" name="is_enabled" value="0">
                                <input type="checkbox" class="tr-switch" name="is_enabled" value="1" @checked($topic->is_enabled)>
                                <span>เปิดใช้งานหมวดนี้</span>
                            </label>
                            <label class="flex items-center gap-2">
                                <span>ลำดับ:</span>
                                <input type="number" name="sort_order" value="{{ $topic->sort_order }}" min="0" class="tr-input" style="max-width:7rem;">
                            </label>
                            <button type="submit" class="tr-btn tr-btn-primary ml-auto"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกหมวดนี้</button>
                        </div>
                    </form>
                </details>
            @endforeach
        </div>
    </x-royal.card>

    {{-- โพสล่าสุด --}}
    <x-royal.card title="โพสล่าสุด" icon="fa-scroll" flush>
        @if($recentPosts->isEmpty())
            <x-royal.empty title="ยังไม่มีโพส" text="กดปุ่ม “โพสทันที” ด้านบนเพื่อทดสอบ" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่ · slot</th><th>หมวด</th><th>หัวข้อ</th><th>Search</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($recentPosts as $post)
                            <tr>
                                <td data-label="วันที่ · slot" class="tr-num">{{ $post->post_date->format('d/m') }} · {{ sprintf('%02d:00', $post->slot_hour) }}</td>
                                <td data-label="หมวด">
                                    @if($post->topic)
                                        {{ $post->topic->emoji }} {{ $post->topic->name_th }}
                                    @else
                                        <span class="tr-hint">—</span>
                                    @endif
                                </td>
                                <td data-label="หัวข้อ">{{ $post->sub_topic ?? '—' }}</td>
                                <td data-label="Search">{{ $post->search_provider ?? '—' }}</td>
                                <td data-label="สถานะ">
                                    @if($post->status === 'posted')
                                        <x-royal.status value="completed" label="โพสแล้ว" />
                                    @elseif($post->status === 'failed')
                                        <x-royal.status value="failed" label="ล้มเหลว" :title="$post->error_message" />
                                    @else
                                        <x-royal.status :value="$post->status" />
                                    @endif
                                </td>
                                <td class="act">
                                    @if($post->fb_post_url)
                                        <a href="{{ $post->fb_post_url }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm">FB <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                    @endif
                                    <button type="button" @click="viewPost({{ $post->id }})" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    {{-- หน้าต่างรายละเอียดโพส --}}
    <div x-show="modalOpen" x-cloak class="tr-modal" @click.self="modalOpen = false">
        <div class="tr-modal-box" style="width:min(720px,100%);" role="dialog" aria-modal="true" aria-label="รายละเอียดโพส">
            <div class="tr-modal-h">
                <i class="fas fa-eye" aria-hidden="true"></i>
                <h3>รายละเอียดโพส</h3>
                <button type="button" @click="modalOpen = false" class="tr-btn tr-btn-ghost" title="ปิด" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="tr-modal-b">
                <template x-if="currentPost">
                    <div class="space-y-3">
                        <div><b>วันที่:</b> <span x-text="currentPost.post_date + ' slot ' + currentPost.slot_hour + ':00'"></span></div>
                        <div><b>หมวด:</b> <span x-text="currentPost.topic"></span></div>
                        <div><b>หัวข้อ:</b> <span x-text="currentPost.sub_topic"></span></div>
                        <div x-show="currentPost.image_url"><img :src="currentPost.image_url" alt="ภาพประกอบโพส" class="max-w-full rounded-lg"></div>
                        <div>
                            <b>Caption:</b>
                            <pre x-text="currentPost.caption" class="rounded-lg p-3" style="border:1px solid var(--tr-line); white-space:pre-wrap; font-family:inherit;"></pre>
                        </div>
                        <div x-show="currentPost.sources && currentPost.sources.length > 0">
                            <b>แหล่งอ้างอิง (<span x-text="currentPost.search_provider"></span>):</b>
                            <ul class="list-disc pl-5">
                                <template x-for="src in currentPost.sources" :key="src.url">
                                    {{-- ลิงก์มาจากผลค้นเว็บ — เปิดเฉพาะ http/https --}}
                                    <li class="break-all"><a :href="/^https?:\/\//i.test(src.url) ? src.url : '#'" target="_blank" rel="noopener" class="underline" x-text="src.title || src.url"></a></li>
                                </template>
                            </ul>
                        </div>
                        <div x-show="currentPost.error_message" class="tr-alert is-danger"><i class="fas fa-circle-xmark" aria-hidden="true"></i> <span><b>Error:</b> <span x-text="currentPost.error_message"></span></span></div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{{-- scripts stack: Alpine component สำหรับหน้าคอนเทนต์สายมู (modal + AJAX โหลดรายละเอียดโพส) --}}
<style>
    [x-cloak] { display: none !important; }
    details > summary::-webkit-details-marker { display: none; }
</style>
<script>
function mysticContentPage() {
    return {
        modalOpen: false,
        currentPost: null,

        async viewPost(id) {
            try {
                const res = await fetch(`{{ url('/admin/fortune/mystic/posts') }}/${id}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                this.currentPost = await res.json();
                this.modalOpen = true;
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: 'โหลดข้อมูลล้มเหลว: ' + e.message });
            }
        }
    };
}
</script>
@endpush
