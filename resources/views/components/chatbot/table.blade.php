{{--
 | ตารางในการ์ดพร้อมตัวแบ่งหน้า · จอแคบเลื่อนตารางไปด้านข้างได้
 | columns = [หัวคอลัมน์ => true เมื่อชิดขวา] · rows = ผลจาก paginate() · empty = ข้อความตอนไม่มีแถว · slot foot = แถวรวมยอด
 --}}
@props(['columns', 'rows', 'empty', 'foot' => null])

@if($rows->isEmpty())
    <x-chatbot.empty icon="fas fa-inbox" :text="$empty" />
@else
    <div class="overflow-x-auto -mx-6">
        <table class="w-full min-w-[72rem] text-sm text-left text-gray-900 dark:text-white [&_:is(th,td)]:px-6 [&_:is(th,td)]:py-4 [&_td]:align-top">
            <thead class="text-gray-600 dark:text-gray-400">
                <tr>
                    @foreach($columns as $column => $right)
                        <th scope="col" @class(['font-medium whitespace-nowrap', 'text-right' => $right])>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700 border-t border-gray-100 dark:border-gray-700">
                {{ $slot }}
            </tbody>
            @if($foot)
                <tfoot class="font-bold border-t border-gray-100 dark:border-gray-700">{{ $foot }}</tfoot>
            @endif
        </table>
    </div>
    @if($rows->hasPages())
        <div class="-mx-6 px-6 pt-4 border-t border-gray-100 dark:border-gray-700">{{ $rows->links() }}</div>
    @endif
@endif
