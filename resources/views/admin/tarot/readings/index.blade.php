@extends('layouts.admin-v3')

@section('title', 'ประวัติการทำนาย')

@section('content')
<div class="">
    <h1 class="text-2xl font-bold mb-6">ประวัติการทำนายทั้งหมด</h1>

    <div class="shadow overflow-x-auto tr-card" border border-white/20 dark:border-white/10>
        <table class="min-w-full">
            <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ID</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ใช้</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">หมวดหมู่</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">รูปแบบ</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ราคา</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">วันที่</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach($readings as $reading)
                <tr>
                    <td class="px-6 py-4">#{{ $reading->id }}</td>
                    <td class="px-6 py-4">{{ $reading->user->name ?? 'Guest' }}</td>
                    <td class="px-6 py-4">{{ $reading->category->name_th }}</td>
                    <td class="px-6 py-4">{{ $reading->spreadType->name_th }}</td>
                    <td class="px-6 py-4">
                        @if($reading->is_free)
                            <span class="text-tr-success">ฟรี</span>
                        @else
                            ฿{{ number_format($reading->amount_paid) }}
                        @endif
                    </td>
                    <td class="px-6 py-4">{{ $reading->created_at->format('d/m/Y H:i') }}</td>
                    <td class="px-6 py-4">
                        <a href="{{ route('admin.tarot.readings.show', $reading->id) }}" class="text-tr-info hover:text-tr-info">ดู</a>
                        <form action="{{ route('admin.tarot.readings.destroy', $reading->id) }}" method="POST" class="inline ml-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-tr-danger hover:text-tr-danger" onclick="return confirm('ลบ?')">ลบ</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-6 py-4">
            {{ $readings->links('components.royal.pagination') }}
        </div>
    </div>
</div>
@endsection
