{{--
    🏅 กรอบรูปโปรไฟล์เกียรติยศ (วงแหวนสี หมุน/เรือง/เต้น) — ห่อรูปที่มีอยู่แล้ว ไม่มีกรอบ = แสดง slot ตามเดิม

    ใช้:
      <x-gifts.avatar-frame :user-id="$store->user_id">
          <img src="..." class="h-12 w-12 rounded-full object-cover" alt="">
      </x-gifts.avatar-frame>

    props: userId | cosmetics (เหมือน decorated-name)
--}}
@props([
    'userId' => null,
    'cosmetics' => null,
])

@php
    $cos = $cosmetics ?? ($userId ? app(\App\Services\Gifts\CosmeticService::class)->forUser((int) $userId) : null);
    $frame = is_array($cos) ? ($cos['frame'] ?? null) : null;
    $effect = preg_match('/^[a-z]{2,10}$/', (string) ($frame['effect'] ?? '')) ? $frame['effect'] : 'none';
@endphp

@if($frame)
    <x-gifts.cosmetic-assets />
    <span {{ $attributes->merge(['class' => 'tp-cos-frame']) }}
          title="{{ ($frame['name_th'] ?? 'กรอบเกียรติยศ').' · ได้รับจาก '.($frame['given_by'] ?? 'ผู้ใช้') }}">
        <span class="tp-cos-frame-ring tp-cos-fx-{{ $effect }}"
              style="background-image: {{ \App\Services\Gifts\CosmeticStyles::ring($frame['colors'] ?? []) }}; --tp-cos-c1: {{ \App\Services\Gifts\CosmeticStyles::parseColors($frame['colors'] ?? [])[0] ?? '#D4A017' }};"
              aria-hidden="true"></span>
        <span class="tp-cos-frame-inner">{{ $slot }}</span>
    </span>
@else
    {{ $slot }}
@endif
