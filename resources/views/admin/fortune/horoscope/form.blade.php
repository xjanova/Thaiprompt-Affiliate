{{-- ฟอร์มสร้าง/แก้ไขแคมเปญดวงรายวัน — โครง "ฟอร์ม" (create + edit ร่วมไฟล์) --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<x-royal.page-header :title="$pageTitle" icon="fa-calendar-day" sub="แพลตฟอร์ม · AI · เวลาโพส · prompt" :back="route('admin.fortune.horoscope.index')" />

<form method="POST" action="{{ $isEdit ? route('admin.fortune.horoscope.update', $campaign) : route('admin.fortune.horoscope.store') }}" x-data="horoscopeCampaignForm()" data-once>
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <div class="space-y-4 md:space-y-5">
        <section class="tr-card">
            <x-royal.section title="ข้อมูลทั่วไป" icon="fa-pen">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="f-name">ชื่อแคมเปญ <span class="req">*</span></label>
                    <input id="f-name" type="text" name="name" value="{{ old('name', $campaign->name) }}" placeholder="เช่น ดวงรายวัน หน้าเพจหลัก" class="tr-input" required>
                    @error('name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-description">คำอธิบาย</label>
                    <input id="f-description" type="text" name="description" value="{{ old('description', $campaign->description) }}" placeholder="คำอธิบายสั้นๆ" class="tr-input" >
                    @error('description')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
            </div>
            </x-royal.section>
        </section>
        <section class="tr-card">
            <x-royal.section title="แพลตฟอร์มที่จะโพส" icon="fa-tower-broadcast">
                <input type="hidden" name="use_fortune_settings_tokens" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="use_fortune_settings_tokens" value="1" x-model="useFortuneTokens" @checked(old('use_fortune_settings_tokens', $campaign->use_fortune_settings_tokens ?? true))>
                    <span><span class="block font-semibold">ใช้ Token จากการตั้งค่าดูดวง</span><span class="tr-help block">ดึง Facebook Page Token / LINE Channel Access Token จากหน้าตั้งค่าระบบดูดวงอัตโนมัติ</span></span>
                </label>
            <div class="grid lg:grid-cols-2 gap-4 mt-4 items-start">
                <div class="rounded-xl border border-tr-border p-4 space-y-3 min-w-0">
                <input type="hidden" name="post_to_facebook" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="post_to_facebook" value="1" x-model="postToFacebook" @checked(old('post_to_facebook', $campaign->post_to_facebook))>
                    <span><span class="block font-semibold">โพสลง Facebook Page</span></span>
                </label>
                <div x-show="postToFacebook && !useFortuneTokens" x-cloak class="space-y-3">
                <div>
                    <label class="tr-label" for="f-facebook_page_id">Facebook Page ID</label>
                    <input id="f-facebook_page_id" type="text" name="facebook_page_id" value="{{ old('facebook_page_id', $campaign->facebook_page_id) }}" placeholder="123456789" class="tr-input" >
                    @error('facebook_page_id')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-facebook_page_token">Page Access Token</label>
                    <input id="f-facebook_page_token" type="password" name="facebook_page_token" value="{{ old('facebook_page_token') }}" placeholder="{{ $isEdit && $campaign->facebook_page_token ? '••••••• (มีค่าอยู่แล้ว เว้นว่าง = ใช้ค่าเดิม)' : 'EAAx...' }}" class="tr-input" autocomplete="new-password">
                    @error('facebook_page_token')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                </div>
                <p class="tr-hint" x-show="postToFacebook && useFortuneTokens" x-cloak><i class="fas fa-circle-info" aria-hidden="true"></i> จะใช้ Token จากหน้าตั้งค่าดูดวงอัตโนมัติ</p>
                </div>

                <div class="rounded-xl border border-tr-border p-4 space-y-3 min-w-0">
                <input type="hidden" name="post_to_line" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="post_to_line" value="1" x-model="postToLine" @checked(old('post_to_line', $campaign->post_to_line))>
                    <span><span class="block font-semibold">โพสลง LINE OA (Broadcast)</span></span>
                </label>
                <div x-show="postToLine" x-cloak class="space-y-3">
                    <div class="tr-alert is-warning">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                        <div>
                            <strong>ข้อจำกัดโควต้า LINE Broadcast</strong>
                            <ul class="list-disc pl-5">
                                <li><strong>แพลนฟรี</strong>: ส่งได้ 500 ข้อความ/เดือน</li>
                                <li><strong>Light</strong>: 5,000 ข้อความ/เดือน</li>
                                <li><strong>Standard</strong>: 30,000 ข้อความ/เดือน</li>
                                <li>1 broadcast = จำนวนผู้ติดตาม × 1 ข้อความ</li>
                            </ul>
                            @if($isEdit && $campaign->post_to_line)
                                <p class="mt-1">ใช้ไปเดือนนี้: {{ $campaign->line_used_this_month }}/{{ $campaign->line_monthly_quota }} (เหลือ {{ $campaign->line_quota_remaining }})</p>
                            @endif
                        </div>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="tr-label" for="f-line_monthly_quota">โควต้าต่อเดือน</label>
                    <input id="f-line_monthly_quota" type="number" name="line_monthly_quota" value="{{ old('line_monthly_quota', $campaign->line_monthly_quota ?? 500) }}" placeholder="500" class="tr-input" min="0" step="1">
                    @error('line_monthly_quota')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-line_quota_warning_threshold">เตือนเมื่อเหลือน้อยกว่า</label>
                    <input id="f-line_quota_warning_threshold" type="number" name="line_quota_warning_threshold" value="{{ old('line_quota_warning_threshold', $campaign->line_quota_warning_threshold ?? 50) }}" placeholder="50" class="tr-input" min="0" step="1">
                    @error('line_quota_warning_threshold')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                    </div>
                </div>
                <div x-show="postToLine && !useFortuneTokens" x-cloak>
                <div>
                    <label class="tr-label" for="f-line_channel_access_token">LINE Channel Access Token</label>
                    <input id="f-line_channel_access_token" type="password" name="line_channel_access_token" value="{{ old('line_channel_access_token') }}" placeholder="{{ $isEdit && $campaign->line_channel_access_token ? '••••••• (มีค่าอยู่แล้ว เว้นว่าง = ใช้ค่าเดิม)' : 'Token...' }}" class="tr-input" autocomplete="new-password">
                    @error('line_channel_access_token')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                </div>
                <p class="tr-hint" x-show="postToLine && useFortuneTokens" x-cloak><i class="fas fa-circle-info" aria-hidden="true"></i> จะใช้ Token จากหน้าตั้งค่าดูดวงอัตโนมัติ</p>
                </div>
            </div>
            </x-royal.section>
        </section>
        <section class="tr-card">
            <x-royal.section title="AI สร้างคำทำนายและรูป" icon="fa-robot">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="f-ai_text_provider">AI สร้างคำทำนาย</label>
                    <select id="f-ai_text_provider" name="ai_text_provider" class="tr-select">
                        <option value="auto" @selected(old('ai_text_provider', $campaign->ai_text_provider) === 'auto')>อัตโนมัติ (ลอง key ทุกตัว)</option>
                        <option value="openai" @selected(old('ai_text_provider', $campaign->ai_text_provider) === 'openai')>OpenAI (GPT)</option>
                        <option value="gemini" @selected(old('ai_text_provider', $campaign->ai_text_provider) === 'gemini')>Google Gemini</option>
                        <option value="typhoon" @selected(old('ai_text_provider', $campaign->ai_text_provider) === 'typhoon')>Typhoon (ไทย)</option>
                        <option value="deepseek" @selected(old('ai_text_provider', $campaign->ai_text_provider) === 'deepseek')>DeepSeek</option>
                    </select>
                    <p class="tr-help">"อัตโนมัติ" จะ rotate key ตามที่ตั้งค่าในระบบ FortuneAI</p>
                </div>
                <div>
                    <label class="tr-label" for="f-ai_image_provider">AI สร้างรูปภาพ</label>
                    <select id="f-ai_image_provider" name="ai_image_provider" class="tr-select">
                        <option value="pollinations" @selected(old('ai_image_provider', $campaign->ai_image_provider) === 'pollinations')>Pollinations (ฟรี)</option>
                        <option value="openai" @selected(old('ai_image_provider', $campaign->ai_image_provider) === 'openai')>OpenAI (gpt-image-2.6)</option>
                        <option value="huggingface" @selected(old('ai_image_provider', $campaign->ai_image_provider) === 'huggingface')>Hugging Face (ฟรี)</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="f-ai_image_model">Image Model</label>
                    <input id="f-ai_image_model" type="text" name="ai_image_model" value="{{ \App\Support\OpenAiImageModels::replacementFor((string) old('ai_image_model', $campaign->ai_image_model ?? 'flux')) }}" placeholder="flux" class="tr-input" >
                    @error('ai_image_model')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-image_size">ขนาดรูป</label>
                    <select id="f-image_size" name="image_size" class="tr-select">
                        <option value="1024x1024" @selected(old('image_size', $campaign->image_size) === '1024x1024')>1024x1024 (สี่เหลี่ยม)</option>
                        <option value="1024x768" @selected(old('image_size', $campaign->image_size) === '1024x768')>1024x768 (แนวนอน)</option>
                        <option value="768x1024" @selected(old('image_size', $campaign->image_size) === '768x1024')>768x1024 (แนวตั้ง)</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="f-image_style">สไตล์รูปภาพ</label>
                    <input id="f-image_style" type="text" name="image_style" value="{{ old('image_style', $campaign->image_style) }}" placeholder="เช่น thai-zodiac, mystical, anime" class="tr-input" >
                    @error('image_style')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="grid md:grid-cols-2 gap-3 mt-4">
                <div>
                <input type="hidden" name="include_image" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="include_image" value="1" @checked(old('include_image', $campaign->include_image ?? true))>
                    <span><span class="block font-semibold">สร้างรูปภาพ AI</span></span>
                </label>
                </div>
                <div>
                <input type="hidden" name="include_lucky_info" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="include_lucky_info" value="1" @checked(old('include_lucky_info', $campaign->include_lucky_info ?? true))>
                    <span><span class="block font-semibold">แทรกสีมงคล / เลขมงคล / ทิศมงคล</span></span>
                </label>
                </div>
            </div>
            </x-royal.section>
        </section>
        <section class="tr-card">
            <x-royal.section title="เวลาและกำหนดการ" icon="fa-clock">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="f-schedule_time">เวลาโพส</label>
                    <input id="f-schedule_time" type="time" name="schedule_time" value="{{ old('schedule_time', $campaign->schedule_time ?? '06:00') }}" placeholder="" class="tr-input" >
                    @error('schedule_time')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-timezone">Timezone</label>
                    <select id="f-timezone" name="timezone" class="tr-select">
                        <option value="Asia/Bangkok" @selected(old('timezone', $campaign->timezone) === 'Asia/Bangkok')>Asia/Bangkok (ICT +7)</option>
                        <option value="UTC" @selected(old('timezone', $campaign->timezone) === 'UTC')>UTC</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="f-post_format">รูปแบบโพส</label>
                    <select id="f-post_format" name="post_format" class="tr-select">
                        <option value="combined" @selected(old('post_format', $campaign->post_format) === 'combined')>รวม 7 วันเป็น 1 โพส</option>
                        <option value="single" @selected(old('post_format', $campaign->post_format) === 'single')>แยก 7 โพส (แต่ละวันเกิด)</option>
                    </select>
                </div>
            </div>
            <div class="mt-4">
                <span class="tr-label">วันที่โพส (เว้นว่าง = ทุกวัน)</span>
                @php $activeDays = old('active_days', $campaign->active_days ?? []); @endphp
                <div class="flex flex-wrap gap-2">
                    @foreach(\App\Models\FortuneHoroscopeCampaign::THAI_DAYS as $idx => $dayName)
                        @continue($idx > 6){{-- วันที่โพสคือวันตามปฏิทิน 0-6 (พุธกลางคืนใช้กับวันเกิดเท่านั้น) --}}
                        <label class="tr-option w-auto">
                            <input type="checkbox" class="tr-check" name="active_days[]" value="{{ $idx }}" @checked(is_array($activeDays) && in_array($idx, $activeDays))>
                            <span>{{ $dayName }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="mt-4">
                <span class="tr-label">วันเกิดที่สร้างคำทำนาย (เว้นว่าง = ทุกวันเกิด)</span>
                @php $targetBirthDays = old('target_birth_days', $campaign->target_birth_days ?? []); @endphp
                <div class="flex flex-wrap gap-2">
                    @foreach(\App\Models\FortuneHoroscopeCampaign::THAI_DAYS as $idx => $dayName)
                        <label class="tr-option w-auto">
                            <input type="checkbox" class="tr-check" name="target_birth_days[]" value="{{ $idx }}" @checked(is_array($targetBirthDays) && in_array($idx, $targetBirthDays))>
                            <span>{{ $dayName }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            </x-royal.section>
        </section>
        <section class="tr-card">
            <x-royal.section title="การตลาดอัจฉริยะ" icon="fa-bullhorn" hint="AI สร้าง hashtags, CTA และข้อความชวนมีส่วนร่วมให้ทุกโพส">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="f-page_name">ชื่อเพจ / แบรนด์</label>
                    <input id="f-page_name" type="text" name="page_name" value="{{ old('page_name', $campaign->page_name) }}" placeholder="เช่น แม่หมอจันทรา" class="tr-input" >
                    <p class="tr-help">ใช้สร้าง #hashtag แบรนด์อัตโนมัติ</p>
                    @error('page_name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="f-page_mention">@mention เพจ (สำหรับ CTA)</label>
                    <input id="f-page_mention" type="text" name="page_mention" value="{{ old('page_mention', $campaign->page_mention) }}" placeholder="เช่น @แม่หมอจันทรา" class="tr-input" >
                    @error('page_mention')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="space-y-3 mt-4">
                <div>
                <input type="hidden" name="enable_auto_hashtags" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="enable_auto_hashtags" value="1" x-model="enableAutoHashtags" @checked(old('enable_auto_hashtags', $campaign->enable_auto_hashtags ?? true))>
                    <span><span class="block font-semibold">Smart Hashtags อัตโนมัติ</span><span class="tr-help block">AI สร้าง hashtags ตามวัน/เดือน/เทรนด์ เช่น #ดวงรายวัน #คนเกิดวันจันทร์ #ดวง2569</span></span>
                </label>
                <div x-show="enableAutoHashtags" x-cloak class="mt-2">
                <div>
                    <label class="tr-label" for="f-custom_hashtags">Custom Hashtags เพิ่มเติม (ใส่ทุกโพส)</label>
                    <textarea id="f-custom_hashtags" name="custom_hashtags" rows="2" class="tr-textarea" placeholder="#แม่หมอจันทรา #ดูดวงออนไลน์ #หมอดูAI">{{ old('custom_hashtags', $campaign->custom_hashtags) }}</textarea>
                    <p class="tr-help">คั่นด้วยช่องว่างหรือเครื่องหมาย , (จะเติม # ให้อัตโนมัติ)</p>
                </div>
                </div>
                </div>
                <div>
                <input type="hidden" name="enable_engagement_hooks" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="enable_engagement_hooks" value="1" @checked(old('enable_engagement_hooks', $campaign->enable_engagement_hooks ?? true))>
                    <span><span class="block font-semibold">Engagement Hooks (ข้อความกระตุ้น)</span><span class="tr-help block">เพิ่มข้อความชวนคอมเมนต์/แชร์/แท็กเพื่อน เช่น "คนเกิดวันจันทร์ คอมเมนต์บอกหน่อย ตรงไหม?"</span></span>
                </label>
                </div>
                <div>
                <input type="hidden" name="enable_cta" value="0">
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" name="enable_cta" value="1" x-model="enableCta" @checked(old('enable_cta', $campaign->enable_cta ?? true))>
                    <span><span class="block font-semibold">Call-to-Action (CTA)</span><span class="tr-help block">เพิ่มข้อความชวนทักมาดูดวงส่วนตัว เช่น "อยากรู้ดวงละเอียดกว่านี้? ทักมาเลย"</span></span>
                </label>
                <div x-show="enableCta" x-cloak class="mt-2">
                <div>
                    <label class="tr-label" for="f-cta_text">ข้อความ CTA กำหนดเอง (เว้นว่าง = ใช้ default)</label>
                    <textarea id="f-cta_text" name="cta_text" rows="2" class="tr-textarea" placeholder="อยากรู้ดวงละเอียดกว่านี้? ทักมาเลย @เพจ">{{ old('cta_text', $campaign->cta_text) }}</textarea>
                </div>
                </div>
                </div>
            </div>
            <div class="tr-alert mt-4">
                <i class="fas fa-hashtag" aria-hidden="true"></i>
                <div>
                    <strong>ตัวอย่าง Hashtags ที่จะถูกสร้างอัตโนมัติ</strong>
                    <p>#ดวงรายวัน #ดูดวง #โหราศาสตร์ไทย #หมอดู #คนเกิดวันจันทร์ #ดวงวันจันทร์ #วันศุกร์ #ดวงกุมภาพันธ์ #ดวง2569 #ดวงดี #โชคลาภ #สีมงคล #ดูดวงฟรี #TGIF</p>
                    <p class="tr-hint">Hashtags จะเปลี่ยนตามวัน/เดือน/เทรนด์อัตโนมัติทุกโพส (สูงสุด 30 tags)</p>
                </div>
            </div>
            </x-royal.section>
        </section>
        <section class="tr-card">
            <x-royal.section title="Prompt Templates" icon="fa-file-lines">
                <div>
                    <label class="tr-label" for="f-text_prompt_template">Prompt สร้างคำทำนาย (Text)</label>
                    <textarea id="f-text_prompt_template" name="text_prompt_template" rows="8" class="tr-textarea" placeholder="สร้างคำทำนายดวงรายวัน...">{{ old('text_prompt_template', $campaign->text_prompt_template) }}</textarea>
                    <p class="tr-help">ตัวแปรที่ใช้ได้: <code class="tr-code">{target_date}</code> วันที่เป้าหมาย, <code class="tr-code">{birth_day_name}</code> ชื่อวันเกิด, <code class="tr-code">{main_planet}</code> ดาวประจำวัน, <code class="tr-code">{element}</code> ธาตุ, <code class="tr-code">{lucky_color}</code> สีมงคล, <code class="tr-code">{friend_planets}</code> ดาวมิตร, <code class="tr-code">{enemy_planets}</code> ดาวศัตรู, <code class="tr-code">{planet_positions}</code> ตำแหน่งดาว</p>
                </div>
            <div class="mt-4">
                <div>
                    <label class="tr-label" for="f-image_prompt_template">Prompt สร้างรูปภาพ (Image)</label>
                    <textarea id="f-image_prompt_template" name="image_prompt_template" rows="4" class="tr-textarea" placeholder="Thai astrology zodiac card...">{{ old('image_prompt_template', $campaign->image_prompt_template) }}</textarea>
                    <p class="tr-help">ตัวแปรที่ใช้ได้: <code class="tr-code">{birth_day_name}</code>, <code class="tr-code">{main_planet}</code>, <code class="tr-code">{element}</code>, <code class="tr-code">{lucky_color}</code>, <code class="tr-code">{image_style}</code></p>
                </div>
            </div>
            <div class="grid md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label class="tr-label" for="f-post_header_template">Header โพส</label>
                    <textarea id="f-post_header_template" name="post_header_template" rows="3" class="tr-textarea" placeholder="ดวงรายวัน {target_date}">{{ old('post_header_template', $campaign->post_header_template) }}</textarea>
                </div>
                <div>
                    <label class="tr-label" for="f-post_footer_template">Footer โพส</label>
                    <textarea id="f-post_footer_template" name="post_footer_template" rows="3" class="tr-textarea" placeholder="#ดวงรายวัน #ดูดวง">{{ old('post_footer_template', $campaign->post_footer_template) }}</textarea>
                </div>
            </div>
            </x-royal.section>
        </section>
    </div>

    <x-royal.savebar :label="$isEdit ? 'บันทึกการแก้ไข' : 'สร้างแคมเปญ'" :cancel="route('admin.fortune.horoscope.index')" />
</form>
@endsection

@push('scripts')
<script>
// state ของฟอร์มแคมเปญดวงรายวัน — toggle แสดง/ซ่อนช่อง token + section ย่อย
function horoscopeCampaignForm() {
    return {
        postToFacebook: {{ old('post_to_facebook', $campaign->post_to_facebook) ? 'true' : 'false' }},
        postToLine: {{ old('post_to_line', $campaign->post_to_line) ? 'true' : 'false' }},
        useFortuneTokens: {{ old('use_fortune_settings_tokens', $campaign->use_fortune_settings_tokens ?? true) ? 'true' : 'false' }},
        enableAutoHashtags: {{ old('enable_auto_hashtags', $campaign->enable_auto_hashtags ?? true) ? 'true' : 'false' }},
        enableCta: {{ old('enable_cta', $campaign->enable_cta ?? true) ? 'true' : 'false' }},
    };
}
</script>
@endpush
