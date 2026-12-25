{{-- ตัวเลือกสินค้าจากร้านของฉัน: ร้าน e-commerce / ร้านตลาดไทยพร้อม · เลือกทีละชิ้น หรือหลายชิ้นเพื่อพิมพ์ป้ายทั้งร้าน --}}
@if($studio['counts']['product'] + $studio['counts']['listing'] === 0)
    <div class="nvm-empty">
        <img src="{{ asset('images/qr/icons/shop.webp') }}" alt=""><b>ยังไม่มีสินค้าในร้าน</b>ลงสินค้าชิ้นแรกแล้วกลับมาทำ QR ได้เลยค่ะ
        @if(Route::has('taladsod.seller.dashboard'))<br><a class="nvm-btn nvm-btn--gold" href="{{ route('taladsod.seller.dashboard') }}">ไปที่ร้านของฉัน</a>@endif
    </div>
@else
    <div class="qs-pick">
        <div class="qs-pick__bar">
            @if($studio['counts']['product'] > 0 && $studio['counts']['listing'] > 0)
                <div class="nvm-seg" role="group" aria-label="เลือกร้าน">
                    <button type="button" :class="pick.tab === 'product' && 'is-on'" @click="openPick('product')">ร้าน e-commerce {{ number_format($studio['counts']['product']) }}</button>
                    <button type="button" :class="pick.tab === 'listing' && 'is-on'" @click="openPick('listing')">ตลาดไทยพร้อม {{ number_format($studio['counts']['listing']) }}</button>
                </div>
            @endif
            <label class="qs-find"><svg class="nvm-ico"><use href="#nvm-i-search"/></svg><input type="search" placeholder="ค้นหาสินค้า" aria-label="ค้นหาสินค้า" maxlength="80" x-model="pick.q" @input="typed()"></label>
            <label class="nvm-check"><input type="checkbox" x-model="pick.multi">เลือกหลายชิ้น</label>
        </div>

        <div class="qs-items" :class="pick.loading && 'is-loading'" :aria-busy="pick.loading">
            <template x-for="i in pick.items" :key="key(i)">
                <button type="button" :class="isPicked(i) && 'is-on'" :aria-pressed="isPicked(i)" @click="choose(i)">
                    <span class="qs-items__img"><img :src="i.image || '{{ asset('images/qr/icons/bag.webp') }}'" alt="" loading="lazy" x-on:error.once="$el.src = '{{ asset('images/qr/icons/bag.webp') }}'"></span>
                    <b x-text="i.label"></b>
                    <small><em x-text="money(i)"></em><span class="is-warn" x-show="! i.live">ยังไม่เปิดขาย</span></small>
                    <i aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></i>
                </button>
            </template>
        </div>
        <p class="qs-pick__msg" x-show="! pick.loading && ! pick.failed && ! pick.items.length" x-cloak>ไม่พบสินค้าที่ค้นหา</p>
        <p class="qs-pick__msg" x-show="pick.failed" x-cloak>โหลดสินค้าไม่สำเร็จ <button type="button" class="nvm-link" @click="search()">ลองใหม่</button></p>

        <div class="qs-pages" x-show="pick.last > 1" x-cloak>
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="pick.page <= 1 || pick.loading" @click="go(-1)">ก่อนหน้า</button>
            <span class="nvm-num" x-text="pick.page + ' / ' + pick.last"></span>
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="pick.page >= pick.last || pick.loading" @click="go(1)">ถัดไป</button>
        </div>

        <div class="qs-many" x-show="pick.multi" x-cloak>
            <span><b x-text="'เลือกแล้ว ' + chosenCount() + ' ชิ้น'"></b><small>แต่ละชิ้นได้ลิงก์ติดตามของตัวเอง ใช้สีและแบบป้ายที่คุณเลือกไว้</small></span>
            <button type="button" class="nvm-link" x-show="chosenCount()" @click="pick.chosen = {}">ล้างที่เลือก</button>
            <button type="button" class="nvm-btn nvm-btn--gold" :disabled="! chosenCount() || !! busy" @click="makeBatch()"><span x-text="busy === 'batch' ? 'กำลังเตรียมป้าย' : 'ทำป้ายทั้งหมด'"></span></button>
        </div>
    </div>
@endif
