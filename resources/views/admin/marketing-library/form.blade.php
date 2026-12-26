{{--
    เพิ่ม/แก้ไขรายการในคลังสื่อการตลาด — Admin\MarketingLibraryController::form
    ตัวแปร: $material (ใหม่ = ยังไม่ save) · $categories · $audiences · $maxMb · $maxFiles · $channel
    kind เลือกตอนสร้างครั้งเดียว: file = อัปไฟล์ · clip = วางลิงก์ YouTube (ต้องอยู่ในช่องของเรา)
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@php
    $isEdit = $material->exists;
    $isClip = $material->isClip();
    $noun = $isClip ? 'คลิป' : 'เอกสาร';
    // กลับมาจากบันทึกไม่ผ่าน: กล่องที่เอาติ๊กออกไม่ถูกส่งมา ต้องไม่ย้อนไปใช้ค่าเดิมใน DB
    $picked = (array) ($errors->any() ? old('audiences', []) : ($material->audiences ?? []));
@endphp

@section('title', ($isEdit ? 'แก้ไข' : 'เพิ่ม').$noun)

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header :title="($isEdit ? 'แก้ไข' : 'เพิ่ม').$noun" :icon="$isClip ? 'fa-film' : 'fa-file-lines'" class="!mb-0"
        :sub="$isEdit ? $material->title : 'สมาชิกจะเห็นในเมนูเครื่องมือการตลาด'"
        :back="route('admin.marketing-library.index', ['kind' => $material->kind])" />

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>บันทึกไม่สำเร็จ<ul>@foreach(array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data" class="space-y-4" data-once
          action="{{ $isEdit ? route('admin.marketing-library.update', $material) : route('admin.marketing-library.store') }}">
        @csrf
        @if($isEdit) @method('PUT') @else <input type="hidden" name="kind" value="{{ $material->kind }}"> @endif

        <section class="tr-card">
            @if($isClip)
                <x-royal.section title="คลิป" icon="fa-film" :hint="'ใส่ได้เฉพาะคลิปในช่อง '.$channel['title']">
                    <div>
                        <label class="tr-label" for="ml-youtube">ลิงก์ YouTube *</label>
                        <input id="ml-youtube" type="text" name="youtube" maxlength="300" required class="tr-input" value="{{ old('youtube', $material->youtubeUrl()) }}" placeholder="https://www.youtube.com/watch?v=...">
                        @error('youtube')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <label class="tr-option">
                        <input type="hidden" name="is_short" value="0">
                        <input type="checkbox" class="tr-check" name="is_short" value="1" @checked(old('is_short', $material->is_short))>
                        <span>เป็นคลิปแนวตั้ง (Shorts)</span>
                    </label>
                </x-royal.section>
            @else
                <x-royal.section title="ไฟล์" icon="fa-file-arrow-up" :hint="'PDF, JPG, PNG, WEBP, PPTX ไม่เกิน '.$maxMb.' MB ต่อไฟล์'">
                    @foreach($material->files ?? [] as $file)
                        <div class="flex flex-wrap items-center gap-3 p-3 rounded-lg border border-tr-border">
                            <div class="flex-1 min-w-[180px]">
                                <label class="tr-label" for="ml-l-{{ $file['key'] }}">ชื่อปุ่มโหลด</label>
                                <input id="ml-l-{{ $file['key'] }}" type="text" name="labels[{{ $file['key'] }}]" maxlength="60" class="tr-input" value="{{ old('labels.'.$file['key'], $file['label']) }}">
                                <p class="tr-help">{{ strtoupper(pathinfo($file['path'], PATHINFO_EXTENSION)) }} · {{ \App\Services\MarketingLibraryService::sizeLabel((int) $file['size']) }}</p>
                            </div>
                            <label class="tr-option">
                                <input type="checkbox" class="tr-check" name="remove[]" value="{{ $file['key'] }}" @checked(in_array($file['key'], (array) old('remove', []), true))>
                                <span>ลบไฟล์นี้ตอนบันทึก</span>
                            </label>
                        </div>
                    @endforeach
                    <div>
                        <label class="tr-label" for="ml-uploads">{{ $isEdit ? 'เพิ่มไฟล์' : 'เลือกไฟล์ *' }}</label>
                        <input id="ml-uploads" type="file" name="uploads[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.pptx" class="tr-input" @required(! $isEdit)>
                        <p class="tr-help">เลือกได้หลายไฟล์ รวมไม่เกิน {{ $maxMb }} MB ต่อการบันทึก 1 ครั้ง · ชื่อไฟล์จะเป็นชื่อปุ่มโหลด แก้ทีหลังได้</p>
                        @error('uploads')<p class="tr-error">{{ $message }}</p>@enderror
                        @error('uploads.*')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="ml-cover">รูปปก{{ $material->cover_path ? ' (เลือกใหม่เพื่อเปลี่ยน)' : '' }}</label>
                        <input id="ml-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="tr-input">
                        <p class="tr-help">ไม่ใส่ก็ได้ ถ้าไฟล์เป็นรูป ระบบใช้รูปแรกเป็นปกให้</p>
                        @if($material->cover_path)
                            <label class="tr-option mt-2">
                                <input type="checkbox" class="tr-check" name="remove_cover" value="1" @checked(old('remove_cover'))>
                                <span>เอารูปปกเดิมออก</span>
                            </label>
                        @endif
                        @error('cover')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </x-royal.section>
            @endif

            <x-royal.section title="รายละเอียด" icon="fa-pen">
                <div>
                    <label class="tr-label" for="ml-title">ชื่อ{{ $isClip ? ' (เว้นว่าง = ใช้ชื่อจาก YouTube)' : ' *' }}</label>
                    <input id="ml-title" type="text" name="title" maxlength="150" class="tr-input" value="{{ old('title', $material->title) }}" @required(! $isClip)>
                    @error('title')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                @unless($isClip)
                    <div>
                        <label class="tr-label" for="ml-desc">คำอธิบายสั้น</label>
                        <textarea id="ml-desc" name="description" rows="2" maxlength="500" class="tr-textarea">{{ old('description', $material->description) }}</textarea>
                        @error('description')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                @endunless
                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label class="tr-label" for="ml-cat">หมวด</label>
                        <select id="ml-cat" name="category" class="tr-select">
                            @foreach($categories as $key => $label)<option value="{{ $key }}" @selected(old('category', $material->category) === $key)>{{ $label }}</option>@endforeach
                        </select>
                        @error('category')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="ml-sort">ลำดับ (น้อยอยู่ก่อน)</label>
                        <input id="ml-sort" type="number" name="sort_order" class="tr-input" value="{{ old('sort_order', $material->sort_order ?? 0) }}">
                        @error('sort_order')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="ใครเห็นได้บ้าง" icon="fa-user-lock" hint="ติ๊กได้หลายกลุ่ม · คีย์แมนเห็นของนักธุรกิจด้วย · ผู้บริหารและแอดมินเห็นทุกรายการ · หมวดคีย์แมนและใช้ภายใน ให้คนทั่วไปไม่ได้">
                <div class="grid gap-2.5 sm:grid-cols-2">
                    @foreach($audiences as $key => $audience)
                        <label class="tr-option">
                            <input type="checkbox" class="tr-check" name="audiences[]" value="{{ $key }}" @checked(in_array($key, $picked, true))>
                            <span>{{ $audience['label'] }}</span>
                        </label>
                    @endforeach
                </div>
                @error('audiences')<p class="tr-error">{{ $message }}</p>@enderror
                <label class="tr-option">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="tr-check" name="is_active" value="1" @checked(old('is_active', $material->is_active))>
                    <span>เปิดให้สมาชิกเห็น</span>
                </label>
            </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึก" :cancel="route('admin.marketing-library.index', ['kind' => $material->kind])" />
    </form>
</div>
@endsection
