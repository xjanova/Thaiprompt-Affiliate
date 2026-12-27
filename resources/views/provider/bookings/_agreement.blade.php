{{--
    ข้อตกลงราคาและเวลา (ฝั่งผู้ให้บริการ) — รับ $booking, $job
--}}
@php
    $deal = $job['agreement'];
    $dealWhen = fn ($iso) => $iso ? \Carbon\Carbon::parse($iso)->timezone('Asia/Bangkok')->format('d/m/Y H:i').' น.' : null;
    $dealInput = 'w-full px-4 py-3 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-xl text-gray-900 dark:text-white';
@endphp
<div class="md:col-span-2 backdrop-blur-xl bg-white/90 dark:bg-gray-800/90 rounded-xl shadow-lg p-6" x-data="{ edit: {{ $errors->hasAny(['price', 'scheduled_at', 'note']) || ! $deal ? 'true' : 'false' }}, busy: false }">
    <h3 class="font-bold text-gray-900 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-handshake text-purple-600"></i>ราคาและเวลาที่ตกลงกัน</h3>
    @if($deal)
        <div class="p-4 rounded-xl {{ $deal['status'] === 'accepted' ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'bg-gray-50 dark:bg-gray-700/50' }}">
            <p class="font-semibold text-gray-900 dark:text-white">
                @if($deal['status'] === 'accepted') ตกลงกันแล้ว
                @elseif($deal['status'] === 'declined') {{ $deal['mine'] ? 'ลูกค้าขอคุยเพิ่ม' : 'คุณขอคุยเพิ่ม' }}
                @else {{ $deal['mine'] ? 'รอลูกค้ายืนยัน' : 'ลูกค้าเสนอมา' }}
                @endif
            </p>
            @if($deal['price'] !== null)<p class="text-2xl font-bold text-green-600 dark:text-green-400">{{ number_format((float) $deal['price'], 2) }} บาท</p>@endif
            @if($deal['scheduled_at'])<p class="text-sm text-gray-700 dark:text-gray-300">นัด {{ $dealWhen($deal['scheduled_at']) }}</p>@endif
            @if($deal['note'])<p class="text-sm text-gray-700 dark:text-gray-300 break-words">{{ $deal['note'] }}</p>@endif
            @if($deal['can_respond'])
                <div class="flex gap-3 mt-3">
                    @foreach([[1, 'ตกลง', 'bg-green-600 hover:bg-green-700 text-white'], [0, 'ขอคุยเพิ่ม', 'bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300']] as [$val, $label, $cls])
                        <form method="POST" action="{{ route('provider.bookings.agreement.respond', $booking) }}" class="flex-1" @submit="busy ? $event.preventDefault() : busy = true">
                            @csrf<input type="hidden" name="accept" value="{{ $val }}"><input type="hidden" name="proposed_at" value="{{ $deal['proposed_at'] }}">
                            <button type="submit" :disabled="busy" class="w-full px-4 py-3 rounded-xl font-semibold disabled:opacity-50 {{ $cls }}">{{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    @if($job['can_propose'])
        <button type="button" x-show="! edit" x-cloak @click="edit = true" class="mt-3 text-purple-600 dark:text-purple-400 font-semibold">แก้ราคาหรือเวลา</button>
        <form method="POST" action="{{ route('provider.bookings.agreement', $booking) }}" x-show="edit" class="mt-3 space-y-3" @submit="busy ? $event.preventDefault() : busy = true">
            @csrf
            <p class="text-sm text-gray-600 dark:text-gray-400">คุยกับลูกค้าให้ลงตัวก่อน แล้วใส่ราคาและเวลาให้ลูกค้ากดยืนยัน</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">ค่างาน (บาท)<input type="number" inputmode="decimal" name="price" min="0" step="any" value="{{ old('price', $deal['price'] ?? '') }}" class="{{ $dealInput }}"></label>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">เวลานัด ถ้าเปลี่ยน<input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" class="{{ $dealInput }}"></label>
            </div>
            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">รายละเอียด ไม่บังคับ<input type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="เช่น รวมค่าอะไหล่แล้ว" class="{{ $dealInput }}"></label>
            @foreach(['price', 'scheduled_at', 'note'] as $field)@error($field)<p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror @endforeach
            <button type="submit" :disabled="busy" class="w-full px-4 py-3 bg-purple-600 hover:bg-purple-700 text-white rounded-xl font-semibold disabled:opacity-50">ส่งให้ลูกค้ายืนยัน</button>
        </form>
    @endif
</div>
