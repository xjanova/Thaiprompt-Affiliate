@extends('layouts.app')

@section('title', $bot->name . ' - ตลาดบอท')

@section('content')
<div class="container py-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('chatbot.marketplace.index') }}">ตลาดบอท</a></li>
            <li class="breadcrumb-item active">{{ $bot->name }}</li>
        </ol>
    </nav>

    @if(session('error'))
        <p role="alert" class="mb-4 px-4 py-3 rounded-xl bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300">{{ session('error') }}</p>
    @endif

    <div class="row">
        <!-- Left Column: Bot Details -->
        <div class="col-lg-8">
            <!-- Main Info Card -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row">
                        <!-- Avatar -->
                        <div class="col-md-3 text-center mb-3">
                            @if($bot->avatar_url)
                                <img src="{{ $bot->avatar_url }}"
                                     alt="{{ $bot->name }}"
                                     class="rounded-circle img-fluid"
                                     style="max-width: 150px;">
                            @else
                                <div class="d-flex align-items-center justify-content-center rounded-circle bg-primary text-white mx-auto"
                                     style="width: 150px; height: 150px; font-size: 4rem;">
                                    🤖
                                </div>
                            @endif
                        </div>

                        <!-- Details -->
                        <div class="col-md-9">
                            <h2 class="mb-3">{{ $bot->name }}</h2>

                            <p class="text-muted mb-3">{{ $bot->description }}</p>

                            <!-- Meta Info -->
                            <div class="row mb-3">
                                <div class="col-sm-6">
                                    <strong>เจ้าของ:</strong> {{ $bot->owner->name }}
                                </div>
                                <div class="col-sm-6">
                                    <strong>AI Provider:</strong> {{ $bot->provider->name }}
                                </div>
                                @if($bot->category)
                                    <div class="col-sm-6 mt-2">
                                        <strong>หมวดหมู่:</strong>
                                        <span class="badge bg-secondary">{{ $bot->category }}</span>
                                    </div>
                                @endif
                                <div class="col-sm-6 mt-2">
                                    <strong>Model:</strong> {{ $bot->model_name }}
                                </div>
                            </div>

                            <!-- Features -->
                            <div class="mb-3">
                                <strong>ฟีเจอร์:</strong><br>
                                @if($bot->enable_knowledge_base)
                                    <span class="badge bg-info me-1">📚 RAG Knowledge Base</span>
                                @endif
                                @if($bot->max_context_messages > 0)
                                    <span class="badge bg-success me-1">💬 Context: {{ $bot->max_context_messages }} messages</span>
                                @endif
                                @if($bot->enable_web_search)
                                    <span class="badge bg-warning me-1">🔍 Web Search</span>
                                @endif
                            </div>

                            <!-- Stats -->
                            <div class="row text-center bg-light rounded p-3">
                                <div class="col-3">
                                    <div class="fw-bold text-primary">{{ $rentalStats['active_rentals'] }}</div>
                                    <div class="small text-muted">ผู้เช่าปัจจุบัน</div>
                                </div>
                                <div class="col-3">
                                    <div class="fw-bold text-success">{{ $rentalStats['total_rentals'] }}</div>
                                    <div class="small text-muted">เช่าทั้งหมด</div>
                                </div>
                                <div class="col-3">
                                    <div class="fw-bold text-info">{{ number_format($rentalStats['total_messages']) }}</div>
                                    <div class="small text-muted">ข้อความ</div>
                                </div>
                                <div class="col-3">
                                    <div class="fw-bold text-warning">⭐ 0.0</div>
                                    <div class="small text-muted">คะแนน</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Personality & Instructions -->
            @if($bot->personality || $bot->instructions)
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">📝 บุคลิกและคำสั่ง</h5>
                    </div>
                    <div class="card-body">
                        @if($bot->personality)
                            <div class="mb-3">
                                <strong>บุคลิก:</strong>
                                <p class="mb-0">{{ $bot->personality }}</p>
                            </div>
                        @endif
                        @if($bot->instructions)
                            <div>
                                <strong>คำสั่งพิเศษ:</strong>
                                <pre class="bg-light p-3 rounded">{{ $bot->instructions }}</pre>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Knowledge Bases -->
            @if($bot->enable_knowledge_base && $bot->knowledgeBases->isNotEmpty())
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">📚 ฐานความรู้</h5>
                    </div>
                    <div class="card-body">
                        <ul class="list-unstyled">
                            @foreach($bot->knowledgeBases as $kb)
                                <li class="mb-2">
                                    <i class="fas fa-book text-info"></i>
                                    <strong>{{ $kb->name }}</strong>
                                    @if($kb->status === 'completed')
                                        <span class="badge bg-success">✓ พร้อมใช้</span>
                                    @endif
                                    <div class="small text-muted ms-3">
                                        {{ $kb->total_chunks }} chunks • {{ number_format($kb->total_tokens) }} tokens
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>

        <!-- Right Column: Rental Options -->
        <div class="col-lg-4">
            @if($existingRental)
                <!-- Already Rented -->
                <div class="card mb-3 border-success">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">✓ คุณกำลังเช่าบอทนี้อยู่</h5>
                    </div>
                    <div class="card-body">
                        <p><strong>ประเภท:</strong> {{ $existingRental->rental_type === 'monthly' ? 'รายเดือน' : 'ต่อข้อความ' }}</p>
                        <p><strong>ราคา:</strong> ฿{{ number_format($existingRental->price, 2) }}</p>
                        @if($existingRental->rental_type === 'monthly')
                            <p><strong>วันหมดอายุ:</strong> {{ $existingRental->end_date->format('d/m/Y') }}</p>
                            <p><strong>คงเหลือ:</strong> {{ $existingRental->days_remaining }} วัน</p>
                        @else
                            <p><strong>ข้อความทั้งหมด:</strong> {{ number_format($existingRental->total_messages) }}</p>
                            <p><strong>ยอดรวม:</strong> ฿{{ number_format($existingRental->total_amount, 2) }}</p>
                        @endif

                        <a href="{{ route('my-rentals.show', $existingRental->id) }}" class="btn btn-primary w-100">
                            จัดการการเช่า
                        </a>
                    </div>
                </div>
            @else
                {{-- 🔒 (2026-12-25) เจ้าของสั่งปิดการเช่าไว้ก่อน จึงแสดงราคาอย่างเดียว ไม่มีปุ่มเช่า --}}
                <div class="mb-4 p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700">
                    <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">ค่าเช่าบอท</h2>
                    @if($bot->rental_price_per_month)
                        <div class="mb-4">
                            <span class="text-2xl font-bold text-purple-600 dark:text-purple-400">฿{{ number_format($bot->rental_price_per_month, 2) }}</span>
                            <span class="text-gray-500 dark:text-gray-400">ต่อเดือน</span>
                            <x-tpix-price :thb="$bot->rental_price_per_month" class="mt-1" />
                        </div>
                    @endif
                    @if($bot->rental_price_per_message)
                        <div class="mb-4">
                            <span class="text-lg font-bold text-gray-900 dark:text-white">฿{{ number_format($bot->rental_price_per_message, 2) }}</span>
                            <span class="text-gray-500 dark:text-gray-400">ต่อข้อความ</span>
                            <x-tpix-price :thb="$bot->rental_price_per_message" class="mt-1" />
                        </div>
                    @endif
                    <button type="button" disabled
                            class="w-full px-6 py-3 rounded-xl font-medium cursor-not-allowed bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                        ยังไม่เปิดให้เช่า
                    </button>
                </div>
            @endif

            <!-- Contact Owner -->
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">👤 ติดต่อเจ้าของ</h6>
                </div>
                <div class="card-body">
                    <p class="mb-2"><strong>{{ $bot->owner->name }}</strong></p>
                    <p class="text-muted small mb-3">{{ $bot->owner->email }}</p>
                    <a href="mailto:{{ $bot->owner->email }}" class="btn btn-outline-primary btn-sm w-100">
                        <i class="fas fa-envelope"></i> ส่งข้อความ
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
