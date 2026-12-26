{{--
  น้อง Eve ลงสินค้าจากรูปถ่าย — การ์ดในแชท (ฝังท้ายรายการข้อความของ x-eve.widget)

  - อยู่ในขอบเขต Alpine ของ eveWidget() จึงใช้ open / messages / scroll() / speak() ของแชทได้ตรง ๆ
  - ตัวทำงานอยู่ที่ public/eve/eve-product.js · สไตล์ public/eve/eve-product.css
  - ปุ่ม OK ในการ์ดนี้เป็นทางเดียวที่ทำให้หักเงิน (POST eve.product.confirm)
--}}
@php
    $eveProductConfig = [
        'urls' => [
            'show' => route('eve.product.show'),
            'start' => route('eve.product.start'),
            'photo' => route('eve.product.photo.store'),
            'update' => route('eve.product.update'),
            'confirm' => route('eve.product.confirm'),
            'cancel' => route('eve.product.cancel'),
            'mainPhoto' => route('eve.product.main-photo'),
        ],
    ];
    $eveUnits = ['จาน', 'กล่อง', 'ถุง', 'ชุด', 'แก้ว', 'ชิ้น', 'ขวด', 'ตัว', 'คู่', 'กก.', 'ขีด', 'กำ', 'ห่อ', 'ลูก', 'แพ็ค'];
@endphp

