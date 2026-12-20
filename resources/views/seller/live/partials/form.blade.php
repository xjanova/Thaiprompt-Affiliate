{{--
 | ฟอร์มรายละเอียดไลฟ์ (ใช้ร่วม create / show)
 | ตัวแปร: $live (LiveSession|null), $action, $method ('POST'|'PUT'), $submitLabel
 | ช่องตรงกับ Seller\LiveController@store/update: title, description, scheduled_at, ingest_mode, comments_enabled
 --}}
@php
    $l = $live ?? null;
    // โหมดส่งภาพเปลี่ยนไม่ได้หลังเตรียมช่องส่งภาพแล้ว / เวลานัดเปลี่ยนไม่ได้ตอนกำลังไลฟ์
    $modeLocked = $l && ($l->isLive() || $l->cf_input_uid);
    $timeLocked = $l && $l->isLive();
    $mode = old('ingest_mode', $l->ingest_mode ?? 'rtmps');
    $commentsOn = old('_token') !== null ? (bool) old('comments_enabled') : (bool) ($l->comments_enabled ?? true);
@endphp

<form method="POST" action="{{ $action }}" class="tp-card" style="display:flex; flex-direction:column; gap:16px;"
      x-data="{ saving: false }" @submit="saving = true">
    @csrf
    @if(($method ?? 'POST') !== 'POST')
        @method($method)
    @endif

    <div data-tour="shop.live-form.title">
        <label for="lv-title" style="font-size:12.5px; font-weight:700;">ชื่อไลฟ์ <span style="color:var(--tp-bad, #d9534f);">*</span></label>
        <input id="lv-title" type="text" name="title" required maxlength="150" value="{{ old('title', $l->title ?? '') }}"
               placeholder="เช่น ลดล้างสต๊อกเสื้อผ้าหน้าร้อน" class="tp-input" style="margin-top:6px;">
    </div>

    <div data-tour="shop.live-form.desc">
        <label for="lv-desc" style="font-size:12.5px; font-weight:700;">รายละเอียด</label>
        <textarea id="lv-desc" name="description" maxlength="1000" rows="3" class="tp-input" style="margin-top:6px;"
                  placeholder="บอกลูกค้าว่าไลฟ์นี้มีอะไรพิเศษ">{{ old('description', $l->description ?? '') }}</textarea>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:14px;">
        <div data-tour="shop.live-form.time">
            <label for="lv-time" style="font-size:12.5px; font-weight:700;">วันเวลาที่จะไลฟ์</label>
            <input id="lv-time" type="datetime-local" name="scheduled_at" class="tp-input tp-num" style="margin-top:6px;"
                   value="{{ old('scheduled_at', $l?->scheduled_at?->format('Y-m-d\TH:i') ?? '') }}" @disabled($timeLocked)>
            <div style="font-size:11.5px; color:var(--ink2); margin-top:5px;">เว้นว่างได้ — ตั้งเวลาไว้ลูกค้าจะเห็นในหน้า "ไลฟ์ที่กำลังจะมา"</div>
        </div>

        <div data-tour="shop.live-form.mode">
            <div style="font-size:12.5px; font-weight:700;">วิธีส่งภาพ</div>
            <div style="display:flex; flex-direction:column; gap:8px; margin-top:6px;">
                @foreach([
                    'rtmps' => ['RTMPS (แนะนำ)', 'อัดเก็บดูย้อนหลังได้ และส่งต่อไป Facebook / YouTube / TikTok ได้'],
                    'whip' => ['กล้องในแอป (หน่วงต่ำ)', 'ภาพถึงคนดูเร็วกว่า แต่อัดเก็บและส่งต่อไม่ได้'],
                ] as $mKey => [$mLabel, $mHint])
                    <label class="tp-inset-sm" style="display:flex; align-items:flex-start; gap:10px; padding:10px 12px; border-radius:14px; cursor:pointer;">
                        <input type="radio" name="ingest_mode" value="{{ $mKey }}" @checked($mode === $mKey) @disabled($modeLocked) style="accent-color:var(--accent1); margin-top:3px;">
                        <span>
                            <span style="font-size:13px; font-weight:700; display:block;">{{ $mLabel }}</span>
                            <span style="font-size:11.5px; color:var(--ink2);">{{ $mHint }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @if($modeLocked)
                <div style="font-size:11.5px; color:var(--ink2); margin-top:5px;">เตรียมช่องส่งภาพแล้ว เปลี่ยนวิธีส่งภาพไม่ได้</div>
            @endif
        </div>
    </div>

    <label style="display:flex; align-items:center; gap:10px; font-size:13px; font-weight:700; cursor:pointer;" data-tour="shop.live-form.comments">
        <input type="checkbox" name="comments_enabled" value="1" @checked($commentsOn) style="accent-color:var(--accent1); width:18px; height:18px;">
        เปิดให้คนดูคอมเมนต์
    </label>

    <div>
        <button type="submit" class="tp-btn tp-btn-primary" :disabled="saving" data-tour="shop.live-form.submit">
            <span x-show="!saving">{{ $submitLabel }}</span>
            <span x-show="saving" x-cloak>กำลังบันทึก…</span>
        </button>
    </div>
</form>
