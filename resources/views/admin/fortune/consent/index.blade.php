@extends('layouts.admin-royal')

@section('title', 'กติกาก่อนจองคิว')

@section('content')
@php
    // ขอบเขตการใช้งานรูป (key ตรงกับ validate ใน controller)
    $tpScopes = [
        'both' => 'อ่านกติกา + ตอนยกเลิก',
        'all' => 'ทุกจังหวะ (กติกา + ยกเลิก + หมดเวลา)',
        'consent' => 'เฉพาะตอนอ่านกติกา',
        'cancel' => 'เฉพาะตอนยกเลิก (เบี้ยว)',
        'expire' => 'เฉพาะตอนหมดเวลาเอง (นุ่ม)',
    ];
    $tpToggles = [
        ['fortune_consent_enabled', 'เปิดกล่องกติกาก่อนสร้างบิล', 'เด้งให้ยืนยันก่อนออก QR ทุกบิล'],
        ['fortune_consent_cancel_enabled', 'เตือน + ส่งรูปตอนยกเลิก', 'เฉพาะเจตนาเบี้ยว (ไม่ใช่เหตุสุดวิสัย)'],
        ['fortune_consent_expire_enabled', 'เตือนตอนบิลหมดเวลาเอง', 'โทนนุ่ม (อาจแค่ลืม) + รูป scope=หมดเวลา'],
    ];
    $tpTexts = [
        ['fortune_consent_text', 'ข้อความกติกา (เด้งก่อนสร้างบิล)', 14, $defaultConsentText],
        ['fortune_consent_cancel_text', 'ข้อความเตือนตอนลูกค้ายกเลิกบิล (เจตนาเบี้ยว)', 9, $defaultCancelText],
        ['fortune_consent_expire_text', 'ข้อความตอนบิลหมดเวลาเอง (โทนนุ่ม)', 8, $defaultExpireText],
    ];
    $tpStrategy = old('fortune_consent_pick_strategy', $settings->fortune_consent_pick_strategy ?? 'random');
@endphp
<x-royal.page-header title="กติกาก่อนจองคิว" icon="fa-file-contract" sub="ข้อความกติกา + คลังรูปเตือน ที่เด้งก่อนสร้างบิลค่าครู">
    <a href="{{ route('admin.fortune.consent.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> อัปโหลดรูปใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รูปในคลังทั้งหมด', 'value' => number_format($images->count()), 'icon' => 'fa-images'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($images->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ส่งไปแล้ว', 'value' => number_format($images->sum('send_count')), 'unit' => 'ครั้ง', 'icon' => 'fa-paper-plane'],
    ]" />

    <x-royal.alert tone="info" title="ระบบนี้ทำงานยังไง">
        <ul class="list-disc pl-5">
            <li>กล่องกติกาจะ<strong>เด้งทุกครั้งก่อนสร้างบิลค่าครู</strong> ให้ลูกค้าอ่าน + กดยืนยัน “พร้อมบูชาครู” ก่อนจึงออก QR</li>
            <li><strong>คำเตือนตอนยกเลิก</strong> จะส่งเฉพาะคนที่<strong>สร้างบิลแล้วกดยกเลิกแบบเบี้ยว</strong></li>
            <li>ถ้าเป็นเหตุสุดวิสัย (โอนไม่ได้/แอพมีปัญหา) บอท<strong>จะไม่เตือนแรง</strong></li>
        </ul>
    </x-royal.alert>

    <form action="{{ route('admin.fortune.consent.settings') }}" method="POST" data-once>
        @csrf
        <x-royal.section title="ตั้งค่ากติกา" icon="fa-sliders">
            <div class="space-y-4">
                <div class="grid md:grid-cols-3 gap-3">
                    @foreach($tpToggles as [$name, $label, $help])
                        <label class="tr-check-row">
                            <input type="checkbox" name="{{ $name }}" value="1" class="tr-check" @checked(session()->hasOldInput() ? old($name) : ($settings->{$name} ?? true))>
                            <span>{{ $label }}<small class="block tr-hint">{{ $help }}</small></span>
                        </label>
                    @endforeach
                </div>
                <div class="max-w-sm">
                    <label class="tr-label" for="consent-pick">กลยุทธ์การสุ่มรูป</label>
                    <select id="consent-pick" name="fortune_consent_pick_strategy" class="tr-select">
                        <option value="random" @selected($tpStrategy === 'random')>สุ่ม (random)</option>
                        <option value="rotation" @selected($tpStrategy === 'rotation')>วนรอบ (rotation)</option>
                        <option value="sequential" @selected($tpStrategy === 'sequential')>ตามลำดับ (sequential)</option>
                    </select>
                </div>
                @foreach($tpTexts as [$name, $label, $rows, $default])
                    <div>
                        <label class="tr-label" for="{{ $name }}">{{ $label }} <span class="tr-hint">— เว้นว่าง = ใช้ข้อความเริ่มต้น</span></label>
                        <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" maxlength="5000" class="tr-textarea" placeholder="{{ $default }}">{{ old($name, $settings->{$name}) }}</textarea>
                        @error($name)<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </x-royal.section>
        <x-royal.savebar>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
        </x-royal.savebar>
    </form>

    <x-royal.card :title="'คลังรูปกติกา ('.$images->count().')'" icon="fa-photo-film">
        @if($images->isEmpty())
            <x-royal.empty icon="fa-images" title="ยังไม่มีรูป" text="กล่องกติกาจะส่งเฉพาะ “ข้อความ” (ไม่มีรูป)" />
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($images as $image)
                    <div class="rounded-lg border border-tr-border overflow-hidden flex flex-col">
                        <img src="{{ $image->image_url }}" alt="{{ $image->name }}" loading="lazy" class="w-full h-48 object-cover">
                        <div class="p-3 space-y-2 flex-1 flex flex-col">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <b class="break-words">#{{ $image->sort_order }} {{ $image->name }}</b>
                                <x-royal.status :value="$image->is_active ? 'active' : 'inactive'" :label="$image->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                            </div>
                            <p class="tr-hint">{{ $tpScopes[$image->usage_scope] ?? $tpScopes['both'] }}</p>
                            @if($image->description)<p class="tr-hint">{{ \Illuminate\Support\Str::limit($image->description, 60) }}</p>@endif
                            <p class="tr-hint">{{ $image->width }}×{{ $image->height }} · ส่งไปแล้ว {{ number_format($image->send_count) }} ครั้ง</p>
                            <div class="flex gap-2 mt-auto pt-2">
                                <a href="{{ route('admin.fortune.consent.edit', $image) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                <form action="{{ route('admin.fortune.consent.toggle', $image) }}" method="POST" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $image->is_active ? 'fa-pause' : 'fa-play' }}" aria-hidden="true"></i> {{ $image->is_active ? 'ปิด' : 'เปิด' }}</button>
                                </form>
                                <form action="{{ route('admin.fortune.consent.destroy', $image) }}" method="POST" class="ml-auto" data-once
                                      data-confirm="ลบรูป “{{ $image->name }}”?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบรูป" aria-label="ลบรูป {{ $image->name }}"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-royal.card>
</div>
@endsection
