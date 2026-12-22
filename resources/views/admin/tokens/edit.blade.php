@extends('layouts.admin-royal')

@section('title', 'แก้ไข '.$token->name)

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'แก้ไข '.$token->name" icon="fa-pen" sub="แก้ข้อมูลที่แสดงในระบบเท่านั้น ไม่กระทบสัญญาบนเชน" :back="route('admin.tokens.show', $token->id)" class="!mb-0">
        @include('admin.tokens._status')
    </x-royal.page-header>

    <form method="POST" action="{{ route('admin.tokens.update', $token->id) }}" data-once>
        @csrf @method('PUT')
        <section class="tr-card">
            <x-royal.section title="ข้อมูลเหรียญ" icon="fa-coins" hint="ชื่อและสัญลักษณ์ที่ผู้ใช้เห็น">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach([['name', 'ชื่อเหรียญ', 'text', 100, true], ['symbol', 'สัญลักษณ์', 'text', 20, true], ['website', 'เว็บไซต์', 'url', 255, false], ['whitepaper_url', 'ลิงก์ Whitepaper', 'url', 255, false]] as [$field, $label, $type, $max, $required])
                        <div>
                            <label class="tr-label" for="{{ $field }}">{{ $label }}@if($required) <span class="req">*</span>@endif</label>
                            <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $token->$field) }}" maxlength="{{ $max }}" class="tr-input" @required($required) @if($type === 'url') placeholder="https://" @endif>
                            @error($field)<p class="tr-error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div>
                    <label class="tr-label" for="description">คำอธิบาย</label>
                    <textarea id="description" name="description" rows="5" class="tr-textarea">{{ old('description', $token->description) }}</textarea>
                    @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </x-royal.section>

            <x-royal.section title="สถานะและการแสดงผล" icon="fa-toggle-on" hint="เปลี่ยนสถานะในระบบ ไม่ได้ส่งคำสั่งไปที่สัญญาบนเชน">
                <div class="max-w-sm">
                    <label class="tr-label" for="status">สถานะ</label>
                    <select id="status" name="status" class="tr-select">
                        @foreach(['draft' => 'ฉบับร่าง', 'deploying' => 'กำลัง Deploy', 'deployed' => 'Deploy แล้ว', 'verified' => 'ตรวจสอบแล้ว', 'active' => 'ใช้งาน', 'paused' => 'พักไว้', 'suspended' => 'ระงับ', 'failed' => 'ไม่สำเร็จ'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $token->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                @foreach([['is_verified', 'ยืนยันการตรวจสอบแล้ว'], ['is_listed', 'แสดงในรายการเหรียญ'], ['is_featured', 'เหรียญแนะนำ']] as [$field, $label])
                    {{-- ส่ง 0 เมื่อปิดสวิตช์ ไม่งั้นค่าเดิมจะค้างเปิดอยู่ --}}
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" class="tr-switch" @checked(old($field, $token->$field))>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </x-royal.section>
        </section>
        <x-royal.savebar label="บันทึก" :cancel="route('admin.tokens.show', $token->id)" />
    </form>
</div>
@endsection
