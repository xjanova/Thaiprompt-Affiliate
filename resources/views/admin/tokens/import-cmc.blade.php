@extends('layouts.admin-royal')

@section('title', 'นำเข้า Token จาก CoinMarketCap')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="นำเข้า Token จาก CoinMarketCap" icon="fa-file-import" sub="ดึงข้อมูล Token จาก CoinMarketCap API" :back="route('admin.tokens.index')" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="นำเข้า Token ใหม่" icon="fa-download" class="xl:col-span-2">
            <form action="{{ route('admin.tokens.import-cmc.store') }}" method="POST" class="space-y-4" data-once>
                @csrf
                <div class="max-w-md">
                    <label for="cmc_id" class="tr-label"><i class="fas fa-hashtag text-tr-gold-ink" aria-hidden="true"></i> CoinMarketCap ID <span class="req">*</span></label>
                    <input type="text" id="cmc_id" name="cmc_id" value="{{ old('cmc_id') }}" placeholder="เช่น: 1027 (สำหรับ Ethereum)" class="tr-input" required>
                    <p class="tr-help">ดู CMC ID ได้จากหน้ารายละเอียดเหรียญบน CoinMarketCap</p>
                    @error('cmc_id')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-file-import" aria-hidden="true"></i> นำเข้า Token</button>
                    <a href="{{ route('admin.tokens.index') }}" class="tr-btn">ยกเลิก</a>
                </div>
            </form>
        </x-royal.card>

        <x-royal.card title="วิธีใช้งาน" icon="fa-circle-info">
            <ol class="m-0 pl-5 list-decimal space-y-2">
                <li>ค้นหา Token ที่ต้องการบน <a href="https://coinmarketcap.com" target="_blank" rel="noopener noreferrer" class="tr-link">CoinMarketCap</a></li>
                <li>คัดลอก CMC ID (ตัวเลข) จากหน้ารายละเอียด</li>
                <li>วาง CMC ID ในฟอร์มแล้วกดนำเข้า</li>
                <li>ระบบจะดึงข้อมูล Token (ชื่อ สัญลักษณ์ ราคา โลโก้) จาก CMC โดยอัตโนมัติ</li>
                <li>Token ที่นำเข้าจะเป็น "ฉบับร่าง" แก้ไขและ Deploy ได้ภายหลัง</li>
            </ol>
        </x-royal.card>
    </div>

    @if($importedTokens && $importedTokens->count() > 0)
        <x-royal.card title="Token ที่นำเข้าล่าสุด" icon="fa-clock-rotate-left" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>Token</th><th>CMC ID</th><th>สถานะ</th><th>นำเข้าโดย</th><th>วันที่</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($importedTokens as $token)
                            <tr>
                                <td data-label="Token"><span><b>{{ $token->name }}</b><span class="sub">{{ $token->symbol }}</span></span></td>
                                <td data-label="CMC ID" class="tr-num">#{{ $token->cmc_id }}</td>
                                <td data-label="สถานะ">@include('admin.tokens._status')</td>
                                <td data-label="นำเข้าโดย">{{ $token->creator->name ?? 'ระบบ' }}</td>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $token->created_at->format('d/m/Y H:i') }}</td>
                                <td class="act"><a href="{{ route('admin.tokens.show', $token->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    @endif
</div>
@endsection
