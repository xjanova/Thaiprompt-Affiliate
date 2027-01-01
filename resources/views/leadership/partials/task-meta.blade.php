{{-- ป้ายของงาน: $task --}}
@php [$tl, $tt] = \App\Models\LeadershipTask::LABELS[$task->status]; @endphp
<span class="nvm-chip {{ $tt ? 'nvm-chip--'.$tt : '' }}">{{ $tl }}</span>
@if($task->urgent && $task->isOpen())<span class="nvm-chip nvm-chip--bad">ด่วน</span>@endif
@if($task->due_date)<span>กำหนดส่ง {{ \App\Services\ZoneReportService::thaiDate($task->due_date) }}</span>@else<span>ไม่มีกำหนดส่ง</span>@endif
@if($task->isOverdue())<span class="nvm-chip nvm-chip--bad">เลยกำหนด {{ (int) $task->due_date->diffInDays(today()) }} วัน</span>@endif
