{{--
    หน้า Documentation: ระบบการสมัครสมาชิก (Registration Flow)

    แสดง Flow การทำงานของระบบการสมัครสมาชิกทั้งหมด
    รวมถึง LINE OAuth, MLM Member Creation, และ Middleware Protection

    @author Claude AI
    @version 1.0
--}}

@extends('layouts.admin-v3')

@section('title', 'Documentation: ระบบการสมัครสมาชิก')

@section('content')
<div class="">
    <div class="">

        {{-- Header --}}
        <div class="mb-8">
            <div class="flex items-center mb-4">
                <a href="{{ route('admin.dashboard') }}" class="text-tr-muted hover:text-tr-ink mr-4">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <h1 class="text-2xl font-bold text-tr-ink">
                    <i class="fas fa-user-plus text-tr-gold-ink mr-3"></i>
                    Documentation: ระบบการสมัครสมาชิก
                </h1>
            </div>
            <p class="text-tr-muted">
                เอกสารอธิบาย Flow การทำงานของระบบการสมัครสมาชิกทั้งหมด รวมถึง LINE OAuth, Network Member Creation, และ Middleware Protection
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <span class="px-3 py-1 text-tr-gold-ink rounded-full text-sm font-medium bg-tr-raised">
                    <i class="fas fa-code-branch mr-1"></i> Version 3.0
                </span>
                <span class="px-3 py-1 text-tr-success rounded-full text-sm font-medium bg-tr-success-soft">
                    <i class="fas fa-check-circle mr-1"></i> ใช้งานได้
                </span>
                <span class="px-3 py-1 text-tr-info rounded-full text-sm font-medium bg-tr-info-soft">
                    <i class="fab fa-line mr-1"></i> LINE OAuth
                </span>
            </div>
        </div>

        {{-- Table of Contents --}}
        <div class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-xl font-bold text-tr-ink mb-4">
                <i class="fas fa-list-ol text-tr-info mr-2"></i>
                สารบัญ
            </h2>
            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
                <a href="#overview" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">1</div>
                    <span class="text-tr-ink">ภาพรวมระบบ</span>
                </a>
                <a href="#routes" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">2</div>
                    <span class="text-tr-ink">Routes & URLs</span>
                </a>
                <a href="#standard-flow" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">3</div>
                    <span class="text-tr-ink">Standard Registration</span>
                </a>
                <a href="#line-flow" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">4</div>
                    <span class="text-tr-ink">LINE OAuth Flow</span>
                </a>
                <a href="#mlm-flow" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">5</div>
                    <span class="text-tr-ink">Network Member Creation</span>
                </a>
                <a href="#models" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">6</div>
                    <span class="text-tr-ink">Models & Database</span>
                </a>
                <a href="#middleware" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">7</div>
                    <span class="text-tr-ink">Middleware Protection</span>
                </a>
                <a href="#fixes" class="flex items-center p-3 rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    <div class="w-8 h-8 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">8</div>
                    <span class="text-tr-ink">การแก้ไขล่าสุด</span>
                </a>
            </div>
        </div>

        {{-- Section 1: Overview --}}
        <div id="overview" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-eye"></i>
                </div>
                1. ภาพรวมระบบการสมัครสมาชิก
            </h2>

            <div class="prose dark:prose-invert max-w-none">
                <p class="text-tr-muted mb-6">
                    ระบบการสมัครสมาชิกของ TP-Affiliate รองรับการสมัครหลายรูปแบบ โดยมีการเชื่อมต่อกับระบบสายงานอัตโนมัติ
                </p>
            </div>

            {{-- Flow Diagram --}}
            <div class="mt-6 p-6 rounded-xl bg-tr-raised">
                <h3 class="text-lg font-bold text-tr-ink mb-4">
                    <i class="fas fa-project-diagram mr-2"></i>
                    Architecture Overview
                </h3>

                <div class="flex flex-wrap justify-center items-center gap-4">
                    {{-- User --}}
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 text-tr-gold-ink rounded-full flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-user"></i>
                        </div>
                        <span class="mt-2 text-sm font-medium text-tr-ink">ผู้ใช้</span>
                    </div>

                    <div class="text-3xl text-tr-muted">→</div>

                    {{-- Registration Form --}}
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 text-tr-gold-ink rounded-xl flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <span class="mt-2 text-sm font-medium text-tr-ink">ฟอร์มสมัคร</span>
                    </div>

                    <div class="text-3xl text-tr-muted">→</div>

                    {{-- Controller --}}
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 text-tr-gold-ink rounded-xl flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-cogs"></i>
                        </div>
                        <span class="mt-2 text-sm font-medium text-tr-ink">Controller</span>
                    </div>

                    <div class="text-3xl text-tr-muted">→</div>

                    {{-- Database --}}
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 text-tr-gold-ink rounded-xl flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-database"></i>
                        </div>
                        <span class="mt-2 text-sm font-medium text-tr-ink">Database</span>
                    </div>

                    <div class="text-3xl text-tr-muted">→</div>

                    {{-- Dashboard --}}
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 text-tr-gold-ink rounded-full flex items-center justify-center text-3xl bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-tachometer-alt"></i>
                        </div>
                        <span class="mt-2 text-sm font-medium text-tr-ink">Dashboard</span>
                    </div>
                </div>
            </div>

            {{-- Registration Types --}}
            <div class="mt-8 grid md:grid-cols-2 gap-6">
                <div class="p-6 rounded-xl border-2 border-tr-info bg-tr-info-soft">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 text-tr-gold-ink rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-envelope text-xl"></i>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-tr-ink">Standard Registration</h4>
                            <p class="text-sm text-tr-muted">สมัครด้วย Email + Password</p>
                        </div>
                    </div>
                    <ul class="space-y-2 text-tr-muted text-sm">
                        <li><i class="fas fa-check text-tr-success mr-2"></i>กรอก ชื่อ, อีเมล, รหัสผ่าน</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>ใส่รหัสแนะนำ (optional)</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>Cloudflare Turnstile CAPTCHA</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>สร้าง User + สมาชิกสายงานอัตโนมัติ</li>
                    </ul>
                </div>

                <div class="p-6 rounded-xl border-2 border-tr-success bg-tr-success-soft">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 text-tr-gold-ink rounded-xl flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line">
                            <svg class="w-7 h-7" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-tr-ink">LINE OAuth Registration</h4>
                            <p class="text-sm text-tr-muted">สมัครผ่าน LINE Login</p>
                        </div>
                    </div>
                    <ul class="space-y-2 text-tr-muted text-sm">
                        <li><i class="fas fa-check text-tr-success mr-2"></i>เข้าสู่ระบบด้วย LINE Account</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>ดึงข้อมูลจาก LINE Profile</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>กรอกข้อมูลเพิ่มเติม (Email, Password)</li>
                        <li><i class="fas fa-check text-tr-success mr-2"></i>เชื่อมต่อ LINE OA อัตโนมัติ</li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- Section 2: Routes --}}
        <div id="routes" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-route"></i>
                </div>
                2. Routes & URLs
            </h2>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-tr-sunken">
                            <th class="px-4 py-3 text-left font-semibold text-tr-ink">Method</th>
                            <th class="px-4 py-3 text-left font-semibold text-tr-ink">URL</th>
                            <th class="px-4 py-3 text-left font-semibold text-tr-ink">Route Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-tr-ink">Controller</th>
                            <th class="px-4 py-3 text-left font-semibold text-tr-ink">คำอธิบาย</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line">
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-tr-success rounded font-mono text-xs bg-tr-success-soft">GET</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-tr-info">/register</td>
                            <td class="px-4 py-3 font-mono text-tr-gold-ink">register</td>
                            <td class="px-4 py-3 text-tr-muted">RegisterController@showRegistrationForm</td>
                            <td class="px-4 py-3 text-tr-muted">แสดงฟอร์มสมัครสมาชิก</td>
                        </tr>
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-tr-info rounded font-mono text-xs bg-tr-info-soft">POST</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-tr-info">/register</td>
                            <td class="px-4 py-3 font-mono text-tr-gold-ink">register</td>
                            <td class="px-4 py-3 text-tr-muted">RegisterController@register</td>
                            <td class="px-4 py-3 text-tr-muted">ประมวลผลการสมัคร</td>
                        </tr>
                        <tr class="hover:bg-tr-sunken bg-tr-success-soft">
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-tr-success rounded font-mono text-xs bg-tr-success-soft">GET</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-tr-info">/auth/line</td>
                            <td class="px-4 py-3 font-mono text-tr-gold-ink">line.login</td>
                            <td class="px-4 py-3 text-tr-muted">LineLoginController@redirect</td>
                            <td class="px-4 py-3 text-tr-muted">Redirect ไปหน้า LINE Login</td>
                        </tr>
                        <tr class="hover:bg-tr-sunken bg-tr-success-soft">
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-tr-success rounded font-mono text-xs bg-tr-success-soft">GET</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-tr-info">/auth/line/callback</td>
                            <td class="px-4 py-3 font-mono text-tr-gold-ink">line.callback</td>
                            <td class="px-4 py-3 text-tr-muted">LineLoginController@callback</td>
                            <td class="px-4 py-3 text-tr-muted">รับ callback จาก LINE</td>
                        </tr>
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-4 py-3">
                                <span class="px-2 py-1 text-tr-success rounded font-mono text-xs bg-tr-success-soft">GET</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-tr-info">/login</td>
                            <td class="px-4 py-3 font-mono text-tr-gold-ink">login</td>
                            <td class="px-4 py-3 text-tr-muted">LoginController@showLoginForm</td>
                            <td class="px-4 py-3 text-tr-muted">แสดงฟอร์มเข้าสู่ระบบ</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-6 p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                <div class="flex items-start">
                    <i class="fas fa-lightbulb text-tr-warning text-xl mr-3 mt-1"></i>
                    <div>
                        <h4 class="font-semibold text-tr-ink">Middleware ที่ใช้</h4>
                        <ul class="mt-2 text-sm text-tr-muted space-y-1">
                            <li><code class="px-2 py-1 rounded bg-tr-sunken">guest</code> - เฉพาะผู้ที่ยังไม่ได้ login</li>
                            <li><code class="px-2 py-1 rounded bg-tr-sunken">turnstile:register</code> - Cloudflare CAPTCHA verification</li>
                            <li><code class="px-2 py-1 rounded bg-tr-sunken">throttle.login</code> - Rate limiting</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 3: Standard Registration Flow --}}
        <div id="standard-flow" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                3. Standard Registration Flow (Email + Password)
            </h2>

            {{-- Step by Step --}}
            <div class="relative">
                {{-- Vertical Line --}}
                <div class="absolute left-6 top-0 bottom-0 w-0.5 hidden md:block bg-tr-navy"></div>

                {{-- Step 1 --}}
                <div class="relative pl-0 md:pl-16 pb-8">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">1</div>
                    <div class="rounded-xl p-6 border-2 border-tr-info bg-tr-info-soft">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-globe text-tr-info mr-2"></i>
                            ผู้ใช้เข้าหน้า /register
                        </h3>
                        <p class="text-tr-muted mb-4">
                            ผู้ใช้เข้าถึงหน้าสมัครสมาชิกผ่าน URL <code class="px-2 py-1 rounded bg-tr-sunken">/register</code>
                            หรือคลิกลิงก์ "สมัครสมาชิก" จากหน้า Login
                        </p>
                        <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                            <p class="text-sm text-tr-muted mb-2">URL รูปแบบที่รองรับ:</p>
                            <ul class="text-sm font-mono space-y-1">
                                <li class="text-tr-info">/register</li>
                                <li class="text-tr-info">/register?ref=ABC123 <span class="text-tr-muted">(มีรหัสแนะนำ)</span></li>
                            </ul>
                        </div>
                    </div>
                </div>

                {{-- Step 2 --}}
                <div class="relative pl-0 md:pl-16 pb-8">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">2</div>
                    <div class="rounded-xl p-6 border-2 border-tr-gold-line bg-tr-raised">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-file-alt text-tr-gold-ink mr-2"></i>
                            แสดงฟอร์มสมัครสมาชิก
                        </h3>
                        <p class="text-tr-muted mb-4">
                            <code class="px-2 py-1 rounded bg-tr-sunken">RegisterController@showRegistrationForm</code>
                            โหลด View และส่งข้อมูลไปแสดง
                        </p>
                        <div class="grid md:grid-cols-2 gap-4">
                            <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                                <h4 class="font-semibold text-tr-ink mb-2">ข้อมูลที่ส่งไป View:</h4>
                                <ul class="text-sm space-y-1 text-tr-muted">
                                    <li><i class="fas fa-code text-tr-gold-ink mr-1"></i> $referralCode - รหัสแนะนำ</li>
                                    <li><i class="fas fa-user text-tr-gold-ink mr-1"></i> $defaultSponsorName - ชื่อผู้แนะนำเริ่มต้น</li>
                                    <li><i class="fab fa-line text-tr-success mr-1"></i> $lineProfile - ข้อมูล LINE (ถ้ามี)</li>
                                    <li><i class="fas fa-gift text-tr-warning mr-1"></i> $signupRewards - รางวัลการสมัคร</li>
                                </ul>
                            </div>
                            <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                                <h4 class="font-semibold text-tr-ink mb-2">ฟิลด์ในฟอร์ม:</h4>
                                <ul class="text-sm space-y-1 text-tr-muted">
                                    <li><i class="fas fa-user text-tr-info mr-1"></i> name - ชื่อ-นามสกุล</li>
                                    <li><i class="fas fa-envelope text-tr-info mr-1"></i> email - อีเมล</li>
                                    <li><i class="fas fa-lock text-tr-info mr-1"></i> password - รหัสผ่าน</li>
                                    <li><i class="fas fa-lock text-tr-info mr-1"></i> password_confirmation</li>
                                    <li><i class="fas fa-gift text-tr-success mr-1"></i> referral_code (optional)</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Step 3 --}}
                <div class="relative pl-0 md:pl-16 pb-8">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">3</div>
                    <div class="rounded-xl p-6 border-2 border-tr-warning bg-tr-warning-soft">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-shield-alt text-tr-warning mr-2"></i>
                            Validation & CAPTCHA
                        </h3>
                        <p class="text-tr-muted mb-4">
                            ผู้ใช้กรอกข้อมูล → กด Submit → ระบบตรวจสอบ CAPTCHA และ Validate ข้อมูล
                        </p>
                        <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                            <h4 class="font-semibold text-tr-ink mb-2">Validation Rules:</h4>
                            <pre class="text-xs text-tr-gold p-3 rounded-lg overflow-x-auto bg-tr-navy">
