{{--
    กล่อง "ตัวเลขจริงของเรา" ในหน้าสมัครสมาชิก (ใช้ร่วมกันทั้งหน้าสมัครปกติและหน้าสมัครด้วย LINE)
    ตัวเลขมาจาก PublicStats ที่เดียว — ห้ามใส่เลขตั้งต้นหรือสุ่มเพิ่มด้วย JS
--}}
@php
    $publicStats = \App\Support\PublicStats::all();
    $rows = [
        ['label' => 'สมาชิกทั้งหมด', 'value' => $publicStats['members'], 'unit' => 'คน', 'icon' => 'fa-users', 'row' => 'bg-green-500/10', 'box' => 'bg-green-500'],
        ['label' => 'สินค้าพร้อมขาย', 'value' => $publicStats['products'], 'unit' => 'รายการ', 'icon' => 'fa-box-open', 'row' => 'bg-blue-500/10', 'box' => 'bg-blue-500'],
        ['label' => 'สมัครวันนี้', 'value' => $publicStats['signups_today'], 'unit' => 'คน', 'icon' => 'fa-user-plus', 'row' => 'bg-purple-500/10', 'box' => 'bg-purple-500'],
    ];
@endphp
<div class="glass-card rounded-2xl p-5" data-signup-stats>
    <h3 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
        <i class="fas fa-chart-line text-green-400"></i>
        ตัวเลขจริงของเรา
    </h3>
    <div class="space-y-3">
        @foreach ($rows as $row)
            <div class="flex items-center gap-3 {{ $row['row'] }} rounded-xl p-3">
                <div class="w-10 h-10 {{ $row['box'] }} rounded-lg flex items-center justify-center flex-shrink-0">
                    <i class="fas {{ $row['icon'] }} text-white"></i>
                </div>
                <div>
                    <p class="text-xs text-slate-400">{{ $row['label'] }}</p>
                    <p class="text-xl font-bold text-white">{{ number_format($row['value']) }} <span class="text-sm font-medium text-slate-300">{{ $row['unit'] }}</span></p>
                </div>
            </div>
        @endforeach
    </div>
    <p class="mt-4 pt-3 border-t border-white/10 text-xs text-slate-400">นับจากข้อมูลจริงในระบบ</p>
</div>
