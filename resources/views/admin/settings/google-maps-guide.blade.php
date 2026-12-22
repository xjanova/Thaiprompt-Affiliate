{{--
/**
 * Google Maps API Setup Guide - คู่มือการตั้งค่า Google Maps API
 *
 * @uses layouts/admin-v3.blade.php
 * @version 3.0
 */
--}}

@extends('layouts.admin-v3')

@section('title', 'คู่มือการตั้งค่า Google Maps API')
@section('page-title', 'Google Maps Setup Guide')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="text-center">
        <h1 class="text-2xl font-bold text-tr-ink drop-shadow-lg mb-2">
            <i class="fas fa-map-marked-alt mr-3"></i>
            คู่มือการตั้งค่า Google Maps API
        </h1>
        <p class="text-tr-muted text-lg">
            ขั้นตอนการสร้าง API Key และเปิดใช้งาน Google Maps Platform
        </p>
    </div>

    {{-- Step 1: Create Google Cloud Project --}}
    <div class="p-8 tr-card">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink text-xl font-bold bg-tr-raised border border-tr-gold-line">
                1
            </div>
            <div class="flex-1">
                <h2 class="text-2xl font-bold text-tr-ink mb-3">
                    สร้าง Google Cloud Project
                </h2>
                <div class="space-y-3 text-tr-muted">
                    <p>1.1 เข้าสู่ <a href="https://console.cloud.google.com/" target="_blank" class="text-tr-info hover:underline">Google Cloud Console</a></p>
                    <p>1.2 คลิก "Select a project" → "New Project"</p>
                    <p>1.3 ตั้งชื่อโปรเจค เช่น "MyApp-Maps" → คลิก "Create"</p>
                </div>
                <div class="mt-4 p-4 border border-tr-warning rounded-lg bg-tr-warning-soft">
                    <p class="text-tr-warning text-sm">
                        <i class="fas fa-info-circle mr-2"></i>
                        <strong>หมายเหตุ:</strong> จำเป็นต้องมี Google Account และอาจต้องยืนยันบัตรเครดิต (แต่จะไม่มีค่าใช้จ่ายหากไม่เกิน Free Tier)
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- Step 2: Enable APIs --}}
    <div class="p-8 tr-card">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink text-xl font-bold bg-tr-raised border border-tr-gold-line">
                2
            </div>
            <div class="flex-1">
                <h2 class="text-2xl font-bold text-tr-ink mb-3">
                    เปิดใช้งาน APIs ที่จำเป็น
                </h2>
                <div class="space-y-3 text-tr-muted">
                    <p>2.1 ไปที่เมนู "APIs & Services" → "Library"</p>
                    <p>2.2 ค้นหาและเปิดใช้งาน APIs ต่อไปนี้:</p>
                </div>
                <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="p-3 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-2 text-tr-ink font-medium">
                            <i class="fas fa-check-circle text-tr-success"></i>
                            <span>Maps JavaScript API</span>
                        </div>
                        <p class="text-tr-muted text-sm mt-1">สำหรับแสดงแผนที่</p>
                    </div>
                    <div class="p-3 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-2 text-tr-ink font-medium">
                            <i class="fas fa-check-circle text-tr-success"></i>
                            <span>Geocoding API</span>
                        </div>
                        <p class="text-tr-muted text-sm mt-1">แปลงที่อยู่ ⇔ พิกัด</p>
                    </div>
                    <div class="p-3 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-2 text-tr-ink font-medium">
                            <i class="fas fa-check-circle text-tr-success"></i>
                            <span>Directions API</span>
                        </div>
                        <p class="text-tr-muted text-sm mt-1">คำนวณเส้นทาง</p>
                    </div>
                    <div class="p-3 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-2 text-tr-ink font-medium">
                            <i class="fas fa-check-circle text-tr-success"></i>
                            <span>Distance Matrix API</span>
                        </div>
                        <p class="text-tr-muted text-sm mt-1">คำนวณระยะทางหลายจุด</p>
                    </div>
                    <div class="p-3 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-2 text-tr-ink font-medium">
                            <i class="fas fa-check-circle text-tr-success"></i>
                            <span>Places API</span>
                        </div>
                        <p class="text-tr-muted text-sm mt-1">ค้นหาสถานที่</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Step 3: Create API Key --}}
    <div class="p-8 tr-card">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink text-xl font-bold bg-tr-raised border border-tr-gold-line">
                3
            </div>
            <div class="flex-1">
                <h2 class="text-2xl font-bold text-tr-ink mb-3">
                    สร้าง API Key
                </h2>
                <div class="space-y-3 text-tr-muted">
                    <p>3.1 ไปที่ "APIs & Services" → "Credentials"</p>
                    <p>3.2 คลิก "+ CREATE CREDENTIALS" → "API key"</p>
                    <p>3.3 คัดลอก API Key ที่ได้ เช่น: <code class="bg-black/30 px-2 py-1 rounded font-mono text-sm">AIzaSyBxxxxxxxxxxxxxxxxxxxxxxxxxxxxx</code></p>
                </div>
                <div class="mt-4 p-4 border border-tr-danger rounded-lg bg-tr-danger-soft">
                    <p class="text-tr-danger text-sm">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>⚠️ สำคัญมาก:</strong> อย่าเปิดเผย API Key ให้ผู้อื่น และควรจำกัดการใช้งานด้วย API restrictions
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- Step 4: Secure API Key --}}
    <div class="p-8 tr-card">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink text-xl font-bold bg-tr-raised border border-tr-gold-line">
                4
            </div>
            <div class="flex-1">
                <h2 class="text-2xl font-bold text-tr-ink mb-3">
                    จำกัดการใช้งาน API Key (Recommended)
                </h2>
                <div class="space-y-3 text-tr-muted">
                    <p>4.1 คลิกที่ API Key ที่สร้างไว้</p>
                    <p>4.2 ในส่วน "API restrictions":</p>
                    <ul class="list-disc list-inside pl-4 space-y-1">
                        <li>เลือก "Restrict key"</li>
                        <li>เลือก APIs ที่ต้องการใช้งาน (ตามขั้นตอนที่ 2)</li>
                    </ul>
                    <p>4.3 ในส่วน "Application restrictions" (ถ้าใช้ในเว็บ):</p>
                    <ul class="list-disc list-inside pl-4 space-y-1">
                        <li>เลือก "HTTP referrers"</li>
                        <li>เพิ่ม domain ของคุณ เช่น <code class="bg-black/30 px-1 rounded text-sm">https://yourdomain.com/*</code></li>
                    </ul>
                    <p>4.4 คลิก "Save"</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Step 5: Set up in Laravel --}}
    <div class="p-8 tr-card">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink text-xl font-bold bg-tr-raised border border-tr-gold-line">
                5
            </div>
            <div class="flex-1">
                <h2 class="text-2xl font-bold text-tr-ink mb-3">
                    ตั้งค่าใน Laravel Application
                </h2>
                <div class="space-y-4 text-tr-muted">
                    <div>
                        <p class="mb-2">5.1 วิธีที่ 1: ใช้หน้าตั้งค่าใน Admin Panel (แนะนำ)</p>
                        <ul class="list-disc list-inside pl-4 space-y-1">
                            <li>ไปที่ <a href="{{ route('admin.settings.google-maps') }}" class="text-tr-info hover:underline">Admin > Settings > Google Maps</a></li>
                            <li>วาง API Key ในช่อง "Google Maps API Key"</li>
                            <li>คลิก "บันทึกการตั้งค่า"</li>
                        </ul>
                    </div>
                    <div>
                        <p class="mb-2">5.2 วิธีที่ 2: แก้ไข .env file โดยตรง</p>
                        <div class="bg-black/50 rounded-lg p-4 font-mono text-sm overflow-x-auto">
                            <pre class="text-tr-success">GOOGLE_MAPS_API_KEY=<span class="text-tr-warning">AIzaSyBxxxxxxxxxxxxxxxxxxxxxxxxxxxxx</span>
