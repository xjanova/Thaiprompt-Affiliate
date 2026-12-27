{{--
    สิ่งที่ลูกค้าแจ้งตอนเรียก (ฝั่งผู้ให้บริการ) — รับ $job (BookingIntakePresenter::present แบบ provider)
    ก่อนรับงาน: ข้อมูลส่วนตัวถูกซ่อนมาจาก presenter แล้ว หน้านี้บอกแค่ว่ามีข้อมูลที่จะเปิดให้ดูหลังรับงาน
--}}
<div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
        @if($job['urgent'])
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300">ต้องการตอนนี้</span>
        @endif
        @if($job['online'])
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">ออนไลน์</span>
        @endif
        @foreach($job['topics'] as $topic)
            <span class="px-3 py-1 rounded-full text-sm font-semibold bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300">{{ $topic['label'] }}</span>
        @endforeach
    </div>

    @if($job['answers'] !== [])
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
            @foreach($job['answers'] as $a)
                <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $a['label'] }}</dt>
                    <dd class="font-semibold text-gray-900 dark:text-white break-words">{{ $a['text'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if($job['destination'])
        <p class="text-sm text-gray-700 dark:text-gray-300"><i class="fas fa-flag mr-2 text-purple-600"></i>{{ $job['destination']['label'] }}: <span class="font-semibold">{{ $job['destination']['address'] ?: 'ดูได้หลังรับงาน' }}</span></p>
    @endif
    @if($job['notes'])
        <p class="text-sm text-gray-700 dark:text-gray-300 break-words"><i class="fas fa-comment mr-2 text-purple-600"></i>{{ $job['notes'] }}</p>
    @endif
    @if($job['photos'] !== [])
        <div class="grid grid-cols-4 gap-2">
            @foreach($job['photos'] as $url)
                <a href="{{ $url }}" target="_blank" rel="noopener" class="block aspect-square rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700"><img src="{{ $url }}" alt="รูปจากลูกค้า {{ $loop->iteration }}" class="w-full h-full object-cover" loading="lazy"></a>
            @endforeach
        </div>
    @endif
    @if($job['hidden_answers'] > 0 || $job['has_hidden_notes'])
        <p class="text-xs text-gray-500 dark:text-gray-400"><i class="fas fa-lock mr-1"></i>ลูกค้าแจ้งข้อมูลเพิ่มไว้ เปิดให้ดูหลังรับงาน</p>
    @endif
</div>