$rules = [
    'name' => ['required', 'string', 'max:255'],
    'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
    'password' => ['required', 'confirmed', Password::defaults()],
    'referral_code' => ['nullable', 'string', 'exists:mlm_members,member_code'],
];</pre>
                        </div>
                    </div>
                </div>

                {{-- Step 4 --}}
                <div class="relative pl-0 md:pl-16 pb-8">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">4</div>
                    <div class="rounded-xl p-6 border-2 border-tr-success bg-tr-success-soft">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-user-plus text-tr-success mr-2"></i>
                            สร้าง User Account
                        </h3>
                        <p class="text-tr-muted mb-4">
                            ระบบสร้าง record ในตาราง <code class="px-2 py-1 rounded bg-tr-sunken">users</code>
                        </p>
                        <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                            <pre class="text-xs text-tr-gold p-3 rounded-lg overflow-x-auto bg-tr-navy">
$user = User::create([
    'name' => $validated['name'],
    'email' => $validated['email'],
    'password' => Hash::make($validated['password']),
    'role' => 'user',
    'menu_theme_preference' => 'arrow-x',
    'arrow_x_mode' => 'classic',
    // ... theme settings
]);

// ⚠️ CRITICAL: ตั้งค่า role หลัง create
// เพราะ role อยู่ใน $guarded
$user->role = 'user';
$user->save();</pre>
                        </div>
                        <div class="mt-4 p-3 rounded-lg border border-tr-danger bg-tr-danger-soft">
                            <p class="text-sm text-tr-danger">
                                <i class="fas fa-exclamation-triangle mr-2"></i>
                                <strong>สำคัญ:</strong> ต้องตั้งค่า role หลัง create() เพราะ role อยู่ใน $guarded
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Step 5 --}}
                <div class="relative pl-0 md:pl-16 pb-8">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">5</div>
                    <div class="rounded-xl p-6 border-2 border-tr-warning bg-tr-warning-soft">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-sitemap text-tr-warning mr-2"></i>
                            สร้างสมาชิกสายงาน
                        </h3>
                        <p class="text-tr-muted mb-4">
                            ระบบสร้าง record ในตาราง <code class="px-2 py-1 rounded bg-tr-sunken">mlm_members</code>
                            และจัดวางใน Tree Structure
                        </p>
                        <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                            <p class="text-sm text-tr-muted mb-2">ข้อมูลที่สร้าง:</p>
                            <ul class="text-sm space-y-1 text-tr-muted">
                                <li><i class="fas fa-id-badge text-tr-warning mr-1"></i> member_code - รหัสสมาชิกอัตโนมัติ</li>
                                <li><i class="fas fa-link text-tr-warning mr-1"></i> original_sponsor_id - ผู้แนะนำตรง</li>
                                <li><i class="fas fa-project-diagram text-tr-warning mr-1"></i> unilevel_sponsor_id - parent ใน Unilevel</li>
                                <li><i class="fas fa-code-branch text-tr-warning mr-1"></i> binary_sponsor_id - parent ใน Binary</li>
                                <li><i class="fas fa-crown text-tr-warning mr-1"></i> mlm_plan_id - แผนคอมมิชชัน</li>
                            </ul>
                        </div>
                    </div>
                </div>

                {{-- Step 6 --}}
                <div class="relative pl-0 md:pl-16">
                    <div class="absolute left-0 w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center text-lg font-bold hidden md:flex bg-tr-raised border border-tr-gold-line">6</div>
                    <div class="rounded-xl p-6 border-2 border-tr-info bg-tr-info-soft">
                        <h3 class="text-lg font-bold text-tr-ink mb-2">
                            <i class="fas fa-sign-in-alt text-tr-info mr-2"></i>
                            Login & Redirect
                        </h3>
                        <p class="text-tr-muted mb-4">
                            ระบบ Login ให้ผู้ใช้อัตโนมัติและ Redirect ไปหน้า User Dashboard
                        </p>
                        <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                            <pre class="text-xs text-tr-gold p-3 rounded-lg overflow-x-auto bg-tr-navy">