GOOGLE_MAPS_GEOCODING_ENABLED=<span class="text-tr-info">true</span>
GOOGLE_MAPS_DIRECTIONS_ENABLED=<span class="text-tr-info">true</span>
GOOGLE_MAPS_CACHE_TTL=<span class="text-tr-gold-ink">86400</span></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Pricing Information --}}
    <div class="p-8 tr-card">
        <h2 class="text-2xl font-bold text-tr-ink mb-4">
            <i class="fas fa-money-bill-wave mr-2"></i>
            ข้อมูลราคา (Pricing)
        </h2>
        <div class="space-y-3 text-tr-muted">
            <p>Google Maps Platform มี Free Tier $200/เดือน (~6,800 บาท)</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div class="p-4 rounded-lg bg-tr-sunken">
                    <div class="font-bold text-tr-ink mb-2">Geocoding API</div>
                    <div class="text-sm">$5 ต่อ 1,000 requests</div>
                    <div class="text-xs text-tr-muted mt-1">Free: 40,000 requests/เดือน</div>
                </div>
                <div class="p-4 rounded-lg bg-tr-sunken">
                    <div class="font-bold text-tr-ink mb-2">Directions API</div>
                    <div class="text-sm">$5 ต่อ 1,000 requests</div>
                    <div class="text-xs text-tr-muted mt-1">Free: 40,000 requests/เดือน</div>
                </div>
                <div class="p-4 rounded-lg bg-tr-sunken">
                    <div class="font-bold text-tr-ink mb-2">Distance Matrix API</div>
                    <div class="text-sm">$5 ต่อ 1,000 elements</div>
                    <div class="text-xs text-tr-muted mt-1">Free: 40,000 elements/เดือน</div>
                </div>
                <div class="p-4 rounded-lg bg-tr-sunken">
                    <div class="font-bold text-tr-ink mb-2">Places API</div>
                    <div class="text-sm">$17 ต่อ 1,000 requests</div>
                    <div class="text-xs text-tr-muted mt-1">Free: 11,764 requests/เดือน</div>
                </div>
            </div>
            <div class="mt-4 p-4 border border-tr-success rounded-lg bg-tr-success-soft">
                <p class="text-tr-success text-sm">
                    <i class="fas fa-lightbulb mr-2"></i>
                    <strong>💡 เทคนิคประหยัดค่าใช้จ่าย:</strong> เปิดใช้งาน Cache เพื่อลดจำนวนครั้งที่เรียก API (แนะนำ TTL: 24 ชั่วโมง)
                </p>
            </div>
        </div>
    </div>

    {{-- Useful Links --}}
    <div class="p-8 tr-card">
        <h2 class="text-2xl font-bold text-tr-ink mb-4">
            <i class="fas fa-link mr-2"></i>
            ลิงก์ที่เป็นประโยชน์
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <a href="https://console.cloud.google.com/" target="_blank"
               class="p-4 hover:bg-tr-sunken rounded-lg transition group bg-tr-sunken">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-tr-ink font-medium group-hover:text-tr-info">Google Cloud Console</div>
                        <div class="text-tr-muted text-sm">จัดการ Project และ API Key</div>
                    </div>
                    <i class="fas fa-external-link-alt text-tr-muted"></i>
                </div>
            </a>

            <a href="https://developers.google.com/maps/documentation" target="_blank"
               class="p-4 hover:bg-tr-sunken rounded-lg transition group bg-tr-sunken">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-tr-ink font-medium group-hover:text-tr-info">Google Maps Documentation</div>
                        <div class="text-tr-muted text-sm">เอกสารการใช้งาน API</div>
                    </div>
                    <i class="fas fa-external-link-alt text-tr-muted"></i>
                </div>
            </a>

            <a href="https://mapsplatform.google.com/pricing/" target="_blank"
               class="p-4 hover:bg-tr-sunken rounded-lg transition group bg-tr-sunken">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-tr-ink font-medium group-hover:text-tr-info">Pricing Calculator</div>
                        <div class="text-tr-muted text-sm">คำนวณค่าใช้จ่าย</div>
                    </div>
                    <i class="fas fa-external-link-alt text-tr-muted"></i>
                </div>
            </a>

            <a href="{{ route('admin.settings.google-maps') }}"
               class="p-4 hover:bg-tr-info-soft border border-tr-info rounded-lg transition group bg-tr-info-soft">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-tr-ink font-medium group-hover:text-tr-info">กลับไปหน้าตั้งค่า</div>
                        <div class="text-tr-muted text-sm">ตั้งค่า Google Maps API</div>
                    </div>
                    <i class="fas fa-arrow-right text-tr-muted"></i>
                </div>
            </a>
        </div>
    </div>
</div>
@endsection
