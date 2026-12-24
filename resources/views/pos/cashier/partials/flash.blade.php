{{-- ข้อความตอบกลับหลังทำรายการ --}}
@foreach(['success' => 'bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-200 border-green-300 dark:border-green-700', 'info' => 'bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-200 border-blue-300 dark:border-blue-700', 'error' => 'bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-200 border-red-300 dark:border-red-700'] as $flashKey => $flashTone)
    @if(session($flashKey))
        <div role="status" class="mb-4 px-4 py-3 rounded-lg border text-sm font-medium no-print {{ $flashTone }}">{{ session($flashKey) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div role="alert" class="mb-4 px-4 py-3 rounded-lg border text-sm font-medium no-print bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-200 border-red-300 dark:border-red-700">{{ $errors->first() }}</div>
@endif
