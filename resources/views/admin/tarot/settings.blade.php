@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบทาโร่ต์')

@section('content')
<x-royal.page-header title="ตั้งค่าระบบทาโร่ต์" icon="fa-gear" sub="เปิดปิดระบบและค่าการทำนายของไพ่ทาโรต์" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<form action="{{ route('admin.tarot.settings.update') }}" method="POST">
    @csrf
    @method('PUT')

    <section class="tr-card">
        <x-royal.section title="การเปิดใช้งาน" icon="fa-toggle-on" hint="สวิตช์หลักของระบบไพ่ทาโรต์">
            <div>
            @foreach([
                'enable_tarot_system' => ['fa-hand-sparkles', 'เปิดใช้งานระบบทาโร่ต์'],
                'allow_guest_readings' => ['fa-user', 'อนุญาตให้ผู้เยี่ยมชมทำนาย'],
                'show_reversed_cards' => ['fa-rotate', 'แสดงไพ่กลับหัว'],
                'enable_ai_interpretation' => ['fa-robot', 'ใช้ AI ในการแปลความหมาย'],
            ] as $key => [$icon, $label])
                <label class="flex items-center justify-between gap-3 py-3 border-b border-tr-line last:border-0 cursor-pointer">
                    <span class="flex items-center gap-2 text-tr-ink"><i class="fas {{ $icon }} fa-fw text-tr-gold-ink" aria-hidden="true"></i>{{ $label }}</span>
                    <input type="checkbox" name="{{ $key }}" value="1" class="tr-switch" @checked($settings[$key] ?? false)>
                </label>
            @endforeach
            </div>
        </x-royal.section>

        <x-royal.section title="การตั้งค่าทั่วไป" icon="fa-sliders">
            <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="save_readings_days"><i class="fas fa-calendar fa-fw text-tr-gold-ink" aria-hidden="true"></i> จำนวนวันที่เก็บบันทึก</label>
                <input type="number" min="1" id="save_readings_days" name="save_readings_days" value="{{ old('save_readings_days', $settings['save_readings_days'] ?? 90) }}" class="tr-input w-full">
            </div>
            <div>
                <label class="tr-label" for="animation_speed"><i class="fas fa-gauge-high fa-fw text-tr-gold-ink" aria-hidden="true"></i> ความเร็วอนิเมชัน</label>
                <select id="animation_speed" name="animation_speed" class="tr-select w-full">
                    @foreach(['slow' => 'ช้า', 'medium' => 'ปานกลาง', 'fast' => 'เร็ว'] as $v => $label)
                        <option value="{{ $v }}" @selected(old('animation_speed', $settings['animation_speed'] ?? 'medium') == $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            </div>
        </x-royal.section>
    </section>

    <x-royal.savebar />
</form>
</div>
@endsection