// Login user อัตโนมัติ
Auth::login($user);

// Redirect ไป User Dashboard
return redirect()->route('user.home')
    ->with('success', 'ลงทะเบียนสำเร็จ! ยินดีต้อนรับสู่ระบบสายงาน');</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 4: LINE OAuth Flow --}}
        <div id="line-flow" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                    </svg>
                </div>
                4. LINE OAuth Registration Flow
            </h2>

            {{-- LINE Flow Diagram --}}
            <div class="mb-8 p-6 rounded-xl bg-tr-success-soft">
                <div class="flex flex-wrap justify-center items-center gap-3 text-sm">
                    <div class="flex flex-col items-center">
                        <div class="w-16 h-16 text-tr-gold-ink rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-user text-2xl"></i>
                        </div>
                        <span class="mt-2 text-tr-ink font-medium">User</span>
                    </div>
                    <i class="fas fa-arrow-right text-tr-muted text-xl"></i>
                    <div class="flex flex-col items-center">
                        <div class="w-16 h-16 text-tr-gold-ink rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line">
                            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755z"/>
                            </svg>
                        </div>
                        <span class="mt-2 text-tr-ink font-medium">LINE Login</span>
                    </div>
                    <i class="fas fa-arrow-right text-tr-muted text-xl"></i>
                    <div class="flex flex-col items-center">
                        <div class="w-16 h-16 text-tr-gold-ink rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-exchange-alt text-2xl"></i>
                        </div>
                        <span class="mt-2 text-tr-ink font-medium">Callback</span>
                    </div>
                    <i class="fas fa-arrow-right text-tr-muted text-xl"></i>
                    <div class="flex flex-col items-center">
                        <div class="w-16 h-16 text-tr-gold-ink rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-file-alt text-2xl"></i>
                        </div>
                        <span class="mt-2 text-tr-ink font-medium">Register Form</span>
                    </div>
                    <i class="fas fa-arrow-right text-tr-muted text-xl"></i>
                    <div class="flex flex-col items-center">
                        <div class="w-16 h-16 text-tr-gold-ink rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-check text-2xl"></i>
                        </div>
                        <span class="mt-2 text-tr-ink font-medium">Complete</span>
                    </div>
                </div>
            </div>

            {{-- Two scenarios --}}
            <div class="grid md:grid-cols-2 gap-6">
                {{-- Existing User --}}
                <div class="p-6 rounded-xl border-2 border-tr-info bg-tr-info-soft">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                        <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-user-check"></i>
                        </div>
                        กรณีที่ 1: มี Account อยู่แล้ว
                    </h3>
                    <ol class="space-y-3 text-sm text-tr-muted">
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">1</span>
                            <span>User กด "เข้าสู่ระบบด้วย LINE"</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">2</span>
                            <span>Redirect ไป LINE Login Page</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">3</span>
                            <span>User ยืนยันตัวตนที่ LINE</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">4</span>
                            <span>LINE Callback → พบ User ในระบบ</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">✓</span>
                            <span class="font-semibold text-tr-success">Login สำเร็จ → ไป Dashboard</span>
                        </li>
                    </ol>
                </div>

                {{-- New User --}}
                <div class="p-6 rounded-xl border-2 border-tr-success bg-tr-success-soft">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                        <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-user-plus"></i>
                        </div>
                        กรณีที่ 2: ยังไม่มี Account
                    </h3>
                    <ol class="space-y-3 text-sm text-tr-muted">
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">1</span>
                            <span>User กด "สมัครด้วย LINE"</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">2</span>
                            <span>Redirect ไป LINE Login Page</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">3</span>
                            <span>User ยืนยันตัวตนที่ LINE</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">4</span>
                            <span>LINE Callback → ไม่พบ User</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">5</span>
                            <span>เก็บ LINE Profile ใน Session</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">6</span>
                            <span>Redirect ไปหน้า Register</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">7</span>
                            <span>กรอกข้อมูลเพิ่มเติม (Email, Password)</span>
                        </li>
                        <li class="flex items-start">
                            <span class="flex-shrink-0 w-6 h-6 text-tr-gold-ink rounded-full flex items-center justify-center text-xs mr-3 bg-tr-raised border border-tr-gold-line">✓</span>
                            <span class="font-semibold text-tr-success">สมัครสำเร็จ + เชื่อมต่อ LINE</span>
                        </li>
                    </ol>
                </div>
            </div>

            {{-- LINE Data Stored --}}
            <div class="mt-6 p-4 rounded-xl bg-tr-sunken">
                <h4 class="font-semibold text-tr-ink mb-3">
                    <i class="fas fa-database text-tr-success mr-2"></i>
                    ข้อมูล LINE ที่เก็บในระบบ
                </h4>
                <div class="grid md:grid-cols-2 gap-4 text-sm">
                    <div>
                        <p class="text-tr-muted mb-2">ใน Session (ชั่วคราว):</p>
                        <ul class="space-y-1 text-tr-muted">
                            <li><code class="px-1 rounded bg-tr-sunken">line_user_id</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_display_name</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_picture_url</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_access_token</code></li>
                        </ul>
                    </div>
                    <div>
                        <p class="text-tr-muted mb-2">ในตาราง users (ถาวร):</p>
                        <ul class="space-y-1 text-tr-muted">
                            <li><code class="px-1 rounded bg-tr-sunken">line_user_id</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_display_name</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_picture_url</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_linked_at</code></li>
                            <li><code class="px-1 rounded bg-tr-sunken">line_verified</code></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 5: MLM Member Creation --}}
        <div id="mlm-flow" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-sitemap"></i>
                </div>
                5. Network Member Creation Process
            </h2>

            {{-- Tree Types --}}
            <div class="grid md:grid-cols-2 gap-6 mb-8">
                {{-- Unilevel Tree --}}
                <div class="p-6 rounded-xl border-2 border-tr-info bg-tr-info-soft">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                        <i class="fas fa-layer-group text-tr-info mr-2"></i>
                        Unilevel Tree
                    </h3>
                    <p class="text-sm text-tr-muted mb-4">
                        โครงสร้างแบบ Unlimited Width - แนะนำได้ไม่จำกัดจำนวนคนใน Level เดียวกัน
                    </p>

                    {{-- Tree Diagram --}}
                    <div class="flex justify-center mb-4">
                        <div class="text-center">
                            <div class="w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center mx-auto mb-2 bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-user"></i>
                            </div>
                            <span class="text-xs text-tr-muted">Sponsor</span>
                            <div class="flex justify-center mt-4 space-x-4">
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto bg-tr-info-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user text-xs"></i>
                                    </div>
                                </div>
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto bg-tr-info-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user text-xs"></i>
                                    </div>
                                </div>
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto bg-tr-info-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow animate-pulse bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user-plus text-xs"></i>
                                    </div>
                                    <span class="text-xs text-tr-success font-bold">NEW</span>
                                </div>
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto bg-tr-info-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user text-xs"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg p-3 text-xs bg-tr-surface">
                        <p class="text-tr-muted mb-2">ข้อมูลที่บันทึก:</p>
                        <ul class="space-y-1 text-tr-muted">
                            <li><code class="px-1 rounded bg-tr-sunken">unilevel_sponsor_id</code> - Parent ใน tree</li>
                            <li><code class="px-1 rounded bg-tr-sunken">unilevel_level</code> - ระดับ (1, 2, 3...)</li>
                            <li><code class="px-1 rounded bg-tr-sunken">unilevel_path</code> - เส้นทาง (/1/5/12)</li>
                        </ul>
                    </div>
                </div>

                {{-- Binary Tree --}}
                <div class="p-6 rounded-xl border-2 border-tr-warning bg-tr-warning-soft">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                        <i class="fas fa-code-branch text-tr-warning mr-2"></i>
                        Binary Tree
                    </h3>
                    <p class="text-sm text-tr-muted mb-4">
                        โครงสร้างแบบ 2 ขา - วางได้เฉพาะซ้ายหรือขวา (spillover อัตโนมัติ)
                    </p>

                    {{-- Tree Diagram --}}
                    <div class="flex justify-center mb-4">
                        <div class="text-center">
                            <div class="w-12 h-12 text-tr-gold-ink rounded-full flex items-center justify-center mx-auto mb-2 bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-user"></i>
                            </div>
                            <span class="text-xs text-tr-muted">Sponsor</span>
                            <div class="flex justify-center mt-4 space-x-8">
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto transform -rotate-12 bg-tr-warning-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user text-xs"></i>
                                    </div>
                                    <span class="text-xs text-tr-muted">Left</span>
                                </div>
                                <div class="text-center">
                                    <div class="w-2 h-8 mx-auto transform rotate-12 bg-tr-warning-fill"></div>
                                    <div class="w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center shadow animate-pulse bg-tr-raised border border-tr-gold-line">
                                        <i class="fas fa-user-plus text-xs"></i>
                                    </div>
                                    <span class="text-xs text-tr-success font-bold">NEW</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg p-3 text-xs bg-tr-surface">
                        <p class="text-tr-muted mb-2">ข้อมูลที่บันทึก:</p>
                        <ul class="space-y-1 text-tr-muted">
                            <li><code class="px-1 rounded bg-tr-sunken">binary_parent_id</code> - Parent ใน tree</li>
                            <li><code class="px-1 rounded bg-tr-sunken">binary_position</code> - left / right</li>
                            <li><code class="px-1 rounded bg-tr-sunken">binary_path</code> - เส้นทาง (/left/right)</li>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Placement Strategy --}}
            <div class="p-6 rounded-xl bg-tr-sunken">
                <h4 class="font-semibold text-tr-ink mb-4">
                    <i class="fas fa-chess text-tr-gold-ink mr-2"></i>
                    Binary Placement Strategies
                </h4>
                <div class="grid md:grid-cols-3 gap-4 text-sm">
                    <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                        <h5 class="font-bold text-tr-ink mb-2">fill_level</h5>
                        <p class="text-tr-muted">เรียงเต็มชั้นก่อนไปชั้นถัดไป (BFS)</p>
                    </div>
                    <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                        <h5 class="font-bold text-tr-ink mb-2">balanced</h5>
                        <p class="text-tr-muted">วางในขาที่มีสมาชิกน้อยกว่า</p>
                    </div>
                    <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                        <h5 class="font-bold text-tr-ink mb-2">weak_leg</h5>
                        <p class="text-tr-muted">วางในขาที่มี PV น้อยกว่า</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 6: Models & Database --}}
        <div id="models" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-database"></i>
                </div>
                6. Models & Database Tables
            </h2>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                {{-- User Model --}}
                <div class="p-4 rounded-xl border border-tr-info bg-tr-info-soft">
                    <h3 class="font-bold text-tr-ink mb-3 flex items-center">
                        <i class="fas fa-user text-tr-info mr-2"></i>
                        User
                    </h3>
                    <p class="text-xs text-tr-muted mb-2">app/Models/User.php</p>
                    <p class="text-xs text-tr-muted mb-3">Table: users</p>
                    <div class="text-xs space-y-1">
                        <div class="flex justify-between">
                            <span class="text-tr-muted">id</span>
                            <span class="text-tr-info">bigint</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">name</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">email</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">password</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between px-1 rounded bg-tr-warning-soft">
                            <span class="text-tr-muted">role</span>
                            <span class="text-tr-warning">varchar (guarded)</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">line_user_id</span>
                            <span class="text-tr-success">varchar</span>
                        </div>
                    </div>
                </div>

                {{-- MlmMember Model --}}
                <div class="p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                    <h3 class="font-bold text-tr-ink mb-3 flex items-center">
                        <i class="fas fa-sitemap text-tr-warning mr-2"></i>
                        MlmMember
                    </h3>
                    <p class="text-xs text-tr-muted mb-2">app/Models/MlmMember.php</p>
                    <p class="text-xs text-tr-muted mb-3">Table: mlm_members</p>
                    <div class="text-xs space-y-1">
                        <div class="flex justify-between">
                            <span class="text-tr-muted">id</span>
                            <span class="text-tr-info">bigint</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">user_id</span>
                            <span class="text-tr-info">FK → users</span>
                        </div>
                        <div class="flex justify-between px-1 rounded bg-tr-danger-soft">
                            <span class="text-tr-muted">mlm_plan_id</span>
                            <span class="text-tr-danger">FK (NOT NULL)</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">member_code</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">original_sponsor_id</span>
                            <span class="text-tr-info">FK</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">unilevel_sponsor_id</span>
                            <span class="text-tr-info">FK</span>
                        </div>
                    </div>
                </div>

                {{-- MlmPlan Model --}}
                <div class="p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                    <h3 class="font-bold text-tr-ink mb-3 flex items-center">
                        <i class="fas fa-crown text-tr-gold-ink mr-2"></i>
                        MlmPlan
                    </h3>
                    <p class="text-xs text-tr-muted mb-2">app/Models/MlmPlan.php</p>
                    <p class="text-xs text-tr-muted mb-3">Table: mlm_plans</p>
                    <div class="text-xs space-y-1">
                        <div class="flex justify-between">
                            <span class="text-tr-muted">id</span>
                            <span class="text-tr-info">bigint</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">name</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">slug</span>
                            <span class="text-tr-info">varchar</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">type</span>
                            <span class="text-tr-info">enum</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">is_default</span>
                            <span class="text-tr-info">boolean</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-tr-muted">is_active</span>
                            <span class="text-tr-info">boolean</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ER Diagram --}}
            <div class="mt-6 p-4 rounded-xl bg-tr-sunken">
                <h4 class="font-semibold text-tr-ink mb-4">
                    <i class="fas fa-project-diagram text-tr-info mr-2"></i>
                    Entity Relationships
                </h4>
                <div class="flex flex-wrap items-center justify-center gap-4 text-sm">
                    <div class="px-4 py-2 text-tr-info rounded-lg font-mono bg-tr-info-soft">
                        User
                    </div>
                    <div class="text-tr-muted">
                        1 ←→ 1
                    </div>
                    <div class="px-4 py-2 text-tr-warning rounded-lg font-mono bg-tr-warning-soft">
                        MlmMember
                    </div>
                    <div class="text-tr-muted">
                        N ←→ 1
                    </div>
                    <div class="px-4 py-2 text-tr-gold-ink rounded-lg font-mono bg-tr-raised">
                        MlmPlan
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 7: Middleware Protection --}}
        <div id="middleware" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-shield-alt"></i>
                </div>
                7. Middleware Protection
            </h2>

            <div class="grid md:grid-cols-2 gap-6">
                {{-- Auth Flow --}}
                <div class="p-6 rounded-xl border border-tr-info bg-tr-info-soft">
                    <h3 class="font-bold text-tr-ink mb-4">
                        <i class="fas fa-lock text-tr-info mr-2"></i>
                        Authentication Flow
                    </h3>
                    <div class="space-y-3 text-sm">
                        <div class="flex items-center p-3 rounded-lg bg-tr-surface">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center mr-3 bg-tr-sunken">1</div>
                            <span class="text-tr-muted">Request เข้ามา</span>
                        </div>
                        <div class="flex items-center p-3 rounded-lg bg-tr-surface">
                            <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">2</div>
                            <span class="text-tr-muted">
                                <code class="px-1 rounded bg-tr-sunken">auth</code> middleware ตรวจสอบ login
                            </span>
                        </div>
                        <div class="flex items-center p-3 rounded-lg bg-tr-surface">
                            <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">3</div>
                            <span class="text-tr-muted">
                                <code class="px-1 rounded bg-tr-sunken">role:user</code> ตรวจสอบ role
                            </span>
                        </div>
                        <div class="flex items-center p-3 rounded-lg bg-tr-success-soft">
                            <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">✓</div>
                            <span class="text-tr-success font-medium">เข้าถึง Dashboard ได้</span>
                        </div>
                    </div>
                </div>

                {{-- CheckRole Middleware --}}
                <div class="p-6 rounded-xl border border-tr-gold-line bg-tr-raised">
                    <h3 class="font-bold text-tr-ink mb-4">
                        <i class="fas fa-user-shield text-tr-gold-ink mr-2"></i>
                        CheckRole Middleware
                    </h3>
                    <p class="text-sm text-tr-muted mb-4">
                        ไฟล์: <code class="px-2 py-1 rounded bg-tr-sunken">app/Http/Middleware/CheckRole.php</code>
                    </p>
                    <div class="rounded-lg p-4 border border-tr-border bg-tr-surface">
                        <pre class="text-xs text-tr-gold p-3 rounded-lg overflow-x-auto bg-tr-navy">
