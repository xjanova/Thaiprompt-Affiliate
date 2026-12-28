{{-- พื้นที่และระยะทาง — ตัวแปร: $provider (null ได้), $areas, $pickedAreas --}}
@php
    $allAreas = old() ? (bool) old('service_all_areas') : (bool) ($provider?->service_all_areas ?? $areas->isEmpty());
    $km = (int) round((float) old('max_distance_km', $provider?->max_distance_km ?: 20));
@endphp
<div class="nvm-form" x-data="{ all: @js($allAreas), km: @js($km) }">
    <div class="nvm-opts nvm-opts--2" role="radiogroup" aria-label="วิธีเลือกพื้นที่">
        <label class="nvm-opt"><input type="radio" name="service_all_areas" value="1" x-on:change="all = true" @checked($allAreas)><span><b>รับทุกที่ใกล้ตัว</b><small>วัดจากตำแหน่งตอนกดเปิดรับงาน</small></span></label>
        <label class="nvm-opt"><input type="radio" name="service_all_areas" value="" x-on:change="all = false" @checked(! $allAreas)><span><b>เลือกพื้นที่เอง</b><small>รับเฉพาะงานในพื้นที่ที่ติ๊กไว้</small></span></label>
    </div>
    <div class="nvm-field" x-show="! all" @if($allAreas) x-cloak @endif>
        @if($areas->isEmpty())
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ยังไม่มีพื้นที่ให้เลือก ใช้ "รับทุกที่ใกล้ตัว" ไปก่อน</p>
        @else
            <div class="nvm-opts nvm-pv-trades nvm-pv-pick" role="group" aria-label="พื้นที่รับงาน">
                @foreach($areas as $area)
                    @php $sub = trim(implode(' ', array_filter([$area->district, $area->province]))); @endphp
                    <label class="nvm-opt">
                        <input type="checkbox" name="service_areas[]" value="{{ $area->id }}" :disabled="all" @checked(in_array((int) $area->id, $pickedAreas, true))>
                        <span><b>{{ $area->name }}</b>@if($sub !== '' && $sub !== $area->name)<small>{{ $sub }}</small>@endif</span>
                    </label>
                @endforeach
            </div>
        @endif
    </div>
    @error('service_areas')<span class="nvm-err">{{ $message }}</span>@enderror
    <div class="nvm-field">
        <label class="nvm-label" for="max_distance_km">ไกลที่สุดที่ไปได้</label>
        <div class="nvm-rd-range-row"><span>1 กม.</span><span class="nvm-chip nvm-chip--gold nvm-num" x-text="'ไม่เกิน ' + km + ' กม.'">ไม่เกิน {{ $km }} กม.</span><span>100 กม.</span></div>
        <input id="max_distance_km" class="nvm-rd-range" type="range" name="max_distance_km" min="1" max="100" step="1" value="{{ $km }}" x-model.number="km">
        <span class="nvm-help">ใช้กับแบบรับทุกที่ใกล้ตัว ส่วนแบบเลือกพื้นที่เอง ระบบดูจากพื้นที่ที่ติ๊ก</span>
        @error('max_distance_km')<span class="nvm-err">{{ $message }}</span>@enderror
    </div>
</div>
