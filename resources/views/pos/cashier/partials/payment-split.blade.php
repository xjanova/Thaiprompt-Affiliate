{{-- ยอดขายของกะ แยกทุกวิธีชำระเงิน (เงินสด / บัตร / QR / โอน ไม่รวมกันเป็น "อื่น ๆ") · ต้องมี: $report --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-3" data-testid="pos-payment-split">
    @forelse($report['by_method'] as $row)
        <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $row['label'] }}</p>
            <p class="text-xl font-bold text-gray-900 dark:text-white">฿{{ number_format($row['total'], 2) }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ number_format($row['count']) }} บิล</p>
        </div>
    @empty
        <p class="col-span-full text-sm text-gray-500 dark:text-gray-400">กะนี้ยังไม่มีบิลขาย</p>
    @endforelse
</div>
