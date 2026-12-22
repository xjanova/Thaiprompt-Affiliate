@extends('layouts.admin-royal')

@section('title', $token->name . ' - รายละเอียด Token')

@section('content')
@php($links = array_filter([
    ['เว็บไซต์', 'fas fa-globe', $token->website],
    ['Twitter', 'fab fa-x-twitter', $token->twitter ? (\Illuminate\Support\Str::startsWith($token->twitter, 'http') ? $token->twitter : 'https://twitter.com/'.ltrim($token->twitter, '@')) : null],
    ['Telegram', 'fab fa-telegram', $token->telegram ? (\Illuminate\Support\Str::startsWith($token->telegram, 'http') ? $token->telegram : 'https://t.me/'.ltrim($token->telegram, '@')) : null],
], fn ($l) => $l[2] && \Illuminate\Support\Str::startsWith($l[2], ['http://', 'https://'])))
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$token->name" icon="fa-cubes" :sub="$token->symbol" :back="route('admin.tokens.index')" class="!mb-0">
        @include('admin.tokens._status')
        @if($token->is_verified)<x-royal.status tone="success" icon="fa-shield-halved" label="ยืนยันแล้ว" />@endif
        <a href="{{ route('admin.tokens.edit', $token->id) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไขข้อมูล</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ราคาปัจจุบัน" :value="number_format($token->current_price_tpix ?? 0, 8)" unit="TPIX" icon="fa-tag" />
        <x-royal.kpi label="มูลค่าตลาด" :value="number_format($token->market_cap_tpix ?? 0, 2)" unit="TPIX" icon="fa-chart-line" />
        <x-royal.kpi label="ผู้ถือ" :value="number_format($token->holders_count ?? 0)" icon="fa-users" />
        <x-royal.kpi label="ปริมาณ 24 ชม." :value="number_format($token->volume_24h_tpix ?? 0, 2)" unit="TPIX" icon="fa-right-left" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
            <x-royal.card title="ข้อมูล Token" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div>
                        <dt>Contract Address</dt>
                        <dd>
                            <span class="tr-code">{{ $token->contract_address ?? 'ยังไม่ได้ Deploy' }}</span>
                            @if($token->contract_address)
                                <button type="button" class="tr-btn tr-btn-sm ml-2" x-data aria-label="คัดลอก Contract Address" title="คัดลอก"
                                        @click="navigator.clipboard.writeText(@js($token->contract_address)).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกแล้ว' }))"><i class="fas fa-copy" aria-hidden="true"></i></button>
                            @endif
                        </dd>
                    </div>
                    <div><dt>จำนวนเหรียญทั้งหมด</dt><dd class="tr-num">{{ number_format((float) $token->total_supply, 2) }} {{ $token->symbol }}</dd></div>
                    <div><dt>ทศนิยม (Decimals)</dt><dd class="tr-num">{{ $token->decimals }}</dd></div>
                    <div><dt>สร้างเพิ่มแล้ว (Minted)</dt><dd class="tr-num">{{ number_format($token->total_minted ?? 0, 2) }}</dd></div>
                    <div><dt>เผาแล้ว (Burned)</dt><dd class="tr-num">{{ number_format($token->total_burned ?? 0, 2) }}</dd></div>
                    <div><dt>ความสามารถ</dt><dd class="flex flex-wrap justify-end gap-2">
                        @if($token->is_mintable)<x-royal.status tone="info" icon="fa-circle-plus" label="สร้างเพิ่มได้" />@endif
                        @if($token->is_burnable)<x-royal.status tone="danger" icon="fa-fire" label="เผาได้" />@endif
                        @if($token->is_pausable)<x-royal.status tone="warning" icon="fa-circle-pause" label="หยุดชั่วคราวได้" />@endif
                        @if($token->is_freezable)<x-royal.status tone="neutral" icon="fa-snowflake" label="อายัดที่อยู่ได้" />@endif
                        @if(! $token->is_mintable && ! $token->is_burnable && ! $token->is_pausable && ! $token->is_freezable)-@endif
                    </dd></div>
                </dl>
                @if($token->description)
                    <p class="mt-4 mb-0 whitespace-pre-line max-w-3xl">{{ $token->description }}</p>
                @endif
                @if($links)
                    <div class="flex flex-wrap gap-2 mt-4">
                        @foreach($links as $link)
                            <a href="{{ $link[2] }}" target="_blank" rel="noopener noreferrer" class="tr-btn tr-btn-sm"><i class="{{ $link[1] }}" aria-hidden="true"></i> {{ $link[0] }}</a>
                        @endforeach
                    </div>
                @endif
            </x-royal.card>

            <x-royal.card title="ผู้ถือสูงสุด" icon="fa-ranking-star" flush>
                @if($topHolders->isEmpty())
                    <x-royal.empty icon="fa-users" title="ยังไม่มีผู้ถือ" />
                @else
                    <div class="tr-table-wrap"><table class="tr-table">
                        <thead><tr><th>ผู้ใช้</th><th>ที่อยู่กระเป๋า</th><th class="num">ยอดคงเหลือ</th></tr></thead>
                        <tbody>
                            @foreach($topHolders as $holder)
                                <tr>
                                    <td data-label="ผู้ใช้">{{ $holder->user->name ?? 'ไม่ระบุ' }}</td>
                                    <td data-label="ที่อยู่กระเป๋า"><span class="tr-code">{{ $holder->wallet_address }}</span></td>
                                    <td data-label="ยอดคงเหลือ" class="num">{{ number_format($holder->balance, 4) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-royal.card>

            <x-royal.card title="การโอนล่าสุด" icon="fa-right-left" flush>
                @if($recentTransfers->isEmpty())
                    <x-royal.empty title="ยังไม่มีรายการโอน" />
                @else
                    <div class="tr-table-wrap"><table class="tr-table">
                        <thead><tr><th>TX Hash</th><th>จาก</th><th>ถึง</th><th class="num">จำนวน</th><th>เวลา</th></tr></thead>
                        <tbody>
                            @foreach($recentTransfers as $transfer)
                                <tr>
                                    <td data-label="TX Hash"><span class="tr-code" title="{{ $transfer->tx_hash }}">{{ substr($transfer->tx_hash, 0, 10) }}...</span></td>
                                    <td data-label="จาก"><span class="tr-code" title="{{ $transfer->from_address }}">{{ substr($transfer->from_address, 0, 10) }}...</span></td>
                                    <td data-label="ถึง"><span class="tr-code" title="{{ $transfer->to_address }}">{{ substr($transfer->to_address, 0, 10) }}...</span></td>
                                    <td data-label="จำนวน" class="num">{{ number_format($transfer->amount, 4) }}</td>
                                    <td data-label="เวลา" class="whitespace-nowrap">{{ $transfer->created_at->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-royal.card>

            <x-royal.card title="ประวัติคำสั่งควบคุมเหรียญ" icon="fa-clock-rotate-left" flush>
                @if($controlActions->isEmpty())
                    <x-royal.empty icon="fa-clock-rotate-left" title="ยังไม่มีคำสั่งควบคุม" text="การสร้างเพิ่ม เผา อายัด หรือหยุดเหรียญจะแสดงที่นี่" />
                @else
                    <div class="tr-table-wrap"><table class="tr-table">
                        <thead><tr><th>คำสั่ง</th><th class="num">จำนวน</th><th>เหตุผล</th><th>ผู้ดูแล</th><th>สถานะ</th><th>เวลา</th></tr></thead>
                        <tbody>
                            @foreach($controlActions as $action)
                                @php($actionLabel = ['mint' => 'สร้างเพิ่ม', 'burn' => 'เผา', 'freeze_address' => 'อายัดที่อยู่', 'unfreeze_address' => 'ปลดอายัดที่อยู่', 'pause' => 'หยุดเหรียญ', 'unpause' => 'เปิดเหรียญ'][$action->action_type] ?? $action->action_type)
                                <tr>
                                    <td data-label="คำสั่ง">{{ $actionLabel }}@if($action->target_address)<span class="sub tr-code">{{ \Illuminate\Support\Str::limit($action->target_address, 14) }}</span>@endif</td>
                                    <td data-label="จำนวน" class="num">{{ $action->amount !== null ? number_format((float) $action->amount, 4) : '-' }}</td>
                                    <td data-label="เหตุผล">{{ $action->reason ?: '-' }}</td>
                                    <td data-label="ผู้ดูแล">{{ $action->admin->name ?? 'ไม่ระบุ' }}</td>
                                    <td data-label="สถานะ"><x-royal.status :tone="['success' => 'success', 'failed' => 'danger'][$action->status] ?? 'warning'" :label="['success' => 'สำเร็จ', 'failed' => 'ไม่สำเร็จ'][$action->status] ?? 'รอดำเนินการ'" /></td>
                                    <td data-label="เวลา" class="whitespace-nowrap">{{ $action->created_at->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ผู้สร้าง" icon="fa-user">
                @if($token->creator)
                    <b class="block">{{ $token->creator->name }}</b>
                    <span class="tr-hint block mb-3">{{ $token->creator->email }}</span>
                    <a href="{{ route('admin.users.show', $token->creator_id) }}" class="tr-btn tr-btn-block"><i class="fas fa-eye" aria-hidden="true"></i> ดูโปรไฟล์</a>
                @else
                    <x-royal.empty icon="fa-user-slash" title="ไม่พบข้อมูลผู้สร้าง" text="ผู้ใช้อาจถูกลบไปแล้ว" />
                @endif
            </x-royal.card>

            <x-royal.card title="การจัดการ" icon="fa-screwdriver-wrench">
                <div class="space-y-3">
                    @if($token->status == 'pending')
                        <form action="{{ route('admin.tokens.approve', $token->id) }}" method="POST" data-confirm="อนุมัติ Token {{ $token->name }} ใช่ไหม" data-confirm-ok="อนุมัติ">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ Token</button>
                        </form>
                        <form action="{{ route('admin.tokens.reject', $token->id) }}" method="POST" class="space-y-2" data-confirm="ปฏิเสธ Token {{ $token->name }} ใช่ไหม" data-confirm-ok="ปฏิเสธ" data-confirm-tone="danger">
                            @csrf
                            <label class="tr-label" for="reason">เหตุผลที่ปฏิเสธ <span class="req">*</span></label>
                            <textarea id="reason" name="reason" required maxlength="500" rows="3" class="tr-textarea"></textarea>
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ Token</button>
                        </form>
                    @endif

                    @if(!$token->is_verified && $token->status == 'active')
                        <form action="{{ route('admin.tokens.verify', $token->id) }}" method="POST" data-confirm="ยืนยันว่าตรวจสอบ Token นี้แล้วใช่ไหม">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-shield-halved" aria-hidden="true"></i> ยืนยันการตรวจสอบ</button>
                        </form>
                    @endif

                    @if(!$token->is_featured)
                        <form action="{{ route('admin.tokens.feature', $token->id) }}" method="POST" data-once>
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-gold tr-btn-block"><i class="fas fa-star" aria-hidden="true"></i> ตั้งเป็น Token แนะนำ</button>
                        </form>
                    @else
                        <form action="{{ route('admin.tokens.unfeature', $token->id) }}" method="POST" data-once>
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-block"><i class="far fa-star" aria-hidden="true"></i> เลิกแนะนำ Token</button>
                        </form>
                    @endif

                    @if($token->cmc_id)
                        <p class="tr-hint m-0">CMC ID: <b>{{ $token->cmc_id }}</b></p>
                        <form action="{{ route('admin.tokens.sync-cmc', $token->id) }}" method="POST" data-once>
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> ซิงก์ข้อมูลจาก CMC</button>
                        </form>
                    @else
                        <form action="{{ route('admin.tokens.link-cmc', $token->id) }}" method="POST" class="space-y-2" data-once>
                            @csrf
                            <label class="tr-label" for="cmc_id">เชื่อมกับ CoinMarketCap ID</label>
                            <input id="cmc_id" type="text" name="cmc_id" required class="tr-input">
                            <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-link" aria-hidden="true"></i> เชื่อมโยง</button>
                        </form>
                    @endif
                </div>
            </x-royal.card>

            {{-- คำสั่งบนเชน (mint/burn/freeze/pause) ปุ่มเดิมเปิด modal ที่ไม่มีอยู่จริง จึงยังไม่เปิดให้สั่งจากหน้านี้ --}}
            @if($token->status == 'active' && ($token->is_mintable || $token->is_burnable || $token->is_freezable || $token->is_pausable))
                <x-royal.alert tone="info">หน้านี้ยังไม่มีแบบฟอร์มสั่งสร้างเพิ่ม เผา อายัด หรือหยุดเหรียญ</x-royal.alert>
            @endif
        </div>
    </div>
</div>
@endsection
