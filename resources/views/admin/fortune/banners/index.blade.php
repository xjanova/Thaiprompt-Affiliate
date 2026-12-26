{{-- จัดการแบนเนอร์ DM + การ์ดทางเข้า — โครง "ตั้งค่า + รายการ" · ชื่อ field เดิมทุกตัว --}}
@extends('layouts.admin-royal')

@section('title', 'แบนเนอร์ DM')

@section('content')
<x-royal.page-header title="แบนเนอร์ DM" icon="fa-images" sub="รูปและการ์ดที่ส่งใน DM ของบอทดูดวง">
    <a href="{{ route('admin.fortune.banners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> อัพโหลดแบนเนอร์ใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <form action="{{ route('admin.fortune.banners.settings') }}" method="POST" data-once>
        @csrf
        <div class="space-y-4 md:space-y-5">
            <section class="tr-card">
                <x-royal.section title="ระบบแบนเนอร์" icon="fa-gear">
                    <div class="space-y-3">
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="enable_dm_banner" value="1" @checked($settings->enable_dm_banner ?? false)>
                                <span><span class="block font-semibold">เปิดใช้งานระบบแบนเนอร์</span><span class="tr-help block">Master switch — ปิดทั้งระบบ</span></span>
                            </label>
                        <div>
                            <label class="tr-label" for="f-strategy">กลยุทธ์การเลือกแบนเนอร์</label>
                            <select id="f-strategy" name="banner_pick_strategy" class="tr-select">
                                <option value="rotation" @selected(($settings->banner_pick_strategy ?? 'rotation') === 'rotation')>วนรอบ (rotation) — ใช้ทุกแบนเนอร์เท่าๆ กัน</option>
                                <option value="random" @selected(($settings->banner_pick_strategy ?? '') === 'random')>สุ่ม (random) — สุ่มจริงทุกครั้ง</option>
                                <option value="sequential" @selected(($settings->banner_pick_strategy ?? '') === 'sequential')>ตามลำดับ (sequential) — ใช้แบนเนอร์แรกตาม sort</option>
                            </select>
                        </div>
                        <div class="grid md:grid-cols-3 gap-3">
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="banner_send_on_reaction" value="1" @checked($settings->banner_send_on_reaction ?? true)>
                                <span><span class="block font-semibold">ส่งเมื่อกด reaction</span></span>
                            </label>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="banner_send_on_comment" value="1" @checked($settings->banner_send_on_comment ?? true)>
                                <span><span class="block font-semibold">ส่งเมื่อ comment</span></span>
                            </label>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="banner_send_on_welcome" value="1" @checked($settings->banner_send_on_welcome ?? true)>
                                <span><span class="block font-semibold">ส่งเมื่อทักครั้งแรก</span></span>
                            </label>
                        </div>
                    </div>
                </x-royal.section>
            </section>

            {{-- การ์ดทางเข้าอยู่ฟอร์มเดียวกับแบนเนอร์ เพราะคุมเรื่องเดียวกัน = DM ขาออกหน้าตาแบบไหน --}}
            <section class="tr-card">
                <x-royal.section title="การ์ดทางเข้า (Facebook)" icon="fa-id-card">
                    <p class="tr-hint mb-3">เปลี่ยน DM จาก "ข้อความล้วน" เป็น <strong>การ์ดมีรูป + ปุ่ม</strong> — Facebook ให้ 1 ข้อความมีได้แค่ตัวหนังสือ<em>หรือ</em>รูป อย่างใดอย่างหนึ่ง และตอบคอมเมนต์ได้ครั้งเดียวต่อ 1 คอมเมนต์ การ์ดจึงเป็นทางเดียวที่ยัดรูป + คำ + ปุ่ม ลงกล่องเดียวได้<br>ถ้าราคา/รูปหาย ระบบจะตกกลับไปข้อความเดิมให้เองอัตโนมัติ</p>
                    <div class="space-y-3">
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="entry_cards_on_dm" value="1" @checked($settings->entry_cards_on_dm ?? false)>
                                <span><span class="block font-semibold">DM ตอบคอมเมนต์เป็นการ์ด 2 ใบ</span><span class="tr-help block">[รับดวงฟรี] + [VIP มีค่าครู] · <strong>แตะ funnel หลัก เปิดแล้วเทียบยอดด้วย</strong></span></span>
                            </label>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="birth_day_cards_enabled" value="1" @checked($settings->birth_day_cards_enabled ?? false)>
                                <span><span class="block font-semibold">เลือกวันเกิดเป็นการ์ด 7 ใบ</span><span class="tr-help block">ภาพเทพพาหนะประจำวัน แทนปุ่มข้อความ · เสี่ยงน้อยกว่า ลองตัวนี้ก่อนได้</span></span>
                            </label>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="entry_cards_on_chat" value="1" @checked($settings->entry_cards_on_chat ?? true)>
                                <span><span class="block font-semibold">ลูกค้าพิมพ์ขอดูฟรี → ตอบเป็นการ์ด 2 ใบ</span><span class="tr-help block">พิมพ์ว่า "ดูดวงรายวัน" / "ขอดูฟรี" ก็ได้หน้าตาเดียวกับคนกดปุ่ม · <strong>ขาเข้า คนละตัวกับ DM ขาออก</strong></span></span>
                            </label>
                    </div>
                </x-royal.section>
            </section>

            <section class="tr-card">
                <x-royal.section title="ตอบคำทำนายเป็นหลายกล่อง" icon="fa-comments">
                    <p class="tr-hint mb-3">ผ่าคำทำนายยาว ๆ เป็นหลายกล่อง แล้วทยอยส่งห่างกันเหมือนแม่หมอกำลังพิมพ์ แทนที่จะพรืดเดียวจบ — ใช้กับ <strong>คำตอบระหว่างเซสชัน 39 / 99</strong> เท่านั้น (กล่องคำทำนายฟรีรายวัน กล่องจ่ายเงิน และ QR ไม่ถูกแตะ)</p>
                    <div class="tr-alert is-warning mb-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ฝั่ง LINE นับโควตา <strong>ต่อกล่อง</strong> — แพลนตอนนี้ 300 push/เดือน และเคยหมดจนบอทเงียบทั้งช่องทางมาแล้ว ⇒ เปิดเมื่อโควตาพร้อมเท่านั้น (กล่องแรกฟรี กล่องที่ 2 เป็นต้นไปกินโควตาใบละ 1)</div></div>
                    <div class="grid md:grid-cols-2 gap-3">
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="fortune_chat_bubbles_fb" value="1" @checked($settings->fortune_chat_bubbles_fb ?? true)>
                                <span><span class="block font-semibold">เปิดบับเบิ้ลฝั่ง Facebook</span><span class="tr-help block">ไม่มีโควตารายเดือน · ปลอดภัยที่จะเปิด</span></span>
                            </label>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="fortune_chat_bubbles_line" value="1" @checked($settings->fortune_chat_bubbles_line ?? false)>
                                <span><span class="block font-semibold">เปิดบับเบิ้ลฝั่ง LINE</span><span class="tr-help block"><strong>กินโควตา push</strong> · เปิดเมื่ออัปแพลนแล้วเท่านั้น</span></span>
                            </label>
                    </div>
                    <div class="grid sm:grid-cols-3 gap-3 mt-3">
                        <div>
                            <label class="tr-label" for="f-fortune_chat_bubble_gap_min">ห่างกันอย่างน้อย (วินาที)</label>
                            <input id="f-fortune_chat_bubble_gap_min" type="number" name="fortune_chat_bubble_gap_min" min="1" max="60" value="{{ $settings->fortune_chat_bubble_gap_min ?? 5 }}" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="f-fortune_chat_bubble_gap_max">ห่างกันมากสุด (วินาที)</label>
                            <input id="f-fortune_chat_bubble_gap_max" type="number" name="fortune_chat_bubble_gap_max" min="1" max="120" value="{{ $settings->fortune_chat_bubble_gap_max ?? 10 }}" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="f-fortune_chat_bubble_max">แบ่งได้มากสุดกี่กล่อง</label>
                            <input id="f-fortune_chat_bubble_max" type="number" name="fortune_chat_bubble_max" min="1" max="8" value="{{ $settings->fortune_chat_bubble_max ?? 4 }}" class="tr-input">
                        </div>
                    </div>
                    <p class="tr-help">ระบบสุ่มจังหวะระหว่างค่าต่ำสุด–สูงสุด (ห่างเท่ากันเป๊ะทุกกล่อง = ลูกค้าจับได้ว่าเป็นเครื่อง) · ตั้ง 1 กล่อง = ปิดการแบ่งโดยไม่ต้องปลดสวิตช์</p>
                </x-royal.section>
            </section>

            <section class="tr-card">
                <x-royal.section title="หัวข้อคำทำนายและท่าทางแม่หมอ" icon="fa-wand-magic-sparkles">
                    <p class="tr-hint mb-2">หัวข้อ เช่น ความรัก จะขึ้นเป็น <strong>【 ความรัก 】</strong> ติดกับเนื้อหา และคั่นแต่ละหัวข้อด้วยเส้นประสั้น ┈┈┈┈┈┈┈┈┈┈ — ใช้กับคำทำนายที่มีหลายหัวข้อเท่านั้น (คำตอบสั้นที่ไม่มีหัวข้อส่งตามเดิมทุกตัวอักษร · LINE ไม่ถูกแตะ) Messenger ทำตารางไม่ได้ (ตัวอักษรกว้างไม่เท่ากัน สระ/วรรณยุกต์ไทยไม่กินที่) จึงแต่งได้แค่หัวข้อกับเส้นคั่น</p>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="fortune_messenger_format_fb" value="1" @checked($settings->fortune_messenger_format_fb ?? true)>
                                <span><span class="block font-semibold">แต่งหัวข้อคำทำนายบน Facebook</span><span class="tr-help block">ปิดแล้วมีผลทันที ไม่ต้อง deploy · ด่านตรวจคำทำนายไม่ได้รับผลกระทบ</span></span>
                            </label>
                    <p class="tr-hint mt-4 mb-2">ให้แม่หมอโต้ตอบเหมือนคนตามสถานการณ์: ลูกค้าคุยเล่นแทนการเลือกแพคเกจ → ส่ง <strong>สติกเกอร์มือชี้</strong> แทนประโยคเร่ง "ยังรอเจ้าชะตาเลือกแพคเกจอยู่นะคะ" · ลูกค้าขอบคุณ / ส่งสติกเกอร์มา → <strong>กดหัวใจ</strong> บนข้อความของลูกค้า · ลูกค้าลา → สติกเกอร์ไหว้ต่อท้ายคำอวยพร · ลูกค้าส่งสติกเกอร์ทัก → สติกเกอร์โบกมือก่อนคำทักทาย<br>ไม่แตะช่วงรอโอน → ส่งคำทำนาย และจำกัดความถี่ต่อคน (สติกเกอร์ไม่รัว) · LINE ไม่ถูกแตะ</p>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="fortune_gestures_fb" value="1" @checked($settings->fortune_gestures_fb ?? true)>
                                <span><span class="block font-semibold">แม่หมอส่งสติกเกอร์ / กดหัวใจตอบ (Facebook)</span><span class="tr-help block">ปิดแล้วกลับเป็นข้อความเดิมทุกตัวอักษร มีผลทันที ไม่ต้อง deploy</span></span>
                            </label>
                </x-royal.section>
            </section>
        </div>
        <x-royal.savebar label="บันทึกการตั้งค่า" />
    </form>

    <x-royal.card title="รูปและคำบนการ์ด" icon="fa-id-card">
        <x-slot:actions><span class="tr-pill">{{ count($entryCards) }} ใบ</span></x-slot:actions>
        <p class="tr-hint mb-3">เปลี่ยนรูป/คำได้ทีละใบ · <strong>เว้นช่องคำว่างไว้ = ใช้ค่าเดิมของระบบ</strong><br>เพดานของ Facebook: หัวข้อ 80 ตัว · คำบรรยาย 80 ตัว · ป้ายปุ่ม 20 ตัว (เกินระบบตัดให้เอง)<br>รูปที่อัปใหม่จะถูกย่อเป็นสี่เหลี่ยมจัตุรัส 1024px และเก็บนอก git — ไม่หายตอน deploy</p>
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($entryCards as $card)
                <div class="rounded-xl border border-tr-border p-4 space-y-3 min-w-0">
                    <form action="{{ route('admin.fortune.banners.cards.save', $card['key']) }}" method="POST" enctype="multipart/form-data" class="space-y-3" data-once>
                        @csrf
                        <div class="flex items-center justify-between gap-2">
                            <b>{{ $card['label'] }}</b>
                            @if($card['is_custom_image'])<span class="tr-pill">เปลี่ยนรูปแล้ว</span>@endif
                        </div>
                        @if($card['current_image'])
                            <img src="{{ $card['current_image'] }}" alt="{{ $card['label'] }}" loading="lazy" class="w-full aspect-square object-cover rounded-lg">
                        @else
                            <div class="tr-alert is-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ไม่มีรูป — การ์ดจะไม่ถูกส่ง</div></div>
                        @endif
                        <input type="file" name="image" accept="image/png,image/jpeg" class="tr-input" aria-label="เปลี่ยนรูป {{ $card['label'] }}">
                        @if($card['key'] === 'entry-free')
                            <select name="text_mode" class="tr-select" aria-label="โหมดคำ">
                                <option value="invite" @selected(($card['override']->text_mode ?? 'invite') === 'invite')>ใช้คำ DM ที่หมุนอยู่ (ย่อลงการ์ดอัตโนมัติ)</option>
                                <option value="custom" @selected(($card['override']->text_mode ?? '') === 'custom')>ใช้คำที่พิมพ์เองด้านล่าง</option>
                            </select>
                        @endif
                        <input type="text" name="title" maxlength="120" value="{{ $card['override']->title ?? '' }}" placeholder="หัวข้อ (เว้นว่าง = ใช้ค่าเดิม)" class="tr-input" aria-label="หัวข้อ">
                        <input type="text" name="subtitle" maxlength="120" value="{{ $card['override']->subtitle ?? '' }}" placeholder="คำบรรยาย (เว้นว่าง = ใช้ค่าเดิม)" class="tr-input" aria-label="คำบรรยาย">
                        <input type="text" name="button_label" maxlength="40" value="{{ $card['override']->button_label ?? '' }}" placeholder="ป้ายปุ่ม (เว้นว่าง = ใช้ค่าเดิม)" class="tr-input" aria-label="ป้ายปุ่ม">
                        <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                    </form>
                    @if($card['is_custom_image'])
                        <form action="{{ route('admin.fortune.banners.cards.reset-image', $card['key']) }}" method="POST" data-confirm-tone="danger"
                              data-confirm="คืนค่ารูปเดิมของ {{ $card['label'] }}? รูปที่อัปไว้จะถูกลบถาวร (คำที่พิมพ์ไว้ยังอยู่)">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-rotate-left" aria-hidden="true"></i> คืนค่ารูปเดิม</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </x-royal.card>

    <x-royal.card title="แบนเนอร์ทั้งหมด" icon="fa-images">
        <x-slot:actions><span class="tr-pill">{{ $banners->count() }}</span></x-slot:actions>
        @if($banners->isEmpty())
            <x-royal.empty title="ยังไม่มีแบนเนอร์" icon="fa-image">
                <a href="{{ route('admin.fortune.banners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> อัพโหลดแบนเนอร์แรก</a>
            </x-royal.empty>
        @else
            <div class="grid sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
                @foreach($banners as $banner)
                    <article class="rounded-xl border border-tr-border p-3 space-y-2 min-w-0">
                        <img src="{{ $banner->image_url }}" alt="{{ $banner->name }}" loading="lazy" class="w-full aspect-video object-cover rounded-lg {{ $banner->is_active ? '' : 'opacity-50' }}">
                        <div class="flex items-center justify-between gap-2">
                            <b class="truncate">#{{ $banner->sort_order }} {{ $banner->name }}</b>
                            <x-royal.status :value="$banner->is_active ? 'active' : 'inactive'" :label="$banner->is_active ? 'เปิดอยู่' : 'ปิดใช้งาน'" />
                        </div>
                        @if($banner->description)<p class="tr-hint">{{ \Illuminate\Support\Str::limit($banner->description, 60) }}</p>@endif
                        <p class="tr-hint tr-num">{{ $banner->width }}×{{ $banner->height }} · {{ round(($banner->file_size ?? 0) / 1024) }} KB · ส่งแล้ว {{ number_format($banner->send_count) }}</p>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('admin.fortune.banners.edit', $banner) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                            <form action="{{ route('admin.fortune.banners.toggle', $banner) }}" method="POST" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $banner->is_active ? 'fa-pause' : 'fa-play' }}" aria-hidden="true"></i> {{ $banner->is_active ? 'ปิด' : 'เปิด' }}</button>
                            </form>
                            <form action="{{ route('admin.fortune.banners.destroy', $banner) }}" method="POST" data-confirm="ลบแบนเนอร์ {{ $banner->name }}?" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบแบนเนอร์" aria-label="ลบแบนเนอร์"><i class="fas fa-trash" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </x-royal.card>
</div>
@endsection
