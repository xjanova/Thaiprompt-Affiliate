@extends('layouts.admin-royal')

@section('title', 'ปฏิทินการจอง')

@section('content')
<x-royal.page-header title="ปฏิทินการจอง" icon="fa-calendar-days" sub="ดูและจัดการการจองในมุมมองปฏิทิน" :back="route('admin.hotels.bookings.index')">
    <a href="{{ route('admin.hotels.bookings.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างการจอง</a>
</x-royal.page-header>

<x-royal.stats class="mb-4 md:mb-5" :items="[
    ['label' => 'การจองวันนี้', 'value' => number_format($todayBookings ?? 0), 'icon' => 'fa-calendar-check'],
    ['label' => 'เช็คอินวันนี้', 'value' => number_format($todayCheckIns ?? 0), 'icon' => 'fa-door-open', 'tone' => 'success'],
    ['label' => 'เช็คเอาท์วันนี้', 'value' => number_format($todayCheckOuts ?? 0), 'icon' => 'fa-door-closed', 'tone' => 'info'],
    ['label' => 'อัตราการเข้าพัก', 'value' => ($occupancyRate ?? 0).'%', 'icon' => 'fa-percent', 'tone' => 'warning'],
]" />

<x-royal.card class="mb-5">
    <div class="flex flex-wrap gap-2 mb-4" aria-label="สีสถานะการจอง">
        @foreach(['pending' => 'warning', 'confirmed' => 'success', 'checked_in' => 'info', 'checked_out' => 'info', 'cancelled' => 'danger', 'completed' => 'success'] as $st => $tone)
            @include('admin.hotels.bookings._status', ['booking' => (object) ['status' => $st]])
        @endforeach
    </div>
    <div id="calendar"></div>
</x-royal.card>
@endsection

@push('styles')
<style>
/* FullCalendar ใช้สีจากโทเคนของธีม (สว่าง/มืดตามอัตโนมัติ) */
#calendar {
    --fc-border-color: var(--tr-border);
    --fc-page-bg-color: var(--tr-surface);
    --fc-neutral-bg-color: var(--tr-sunken);
    --fc-today-bg-color: var(--tr-raised);
    --fc-button-bg-color: var(--tr-primary);
    --fc-button-border-color: var(--tr-primary);
    --fc-button-text-color: var(--tr-on-primary);
    --fc-button-hover-bg-color: var(--tr-primary);
    --fc-button-hover-border-color: var(--tr-gold-line);
    --fc-button-active-bg-color: var(--tr-primary);
    --fc-button-active-border-color: var(--tr-gold-line);
}
#calendar .fc-event { cursor: pointer; }
#calendar .fc-event-title, #calendar .fc-event-time { color: var(--tr-surface); }
#calendar .fc-toolbar-title { font-size: 1.25rem; font-weight: 700; }
@media (max-width: 640px) { #calendar .fc-toolbar { flex-direction: column; gap: .5rem; } }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('calendar');
    if (!window.FullCalendar || !el) return;

    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue(name).trim();
    const statusColors = {
        pending: token('--tr-warning'),
        confirmed: token('--tr-success'),
        checked_in: token('--tr-info'),
        checked_out: token('--tr-chart'),
        cancelled: token('--tr-danger'),
        completed: token('--tr-success')
    };
    const showUrl = @js(url('admin/hotels/bookings'));
    const events = @js($bookings).map((b) => ({
        id: b.id,
        title: `${b.guest_name} - ${b.hotel_name}`,
        start: b.check_in_date,
        end: b.check_out_date,
        url: `${showUrl}/${b.id}`,
        backgroundColor: statusColors[b.status] || token('--tr-muted'),
        borderColor: statusColors[b.status] || token('--tr-muted'),
        textColor: token('--tr-surface'),
        extendedProps: b
    }));

    new FullCalendar.Calendar(el, {
        initialView: window.innerWidth < 768 ? 'listMonth' : 'dayGridMonth',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listMonth' },
        buttonText: { today: 'วันนี้', month: 'เดือน', week: 'สัปดาห์', day: 'วัน', list: 'รายการ' },
        locale: 'th',
        firstDay: 1,
        height: 'auto',
        events,
        dayMaxEvents: 3,
        moreLinkText: (num) => `+${num} เพิ่มเติม`,
        eventDidMount: (info) => {
            const p = info.event.extendedProps;
            info.el.title = `${p.booking_number}\n${p.hotel_name}\n${p.room_type_name}\n${p.guest_name}`;
        }
    }).render();
});
</script>
@endpush
