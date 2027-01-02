/** หน้ารอบโอนใน Thaiprompt: เลือกไฟล์ .txt → ตรวจกับรอบ → เปิดเว็บ SCB */
(() => {
  const source = document.getElementById('scb-batch-data');
  if (!source) return; // รอบปิดแล้ว หรือยังไม่ดาวน์โหลดไฟล์
  let batch;
  try { batch = JSON.parse(source.textContent); } catch { return; }

  const { verify, panel, baht } = globalThis.TpScb;
  const ui = panel('ส่งไฟล์ไป SCB');
  const toBase64 = (bytes) => {
    let s = '';
    for (let i = 0; i < bytes.length; i += 8192) s += String.fromCharCode(...bytes.subarray(i, i + 8192));
    return btoa(s);
  };
  const ask = (msg) => chrome.runtime.sendMessage(msg).catch(() => null);

  function start() {
    ui.clear();
    ui.line(`รอบ ${batch.ref} · ${batch.items.length} รายการ · ${baht(batch.total)}`);
    const pick = document.createElement('label');
    pick.className = 'pick';
    pick.textContent = 'เลือกไฟล์ .txt จากเทมเพลต SCB';
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = '.txt';
    input.addEventListener('change', () => input.files[0] && check(input.files[0]));
    pick.append(input);
    ui.body.append(pick);
  }

  async function check(file) {
    let bytes;
    try {
      bytes = new Uint8Array(await file.arrayBuffer());
    } catch {
      start();
      ui.line('อ่านไฟล์ไม่ได้ ลองเลือกใหม่', 'bad');
      return;
    }
    const { errors, warnings } = verify(bytes, batch);
    if (!/\.txt$/i.test(file.name)) errors.unshift('ต้องเป็นไฟล์ .txt');
    const status = errors.length ? null : await ask({ type: 'status', ref: batch.ref });

    start();
    ui.line(file.name);
    if (errors.length) {
      errors.forEach((e) => ui.line(e, 'bad'));
      ui.line('ไม่ส่งไฟล์นี้ให้ SCB');
      return;
    }
    if (!status) {
      ui.line('ส่วนขยายไม่ตอบ โหลดหน้านี้ใหม่แล้วลองอีกครั้ง', 'bad');
      return;
    }
    ui.line('พบบัญชีผู้รับและเลขอ้างอิงของรอบนี้ครบ', 'good');
    if (status.sentAt) warnings.unshift(`เคยใส่รอบนี้ในหน้า SCB แล้วเมื่อ ${new Date(status.sentAt).toLocaleString('th-TH')} ส่งซ้ำเงินอาจออกสองรอบ`);

    const send = document.createElement('button');
    if (warnings.length) {
      warnings.forEach((w) => ui.line(w, 'warn'));
      const ack = document.createElement('label');
      ack.className = 'ack';
      const box = document.createElement('input');
      box.type = 'checkbox';
      box.addEventListener('change', () => { send.disabled = !box.checked; });
      ack.append(box, 'ตรวจเองแล้ว ยืนยันให้ส่ง');
      ui.body.append(ack);
      send.disabled = true;
    }
    send.type = 'button';
    send.className = 'main';
    send.textContent = 'เปิด SCB แล้วส่งไฟล์';
    send.addEventListener('click', async () => {
      send.disabled = true;
      const ok = await ask({ type: 'queue', job: { name: file.name, data: toBase64(bytes), batch } });
      if (ok) ui.line('เปิดเว็บ SCB แล้ว เข้าสู่ระบบและไปที่หน้า Import Files', 'good');
      else { send.disabled = false; ui.line('ส่งไม่ได้ โหลดหน้านี้ใหม่แล้วลองอีกครั้ง', 'bad'); }
    });
    ui.body.append(send);
  }

  start();
})();
