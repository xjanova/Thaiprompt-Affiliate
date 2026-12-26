@extends('layouts.admin-royal')

@section('title', 'การตั้งค่ากระเป๋าเงิน')

@section('content')
<x-royal.page-header title="การตั้งค่ากระเป๋าเงิน" icon="fa-gear" sub="จัดการความปลอดภัยและการตั้งค่าต่างๆ" :back="route('admin.wallet.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'PIN Protection', 'value' => $wallet->hasPIN() ? 'เปิด' : 'ปิด', 'icon' => 'fa-key', 'tone' => $wallet->hasPIN() ? 'success' : 'warning'],
        ['label' => '2FA (เร็วๆ นี้)', 'value' => $wallet->two_factor_enabled ? 'เปิด' : 'ปิด', 'icon' => 'fa-shield-halved', 'tone' => 'info'],
        ['label' => 'ธุรกรรมสำเร็จ', 'value' => number_format($wallet->transactions()->where('status', 'completed')->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ความพยายามที่ล้มเหลว', 'value' => number_format($wallet->failed_attempts ?? 0), 'icon' => 'fa-circle-xmark', 'tone' => 'danger'],
    ]" />

    <section class="tr-card">
        <x-royal.section title="ข้อมูลกระเป๋าเงิน" icon="fa-wallet">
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
        </x-royal.section>

        {{-- ตั้งค่า PIN --}}
        <x-royal.section title="ตั้งค่า PIN" icon="fa-key">
            <p class="mt-0">
                @if($wallet->hasPIN())
                    <span class="text-tr-muted">PIN ของคุณถูกตั้งค่าแล้ว</span>
                @else
                    <b class="text-tr-danger">คุณยังไม่ได้ตั้งค่า PIN</b>
                @endif
            </p>

            @if($pinWait)
                <x-royal.alert tone="warning" title="PIN ยังโอนเงินไม่ได้" class="mb-4">
                    {{ $pinWait }}
                    <a class="tr-link" href="{{ route('account.confirm', ['purpose' => 'wallet-pin', 'back' => request()->getRequestUri()]) }}">ยืนยันตัวเพื่อใช้ทันที</a>
                </x-royal.alert>
            @endif

            <form action="{{ route('admin.wallet.set-pin') }}" method="POST" class="space-y-4">
                @csrf
                @if($wallet->hasPIN())
                    <div>
                        <label for="current_pin" class="tr-label">PIN เดิม</label>
                        <input id="current_pin" type="password" name="current_pin" maxlength="6" pattern="[0-9]{4,6}" inputmode="numeric" autocomplete="off" required class="tr-input" placeholder="กรอก PIN ที่ใช้อยู่">
                        @error('current_pin')<p class="mt-1 text-sm text-tr-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div>
                    <label for="pin" class="tr-label">PIN ใหม่ (6 หลัก)</label>
                    <input id="pin" type="password" name="pin" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="new-password" required class="tr-input" placeholder="กรอก PIN ตัวเลข 6 หลัก">
                    @error('pin')<p class="mt-1 text-sm text-tr-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="pin_confirmation" class="tr-label">ยืนยัน PIN ใหม่</label>
                    <input id="pin_confirmation" type="password" name="pin_confirmation" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="new-password" required class="tr-input" placeholder="กรอก PIN ใหม่อีกครั้ง">
                    @error('pin_confirmation')<p class="mt-1 text-sm text-tr-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="tr-btn tr-btn-primary">{{ $wallet->hasPIN() ? 'เปลี่ยน PIN' : 'ตั้งค่า PIN' }}</button>
            </form>

            <x-royal.alert tone="warning" title="คำเตือนด้านความปลอดภัย:" class="mt-4">
                <ul>
                    <li>PIN จะใช้สำหรับยืนยันทุกครั้งที่ถอนเงินหรือโอนเงิน</li>
                    <li>PIN ที่ตั้งครั้งแรกบนเว็บใช้โอนเงินได้หลัง 24 ชั่วโมง หรือยืนยันตัวเพื่อใช้ทันที</li>
                    <li>ลืม PIN เดิม ให้ Super Admin รีเซ็ตที่หน้ากระเป๋าเงินของบัญชีนั้น</li>
                    <li>อย่าแชร์ PIN ให้ผู้อื่นทราบ</li>
                    <li>ตั้ง PIN ที่ไม่ซ้ำกับรหัสผ่านอื่นๆ</li>
                </ul>
            </x-royal.alert>
        </x-royal.section>

        {{-- ล็อก / ปลดล็อกกระเป๋า --}}
        <x-royal.section title="ล็อกกระเป๋าเงิน" icon="fa-lock" hint="ป้องกันการทำธุรกรรมโดยไม่ได้รับอนุญาต">
            @if($wallet->isLocked())
                <x-royal.alert tone="danger" title="กระเป๋าเงินของคุณถูกล็อกอยู่" class="mb-4">
                    @if($wallet->locked_until)
                        ล็อกถึง: {{ $wallet->locked_until->format('d/m/Y H:i') }}
                    @else
                        ล็อกถาวร
                    @endif
                </x-royal.alert>

                @if($wallet->lockReason() === 'pin_locked')
                    <p class="text-tr-muted">{{ $wallet->lockMessage() }} หรือให้แอดมินคนอื่นปลดล็อกให้</p>
                @else
                    <form action="{{ route('admin.wallet.unlock') }}" method="POST">
                        @csrf
                        <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดล็อกกระเป๋าเงิน</button>
                    </form>
                @endif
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
                    <li>ล็อกที่กดเอง ปลดได้ตลอดเวลา ล็อกเพราะใส่ PIN ผิดต้องรอครบเวลา</li>
                    <li>ระบบจะล็อกอัตโนมัติหลังพยายามใส่ PIN ผิด 5 ครั้ง</li>
                </ul>
            </x-royal.alert>
        </x-royal.section>
    </section>
</div>
@endsection
