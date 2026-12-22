@extends('layouts.admin-royal')

@section('title', 'รายละเอียดเทมเพลต')

@section('content')
<x-royal.page-header :title="$template->name" icon="fa-file-lines" :sub="$template->description ?? 'ไม่มีคำอธิบาย'" :back="route('admin.notification-templates.index')">
    <a href="{{ route('admin.notification-templates.edit', $template->id) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    <form action="{{ route('admin.notification-templates.destroy', $template->id) }}" method="POST"
          data-confirm="ต้องการลบเทมเพลตนี้ใช่หรือไม่?" data-confirm-tone="danger">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-trash-can" aria-hidden="true"></i> ลบ</button>
    </form>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <x-royal.card title="ตัวอย่างข้อความ" icon="fa-message" class="xl:col-span-2">
        <div class="flex items-start gap-4">
            @if($template->icon)<div class="text-3xl" aria-hidden="true">{{ $template->icon }}</div>@endif
            <div class="min-w-0 flex-1 space-y-3">
                <h2 class="text-xl font-bold text-tr-ink">{{ $template->title }}</h2>
                <p class="text-tr-ink whitespace-pre-wrap">{{ $template->message }}</p>
                @if($template->action_url)
                    <span class="tr-btn tr-btn-primary" aria-disabled="true">{{ $template->action_text ?? 'ดำเนินการ' }}</span>
                @endif
            </div>
        </div>
    </x-royal.card>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="ข้อมูลเทมเพลต" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>สถานะ</dt><dd><x-royal.status :value="$template->is_active ? 'active' : 'inactive'" /></dd></div>
                <div><dt>ประเภท</dt><dd>{{ $template->type_label }}</dd></div>
                <div><dt>ระดับความสำคัญ</dt><dd>@include('admin.notifications._priority', ['priority' => $template->priority, 'label' => $template->priority_label])</dd></div>
                <div><dt>สำคัญ</dt><dd>{{ $template->is_important ? 'ใช่' : '—' }}</dd></div>
                <div><dt>แสดงทันที</dt><dd>{{ $template->show_immediately ? 'ใช่' : '—' }}</dd></div>
                <div><dt>สี</dt><dd>{{ ['blue' => 'น้ำเงิน', 'green' => 'เขียว', 'red' => 'แดง', 'orange' => 'ส้ม', 'purple' => 'ม่วง', 'gray' => 'เทา', 'yellow' => 'เหลือง'][$template->color] ?? 'ไม่ระบุ' }}</dd></div>
                <div><dt>URL ดำเนินการ</dt><dd class="break-all">{{ $template->action_url ?: '—' }}</dd></div>
                <div><dt>ข้อความปุ่ม</dt><dd>{{ $template->action_text ?: '—' }}</dd></div>
                <div><dt>Slug</dt><dd class="break-all font-mono">{{ $template->slug }}</dd></div>
                <div><dt>จำนวนครั้งที่ใช้</dt><dd class="tr-num">{{ number_format($template->usage_count) }}</dd></div>
                <div><dt>สร้างเมื่อ</dt><dd>{{ $template->created_at->format('d/m/Y H:i') }}</dd></div>
                <div><dt>แก้ไขล่าสุด</dt><dd>{{ $template->updated_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </x-royal.card>

        <div class="flex flex-col gap-2">
            <a href="{{ route('admin.notifications.create') }}?template={{ $template->id }}" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ใช้เทมเพลตนี้ส่งการแจ้งเตือน</a>
            <form action="{{ route('admin.notification-templates.toggle', $template->id) }}" method="POST" data-once>
                @csrf
                <button type="submit" class="tr-btn w-full">{{ $template->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
