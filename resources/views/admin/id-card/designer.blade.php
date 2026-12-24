{{--
    เลือกและปรับแบบบัตร (admin.id-card.designer ?type=member|rider&rank_level=0..)
    ตัวแปร: $type, $level, $options[{url,label,current}], $customised, $fontsUrl, $config (ส่งให้ id-card-designer.js)
--}}
@extends('layouts.admin-royal')

@section('title', 'ปรับแบบบัตร')

@section('content')
@include('admin.id-card.partials.assets')
@php($tall = $type === 'rider')
<div class="space-y-4 md:space-y-5" x-data="idCardDesigner({{ \Illuminate\Support\Js::from($config) }})">
    <x-royal.page-header title="เลือกและปรับแบบบัตร" icon="fa-pen-ruler" sub="ลากข้อมูลบนบัตรเพื่อย้ายตำแหน่ง กดบันทึกแล้วบัตรของผู้ใช้เปลี่ยนทันที" :back="route('admin.id-card.index')" class="!mb-0">
        <label class="sr-only" for="idc-target">บัตรที่กำลังปรับ</label>
        <select id="idc-target" x-ref="target" class="tr-select !w-auto" @change="go($event.target.value)">
            @foreach($options as $o)<option value="{{ $o['url'] }}" @selected($o['current'])>{{ $o['label'] }}</option>@endforeach
        </select>
        <button type="button" class="tr-btn" @click="reset()" :disabled="busy !== ''"><i class="fas fa-rotate-left" aria-hidden="true"></i> แบบเริ่มต้น</button>
        <button type="button" class="tr-btn tr-btn-primary" @click="save()" :disabled="busy !== ''"><i class="fas" :class="busy === 'save' ? 'fa-spinner fa-spin' : 'fa-floppy-disk'" aria-hidden="true"></i> <span x-text="busy === 'save' ? 'กำลังบันทึก…' : 'บันทึก'">บันทึก</span></button>
    </x-royal.page-header>

    <div class="idc-work">
        <div class="idc-left tr-card p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div class="flex gap-2" role="group" aria-label="ด้านของบัตร">
                    <button type="button" class="tr-btn tr-btn-sm" :class="side === 'front' && 'tr-btn-primary'" :aria-pressed="side === 'front'" @click="side = 'front'">ด้านหน้า</button>
                    <button type="button" class="tr-btn tr-btn-sm" :class="side === 'back' && 'tr-btn-primary'" :aria-pressed="side === 'back'" @click="side = 'back'">ด้านหลัง</button>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="tr-check" x-model="long"> ลองชื่อยาว</label>
            </div>
            <div class="idc-stage {{ $tall ? 'is-tall' : '' }}" x-ref="stage" style="aspect-ratio: {{ $config['card']['spec']['size']['w'] }} / {{ $config['card']['spec']['size']['h'] }}">
                <canvas x-ref="canvas" role="img" aria-label="ตัวอย่างบัตร"></canvas>
                <template x-for="el in elements" :key="el.id">
                    <button type="button" class="idc-hit" x-show="side === 'front' && boxes[el.id]" :class="sel === el.id && 'is-on'" :style="hitStyle(el.id)" :aria-label="'ย้าย' + el.name"
                            @pointerdown="grab($event, el.id)" @pointermove="move($event)" @pointerup="drop()" @pointercancel="drop()" @keydown="nudge($event, el.id)" @focus="sel = el.id"></button>
                </template>
            </div>
            <p class="tr-hint text-center mt-3 mb-0" x-show="drawError" x-cloak role="alert">แสดงตัวอย่างไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้วรีเฟรชหน้า</p>
            <p class="tr-hint text-center mt-3 mb-0" x-show="! drawError" x-text="side === 'back' ? 'ด้านหลังจัดวางให้อัตโนมัติ แก้ข้อความและเงื่อนไขได้ด้านล่าง' : (sel ? 'เลือกอยู่: ' + nameOf(sel) + ' — ลาก หรือใช้ปุ่มลูกศรขยับทีละนิด' : 'แตะข้อมูลบนบัตรเพื่อเลือก แล้วลากย้าย')"></p>
            <div class="grid gap-2 mt-3" x-show="sel && side === 'front'" x-cloak>
                <label class="idc-range"><span x-text="'ขนาด' + nameOf(sel)"></span><output x-text="sel ? Math.round(place(sel).s * 100) + '%' : ''"></output>
                    <input type="range" :min="sel === 'qr' ? 85 : 50" max="200" step="1" :value="sel ? place(sel).s * 100 : 100" @input="setPlace(sel, { s: $event.target.value / 100 })"></label>
                <button type="button" class="tr-btn tr-btn-sm justify-self-start" @click="undoPlace(sel)"><i class="fas fa-rotate-left" aria-hidden="true"></i> คืนตำแหน่งและขนาดเดิม</button>
            </div>
        </div>

        <div class="space-y-4 min-w-0">
            <x-royal.card title="ภาพพื้นหลัง" icon="fa-image">
                <div class="idc-arts {{ $tall ? 'is-tall' : '' }}" role="group" aria-label="เลือกภาพพื้นหลัง">
                    <template x-for="a in arts" :key="a.id">
                        <button type="button" class="idc-art" :class="! s.upload && s.artId === a.id && 'is-on'" :aria-pressed="! s.upload && s.artId === a.id" @click="pick(a)"><img :src="a.url" alt="" loading="lazy"><span x-text="a.name"></span></button>
                    </template>
                    <template x-if="s.upload"><button type="button" class="idc-art is-on" aria-pressed="true"><img :src="uploadUrl" alt=""><span>ภาพที่อัปโหลด</span></button></template>
                </div>
                <label class="tr-label mt-4" for="idc-file">หรืออัปโหลดภาพเอง</label>
                <input id="idc-file" type="file" accept="image/jpeg,image/png,image/webp" class="tr-input" @change="upload($event)" :disabled="busy !== ''">
                <p class="tr-hint mb-0">แนะนำ {{ $tall ? '1,200 × 1,832' : '1,832 × 1,200' }} พิกเซล ขอบภาพจะถูกตัดออกด้านละ 3 มม.</p>
                <div class="mt-3" x-show="s.upload" x-cloak>
                    <span class="tr-label">ภาพนี้เป็นโทน</span>
                    <div class="flex gap-2">
                        <button type="button" class="tr-btn tr-btn-sm" :class="s.tone === 'dark' && 'tr-btn-primary'" @click="s.tone = 'dark'">เข้ม (โลโก้สีสว่าง)</button>
                        <button type="button" class="tr-btn tr-btn-sm" :class="s.tone === 'light' && 'tr-btn-primary'" @click="s.tone = 'light'">สว่าง (โลโก้สีเข้ม)</button>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="สี" icon="fa-palette">
                <div class="idc-colors">
                    @foreach(['name' => 'ชื่อ', 'accent' => 'สีเน้นและกรอบ', 'sub' => 'ข้อความรอง', 'base' => 'สีพื้น'] as $key => $label)
                        <label><span class="tr-label">{{ $label }}</span><input type="color" x-model="s.colors.{{ $key }}"></label>
                    @endforeach
                </div>
                <label class="idc-range mt-4"><span>ความทึบของสีพื้นหลังตัวหนังสือ</span><output x-text="s.veil + '%'"></output><input type="range" min="0" max="100" step="5" x-model.number="s.veil"></label>
                <p class="tr-hint mb-0">เพิ่มเมื่อลวดลายทำให้อ่านตัวหนังสือยาก</p>
            </x-royal.card>

            <x-royal.card title="ข้อมูลที่แสดง" icon="fa-eye">
                <template x-for="el in elements" :key="el.id">
                    <div class="idc-row">
                        <button type="button" :class="sel === el.id && 'is-on'" @click="side = 'front'; $nextTick(() => sel = el.id)" x-text="el.name"></button>
                        <input type="checkbox" class="tr-switch" x-model="s.show[el.id]" :aria-label="'แสดง' + el.name">
                    </div>
                </template>
                @unless($tall)
                    <div class="idc-row"><button type="button" @click="side = 'back'">บาร์โค้ดรหัสสมาชิก (ด้านหลัง)</button><input type="checkbox" class="tr-switch" x-model="s.show.barcode" aria-label="แสดงบาร์โค้ดรหัสสมาชิก"></div>
                @endunless
                <p class="tr-hint mb-0 mt-2" x-show="! s.show.qr" x-cloak>ปิด QR ด้านหน้าแล้ว ยังตรวจสอบบัตรได้จาก QR ด้านหลัง</p>
            </x-royal.card>

            <x-royal.card title="ข้อความบนบัตร" icon="fa-font">
                <div class="space-y-3">
                    <div><label class="tr-label" for="idc-label">ประเภทบัตร</label><input id="idc-label" type="text" maxlength="40" class="tr-input" x-model="s.texts.label"></div>
                    @unless($tall)
                        <div><label class="tr-label" for="idc-site">เว็บไซต์ด้านหน้า</label><input id="idc-site" type="text" maxlength="40" class="tr-input" x-model="s.texts.site"></div>
                    @endunless
                    <div><label class="tr-label" for="idc-rt">หัวข้อด้านหลัง</label><input id="idc-rt" type="text" maxlength="40" class="tr-input" x-model="s.texts.rules_title" @focus="side = 'back'"></div>
                    <template x-for="(r, i) in s.texts.rules" :key="i">
                        <div class="flex gap-2">
                            <input type="text" maxlength="90" class="tr-input" x-model="s.texts.rules[i]" @focus="side = 'back'" :aria-label="'เงื่อนไขข้อ ' + (i + 1)">
                            <button type="button" class="tr-btn" @click="removeRule(i)" :aria-label="'ลบเงื่อนไขข้อ ' + (i + 1)"><i class="fas fa-trash" aria-hidden="true"></i></button>
                        </div>
                    </template>
                    <button type="button" class="tr-btn tr-btn-sm" x-show="s.texts.rules.length < 5" @click="addRule()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเงื่อนไข</button>
                </div>
            </x-royal.card>

            @unless($tall)
                <label class="tr-option"><input type="checkbox" class="tr-check" x-model="applyAll"><span><b class="block">ใช้การจัดวางนี้กับบัตรสมาชิกทุกระดับ</b><span class="tr-hint">ตำแหน่ง ขนาด การเปิด/ปิด และข้อความ ส่วนสีและภาพของแต่ละระดับคงเดิม</span></span></label>
            @endunless
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('theme-nova/member/id-card-designer.js') }}?v={{ filemtime(public_path('theme-nova/member/id-card-designer.js')) }}"></script>
@endpush
