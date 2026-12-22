{{-- 🔑 กล่องเชื่อมบัญชีเจ้าของเพจ — ใช้ทั้งตอนยังไม่เชื่อม และตอนเปลี่ยนบัญชี --}}
{{-- 🔗 ทางหลัก — กดปุ่มเดียวจบ ไม่ต้องไปก็อป token เอง
     (ทางวาง token มือยังอยู่ข้างล่าง เผื่อ OAuth มีปัญหา) --}}
<a href="{{ route('admin.fortune.pages.connect-oauth') }}" class="tr-btn tr-btn-primary mt-2"
   style="background:#1877F2; border-color:#1877F2; color:#fff;">
    <i class="fab fa-facebook"></i> Connect Facebook Page
</a>
<div class="tr-hint mt-2">
    กดแล้ว Facebook จะถามว่าอนุญาตให้แอปเข้าถึงเพจไหน — เลือกเพจแล้วกดอนุญาต ระบบดึงกุญแจของทุกเพจมาให้เอง<br>
    <span>Grants the app access to your Page, then the system retrieves and stores each Page token automatically.</span>
</div>

<details class="mt-4">
    <summary class="cursor-pointer text-sm text-tr-muted">
        หรือวาง User Access Token เอง (ทางสำรอง)
    </summary>
<form method="POST" action="{{ route('admin.fortune.pages.connect') }}" class="flex flex-wrap items-center gap-2 mt-2">
    @csrf
    <input type="password" name="facebook_user_token" required autocomplete="new-password" placeholder="วาง User Access Token ของเจ้าของเพจ" aria-label="User Access Token" class="tr-input flex-1 min-w-[260px] font-mono">
    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-link" aria-hidden="true"></i> เชื่อมบัญชี</button>
</form>

<div class="tr-hint mt-3">
    <strong>เอา token มาจากไหน:</strong>
    เข้า <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener noreferrer">Graph API Explorer</a>
    → เลือกแอปเดียวกับที่ใช้อยู่ → กด <em>Generate Access Token</em> → ติ๊กสิทธิ์
    <code>pages_show_list</code>, <code>pages_messaging</code>, <code>pages_manage_metadata</code>,
    <code>pages_read_engagement</code>,
    <code>pages_read_user_content</code>, <code>pages_manage_engagement</code>,
    <code>pages_manage_posts</code> → ก็อปมาวางที่ช่องนี้<br>
    <i class="fas fa-shield-halved" aria-hidden="true"></i> <strong>pages_read_user_content + pages_manage_engagement คือระบบกรองคอมเมนต์สแปม</strong> (อ่านคอมเมนต์ + ซ่อนคอมเมนต์) — ขาดไปจะตรวจเจอสแปมแต่ซ่อนไม่ได้<br>
    <i class="fas fa-calendar" aria-hidden="true"></i> <strong>pages_manage_posts คือการโพสดวงรายวัน/คอนเทนต์ลงหน้าเพจ</strong> — ขาดไปบอทยังตอบแชทได้ แต่เพจจะไม่มีโพสอัตโนมัติเลย<br>
    <i class="fas fa-hourglass-half" aria-hidden="true"></i> <strong>ไม่ต้องไปกด Extend เองที่ Access Token Debugger</strong> — ระบบแลกเป็นตัวอายุยาว (60 วัน) ให้อัตโนมัติตอนกดเชื่อม
    (token สดจาก Explorer อายุแค่ ~1 ชม. และกุญแจของเพจที่ขอด้วยตัวสั้นก็จะอายุสั้นตามไปด้วย)<br>
    <i class="fas fa-lock" aria-hidden="true"></i> ระบบเก็บแบบเข้ารหัสและไม่แสดงค่ากลับออกมาอีก · ถ้าหมดอายุแค่มาวางใหม่
</div>
</details>
