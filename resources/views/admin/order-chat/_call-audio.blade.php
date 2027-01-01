{{-- เครื่องเล่นเสียงของสายหนึ่งสาย (call ต้องโหลด recordings มาแล้ว) — ฝั่งละไฟล์ แต่ละไฟล์มีเสียงทั้งสองคน --}}
@foreach($call->recordings as $rec)
    <div class="mt-2">
        <p class="text-xs text-tr-muted">อัดจากเครื่องของ{{ $rec->user_id === $call->caller_user_id ? 'ผู้โทร' : 'ผู้รับ' }}</p>
        @if($rec->playable())
            <audio controls preload="none" src="{{ route('admin.order-chat.recordings.audio', $rec->id) }}" class="mt-1 w-full max-w-sm"></audio>
        @else
            <p class="text-sm italic text-tr-muted">{{ [
                'deleted' => 'ลบแล้วตามกำหนดเก็บ',
                'failed' => 'ไม่มีไฟล์เสียง',
            ][$rec->status] ?? 'กำลังเก็บไฟล์ รอสักครู่แล้วรีเฟรชหน้านี้' }}</p>
        @endif
    </div>
@endforeach