// ตรวจสอบ role ของ user
if ($user->role === $role) {
    return $next($request);
}

// ถ้า role ไม่ตรง → redirect
return redirect()->route('login')
    ->with('error', 'คุณไม่มีสิทธิ์เข้าถึง');</pre>
                    </div>
                    <div class="mt-4 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                        <p class="text-xs text-tr-warning">
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            <strong>สำคัญ:</strong> ถ้า user.role เป็น null จะ fail middleware นี้
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 8: Recent Fixes --}}
        <div id="fixes" class="rounded-xl p-6 mb-8 bg-tr-surface">
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center">
                <div class="w-10 h-10 text-tr-gold-ink rounded-lg flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line">
                    <i class="fas fa-wrench"></i>
                </div>
                8. การแก้ไขล่าสุด (Recent Fixes)
            </h2>

            <div class="space-y-6">
                {{-- Fix 1 --}}
                <div class="p-6 rounded-xl border-l-4 border-tr-danger bg-tr-danger-soft">
                    <div class="flex items-start">
                        <div class="flex-shrink-0 w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-bug"></i>
                        </div>
                        <div class="flex-1">
                            <h3 class="text-lg font-bold text-tr-ink mb-2">
                                Bug #1: Role ไม่ถูกตั้งค่า
                            </h3>
                            <p class="text-tr-muted mb-3">
                                <strong>ปัญหา:</strong> หลังสมัครสมาชิก user ไม่สามารถเข้า Dashboard ได้ เพราะ role เป็น null
                            </p>
                            <div class="rounded-lg p-4 mb-3 bg-tr-surface">
                                <p class="text-sm font-semibold text-tr-danger mb-2">สาเหตุ:</p>
                                <p class="text-sm text-tr-muted">
                                    <code class="px-1 rounded bg-tr-sunken">role</code> อยู่ใน
                                    <code class="px-1 rounded bg-tr-sunken">$guarded</code> ของ User model
                                    ทำให้ mass assignment ไม่ทำงาน → role = null ใน memory
                                </p>
                            </div>
                            <div class="rounded-lg p-4 bg-tr-success-soft">
                                <p class="text-sm font-semibold text-tr-success mb-2">วิธีแก้:</p>
                                <pre class="text-xs text-tr-gold p-3 rounded-lg overflow-x-auto bg-tr-navy">
