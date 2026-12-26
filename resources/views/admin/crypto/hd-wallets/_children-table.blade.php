{{-- ตารางกระเป๋าย่อย — ใช้ร่วมกันในหน้ากระเป๋าย่อยของ master และหน้ากระเป๋าของผู้ใช้ --}}
<x-royal.card title="กระเป๋าย่อย" icon="fa-sitemap" :hint="number_format($childWallets->count()).' รายการ'" flush>
    @if($childWallets->isEmpty())
        <x-royal.empty icon="fa-wallet" title="ยังไม่มีกระเป๋าย่อย" />
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ID</th><th>ชื่อกระเป๋า</th><th>ที่อยู่</th><th>Path</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($childWallets as $wallet)
                        <tr>
                            <td data-label="ID" class="tr-num">#{{ $wallet->id }}</td>
                            <td data-label="ชื่อกระเป๋า">{{ $wallet->name ?? '-' }}</td>
                            <td data-label="ที่อยู่"><span class="tr-code">{{ $wallet->address ?: '-' }}</span></td>
                            <td data-label="Path"><span class="tr-code">{{ $wallet->derivation_path ?: '-' }}</span></td>
                            <td data-label="สถานะ"><x-royal.status :value="$wallet->status" /></td>
                            <td data-label="สร้างเมื่อ" class="whitespace-nowrap">{{ $wallet->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="act"><a href="{{ route('admin.crypto.hd-wallets.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-royal.card>
