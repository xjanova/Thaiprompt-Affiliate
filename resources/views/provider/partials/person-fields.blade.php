{{-- ชื่อ เบอร์ แนะนำตัว รูปโปรไฟล์ — ตัวแปร: $provider (null = ยังไม่สมัคร), $photoUrl, $fallback (User) --}}
<script src="{{ asset('assets/js/avatar-crop.js') }}" defer></script>
@php $fallback = $fallback ?? auth()->user(); @endphp
<div class="nvm-form">
    <div class="nvm-pv-photo" x-data="{ src: @js($photoUrl), avatarError: '' }" data-tour="provider.person.photo">
        <span class="nvm-rd-avatar nvm-rd-avatar--ph" x-show="! src"><svg class="nvm-ico"><use href="#nvm-i-user"/></svg></span>
        <img class="nvm-rd-avatar" x-show="src" x-cloak :src="src" alt="รูปโปรไฟล์" width="64" height="64">
        <div class="nvm-field">
            <label class="nvm-label" for="profile_photo">รูปโปรไฟล์ที่ลูกค้าเห็น</label>
            <input id="profile_photo" type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" x-on:change="avatarError = ''; try { const file = await window.cropAvatarInput($event.target); src = file ? URL.createObjectURL(file) : @js($photoUrl); } catch { avatarError = 'เปิดรูปนี้ไม่ได้ กรุณาเลือกรูปใหม่'; }">
            <span class="nvm-help">รูปหน้าชัด ๆ ไม่เกิน 3MB</span>
            <span class="nvm-err" x-show="avatarError" x-text="avatarError"></span>
            @error('profile_photo')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="nvm-rd-grid">
        <div class="nvm-field" data-tour="provider.person.name">
            <label class="nvm-label" for="display_name">ชื่อที่ลูกค้าเห็น <em>*</em></label>
            <input id="display_name" class="nvm-input {{ $errors->has('display_name') ? 'is-bad' : '' }}" type="text" name="display_name" required maxlength="120" value="{{ old('display_name', $provider?->display_name ?: $provider?->name ?: $fallback->name) }}">
            @error('display_name')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field" data-tour="provider.person.phone">
            <label class="nvm-label" for="phone">เบอร์โทรศัพท์ <em>*</em></label>
            <input id="phone" class="nvm-input nvm-num {{ $errors->has('phone') ? 'is-bad' : '' }}" type="tel" inputmode="tel" autocomplete="tel" name="phone" required maxlength="15" value="{{ old('phone', $provider?->phone ?: $fallback->phone) }}" placeholder="0812345678">
            @error('phone')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
    </div>
    @php
        $pvGender = old('gender', $provider?->gender ?: ($provider ? null : $fallback->gender));
    @endphp
    <fieldset class="nvm-field" data-tour="provider.person.gender">
        <legend class="nvm-label">เพศ</legend>
        <div class="nvm-pv-chips">
            @foreach(\App\Services\ServiceTrades\ProviderSkills::GENDERS as $genderKey => $genderLabel)
                <label class="nvm-pv-chip"><input type="radio" name="gender" value="{{ $genderKey }}" @checked($pvGender === $genderKey)><span>{{ $genderLabel }}</span></label>
            @endforeach
            <label class="nvm-pv-chip"><input type="radio" name="gender" value="" @checked(! in_array($pvGender, ['female', 'male'], true))><span>ไม่ระบุ</span></label>
        </div>
        <span class="nvm-help">ใช้เมื่อลูกค้าขอผู้ให้บริการหญิงหรือชาย เช่น งานนวด ดูแลผู้ป่วย พี่เลี้ยงเด็ก</span>
        @error('gender')<span class="nvm-err">{{ $message }}</span>@enderror
    </fieldset>
    <div class="nvm-field" data-tour="provider.person.about">
        <label class="nvm-label" for="description">แนะนำตัวและประสบการณ์</label>
        <textarea id="description" class="nvm-input" name="description" rows="3" maxlength="1000" placeholder="เช่น ช่างแอร์ 8 ปี ล้าง ซ่อม ย้าย มีเครื่องมือครบ">{{ old('description', $provider?->description) }}</textarea>
        @error('description')<span class="nvm-err">{{ $message }}</span>@enderror
    </div>
</div>
