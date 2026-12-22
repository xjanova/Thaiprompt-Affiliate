@extends('layouts.admin-royal')

@section('title', 'การตั้งค่ากระเป๋าเงิน')

@section('content')
<x-royal.page-header title="การตั้งค่ากระเป๋าเงิน" icon="fa-gear" sub="จัดการความปลอดภัยและการตั้งค่าต่างๆ" :back="route('admin.wallet.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.card title="ข้อมูลกระเป๋าเงิน" icon="fa-wallet">
        <dl class="tr-dl">
            <div><dt>ที่อยู่กระเป๋าเงิน</dt><dd class="tr-code">{{ $wallet->wallet_address }}</dd></div>
            <div>
                <dt>สถานะ:</dt>
                <dd>
                    @if($wallet->isActive())
                        <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งานได้" />
                    @elseif($wallet->isLocked())
                        <x-royal.status tone="danger" icon="fa-lock" label="ถูกล็อก" />
                    @else
                        <x-royal.status tone="warning" icon="fa-pause" label="ระงับ" />
                    @endif
                </dd>
            </div>
        </dl>
    </x-royal.card>

    <div class="grid md:grid-cols-2 gap-4 md:gap-5 items-start">
        {{-- ตั้งค่า PIN --}}
        <x-royal.card title="ตั้งค่า PIN" icon="fa-key">
            <p class="mt-0">
                @if($wallet->hasPIN())
                    <span class="text-tr-muted">PIN ของคุณถูกตั้งค่าแล้ว</span>
                @else
                    <b class="text-tr-danger">คุณยังไม่ได้ตั้งค่า PIN</b>
                @endif
            </p>

            <form action="{{ route('admin.wallet.set-pin') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="pin" class="tr-label">PIN (4-6 หลัก)</label>
                    <input id="pin" type="password" name="pin" maxlength="6" pattern="[0-9]{4,6}" required class="tr-input" placeholder="กรอก PIN ตัวเลข 4-6 หลัก">
                </div>
                <div>
                    <label for="pin_confirmation" class="tr-label">ยืนยัน PIN</label>
                    <input id="pin_confirmation" type="password" name="pin_confirmation" maxlength="6" pattern="[0-9]{4,6}" required class="tr-input" placeholder="กรอก PIN อีกครั้ง">
                </div>
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">{{ $wallet->hasPIN() ? 'เปลี่ยน PIN' : 'ตั้งค่า PIN' }}</button>
            </form>

            <x-royal.alert tone="warning" title="คำเตือนด้านความปลอดภัย:" class="mt-4">
                <ul>
                    <li>PIN จะใช้สำหรับยืนยันทุกครั้งที่ถอนเงินหรือโอนเงิน</li>
                    <li>อย่าแชร์ PIN ให้ผู้อื่นทราบ</li>
                    <li>ตั้ง PIN ที่ไม่ซ้ำกับรหัสผ่านอื่นๆ</li>
                </ul>
            </x-royal.alert>
        </x-royal.card>

        {{-- ล็อก / ปลดล็อกกระเป๋า --}}
        <x-royal.card title="ล็อกกระเป๋าเงิน" icon="fa-lock">
            <p class="mt-0 text-tr-muted">ป้องกันการทำธุรกรรมโดยไม่ได้รับอนุญาต</p>

            @if($wallet->isLocked())
                <x-royal.alert tone="danger" title="กระเป๋าเงินของคุณถูกล็อกอยู่" class="mb-4">
                    @if($wallet->locked_until)
                        ล็อกถึง: {{ $wallet->locked_until->format('d/m/Y H:i') }}
                    @else
                        ล็อกถาวร
                    @endif
                </x-royal.alert>

                <form action="{{ route('admin.wallet.unlock') }}" method="POST">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดล็อกกระเป๋าเงิน</button>
                </form>
            @else
                <x-royal.alert tone="success" title="กระเป๋าเงินของคุณใช้งานได้ปกติ" class="mb-4">คุณสามารถทำธุรกรรมได้ตามปกติ</x-royal.alert>

                <form action="{{ route('admin.wallet.lock') }}" method="POST"
                      data-confirm="คุณแน่ใจหรือไม่ที่จะล็อกกระเป๋าเงิน? การล็อกจะป้องกันการทำธุรกรรมทั้งหมด" data-confirm-tone="danger">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-lock" aria-hidden="true"></i> ล็อกกระเป๋าเงิน</button>
                </form>
            @endif

            <x-royal.alert tone="info" title="เกี่ยวกับการล็อกกระเป๋าเงิน:" class="mt-4">
                <ul>
                    <li>เมื่อล็อก จะไม่สามารถทำธุรกรรมใดๆ ได้</li>
                    <li>ยอดเงินจะยังคงอยู่ปลอดภัย</li>
                    <li>คุณสามารถปลดล็อกได้ตลอดเวลา</li>
                    <li>ระบบจะล็อกอัตโนมัติหลังพยายามใส่ PIN ผิด 5 ครั้ง</li>
                </ul>
            </x-royal.alert>
        </x-royal.card>
    </div>

    {{-- สถิติความปลอดภัย --}}
    <h2 class="text-base font-semibold m-0">สถิติความปลอดภัย</h2>
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="PIN Protection" :value="$wallet->hasPIN() ? 'เปิด' : 'ปิด'" icon="fa-key" :tone="$wallet->hasPIN() ? 'success' : 'warning'" />
        <x-royal.kpi label="2FA (เร็วๆ นี้)" :value="$wallet->two_factor_enabled ? 'เปิด' : 'ปิด'" icon="fa-shield-halved" tone="info" />
        <x-royal.kpi label="ธุรกรรมสำเร็จ" :value="$wallet->transactions()->where('status', 'completed')->count()" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ความพยายามที่ล้มเหลว" :value="$wallet->failed_attempts ?? 0" icon="fa-circle-xmark" tone="danger" />
    </div>
</div>
@endsection