$user = User::create($userData);

// ⚠️ CRITICAL: ตั้งค่า role หลัง create
$user->role = 'user';
$user->save();</pre>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Fix 2 --}}
                <div class="p-6 rounded-xl border-l-4 border-tr-warning bg-tr-warning-soft">
                    <div class="flex items-start">
                        <div class="flex-shrink-0 w-10 h-10 text-tr-gold-ink rounded-full flex items-center justify-center mr-4 bg-tr-raised border border-tr-gold-line">
                            <i class="fas fa-database"></i>
                        </div>
                        <div class="flex-1">
                            <h3 class="text-lg font-bold text-tr-ink mb-2">
                                Bug #2: MlmPlan ไม่มีข้อมูล
                            </h3>
                            <p class="text-tr-muted mb-3">
                                <strong>ปัญหา:</strong> การสมัคร error เพราะ mlm_plan_id เป็น NOT NULL แต่ไม่มี MlmPlan ในระบบ
                            </p>
                            <div class="rounded-lg p-4 mb-3 bg-tr-surface">
                                <p class="text-sm font-semibold text-tr-warning mb-2">สาเหตุ:</p>
                                <p class="text-sm text-tr-muted">
                                    MlmPlanSeeder เดิมใช้ <code class="px-1 rounded bg-tr-sunken">MlmPlan::query()->delete()</code>
                                    ลบ plans ทั้งหมด ทำให้ไม่มี plan สำหรับ registration
                                </p>
                            </div>
                            <div class="rounded-lg p-4 bg-tr-success-soft">
                                <p class="text-sm font-semibold text-tr-success mb-2">วิธีแก้:</p>
                                <ul class="text-sm text-tr-muted space-y-1">
                                    <li>1. แก้ไข MlmPlanSeeder ให้สร้าง Default Plan แทนการลบ</li>
                                    <li>2. เพิ่ม fallback ใน RegisterController ให้สร้าง Plan อัตโนมัติ</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Files Summary --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <h2 class="text-xl font-bold mb-6 flex items-center">
                <i class="fas fa-folder-open text-tr-gold mr-3"></i>
                ไฟล์ที่เกี่ยวข้องทั้งหมด
            </h2>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Controllers</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-file-code text-tr-gold mr-1"></i> RegisterController.php</li>
                        <li><i class="fas fa-file-code text-tr-gold mr-1"></i> LoginController.php</li>
                        <li><i class="fas fa-file-code text-tr-gold mr-1"></i> LineLoginController.php</li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Models</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-cube text-tr-gold mr-1"></i> User.php</li>
                        <li><i class="fas fa-cube text-tr-gold mr-1"></i> MlmMember.php</li>
                        <li><i class="fas fa-cube text-tr-gold mr-1"></i> MlmPlan.php</li>
                        <li><i class="fas fa-cube text-tr-gold mr-1"></i> LineOaSetting.php</li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Views</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-file-alt text-tr-gold mr-1"></i> auth/register.blade.php</li>
                        <li><i class="fas fa-file-alt text-tr-gold mr-1"></i> auth/login.blade.php</li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Routes</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-route text-tr-gold mr-1"></i> routes/web.php</li>
                        <li><i class="fas fa-route text-tr-gold mr-1"></i> routes/user.php</li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Middleware</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-shield-alt text-tr-gold mr-1"></i> CheckRole.php</li>
                        <li><i class="fas fa-shield-alt text-tr-gold mr-1"></i> VerifyCloudfareTurnstile.php</li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-tr-gold font-semibold mb-2">Seeders</h3>
                    <ul class="space-y-1 text-white/80">
                        <li><i class="fas fa-seedling text-tr-gold mr-1"></i> MlmPlanSeeder.php</li>
                        <li><i class="fas fa-seedling text-tr-gold mr-1"></i> DatabaseSeeder.php</li>
                    </ul>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
