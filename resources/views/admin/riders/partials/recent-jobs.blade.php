{{-- งานล่าสุด 10 งานของไรเดอร์ (ใช้ในหน้า riders.show) --}}
    {{-- ===== งานล่าสุด ===== --}}
    <div class="tr-card p-0 overflow-hidden">
        <div class="flex justify-between items-center gap-2.5 py-3.5 px-4">
            <div class="text-base font-semibold"><i class="fas fa-clock-rotate-left"></i> งานล่าสุด 10 งาน</div>
            <a href="{{ route('admin.rider-jobs.index', ['rider_id' => $rider->id]) }}" class="tr-link text-sm">ดูทั้งหมด</a>
        </div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>งาน</th>
                        <th>เส้นทาง</th>
                        <th class="num">รายได้ไรเดอร์</th>
                        <th>สถานะ</th>
                        <th>เวลา</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentJobs as $job)
                        <tr>
                            <td data-label="งาน"><a href="{{ route('admin.rider-jobs.show', $job) }}" class="tr-link tr-num">#{{ $job->job_number }}</a><div class="text-xs text-tr-muted">{{ $job->job_type_text }}</div></td>
                            <td data-label="เส้นทาง" class="max-w-[280px]">
                                <div class="overflow-hidden text-ellipsis whitespace-nowrap"><i class="fas fa-store text-tr-muted w-3.5"></i> {{ $job->pickup_address ?: '-' }}</div>
                                <div class="overflow-hidden text-ellipsis whitespace-nowrap text-tr-muted"><i class="fas fa-flag-checkered w-3.5"></i> {{ $job->delivery_address ?: '-' }}</div>
                            </td>
                            <td data-label="รายได้ไรเดอร์" class="num">฿{{ number_format((float) $job->rider_earnings, 2) }}</td>
                            <td data-label="สถานะ">@include('admin.riders.partials.status', ['statusKind' => 'job', 'statusValue' => $job->status, 'statusLabel' => null])</td>
                            <td data-label="เวลา" class="whitespace-nowrap">{{ $job->created_at?->thaidate('j M H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ยังไม่มีประวัติงาน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
