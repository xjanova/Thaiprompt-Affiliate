@extends('layouts.admin-royal')

@section('title', 'ส่งการแจ้งเตือนใหม่')

@section('content')
<x-royal.page-header title="ส่งการแจ้งเตือนใหม่" icon="fa-paper-plane" sub="ส่งการแจ้งเตือนให้กับสมาชิกรายบุคคลหรือทั้งหมด" :back="route('admin.notifications.index')" />

@php
    // ค่าเริ่มต้นจากเทมเพลตที่เลือกมา (?template=ID) — ค่าที่พิมพ์ไว้ก่อน validate ไม่ผ่านชนะเสมอ
    $val = fn ($key, $default = null) => old($key, $prefill?->{$key} ?? $default);
    $on = fn ($key) => $errors->any() || old('_token') ? old($key) : $prefill?->{$key};
    $recipient = old('recipient_type', 'all');
    $selectedUsers = array_map('intval', (array) old('user_ids', []));
    $types = ['system' => 'ระบบ', 'announcement' => 'ประกาศ', 'alert' => 'แจ้งเตือน', 'wallet' => 'กระเป๋าเงิน', 'commission' => 'คอมมิชชั่น'];
    // เทมเพลตมีประเภทที่ฟอร์มหลักไม่มี (ถอน/ฝากเงิน) — เติมตัวเลือกให้ ไม่ให้ค่าถูกเปลี่ยนเงียบ ๆ
    if ($prefill && ! isset($types[$prefill->type])) {
        $types[$prefill->type] = $prefill->type_label;
    }
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.card title="เทมเพลตสำเร็จรูป" icon="fa-wand-magic-sparkles" hint="เลือกเทมเพลตเพื่อกรอกข้อมูลอัตโนมัติ">
        <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-6 gap-3">
            @foreach([
                ['system_update', 'fa-gear', 'อัปเดตระบบ', 'แจ้งเตือนการอัปเดตระบบ'],
                ['promotion', 'fa-gift', 'โปรโมชั่น', 'ประกาศโปรโมชั่นพิเศษ'],
                ['maintenance', 'fa-screwdriver-wrench', 'ปรับปรุงระบบ', 'แจ้งปิดปรับปรุงระบบ'],
                ['welcome', 'fa-hand', 'ต้อนรับสมาชิกใหม่', 'ข้อความต้อนรับ'],
                ['payment_success', 'fa-circle-check', 'การเงินสำเร็จ', 'แจ้งเตือนธุรกรรมสำเร็จ'],
                ['important_alert', 'fa-triangle-exclamation', 'แจ้งเตือนสำคัญ', 'ข้อความสำคัญเร่งด่วน'],
            ] as [$key, $icon, $name, $desc])
                <button type="button" onclick="useTemplate('{{ $key }}')" class="tr-card p-4 text-left hover:bg-tr-sunken">
                    <i class="fas {{ $icon }} text-tr-gold-ink text-xl" aria-hidden="true"></i>
                    <span class="block mt-2 font-semibold text-tr-ink">{{ $name }}</span>
                    <span class="block text-sm text-tr-muted">{{ $desc }}</span>
                </button>
            @endforeach
        </div>
    </x-royal.card>

    <form action="{{ route('admin.notifications.store') }}" method="POST" id="notificationForm" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
        @csrf

        <x-royal.card title="ข้อความ" icon="fa-message" class="xl:col-span-2">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label">ประเภท <span class="req">*</span></label>
                    <select name="type" required class="tr-select w-full" onchange="updateIcon()">
                        @foreach($types as $value => $label)
                            <option value="{{ $value }}" @selected($val('type', 'announcement') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label">ระดับความสำคัญ <span class="req">*</span></label>
                    <select name="priority" required class="tr-select w-full">
                        @foreach(['low' => 'ต่ำ', 'normal' => 'ปกติ', 'high' => 'สูง', 'urgent' => 'เร่งด่วน'] as $value => $label)
                            <option value="{{ $value }}" @selected($val('priority', 'normal') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label">หัวข้อ <span class="req">*</span></label>
                    <input type="text" name="title" value="{{ $val('title') }}" required class="tr-input w-full" placeholder="เช่น ประกาศสำคัญ">
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label">ข้อความ <span class="req">*</span></label>
                    <textarea name="message" rows="6" required class="tr-textarea w-full" placeholder="รายละเอียดการแจ้งเตือน">{{ $val('message') }}</textarea>
                </div>
                <div>
                    <label class="tr-label">URL ปุ่มดำเนินการ</label>
                    <input type="text" name="action_url" value="{{ $val('action_url') }}" class="tr-input w-full" placeholder="https://example.com">
                    <p class="tr-hint mt-1">URL ที่จะเปิดเมื่อคลิกปุ่ม (ถ้ามี)</p>
                </div>
                <div>
                    <label class="tr-label">ข้อความปุ่ม</label>
                    <input type="text" name="action_text" value="{{ $val('action_text') }}" class="tr-input w-full" placeholder="เช่น ดูเพิ่มเติม">
                </div>
                <div>
                    <label class="tr-label">ไอคอน</label>
                    <input type="text" name="icon" id="iconInput" value="{{ $val('icon') }}" class="tr-input w-full">
                    <p class="tr-hint mt-1">ใส่อีโมจิ 1 ตัว (เว้นว่างได้)</p>
                </div>
                <div>
                    <label class="tr-label">สี</label>
                    <select name="color" class="tr-select w-full">
                        @foreach(['gray' => 'เทา', 'blue' => 'น้ำเงิน', 'green' => 'เขียว', 'yellow' => 'เหลือง', 'orange' => 'ส้ม', 'red' => 'แดง', 'purple' => 'ม่วง'] as $value => $label)
                            <option value="{{ $value }}" @selected(($val('color') ?: 'blue') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5 min-w-0">
            <x-royal.card title="ผู้รับและการส่ง" icon="fa-users">
                <div class="space-y-4">
                    <fieldset class="space-y-2">
                        <legend class="tr-label">ผู้รับ <span class="req">*</span></legend>
                        @foreach(['all' => 'สมาชิกทั้งหมด (ประกาศ)', 'single' => 'สมาชิกรายบุคคล', 'multiple' => 'หลายคน'] as $value => $label)
                            <label class="flex items-center gap-2">
                                <input type="radio" name="recipient_type" value="{{ $value }}" class="tr-check" @checked($recipient === $value) onchange="toggleUserSelect()">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </fieldset>

                    <div id="userSelectDiv" style="display: none;">
                        <label class="tr-label" for="userSelect">เลือกสมาชิก <span class="req">*</span></label>
                        <select name="user_ids[]" id="userSelect" multiple size="10" class="tr-select w-full" style="height:auto;">
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected(in_array($user->id, $selectedUsers, true))>{{ $user->name }} ({{ $user->email }})</option>
                            @endforeach
                        </select>
                        <p class="tr-hint mt-1">กด Ctrl/Cmd + คลิก เพื่อเลือกหลายคน</p>
                    </div>

                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="is_important" value="1" id="is_important" class="tr-check" @checked($on('is_important'))>
                        <span>ทำเครื่องหมายเป็นสำคัญ</span>
                    </label>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="show_immediately" value="1" id="show_immediately" class="tr-check" @checked($on('show_immediately'))>
                        <span><strong>แสดงป๊อบอัพทันที</strong> (ถ้าสมาชิกอยู่ในระบบจะเห็นทันที)</span>
                    </label>

                    <div>
                        <label class="tr-label" for="scheduled_at">กำหนดเวลาส่ง (ถ้าต้องการ)</label>
                        <input type="datetime-local" name="scheduled_at" id="scheduled_at" value="{{ old('scheduled_at') }}" class="tr-input w-full">
                        <p class="tr-hint mt-1">ถ้าไม่ระบุจะส่งทันที / ถ้าระบุเวลาในอนาคตจะเก็บไว้ส่งตามเวลาที่กำหนด</p>
                    </div>
                </div>
            </x-royal.card>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งการแจ้งเตือน</button>
                <a href="{{ route('admin.notifications.index') }}" class="tr-btn">ยกเลิก</a>
            </div>
        </div>
    </form>
</div>

<script>
function toggleUserSelect() {
    const recipientType = document.querySelector('input[name="recipient_type"]:checked').value;
    const userSelectDiv = document.getElementById('userSelectDiv');
    const userSelect = document.getElementById('userSelect');

    if (recipientType === 'all') {
        userSelectDiv.style.display = 'none';
        userSelect.removeAttribute('required');
    } else {
        userSelectDiv.style.display = 'block';
        userSelect.setAttribute('required', 'required');
    }

    // Set multiple attribute based on selection
    if (recipientType === 'single') {
        userSelect.removeAttribute('multiple');
        userSelect.size = 10;
    } else if (recipientType === 'multiple') {
        userSelect.setAttribute('multiple', 'multiple');
        userSelect.size = 10;
    }
}

function updateIcon() {
    const type = document.querySelector('select[name="type"]').value;
    const iconInput = document.getElementById('iconInput');

    const icons = {
        'system': '⚙️',
        'announcement': '📢',
        'alert': '⚠️',
        'wallet': '👛',
        'commission': '💰'
    };

    if (icons[type] && !iconInput.value) {
        iconInput.value = icons[type];
    }
}

function useTemplate(templateName) {
    const templates = {
        'system_update': {
            type: 'system',
            title: '🎉 อัปเดตระบบใหม่',
            message: 'เราได้อัปเดตระบบเพื่อให้คุณได้รับประสบการณ์ที่ดีขึ้น ตรวจสอบฟีเจอร์ใหม่ได้เลยตอนนี้!',
            priority: 'normal',
            icon: '⚙️',
            color: 'blue',
            is_important: false,
            show_immediately: true
        },
        'promotion': {
            type: 'announcement',
            title: '🎁 โปรโมชั่นพิเศษ!',
            message: 'รับส่วนลดพิเศษสูงสุด 50%! โปรโมชั่นจำกัดเวลา อย่าพลาดโอกาสดีๆ แบบนี้',
            action_text: 'ดูโปรโมชั่น',
            priority: 'high',
            icon: '🎉',
            color: 'green',
            is_important: true,
            show_immediately: true
        },
        'maintenance': {
            type: 'alert',
            title: '🔧 ปิดปรับปรุงระบบชั่วคราว',
            message: 'ระบบจะปิดปรับปรุงในวันที่ XX/XX/XXXX เวลา XX:XX - XX:XX น. เพื่อพัฒนาประสิทธิภาพให้ดียิ่งขึ้น ขออภัยในความไม่สะดวก',
            priority: 'urgent',
            icon: '🔧',
            color: 'orange',
            is_important: true,
            show_immediately: true
        },
        'welcome': {
            type: 'system',
            title: '👋 ยินดีต้อนรับสู่ระบบ!',
            message: 'ขอบคุณที่เข้าร่วมกับเรา! เรายินดีที่จะช่วยเหลือคุณในทุกขั้นตอน หากมีคำถามสามารถติดต่อเราได้ทันที',
            action_text: 'เริ่มต้นใช้งาน',
            priority: 'normal',
            icon: '👋',
            color: 'purple',
            is_important: false,
            show_immediately: true
        },
        'payment_success': {
            type: 'wallet',
            title: '💰 ธุรกรรมสำเร็จ',
            message: 'ธุรกรรมของคุณได้รับการดำเนินการเรียบร้อยแล้ว สามารถตรวจสอบรายละเอียดได้ในกระเป๋าเงินของคุณ',
            action_url: '/user/wallet/transactions',
            action_text: 'ดูธุรกรรม',
            priority: 'high',
            icon: '💰',
            color: 'green',
            is_important: true,
            show_immediately: false
        },
        'important_alert': {
            type: 'alert',
            title: '⚠️ แจ้งเตือนสำคัญ',
            message: 'กรุณาอ่านข้อความนี้โดยด่วน! มีเรื่องสำคัญที่ต้องการแจ้งให้คุณทราบ',
            priority: 'urgent',
            icon: '⚠️',
            color: 'red',
            is_important: true,
            show_immediately: true
        }
    };

    const template = templates[templateName];
    if (!template) return;

    // Fill form fields
    document.querySelector('select[name="type"]').value = template.type;
    document.querySelector('input[name="title"]').value = template.title;
    document.querySelector('textarea[name="message"]').value = template.message;
    document.querySelector('select[name="priority"]').value = template.priority;
    document.getElementById('iconInput').value = template.icon;
    document.querySelector('select[name="color"]').value = template.color;
    document.getElementById('is_important').checked = template.is_important;
    document.getElementById('show_immediately').checked = template.show_immediately;

    if (template.action_url) {
        document.querySelector('input[name="action_url"]').value = template.action_url;
    }
    if (template.action_text) {
        document.querySelector('input[name="action_text"]').value = template.action_text;
    }

    // Scroll to form
    document.getElementById('notificationForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    toggleUserSelect();
    updateIcon();
});
</script>
@endsection
