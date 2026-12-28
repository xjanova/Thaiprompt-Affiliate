{{-- เลือกประเภทงานที่รับ — ตัวแปร: $categories, $pickedCategories --}}
<p class="nvm-desc">เลือกได้ไม่เกิน 10 ประเภท ระบบส่งเฉพาะงานที่ตรงกับที่เลือก</p>
@if($categories->isEmpty())
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ยังไม่มีประเภทงานให้เลือก กรุณาแจ้งทีมงาน</p>
@else
    <div class="nvm-opts nvm-pv-trades nvm-pv-pick nvm-gap-t" role="group" aria-label="ประเภทงานที่รับ">
        @foreach($categories as $category)
            @php $tradeIcon = \App\Support\ProviderPanel::categoryIcon($category); @endphp
            <label class="nvm-opt">
                <input type="checkbox" name="categories[]" value="{{ $category->id }}" @checked(in_array((int) $category->id, $pickedCategories, true))>
                @if($tradeIcon)<img src="{{ $tradeIcon }}" alt="" width="34" height="34" loading="lazy">@endif
                <b>{{ $category->name }}</b>
            </label>
        @endforeach
    </div>
@endif
@error('categories')<span class="nvm-err">{{ $message }}</span>@enderror
