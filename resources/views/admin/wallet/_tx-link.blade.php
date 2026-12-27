{{-- ลิงก์ไปเรื่องที่ทำให้เกิดธุรกรรมนี้ (คู่โอน/คำขอถอน/ออเดอร์) — ไม่มีปลายทาง = ไม่แสดง --}}
@if($txLink = \App\Support\Wallet\TransactionLink::for($transaction))
    <a href="{{ $txLink['url'] }}" class="tr-link block text-[12.5px]"><i class="fas {{ $txLink['icon'] }}" aria-hidden="true"></i> {{ $txLink['label'] }}</a>
@endif
