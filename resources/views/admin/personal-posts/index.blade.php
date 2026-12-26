@extends('layouts.admin-royal')

@section('title', 'โพสต์เฟซบุ๊กส่วนตัว')

@php
    $statusTone = [
        'ready' => ['success', 'fa-circle-check'],
        'posted' => ['info', 'fa-paper-plane'],
        'generating' => ['warning', 'fa-spinner fa-spin'],
        'failed' => ['danger', 'fa-triangle-exclamation'],
    ];
    $hasBusy = $preparing || $drafts->contains(fn ($d) => $d->status === 'generating');
    $readyCount = $drafts->filter(fn ($d) => $d->status === 'ready')->count();
    $postedCount = $drafts->filter(fn ($d) => $d->status === 'posted')->count();
    $dayTabs = collect($days)->map(function ($d) use ($counts) {
        $dc = $counts->get($d['date']) ?? collect();
        $total = (int) $dc->sum('c');

        return [
            'label' => $d['label'].($total > 0 ? ' · '.(int) $dc->where('status', 'posted')->sum('c').'/'.$total : ''),
            'href' => route('admin.personal-posts.index', ['date' => $d['date']]),
            'active' => $d['active'],
        ];
    })->all();
@endphp

@section('content')
<div
     x-data="personalPosts(@js([
        'statusUrl' => route('admin.personal-posts.status', ['date' => $date->toDateString()]),
        'profileUrl' => $settings['profile_url'],
        'busy' => $hasBusy,
        'snapshot' => $drafts->map(fn ($d) => $d->status.'@'.$d->updated_at?->timestamp)->values(),
     ]))">

    <x-royal.page-header title="โพสต์เฟซบุ๊กส่วนตัว" icon="fa-pen-to-square"
        sub="ระบบเตรียมบทความและภาพวันละ 4 โพสต์จากเทรนด์ Google และข่าวเทค — กดเปิดพร้อมโพสต์แล้วโพสต์เอง ระบบไม่โพสต์แทน">
        <form method="POST" action="{{ route('admin.personal-posts.prepare') }}"
              data-confirm="เลือกหัวข้อใหม่และสร้างใหม่ทุกช่อง? บทความที่แก้ไว้จะถูกแทนที่ (ช่องที่โพสต์แล้วไม่ถูกแตะ)" data-confirm-ok="สร้างใหม่" data-once>
            @csrf
            <input type="hidden" name="date" value="{{ $date->toDateString() }}">
            <input type="hidden" name="force" value="1">
            <button type="submit" class="tr-btn" @disabled($hasBusy)><i class="fas fa-rotate" aria-hidden="true"></i> เลือกหัวข้อใหม่ทั้งหมด</button>
        </form>
        <form method="POST" action="{{ route('admin.personal-posts.prepare') }}" data-once>
            @csrf
            <input type="hidden" name="date" value="{{ $date->toDateString() }}">
            <button type="submit" class="tr-btn tr-btn-primary" @disabled($hasBusy)><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> เตรียมช่องที่ยังว่าง</button>
        </form>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'พร้อมโพสต์', 'value' => $readyCount, 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'โพสต์แล้ว', 'value' => $postedCount, 'icon' => 'fa-paper-plane', 'tone' => 'info'],
        ['label' => 'วันที่ดูอยู่', 'value' => $date->locale('th')->translatedFormat('j M Y'), 'icon' => 'fa-calendar', 'note' => 'ระบบเตรียมเองทุกวัน 05:30 น.'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="เลือกวัน" :items="$dayTabs" />
    </section>

    <div x-show="busy" x-cloak class="tr-alert is-warning" role="status">
        <i class="fas fa-spinner fa-spin" aria-hidden="true"></i>
        <div>กำลังสร้างบทความและภาพ ใช้เวลาช่องละประมาณ 1 นาที — หน้านี้จะอัปเดตเองเมื่อเสร็จ</div>
    </div>

    {{-- ===== การ์ดโพสต์ 4 ช่อง ===== --}}
    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,420px),1fr))] gap-4">
        @for($slot = 1; $slot <= \App\Models\PersonalPostDraft::SLOTS_PER_DAY; $slot++)
            @php $draft = $drafts->get($slot); @endphp

            @if(! $draft)
                <div class="tr-card py-7 px-4 text-center text-tr-muted">
                    <div class="text-3xl opacity-50"><i class="fas fa-pen-to-square" aria-hidden="true"></i></div>
                    <div class="font-bold mt-1.5">ช่องที่ {{ $slot }} ยังว่าง</div>
                    <div class="text-xs mt-1">กด "เตรียมช่องที่ยังว่าง" ด้านบน หรือรอระบบเตรียมให้ตอนเช้า</div>
                </div>
                @continue
            @endif

            <div class="tr-card overflow-hidden flex flex-col {{ $draft->status === 'posted' ? 'opacity-75' : '' }}"
                 x-data="{ editing: false }">
                {{-- หัวการ์ด --}}
                <div class="py-3 px-4 flex items-center gap-2 flex-wrap border-b border-tr-line">
                    <span class="tr-num font-bold text-tr-gold-ink">#{{ $slot }}</span>
                    <span class="tr-pill"><i class="fas {{ $draft->source_type === 'tech_news' ? 'fa-laptop-code' : 'fa-arrow-trend-up' }}" aria-hidden="true"></i> {{ $draft->source_label }}</span>
                    <x-royal.status :value="$draft->status" :tone="$statusTone[$draft->status][0] ?? 'neutral'" :icon="$statusTone[$draft->status][1] ?? 'fa-circle'" :label="$draft->status_label" />
                    @if($draft->posted_at)
                        <span class="tr-hint">{{ $draft->posted_at->format('H:i') }} น.</span>
                    @endif
                    @if($draft->source_url)
                        <a class="ml-auto tr-link text-xs" href="{{ $draft->source_url }}" target="_blank" rel="noopener noreferrer">
                            {{ $draft->source_name ?: 'ข่าวต้นทาง' }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>

                <div class="pt-3 px-4">
                    <div class="font-bold text-base">{{ $draft->topic ?: $draft->source_title }}</div>
                    @if($draft->source_title && $draft->source_title !== $draft->topic)
                        <div class="tr-hint mt-0.5">{{ $draft->source_title }}</div>
                    @endif
                </div>

                {{-- ภาพ --}}
                <div class="pt-3 px-4">
                    @if($draft->image_url)
                        <img class="w-full object-cover rounded-xl block aspect-square" src="{{ $draft->image_url }}" alt="ภาพประกอบโพสต์ช่องที่ {{ $slot }}" loading="lazy">
                    @else
                        <div class="border border-tr-border bg-tr-sunken w-full rounded-xl grid place-items-center aspect-video text-tr-muted text-sm">
                            {{ $draft->status === 'generating' ? 'กำลังสร้างภาพ...' : 'ยังไม่มีภาพ' }}
                        </div>
                    @endif
                    @if($draft->image_provider)
                        <div class="text-xs text-tr-muted mt-1">ภาพโดย {{ $draft->image_provider }}</div>
                    @endif
                </div>

                {{-- บทความ --}}
                <div class="py-3 px-4 flex-1">
                    @if($draft->error)
                        <div class="text-xs mb-2 {{ $draft->status === 'failed' ? 'text-tr-danger' : 'text-tr-warning' }}"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $draft->error }}</div>
                    @endif

                    <div class="whitespace-pre-wrap text-sm leading-relaxed max-h-[320px] overflow-auto" x-show="!editing"
                         id="caption-{{ $draft->id }}">{{ $draft->caption ?: ($draft->status === 'generating' ? 'กำลังเขียนบทความ...' : 'ยังไม่มีบทความ') }}</div>

                    <form x-show="editing" x-cloak method="POST" action="{{ route('admin.personal-posts.caption', $draft) }}">
                        @csrf
                        <textarea name="caption" rows="12" class="tr-textarea w-full text-sm leading-relaxed" maxlength="5000">{{ $draft->caption }}</textarea>
                        <div class="flex gap-2 mt-2">
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึก</button>
                            <button type="button" class="tr-btn tr-btn-sm" @click="editing = false">ยกเลิก</button>
                        </div>
                    </form>
                </div>

                {{-- ปุ่ม: โพสต์ได้ = ปุ่มหลัก + แชร์/คัดลอก ที่เหลืออยู่ในเมนู ⋯ --}}
                <div class="p-4 flex flex-col gap-2 border-t border-tr-line">
                    @if($draft->isPostable())
                        <button type="button" class="tr-btn tr-btn-primary tr-btn-block"
                                @click="openReady(@js($draft->caption), @js($draft->image_url ? route('admin.personal-posts.image', $draft) : null))">
                            <i class="fab fa-facebook" aria-hidden="true"></i> เปิดพร้อมโพสต์
                        </button>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" class="tr-btn tr-btn-sm" @click="shareToApp(@js($draft->caption), @js($draft->image_url), {{ $slot }})">
                                <i class="fas fa-mobile-screen" aria-hidden="true"></i> แชร์เข้าแอป
                            </button>
                            <button type="button" class="tr-btn tr-btn-sm" @click="copyText(@js($draft->caption))">
                                <i class="fas fa-copy" aria-hidden="true"></i> คัดลอกบทความ
                            </button>
                        </div>
                    @endif

                    <div class="flex gap-2 flex-wrap items-center">
                        @if($draft->isPostable())
                            <form method="POST" action="{{ route('admin.personal-posts.posted', $draft) }}" data-once>
                                @csrf
                                @if($draft->status === 'posted')
                                    <input type="hidden" name="undo" value="1">
                                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-rotate-left" aria-hidden="true"></i> ยังไม่ได้โพสต์</button>
                                @else
                                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-check" aria-hidden="true"></i> โพสต์แล้ว</button>
                                @endif
                            </form>
                        @endif

                        @if($draft->status !== 'posted')
                            <button type="button" class="tr-btn tr-btn-sm" @click="editing = !editing" @disabled($draft->status === 'generating')>
                                <i class="fas fa-pen" aria-hidden="true"></i> แก้บทความ
                            </button>
                        @endif

                        @if($draft->status !== 'posted' || $draft->image_url)
                            <span class="ml-auto">
                                @component('admin.users._row-menu')
                                    @if($draft->isPostable() && $draft->image_url)
                                        <a href="{{ route('admin.personal-posts.image', $draft) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลดภาพ</a>
                                    @endif
                                    @if($draft->status !== 'posted')
                                        @foreach(['text' => ['fa-file-lines', 'เขียนใหม่'], 'image' => ['fa-image', 'ภาพใหม่'], 'both' => ['fa-arrows-rotate', 'ใหม่ทั้งคู่']] as $mode => [$icon, $label])
                                            <form method="POST" action="{{ route('admin.personal-posts.regenerate', $draft) }}"
                                                  data-confirm="สร้าง{{ $label }}ให้ช่องที่ {{ $slot }}? ของเดิมจะถูกแทนที่" data-once>
                                                @csrf
                                                <input type="hidden" name="mode" value="{{ $mode }}">
                                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" @disabled($draft->status === 'generating')><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
                                            </form>
                                        @endforeach
                                        <form method="POST" action="{{ route('admin.personal-posts.skip', $draft) }}" data-once>
                                            @csrf
                                            @if($draft->status === 'skipped')
                                                <input type="hidden" name="undo" value="1">
                                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-rotate-left" aria-hidden="true"></i> เอากลับมา</button>
                                            @else
                                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" @disabled($draft->status === 'generating')><i class="fas fa-forward" aria-hidden="true"></i> ข้าม</button>
                                            @endif
                                        </form>
                                    @endif
                                @endcomponent
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        @endfor
    </div>

    <x-royal.card title="วิธีโพสต์" icon="fa-circle-info">
        <ul class="m-0 p-0 list-none space-y-2 text-tr-muted">
            <li><i class="fas fa-desktop" aria-hidden="true"></i> <b>คอม:</b> กด "เปิดพร้อมโพสต์" → ระบบคัดลอกบทความ ดาวน์โหลดภาพ และเปิดหน้าโปรไฟล์ → กดช่องโพสต์ วาง (Ctrl+V) แนบภาพ แล้วกดโพสต์</li>
            <li><i class="fas fa-mobile-screen" aria-hidden="true"></i> <b>มือถือ:</b> กด "แชร์เข้าแอป" → เลือกแอป Facebook → ภาพแนบให้แล้ว แตะค้างในช่องข้อความแล้ววาง → กดโพสต์</li>
            <li><i class="fas fa-circle-check" aria-hidden="true"></i> โพสต์เสร็จกด "โพสต์แล้ว" เพื่อจำว่าช่องไหนลงไปแล้ว · ภาพสร้างด้วย AI ควรเปิด "ป้าย AI" ตอนโพสต์</li>
        </ul>
    </x-royal.card>

    <form method="POST" action="{{ route('admin.personal-posts.settings') }}" data-once>
        @csrf
        <section class="tr-card">
            <x-royal.section title="ตั้งค่า" icon="fa-gear" hint="มีผลกับการเตรียมโพสต์ครั้งถัดไป">
                <div>
                    <label class="tr-label" for="pp-url">ลิงก์โปรไฟล์เฟซบุ๊กที่จะเปิด</label>
                    <input id="pp-url" type="url" name="profile_url" value="{{ old('profile_url', $settings['profile_url']) }}" class="tr-input" required maxlength="500">
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="pp-text">AI เขียนบทความ</label>
                        <select id="pp-text" name="text_provider" class="tr-select">
                            @foreach($textProviders as $k => $v)
                                <option value="{{ $k }}" @selected($settings['text_provider'] === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="pp-image">โมเดลภาพ (OpenAI แบบ ChatGPT)</label>
                        <select id="pp-image" name="image_model" class="tr-select">
                            @foreach($imageModels as $k => $v)
                                <option value="{{ $k }}" @selected($settings['image_model'] === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="flex items-center gap-3">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" class="tr-switch" @checked($settings['enabled'])>
                    <span>เตรียมโพสต์อัตโนมัติทุกเช้า</span>
                </label>
            </x-royal.section>
        </section>
        <x-royal.savebar />
    </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    /**
     * หน้าเตรียมโพสต์ส่วนตัว — คัดลอก/แชร์/เปิดเฟซบุ๊ก + เฝ้าสถานะระหว่างสร้าง
     */
    function personalPosts(cfg) {
        return {
            busy: cfg.busy,
            timer: null,

            init() {
                if (this.busy) this.poll();
            },

            destroy() {
                if (this.timer) clearTimeout(this.timer);
            },

            notify(type, message) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
            },

            // ถามสถานะทุก 6 วินาที — เปลี่ยนเมื่อไหร่รีโหลดหน้า
            poll() {
                this.timer = setTimeout(async () => {
                    try {
                        const res = await fetch(cfg.statusUrl, { headers: { Accept: 'application/json' } });
                        if (res.ok) {
                            const data = await res.json();
                            const snap = data.drafts.map(d => d.status + '@' + d.updated_at);
                            const stillBusy = data.preparing || data.drafts.some(d => d.status === 'generating');
                            if (JSON.stringify(snap) !== JSON.stringify(cfg.snapshot) || !stillBusy) {
                                window.location.reload();
                                return;
                            }
                        }
                    } catch (e) { /* เน็ตสะดุด — ถามใหม่รอบหน้า */ }
                    this.poll();
                }, 6000);
            },

            // คัดลอกแบบทันที (ต้องเรียกในจังหวะคลิก ขณะหน้านี้ยังมีโฟกัส) — คืน true/false
            copySync(text) {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', '');
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                let ok = false;
                try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                ta.remove();
                return ok;
            },

            // คัดลอกด้วย Clipboard API (ต้องเรียกตอนหน้านี้ยังมีโฟกัส) — ไม่แจ้งเตือนเอง
            async copyAsync(text) {
                try {
                    await navigator.clipboard.writeText(text);
                    return true;
                } catch (e) {
                    return false;
                }
            },

            // ปุ่ม "คัดลอกบทความ" — แจ้งผลครั้งเดียว
            async copyText(text) {
                const ok = this.copySync(text) || await this.copyAsync(text);
                this.notify(ok ? 'success' : 'error', ok ? 'คัดลอกบทความแล้ว' : 'คัดลอกไม่ได้ — กดแก้บทความแล้วคัดลอกเอง');
                return ok;
            },

            // 💻 คอม: คัดลอก + ดาวน์โหลดภาพ + เปิดโปรไฟล์ (ทุกอย่างต้องอยู่ในจังหวะคลิก)
            openReady(caption, downloadUrl) {
                // ⚠️ คัดลอกก่อนเปิดแท็บ — พอแท็บเฟซบุ๊กขึ้นมา หน้านี้เสียโฟกัส คลิปบอร์ดจะเขียนไม่ได้
                const copySync = this.copySync(caption);
                const copied = copySync ? Promise.resolve(true) : this.copyAsync(caption);
                if (downloadUrl) {
                    const a = document.createElement('a');
                    a.href = downloadUrl;
                    a.download = '';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                }
                // ⚠️ ห้ามใส่ 'noopener' ใน features — window.open จะคืน null เสมอ (เช็คป๊อปอัปโดนบล็อกไม่ได้)
                const win = window.open(cfg.profileUrl, '_blank');
                if (win) win.opener = null;

                copied.then((ok) => {
                    const imgPart = downloadUrl ? ' + ดาวน์โหลดภาพ' : '';
                    if (!win) {
                        this.notify('error', 'เบราว์เซอร์บล็อกป๊อปอัป — อนุญาตป๊อปอัปให้เว็บนี้ แล้วกดอีกครั้ง'
                            + (ok ? ' (คัดลอกบทความไว้แล้ว)' : ''));
                    } else if (ok) {
                        this.notify('success', 'คัดลอกบทความ' + imgPart + 'แล้ว — วางในช่องโพสต์แล้วแนบภาพได้เลย');
                    } else {
                        this.notify('error', 'เปิดเฟซบุ๊กแล้ว แต่คัดลอกบทความไม่ได้ — กลับมากด "คัดลอกบทความ" อีกครั้ง');
                    }
                });
            },

            // 📱 มือถือ: แชร์ไฟล์ภาพเข้าแอป Facebook (FB ไม่รับข้อความจากแอปอื่น จึงคัดลอกให้ก่อน)
            async shareToApp(caption, imageUrl, slot) {
                await this.copyText(caption);
                if (!imageUrl || !navigator.canShare) {
                    window.open(cfg.profileUrl, '_blank', 'noopener');
                    return;
                }
                try {
                    const blob = await (await fetch(imageUrl)).blob();
                    const file = new File([blob], 'post-' + slot + '.png', { type: blob.type || 'image/png' });
                    if (navigator.canShare({ files: [file] })) {
                        await navigator.share({ files: [file], text: caption });
                        return;
                    }
                } catch (e) {
                    if (e && e.name === 'AbortError') return; // ผู้ใช้กดยกเลิกเอง
                }
                this.notify('error', 'เครื่องนี้แชร์ไฟล์ไม่ได้ — ใช้ปุ่ม "เปิดพร้อมโพสต์" แทน');
            },
        };
    }
</script>
@endpush
