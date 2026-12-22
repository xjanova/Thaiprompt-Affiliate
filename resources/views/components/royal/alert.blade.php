{{-- กล่องข้อความ/คำเตือน · tone: gold | success | warning | danger | info --}}
@props(['tone' => 'gold', 'icon' => null, 'title' => null])
@php($trIcon = $icon ?: ['success' => 'fa-circle-check', 'warning' => 'fa-triangle-exclamation', 'danger' => 'fa-circle-xmark'][$tone] ?? 'fa-circle-info')
<div {{ $attributes->merge(['class' => 'tr-alert'.($tone !== 'gold' ? " is-{$tone}" : '')]) }}>
    <i class="fas {{ $trIcon }}" aria-hidden="true"></i>
    <div>@if($title)<strong class="block">{{ $title }}</strong>@endif{{ $slot }}</div>
</div>
