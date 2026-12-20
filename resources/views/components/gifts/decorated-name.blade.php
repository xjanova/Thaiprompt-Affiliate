{{--
    🏅 ชื่อพร้อมของแต่งเกียรติยศ (สีชื่อ + ป้ายวิบวับข้างชื่อ) — ฝั่ง Blade

    ใช้:
      <x-gifts.decorated-name :name="$user->name" :user-id="$user->id" />          (หาของที่สวมเองจากแคช)
      <x-gifts.decorated-name :name="$row['name']" :cosmetics="$row['cosmetics']" />  (ส่งข้อมูลจาก payload มาเลย)

    props:
      name       ชื่อที่แสดง (escape เสมอ)
      userId     ไม่บังคับ — ไม่ส่ง cosmetics มาจะดึงจาก CosmeticService (แคชต่อคน)
      cosmetics  ไม่บังคับ — {name_color, badges[], frame} หรือ null
      badges     แสดงป้ายไหม (ค่าเริ่มต้น true)
    แอตทริบิวต์อื่น (class ฯลฯ) ใส่ที่ตัวชื่อ
--}}
@props([
    'name' => '',
    'userId' => null,
    'cosmetics' => null,
    'badges' => true,
])

@php
    $cos = $cosmetics ?? ($userId ? app(\App\Services\Gifts\CosmeticService::class)->forUser((int) $userId) : null);
    $nameColor = is_array($cos) ? ($cos['name_color'] ?? null) : null;
    $badgeList = $badges && is_array($cos) ? (array) ($cos['badges'] ?? []) : [];
    $nameStyle = $nameColor
        ? 'background-image: '.\App\Services\Gifts\CosmeticStyles::gradient($nameColor['colors'] ?? []).'; --tp-cos-c1: '.(\App\Services\Gifts\CosmeticStyles::parseColors($nameColor['colors'] ?? [])[0] ?? '#D4A017').';'
        : null;
    $fx = fn ($v) => preg_match('/^[a-z]{2,10}$/', (string) $v) ? (string) $v : 'none';
@endphp

@if($nameColor || $badgeList)
    <x-gifts.cosmetic-assets />
@endif

<span class="inline-flex min-w-0 max-w-full items-center gap-1 align-middle">
    @if($nameColor)
        <span {{ $attributes->merge(['class' => 'truncate tp-cos-name tp-cos-fx-'.$fx($nameColor['effect'] ?? 'none')]) }}
              style="{{ $nameStyle }}"
              title="{{ ($nameColor['name_th'] ?? 'สีชื่อ').' · ได้รับจาก '.($nameColor['given_by'] ?? 'ผู้ใช้') }}">{{ $name }}</span>
    @else
        <span {{ $attributes->merge(['class' => 'truncate']) }}>{{ $name }}</span>
    @endif
    @foreach($badgeList as $badge)
        <span class="tp-cos-badge tp-cos-fx-{{ $fx($badge['effect'] ?? 'shimmer') }}"
              style="background-image: {{ \App\Services\Gifts\CosmeticStyles::gradient($badge['colors'] ?? [], '135deg') }}; --tp-cos-c1: {{ \App\Services\Gifts\CosmeticStyles::parseColors($badge['colors'] ?? [])[0] ?? '#D4A017' }};"
              title="{{ ($badge['name_th'] ?? 'ป้ายเกียรติยศ').' · ได้รับจาก '.($badge['given_by'] ?? 'ผู้ใช้') }}"
              role="img" aria-label="{{ ($badge['name_th'] ?? 'ป้ายเกียรติยศ').' ได้รับจาก '.($badge['given_by'] ?? 'ผู้ใช้') }}">{{ $badge['emoji'] ?? '✨' }}</span>
    @endforeach
</span>
