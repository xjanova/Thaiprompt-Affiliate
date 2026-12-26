{{--
 | สไตล์ของใบประกาศ + หนังสือแต่งตั้งผู้จัดการเขต (2026-12-18)
 | ใช้ร่วมกันทั้งหน้าพิมพ์ (ออฟไลน์) และหน้าใบประกาศออนไลน์ — เป็น CSS ล้วน เพราะต้องคุมขนาดกระดาษ A4 ทีละมิลลิเมตร
 | (Tailwind คุมหน่วย mm / @page / container query ของงานพิมพ์ไม่ได้) · ทุกคลาสขึ้นต้น zc- กันชนกับหน้าอื่น
 | ใบประกาศใช้ container query (cqw) → ย่อ/ขยายตามความกว้างกล่อง ตัวอักษรอยู่ตำแหน่งเดิมบนลายเสมอ
 --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Trirong:wght@400;500;600;700&family=Charm:wght@700&family=Cinzel:wght@500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    :root {
        --zc-navy: #0b1b3f;
        --zc-navy-2: #16306b;
        --zc-gold: #b8902f;
        --zc-gold-2: #e6c66e;
        --zc-ink: #1b2440;
    }

    /* ───────────── ใบประกาศ (แนวนอน 3:2 ตามลายพื้นหลัง) ───────────── */
    .zc-cert {
        position: relative;
        width: 100%;
        aspect-ratio: 3 / 2;
        container-type: inline-size;
        background: #f8f1dc url('{{ asset('images/zone-appointment/cert-bg.jpg') }}') center / 100% 100% no-repeat;
        color: var(--zc-ink);
        font-family: 'Trirong', 'Sarabun', serif;
        overflow: hidden;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .zc-cert * { box-sizing: border-box; }
    .zc-abs { position: absolute; left: 0; right: 0; text-align: center; }

    .zc-cert .zc-logo { top: 5.4%; }
    .zc-cert .zc-logo img { height: 6.6cqw; width: auto; }

    .zc-cert .zc-title { top: 18.2%; font-weight: 700; font-size: 4.1cqw; line-height: 1.15; color: var(--zc-navy); letter-spacing: .02em; }
    .zc-cert .zc-title-en { top: 25.6%; font-family: 'Cinzel', serif; font-weight: 600; font-size: 1.32cqw; letter-spacing: .42em; color: var(--zc-gold); }
    .zc-cert .zc-no { top: 29.4%; font-family: 'Sarabun', sans-serif; font-size: .98cqw; letter-spacing: .06em; color: #5b6478; }

    .zc-cert .zc-intro { top: 33.4%; font-size: 1.56cqw; color: #2d3550; }
    /* ชื่อผู้รับ: กล่องสูงพอให้วรรณยุกต์ซ้อน (ปุ้ย ตั้ง ดิ์) และสระล่างไม่โดนตัด — ห้าม overflow:hidden กับข้อความไทย
       ขนาดตั้งต้นเลือกจากความยาวชื่อฝั่ง server (zc-name--md/sm/xs) แล้ว script ย่อเพิ่มถ้ายังล้นกรอบ */
    .zc-cert .zc-name {
        top: 37%; left: 15%; right: 15%; height: 12%;
        display: flex; align-items: center; justify-content: center;
        font-family: 'Charm', 'Trirong', serif; font-weight: 700; font-size: 5.2cqw; line-height: 1.6;
        color: var(--zc-navy);
        border-bottom: .14cqw solid transparent;
        border-image: linear-gradient(90deg, transparent, var(--zc-gold) 18%, var(--zc-gold-2) 50%, var(--zc-gold) 82%, transparent) 1;
        white-space: nowrap;
    }
    .zc-cert .zc-name.zc-name--md { font-size: 4.3cqw; }
    .zc-cert .zc-name.zc-name--sm { font-size: 3.5cqw; }
    .zc-cert .zc-name.zc-name--xs { font-size: 2.9cqw; }
    .zc-cert .zc-position { top: 50.2%; font-size: 1.62cqw; color: #2d3550; }
    .zc-cert .zc-position b { font-size: 2.3cqw; color: var(--zc-navy); font-weight: 700; }
    .zc-cert .zc-area { top: 56.4%; left: 16%; right: 16%; font-size: 1.42cqw; line-height: 1.5; color: #2d3550; }
    .zc-cert .zc-date { top: 61.6%; font-size: 1.32cqw; color: #4a5370; }

    /* ลายเซ็น CEO ด้านซ้ายของเหรียญ */
    .zc-cert .zc-sign { position: absolute; left: 11.5%; width: 27%; top: 64.8%; text-align: center; font-family: 'Sarabun', sans-serif; }
    .zc-cert .zc-sign .zc-sig-img { height: 5.6cqw; display: flex; align-items: flex-end; justify-content: center; }
    .zc-cert .zc-sign .zc-sig-img img { max-height: 5.6cqw; max-width: 90%; object-fit: contain; }
    .zc-cert .zc-sign .zc-line { border-top: .1cqw solid #7b6a3c; margin: .2cqw 8% .35cqw; }
    .zc-cert .zc-sign .zc-signer { font-size: 1.12cqw; font-weight: 600; color: var(--zc-navy); }
    .zc-cert .zc-sign .zc-signer-title { font-size: .86cqw; color: #5b6478; line-height: 1.35; }

    /* QR ตรวจสอบด้านขวาของเหรียญ */
    .zc-cert .zc-verify { position: absolute; right: 11.5%; width: 27%; top: 63.6%; text-align: center; font-family: 'Sarabun', sans-serif; }
    .zc-cert .zc-verify .zc-qr { width: 7.4cqw; height: 7.4cqw; margin: 0 auto; background: #fff; padding: .35cqw; border-radius: .4cqw; box-shadow: 0 0 0 .1cqw var(--zc-gold); }
    .zc-cert .zc-verify .zc-qr svg { width: 100%; height: 100%; display: block; }
    .zc-cert .zc-verify .zc-code { margin-top: .4cqw; font-size: .92cqw; font-weight: 700; letter-spacing: .12em; color: var(--zc-navy); }
    .zc-cert .zc-verify .zc-hint { font-size: .78cqw; color: #5b6478; }

    /* ตราในเหรียญทอง */
    .zc-cert .zc-medal { position: absolute; left: 50%; top: 77.6%; width: 8.2cqw; height: 8.2cqw; transform: translate(-50%, -50%); border-radius: 50%; display: flex; align-items: center; justify-content: center; }
    .zc-cert .zc-medal img { width: 72%; height: auto; filter: drop-shadow(0 .15cqw .2cqw rgba(80, 55, 0, .45)); opacity: .95; }

    /* ตราประทับ "เพิกถอนแล้ว" */
    .zc-void {
        position: absolute; left: 50%; top: 46%; transform: translate(-50%, -50%) rotate(-14deg);
        border: .5cqw double #c0262d; color: #c0262d; border-radius: 1cqw;
        padding: .6cqw 3cqw; font-family: 'Sarabun', sans-serif; font-weight: 700; font-size: 5cqw;
        background: rgba(255, 255, 255, .55); letter-spacing: .08em; white-space: nowrap; z-index: 5;
    }
    .zc-void small { display: block; font-size: 1.3cqw; letter-spacing: 0; text-align: center; font-weight: 600; }

    /* ───────────── หนังสือแต่งตั้ง (A4 แนวตั้ง) ───────────── */
    .zc-letter {
        position: relative;
        width: 210mm; min-height: 297mm;
        padding: 16mm 20mm 18mm 25mm;
        background: #fff; color: #111;
        font-family: 'Sarabun', sans-serif; font-size: 15.5px; line-height: 1.75;
        box-sizing: border-box;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
        overflow: hidden;
    }
    .zc-letter * { box-sizing: border-box; }
    .zc-letter::before {
        /* กรอบทองบางรอบหน้า */
        content: ''; position: absolute; inset: 7mm; border: 1.2px solid var(--zc-gold); pointer-events: none;
    }
    .zc-letter::after { content: ''; position: absolute; inset: 8.4mm; border: .5px solid rgba(184, 144, 47, .55); pointer-events: none; }
    .zc-letter .zc-head { display: flex; align-items: center; gap: 5mm; padding-bottom: 3.5mm; border-bottom: 2px solid var(--zc-navy); }
    .zc-letter .zc-head img { height: 13mm; width: auto; flex: none; }
    .zc-letter .zc-head .zc-org { line-height: 1.35; min-width: 0; }
    .zc-letter .zc-head .zc-org b { display: block; font-size: 16px; color: var(--zc-navy); white-space: nowrap; }
    .zc-letter .zc-head .zc-org span { font-size: 12.5px; color: #555; }
    .zc-letter .zc-head .zc-ref { margin-left: auto; text-align: right; font-size: 12.5px; color: #444; line-height: 1.5; white-space: nowrap; }
    .zc-letter .zc-gold-rule { height: 2px; background: linear-gradient(90deg, var(--zc-gold), var(--zc-gold-2), var(--zc-gold)); margin-top: 1mm; }

    .zc-letter h1 { text-align: center; font-size: 21px; font-weight: 700; margin: 7mm 0 0; color: var(--zc-navy); font-family: 'Trirong', serif; }
    .zc-letter .zc-sub { text-align: center; margin: 1mm 0 0; font-size: 15.5px; }
    .zc-letter .zc-sub b { font-weight: 700; }
    .zc-letter .zc-star { text-align: center; color: var(--zc-gold); letter-spacing: .6em; margin: 2mm 0 4mm; font-size: 12px; }

    .zc-letter p { margin: 0 0 2.2mm; text-align: left; }
    .zc-letter .zc-indent { text-indent: 12.5mm; }
    .zc-letter h2 { font-size: 15.5px; font-weight: 700; margin: 4mm 0 1.5mm; color: var(--zc-navy); }
    .zc-letter ol { margin: 0 0 2mm; padding-left: 8.5mm; }
    .zc-letter ol li { margin-bottom: 1mm; padding-left: 1mm; }
    .zc-letter table { width: 100%; border-collapse: collapse; margin: 1mm 0 3mm; font-size: 14px; line-height: 1.55; }
    .zc-letter th, .zc-letter td { border: .6pt solid #333; padding: 1.3mm 2.4mm; vertical-align: top; }
    .zc-letter th { background: #eef1f8; font-weight: 700; color: var(--zc-navy); }
    .zc-letter td.zc-n { text-align: center; white-space: nowrap; width: 14mm; }

    .zc-letter .zc-signs { display: grid; grid-template-columns: 1fr 1fr; gap: 10mm; margin-top: 8mm; break-inside: avoid; }
    .zc-letter .zc-signbox { text-align: center; line-height: 1.6; }
    .zc-letter .zc-signbox .zc-sig { height: 18mm; display: flex; align-items: flex-end; justify-content: center; }
    .zc-letter .zc-signbox .zc-sig img { max-height: 18mm; max-width: 60mm; object-fit: contain; }
    .zc-letter .zc-dots { display: inline-block; min-width: 48mm; border-bottom: 1px dotted #000; height: 1.1em; vertical-align: -.15em; }
    .zc-letter .zc-dots.sm { min-width: 28mm; }
    .zc-letter .zc-signbox .zc-role { font-weight: 600; color: var(--zc-navy); }
    .zc-letter .zc-signbox small { display: block; color: #555; font-size: 12.5px; margin-top: 1mm; }
    .zc-letter .zc-verifybar {
        display: flex; align-items: center; gap: 4mm; margin-top: 8mm; padding: 3mm 4mm;
        border: 1px solid #d9c48b; border-radius: 2mm; background: #fffaf0; font-size: 12.5px; line-height: 1.5; break-inside: avoid;
    }
    .zc-letter .zc-verifybar .zc-q { width: 21mm; height: 21mm; flex: none; }
    .zc-letter .zc-verifybar .zc-q svg { width: 100%; height: 100%; display: block; }
    .zc-letter .zc-verifybar a { color: var(--zc-navy); word-break: break-all; }
    .zc-letter .zc-void { font-size: 54px; border-width: 6px; top: 40%; padding: 4mm 12mm; border-radius: 4mm; }
    .zc-letter .zc-void small { font-size: 15px; }
</style>
