{{--
 | ฐานของทุกหน้าในกลุ่ม QR — สไตล์ของหน้า + ของที่ผู้เยี่ยมชมไม่มีใน layouts/app (ไอคอน กล่องแจ้งเตือน คัดลอก)
 | สมาชิกได้ของพวกนี้จาก layouts/user-nova อยู่แล้ว
 --}}
@php
    $qsAsset = fn (string $f) => asset('theme-nova/'.$f).'?v='.filemtime(public_path('theme-nova/'.$f));
@endphp
@push('styles')
    @guest
        <link rel="stylesheet" href="{{ $qsAsset('nova-member.css') }}">
    @endguest
    <link rel="stylesheet" href="{{ $qsAsset('member/qr-studio.css') }}">
@endpush
@guest
    <x-nova.member-icons />
    <div class="nvm-toasts" role="status" aria-live="polite"
         x-data="{ items: [], push(d) { const n = Object.assign({ id: Date.now() + Math.random(), type: 'info' }, d); this.items.push(n); setTimeout(() => { this.items = this.items.filter(x => x.id !== n.id); }, 3500); } }"
         @notify.window="push($event.detail)">
        <template x-for="n in items" :key="n.id">
            <div class="nvm-toast" :class="'nvm-toast--' + n.type">
                <svg class="nvm-ico"><use :href="n.type === 'error' ? '#nvm-i-x' : (n.type === 'success' ? '#nvm-i-check' : '#nvm-i-info')"/></svg>
                <span x-text="n.message"></span>
            </div>
        </template>
    </div>
@endguest
