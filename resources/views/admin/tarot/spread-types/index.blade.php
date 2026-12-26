@extends('layouts.admin-royal')

@section('title', 'รูปแบบการเปิดไพ่')

@section('content')
<x-royal.page-header title="รูปแบบการเปิดไพ่" icon="fa-table-cells-large" sub="รูปแบบที่ระบบมีให้เลือกตอนดูดวง" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<section class="tr-card">
    @if($spreadTypes->isEmpty())
        <x-royal.empty title="ยังไม่มีรูปแบบการเปิดไพ่" />
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>รูปแบบ</th><th>คำอธิบาย</th><th class="num">จำนวนไพ่</th><th>สถานะ</th></tr>
                </thead>
                <tbody>
                    @foreach($spreadTypes as $spread)
                        <tr>
                            <td data-label="รูปแบบ"><span class="font-medium text-tr-ink">{{ $spread->name_th }}</span></td>
                            <td data-label="คำอธิบาย">{{ $spread->description_th ?: '-' }}</td>
                            <td data-label="จำนวนไพ่" class="num">{{ $spread->card_count }} ใบ</td>
                            <td data-label="สถานะ"><x-royal.status :value="$spread->is_active ? 'active' : 'inactive'" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
</div>
@endsection
