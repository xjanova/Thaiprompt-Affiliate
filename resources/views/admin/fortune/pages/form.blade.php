@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- 🏬 ฟอร์มสาขา — เพิ่ม/แก้ไขเพจแม่หมอ --}}
@php
    $isEdit = $page->exists;
    $action = $isEdit
        ? route('admin.fortune.pages.update', $page)
        : route('admin.fortune.pages.store');
    $hadOld = session()->hasOldInput();
@endphp

<x-royal.page-header :title="$pageTitle" icon="fa-store" sub="ค่าที่เว้นว่าง = ใช้ค่ากลางจากหน้าตั้งค่าระบบดูดวง" :back="route('admin.fortune.pages.index')" />

    <form method="POST" action="{{ $action }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <section class="tr-card">
        <x-royal.section title="ข้อมูลสาขา" icon="fa-store">

            <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div>
                    <label class="tr-label">Facebook Page ID *</label>
                    <input type="text" name="external_page_id" required value="{{ old('external_page_id', $page->external_page_id) }}"
                               placeholder="ตัวเลขล้วน" class="tr-input w-full font-mono">
                    <div class="tr-hint mt-1">ต้องตรงกับ entry.id ที่ Facebook ส่งมาใน webhook</div>
                </div>

                <div>
                    <label class="tr-label">ชื่อเพจ</label>
                    <input type="text" name="name" value="{{ old('name', $page->name) }}"
                               placeholder="เว้นว่าง = ระบบตั้งให้" class="tr-input w-full">
                </div>

                <div>
                    <label class="tr-label">ช่องทาง *</label>
                    <select name="platform" class="tr-select w-full">
                            <option value="facebook" {{ old('platform', $page->platform) === 'facebook' ? 'selected' : '' }}>Facebook</option>
                            <option value="line" {{ old('platform', $page->platform) === 'line' ? 'selected' : '' }}>LINE</option>
                        </select>
                </div>
            </div>

            {{-- ⚙️ ของที่ปกติไม่ต้องแตะ — ซ่อนไว้ให้ฟอร์มไม่รก --}}
            <details>
                <summary class="cursor-pointer text-sm text-tr-muted">ตั้งค่าเพิ่มเติม (ปกติไม่ต้องแตะ)</summary>
                <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mt-3">
                    <div>
                        <label class="tr-label">รหัสสาขา (a-z, 0-9, ขีดกลาง)</label>
                        <input type="text" name="code" value="{{ old('code', $page->code) }}"
                                   placeholder="เว้นว่าง = ระบบตั้งให้" class="tr-input w-full">
                    </div>

                    <div>
                        <label class="tr-label">ชื่อแบรนด์ (ลูกค้าเห็น)</label>
                        <input type="text" name="brand_name" value="{{ old('brand_name', $page->brand_name) }}"
                                   placeholder="เว้นว่าง = ใช้ชื่อแบรนด์กลาง" class="tr-input w-full">
                    </div>

                    <div>
                        <label class="tr-label">เจ้าของสาขา (user id)</label>
                        <input type="number" name="owner_user_id" value="{{ old('owner_user_id', $page->owner_user_id) }}"
                                   placeholder="เว้นว่างได้" class="tr-input w-full">
                    </div>
                </div>
            </details>

            <div class="flex flex-wrap gap-5">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" class="tr-check" @checked($hadOld ? old('is_active') : ($page->is_active ?? true))>
                    เปิดใช้งานสาขานี้
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_default" value="1" class="tr-check" @checked($hadOld ? old('is_default') : $page->is_default)>
                    ตั้งเป็นสาขาหลัก (fallback เมื่อหาเพจไม่เจอ)
                </label>
                {{-- 🏬 (2026-08-15) โพสลงหน้าเพจคนเห็นเยอะและลบยาก → ต้องติ๊กเองเสมอ ไม่เปิดให้อัตโนมัติ --}}
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="auto_post_enabled" value="1" class="tr-check" @checked($hadOld ? old('auto_post_enabled') : ($page->auto_post_enabled ?? false))>
                    โพสอัตโนมัติลงหน้าเพจนี้ (ดวงรายวัน / สายมู / แคมเปญคอนเทนต์)
                </label>
            </div>
            <p class="tr-hint">
                ไม่ติ๊ก = บอทยังตอบแชทและคอมเมนต์ตามปกติ แต่จะไม่โพสอะไรลงหน้าเพจเอง
                — เปิดสาขาใหม่แล้วบอทแอบโพสเองคือสิ่งที่ต้องไม่เกิด จึงต้องกดยืนยันทุกสาขา
            </p>

            {{-- 💬 (2026-08-27) สวิตช์ตอบคอมเมนต์รายเพจ — 3 สถานะ
                 ค่ากลางเป็นสวิตช์ครอบ: ปิดที่ส่วนกลาง = ปิดทุกเพจ เพจแหกไม่ได้
                 เพจจึงเลือกได้แค่ "ตามค่ากลาง" กับ "ปิดเฉพาะเพจนี้" --}}
            @php $cre = old('comment_reply_enabled', $page->comment_reply_enabled ?? null); @endphp
            <div>
                <label class="tr-label">
                    ตอบคอมเมนต์ใต้โพสต์ของเพจนี้
                </label>
                <select name="comment_reply_enabled" class="tr-select w-full md:w-64">
                    <option value="" {{ $cre === null ? 'selected' : '' }}>ตามค่ากลาง (แนะนำ)</option>
                    <option value="1" {{ $cre === true || $cre === '1' ? 'selected' : '' }}>เปิด</option>
                    <option value="0" {{ $cre === false || $cre === '0' ? 'selected' : '' }}>ปิดเฉพาะเพจนี้</option>
                </select>
                <p class="tr-hint mt-1">
                    เพดาน “ตอบคนเดิมกี่ครั้งต่อวัน” ตั้งที่
                    <a href="{{ route('admin.fortune.settings.index') }}" class="underline text-tr-link">ตั้งค่าระบบดูดวง</a>
                    → ระบบตอบคอมเม้นต์อัตโนมัติ &nbsp;·&nbsp; <strong>โควตานับแยกรายเพจ</strong>
                    เม้นต์ที่เพจอื่นไม่กินโควตาของเพจนี้
                    <br><i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i> ปิดที่ค่ากลาง = ปิดทุกเพจเสมอ ตั้งตรงนี้เป็น “เปิด” ก็ไม่ทำงาน
                    (ตั้งใจให้เป็นแบบนี้ — ตอนฉุกเฉินจะได้ปิดที่เดียวจบ ไม่ต้องไล่ปิดทีละเพจ)
                </p>
            </div>
        </x-royal.section>

        <x-royal.section title="กุญแจของเพจ" icon="fa-key" hint="App Secret / Verify Token กรอกเฉพาะเมื่อเพจนี้อยู่คนละ Meta App กับเพจอื่น — ถ้าอยู่แอปเดียวกันให้เว้นว่าง ระบบจะใช้ค่ากลาง">
            @if($isEdit)
                <p class="tr-hint"><i class="fas fa-lock" aria-hidden="true"></i> เว้นว่าง = <strong>คงค่าเดิม</strong> (ระบบไม่แสดงค่าที่บันทึกไว้ออกมา)</p>
            @endif

            <div class="space-y-4">
                <div>
                    <label class="tr-label">
                        Page Access Token {{ $isEdit && $page->page_access_token ? '(ตั้งค่าไว้แล้ว)' : '*' }}
                    </label>
                    <input type="password" name="page_access_token" autocomplete="new-password"
                               placeholder="{{ $isEdit && $page->page_access_token ? 'เว้นว่าง = ไม่เปลี่ยน' : 'EAAB...' }}"
                               class="tr-input w-full font-mono">
                </div>

                <details>
                    <summary class="cursor-pointer text-sm text-tr-muted">เพจนี้อยู่คนละ Meta App (ปกติไม่ต้องแตะ)</summary>
                    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mt-3">
                        <div>
                            <label class="tr-label">
                                App Secret {{ $page->app_secret ? '(ตั้งค่าไว้แล้ว)' : '' }}
                            </label>
                            <input type="password" name="app_secret" autocomplete="new-password"
                                       placeholder="เว้นว่าง = ใช้ค่ากลาง" class="tr-input w-full font-mono">
                        </div>
                        <div>
                            <label class="tr-label">
                                Verify Token {{ $page->verify_token ? '(ตั้งค่าไว้แล้ว)' : '' }}
                            </label>
                            <input type="password" name="verify_token" autocomplete="new-password"
                                       placeholder="เว้นว่าง = ใช้ค่ากลาง" class="tr-input w-full font-mono">
                        </div>
                    </div>
                </details>
            </div>
        </x-royal.section>

        <x-royal.section title="ค่าที่ต่างจากสาขากลาง" icon="fa-sliders" hint="ไม่ใส่ก็ได้ — ใส่เป็น JSON เฉพาะคีย์ที่อยากให้ต่าง ที่เหลือใช้ค่าจากหน้าตั้งค่าระบบดูดวง">
            <details @if(old('settings_override_json') || $page->settings_override) open @endif>
                <summary class="cursor-pointer text-sm text-tr-muted">เปิดช่องกรอก JSON</summary>
                <div class="space-y-2 mt-3">
                    <p class="tr-hint">
                        ตัวอย่าง: <code>{"deep_reading_price": 49, "fortune_brand_name": "แม่หมอนิด", "is_enabled": true}</code><br>
                        <i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i> ชื่อคีย์ต้องตรงกับชื่อคอลัมน์จริงของตาราง <code>fortune_telling_settings</code> — คีย์ที่ไม่มีอยู่จริงจะถูกข้ามเงียบๆ
                    </p>
                    <textarea name="settings_override_json" rows="6" placeholder='{ }' aria-label="ค่าเฉพาะสาขา (JSON)" class="tr-textarea w-full font-mono">{{ old('settings_override_json', $page->settings_override ? json_encode($page->settings_override, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                </div>
            </details>
        </x-royal.section>

        <x-royal.section title="หมายเหตุ" icon="fa-note-sticky">
            <textarea name="notes" rows="3" aria-label="หมายเหตุ" class="tr-textarea w-full">{{ old('notes', $page->notes) }}</textarea>
        </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึก" :cancel="route('admin.fortune.pages.index')" />
    </form>
@endsection