<link rel="stylesheet" href="{{ asset('eve/eve-product.css') }}?v={{ @filemtime(public_path('eve/eve-product.css')) ?: 1 }}">
<div class="evp" x-data="eveProduct({{ Js::from($eveProductConfig) }})"
     @eve-product:draft.window="receive($event.detail)" @eve-product:photo.window="takePhoto($event.detail)" @eve-product:start.window="begin($event.detail && $event.detail.channel)"
     @focus.window="refreshBalance()" @pageshow.window="refreshBalance()">
    {{-- กล้อง (มือถือเปิดกล้องหลังทันที) และเลือกจากเครื่อง --}}
    <input type="file" x-ref="evpCamera" accept="image/jpeg,image/png,image/webp" capture="environment" class="evp-file" tabindex="-1" aria-hidden="true" @change="upload($event)">
    <input type="file" x-ref="evpGallery" accept="image/jpeg,image/png,image/webp" class="evp-file" tabindex="-1" aria-hidden="true" @change="upload($event)">

    <template x-if="draft">
        <section class="evp-card" aria-label="การ์ดลงสินค้า">
            <header class="evp-hd">
                <b x-text="title()"></b>
                <button type="button" class="evp-link" x-show="editable()" :disabled="!!working" @click="cancel()">ยกเลิก</button>
                <button type="button" class="evp-link" x-show="draft.status === 'done'" @click="close()">ปิดการ์ด</button>
            </header>

            {{-- ร้านที่จะลง --}}
            <template x-if="editable() && draft.shops.length > 1">
                <div class="evp-shops" role="group" aria-label="เลือกร้าน">
                    <template x-for="s in draft.shops" :key="s.channel">
                        <button type="button" :class="s.channel === draft.channel && 'on'" :aria-pressed="s.channel === draft.channel" :disabled="!!working" @click="patch({}, s.channel)">
                            <span x-text="s.name"></span><small x-text="s.type"></small>
                        </button>
                    </template>
                </div>
            </template>

            {{-- รูป --}}
            <template x-if="editable()">
                <div class="evp-photo">
                    <template x-if="draft.photo"><img :src="draft.photo" alt="รูปที่คุณถ่าย"></template>
                    <div class="evp-photo-btns">
                        <button type="button" class="evp-btn" x-show="hasCamera" :class="!draft.photo && 'evp-btn--main'" :disabled="!!working" @click="$refs.evpCamera.click()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.5"/></svg>
                            <span x-text="draft.photo ? 'ถ่ายใหม่' : 'ถ่ายรูปสินค้า'"></span>
                        </button>
                        <button type="button" class="evp-btn" :class="!hasCamera && !draft.photo && 'evp-btn--main'" :disabled="!!working" @click="$refs.evpGallery.click()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="m4 17 5-5 4 4 3-3 4 4"/><circle cx="15.5" cy="9" r="1.3"/></svg>
                            <span x-text="draft.photo ? 'เลือกรูปอื่น' : 'เลือกรูปจากเครื่อง'"></span>
                        </button>
                    </div>
                </div>
            </template>

            {{-- ข้อความผิดพลาด / ทำไม่สำเร็จ --}}
            <p class="evp-alert" role="alert" x-show="error || (draft.status === 'failed' && draft.message)">
                <span x-text="error || draft.message"></span>
                <a class="evp-alert-a" x-show="errorLink" :href="errorLink && errorLink.url" x-text="errorLink && errorLink.label"></a>
            </p>

            <p class="evp-warn" role="status" x-show="notice" x-text="notice"></p>

            {{-- ระหว่างเก็บข้อมูล: บอกว่าจดอะไรไว้แล้ว --}}
            <template x-if="editable() && !editing && !draft.recap && noted().length">
                <dl class="evp-noted">
                    <template x-for="n in noted()" :key="n[0]"><div><dt x-text="n[0]"></dt><dd x-text="n[1]"></dd></div></template>
                </dl>
            </template>
            <template x-if="editable() && !editing && draft.question && draft.question.key === 'category'">
                <label class="evp-f">เลือกหมวด
                    <select @change="$event.target.value && patch({ category_id: Number($event.target.value) })" :disabled="!!working">
                        <option value="">แตะเพื่อเลือก</option>
                        <template x-for="c in draft.categories" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                    </select>
                </label>
            </template>
            <button type="button" class="evp-link evp-link--row" x-show="editable() && !editing && !draft.recap && noted().length" :disabled="!!working" @click="edit()">แก้หรือกรอกเองในฟอร์ม</button>

            {{-- ฟอร์มแก้ทุกช่อง --}}
            <template x-if="editable() && editing">
                <form class="evp-form" @submit.prevent="saveForm()">
                    <label class="evp-f evp-wide">ชื่อสินค้า<input type="text" x-model="form.name" maxlength="200"></label>
                    <label class="evp-f evp-wide" x-show="draft.categories.length">หมวด
                        <select x-model="form.category_id">
                            <option value="">ยังไม่ได้เลือก</option>
                            <template x-for="c in draft.categories" :key="c.id"><option :value="String(c.id)" :selected="String(c.id) === form.category_id" x-text="c.name"></option></template>
                        </select>
                    </label>
                    <label class="evp-f">ต้นทุน (บาท)<input type="number" x-model="form.cost" min="0" step="0.01" inputmode="decimal"></label>
                    <div class="evp-f">กำไรที่อยากได้
                        <span class="evp-pair">
                            <input type="number" x-model="form.profit" min="0" step="0.01" inputmode="decimal" aria-label="กำไรที่อยากได้">
                            <select x-model="form.profit_unit" aria-label="หน่วยของกำไร"><option value="baht">บาท</option><option value="percent">% ของต้นทุน</option></select>
                        </span>
                    </div>
                    <label class="evp-f evp-wide">ราคาขาย (บาท) <small>เว้นว่าง = Eve คิดจากต้นทุนและกำไรให้</small><input type="number" x-model="form.price" min="1" step="0.01" inputmode="decimal"></label>
                    <label class="evp-f" x-show="draft.uses_pv">PV ต่อชิ้น<input type="number" x-model="form.pv" min="0" step="0.01" inputmode="decimal"></label>
                    <label class="evp-f" x-show="!form.made_to_order">จำนวนที่มี<input type="number" x-model="form.quantity" min="1" step="1" inputmode="numeric"></label>
                    <label class="evp-f">หน่วยขาย<input type="text" x-model="form.unit" maxlength="50" list="evp-units" placeholder="เช่น กล่อง"></label>
                    <label class="evp-check evp-wide"><input type="checkbox" x-model="form.made_to_order"> ทำตามสั่ง ไม่นับสต็อก</label>
                    <label class="evp-f evp-wide">รายละเอียด<textarea x-model="form.description" rows="2" maxlength="2000"></textarea></label>
                    <fieldset class="evp-addons evp-wide">
                        <legend>ตัวเลือกเสริม</legend>
                        <template x-for="(a, i) in form.addons" :key="a.key">
                            <div class="evp-addon">
                                <input type="text" x-model="a.name" maxlength="60" placeholder="เช่น ใส่ไข่" :aria-label="'ชื่อตัวเลือกที่ ' + (i + 1)">
                                <span class="evp-plus"><i aria-hidden="true">+</i><input type="number" x-model="a.price" min="0" step="0.01" inputmode="decimal" placeholder="บาท" :aria-label="'ราคาเพิ่มของตัวเลือกที่ ' + (i + 1)"></span>
                                <select x-model="a.kind" :aria-label="'ชนิดของตัวเลือกที่ ' + (i + 1)"><option value="topping">ท็อปปิ้ง</option><option value="size">ขนาด</option></select>
                                <button type="button" class="evp-x" @click="form.addons.splice(i, 1)" :aria-label="'ลบตัวเลือกที่ ' + (i + 1)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                                </button>
                            </div>
                        </template>
                        <button type="button" class="evp-link evp-link--row" x-show="form.addons.length < 12" @click="addAddon()">เพิ่มตัวเลือก</button>
                    </fieldset>
                    <div class="evp-row evp-wide">
                        <button type="submit" class="evp-btn evp-btn--main" :disabled="!!working">บันทึก</button>
                        <button type="button" class="evp-btn" :disabled="!!working" @click="editing = false; error = ''">ไม่แก้แล้ว</button>
                    </div>
                </form>
            </template>

            {{-- ทวนทั้งหมดก่อนกด OK --}}
            <template x-if="editable() && !editing && draft.recap">
                <div class="evp-review">
                    <h3>ตรวจก่อนกด OK</h3>
                    <dl>
                        <template x-for="r in draft.recap.rows" :key="r.label">
                            <div><dt x-text="r.label"></dt><dd><span x-text="r.value"></span><small x-show="r.note" x-text="r.note"></small></dd></div>
                        </template>
                    </dl>
                    <template x-for="w in draft.problems.concat(draft.recap.warnings)" :key="w"><p class="evp-warn" x-text="w"></p></template>
                    <ul x-show="draft.recap.notes.length"><template x-for="n in draft.recap.notes" :key="n"><li x-text="n"></li></template></ul>
                    <button type="button" class="evp-btn" :disabled="!!working" @click="edit()">แก้ไขข้อมูล</button>

                    <div class="evp-pay" :class="!draft.enough && 'evp-pay--short'">
                        <div><span>ค่าบริการครั้งนี้</span><b x-text="draft.fee > 0 ? draft.fee_text : 'ฟรี'"></b></div>
                        <div x-show="draft.fee > 0"><span>เงินในกระเป๋าตอนนี้</span><b x-text="draft.balance_text"></b></div>
                        <div class="evp-short" x-show="!draft.enough"><span>ขาดอีก</span><b x-text="draft.short_text"></b></div>
                        <p x-show="inApp">ขั้นตอนนี้ทำบนเว็บไซต์นะคะ เปิดเว็บไทยพร้อมในเบราว์เซอร์แล้วเข้าสู่ระบบบัญชีเดียวกัน ข้อมูลที่กรอกไว้จะรออยู่ค่ะ</p>
                        <template x-if="!inApp && !draft.enough">
                            <div class="evp-row">
                                <a class="evp-btn evp-btn--main" :href="draft.topup_url">ไปเติมเงิน</a>
                                <button type="button" class="evp-btn" :disabled="!!working" @click="refresh()">เติมแล้ว เช็กยอด</button>
                            </div>
                        </template>
                        <p x-show="!inApp && !draft.enough">ข้อมูลและรูปที่ใส่ไว้ยังอยู่ครบ เติมเงินแล้วกลับมาทำต่อได้เลย</p>
                        <button type="button" class="evp-ok" x-show="!inApp && draft.enough" :disabled="!draft.ready || !!working" @click="confirmPay()"
                                x-text="working === 'confirm' ? 'กำลังเริ่มทำ' : (draft.fee > 0 ? 'OK หัก ' + draft.fee_text + ' แล้วลงสินค้า' : 'OK ลงสินค้าเลย')"></button>
                        <p x-show="!inApp && draft.enough && draft.fee > 0">กด OK แล้วหัก <span x-text="draft.fee_text"></span> จากกระเป๋าทันที ถ้าทำไม่สำเร็จคืนเงินให้อัตโนมัติ</p>
                    </div>
                </div>
            </template>

            {{-- กำลังทำ --}}
            <template x-if="draft.status === 'processing'">
                <div class="evp-work" role="status">
                    <img :src="draft.photo" alt="">
                    <div>
                        <b>กำลังแต่งรูปและลงสินค้า</b>
                        <div class="evp-bar" aria-hidden="true"><i></i></div>
                        <p>ปกติ 1 ถึง 2 นาที ปิดหน้านี้ได้เลย Eve ทำต่อจนเสร็จ ถ้าไม่สำเร็จคืนเงินให้เองค่ะ</p>
                    </div>
                </div>
            </template>

            {{-- เสร็จแล้ว: เลือกรูปหลัก + ไปแก้ไขต่อ --}}
            <template x-if="draft.status === 'done'">
                <div class="evp-done">
                    <p x-text="draft.fee > 0 ? 'ลงสินค้าเรียบร้อย หัก ' + draft.fee_text + ' แล้ว เหลือ ' + draft.balance_text : 'ลงสินค้าเรียบร้อยแล้ว'"></p>
                    <div class="evp-pick" role="group" aria-label="เลือกรูปหลัก" x-show="draft.photo && draft.studio_photo">
                        <template x-for="p in [['studio', draft.studio_photo, 'รูปที่ Eve แต่ง'], ['original', draft.photo, 'รูปที่คุณถ่าย']]" :key="p[0]">
                            <button type="button" :class="draft.main_photo === p[0] && 'on'" :aria-pressed="draft.main_photo === p[0]" :disabled="!!working" @click="mainPhoto(p[0])">
                                <img :src="p[1]" :alt="p[2]"><span x-text="p[2]"></span><small x-text="draft.main_photo === p[0] ? 'ใช้เป็นรูปหลัก' : 'แตะเพื่อใช้รูปนี้'"></small>
                            </button>
                        </template>
                    </div>
                    <div class="evp-row">
                        <a class="evp-btn evp-btn--main" :href="draft.edit_url">ดูและแก้ไขสินค้า</a>
                        <button type="button" class="evp-btn" @click="another()">ลงสินค้าอีกชิ้น</button>
                    </div>
                </div>
            </template>

            <p class="evp-busy" role="status" x-show="working && draft.status !== 'processing'" x-text="workingText()"></p>
        </section>
    </template>
    <datalist id="evp-units">@foreach ($eveUnits as $unit)<option value="{{ $unit }}">@endforeach</datalist>
</div>

@once
@push('scripts')
<script src="{{ asset('eve/eve-product.js') }}?v={{ @filemtime(public_path('eve/eve-product.js')) ?: 1 }}"></script>
@endpush
@endonce
