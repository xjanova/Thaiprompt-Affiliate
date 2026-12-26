{{-- เลือกประเภทบัตร ($selected = ค่าที่เลือกไว้) --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-3" role="radiogroup" aria-label="ประเภทบัตร">
    @foreach(['standard' => ['fa-star', 'มาตรฐาน', 'บัตรทั่วไป'], 'premium' => ['fa-gem', 'พรีเมียม', 'สิทธิพิเศษเพิ่ม'], 'vip' => ['fa-crown', 'วีไอพี', 'สิทธิสูงสุด']] as $value => $type)
        <label class="cursor-pointer">
            <input type="radio" name="card_type" value="{{ $value }}" class="peer sr-only" @checked($selected === $value)>
            <span class="block text-center rounded-xl border-2 border-tr-border p-4 peer-checked:border-tr-gold peer-checked:bg-tr-raised peer-focus-visible:border-tr-gold-line">
                <i class="fas {{ $type[0] }} text-2xl text-tr-gold-ink" aria-hidden="true"></i>
                <b class="block mt-2">{{ $type[1] }}</b><span class="tr-hint">{{ $type[2] }}</span>
            </span>
        </label>
    @endforeach
</div>
