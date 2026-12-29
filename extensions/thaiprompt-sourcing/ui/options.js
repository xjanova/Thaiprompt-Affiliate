/**
 * หน้าตั้งค่า: ที่อยู่เว็บ โทเคน เครื่องนี้รับงานอัตโนมัติไหม และจ่ายเงินที่ Lazada ด้วยอะไร
 * โทเคนที่บันทึกแล้วไม่ถูกอ่านกลับมาแสดง บอกเพียงว่ามีอยู่แล้ว
 */
import { getSettings } from '../lib/store.js';
import { normalizeSite, originPattern } from '../lib/util.js';

const $ = (id) => document.getElementById(id);
let saved = await getSettings();

function showMessage(text, tone = '') {
  $('message').textContent = text;
  $('message').dataset.tone = tone;
}

const modeInput = (value) => document.querySelector(`input[name="mode"][value="${value}"]`);
const paymentInput = (value) => document.querySelector(`input[name="payment"][value="${value}"]`);

/** ค่าที่เลือกในฟอร์มตอนนี้ */
const chosen = () => ({
  enabled: modeInput('work').checked,
  payment: document.querySelector('input[name="payment"]:checked')?.value,
});

/** เครื่องที่ไม่สั่งซื้อแทนคนไม่ต้องเลือกวิธีจ่าย */
function showPayment() {
  $('payment').hidden = !modeInput('work').checked;
}

function showSaved() {
  modeInput(saved.enabled ? 'work' : 'pick').checked = true;
  paymentInput(saved.payment).checked = true;
  showPayment();
  $('site').value = saved.siteUrl;
  $('token').value = '';
  $('token').placeholder = saved.hasToken ? '••••••••••••' : '';
  $('token-hint').textContent = saved.hasToken
    ? 'บันทึกโทเคนไว้แล้ว เว้นว่างไว้เพื่อใช้ตัวเดิม'
    : 'คัดลอกจากหน้าจัดการในเว็บ แล้ววางที่นี่';
  $('admin').href = `${saved.siteUrl}/admin/lazada-hub/sourcing`;
}

async function send(command, values = {}) {
  const answer = await chrome.runtime.sendMessage({ command, ...values });
  if (!answer?.ok) throw new Error(answer?.error || 'ส่วนขยายไม่ตอบสนอง ลองใหม่อีกครั้ง');
  return answer.value;
}

/** บันทึกค่าในฟอร์ม ต้องเรียกจากการกดปุ่มโดยตรง เพราะ Chrome ให้ขอสิทธิ์ได้เฉพาะตอนนั้น */
async function save() {
  const siteUrl = normalizeSite($('site').value);
  const granted = await chrome.permissions.request({ origins: [originPattern(siteUrl)] });
  if (!granted) throw new Error('ยังไม่ได้บันทึก เพราะ Chrome ไม่ได้รับอนุญาตให้ติดต่อเว็บนี้');
  await send('saveSettings', { siteUrl, token: $('token').value, ...chosen() });
  saved = await getSettings();
  showSaved();
}

/** ทำงานหนึ่งอย่างโดยล็อกปุ่มไว้ กันกดซ้ำ */
async function run(progress, task) {
  const buttons = [$('save'), $('test')];
  const focused = document.activeElement;
  buttons.forEach((button) => { button.disabled = true; });
  showMessage(progress);
  try {
    showMessage(await task(), 'good');
  } catch (error) {
    showMessage(error.message, 'bad');
  } finally {
    buttons.forEach((button) => { button.disabled = false; });
    focused?.focus();
  }
}

document.querySelectorAll('input[name="mode"]').forEach((input) => input.addEventListener('change', showPayment));

$('form').addEventListener('submit', (event) => {
  event.preventDefault();
  run('กำลังบันทึก', async () => {
    await save();
    return 'บันทึกแล้ว';
  });
});

$('test').addEventListener('click', () => {
  run('กำลังทดสอบ', async () => {
    // โทเคนส่งไปได้เฉพาะเว็บที่บันทึกแล้ว ถ้าฟอร์มมีการแก้จึงบันทึกก่อนทดสอบ
    const { enabled, payment } = chosen();
    const changed = $('token').value !== '' || $('site').value.trim() !== saved.siteUrl
      || enabled !== saved.enabled || payment !== saved.payment;
    if (changed) await save();
    const { workerName } = await send('testConnection');
    const name = workerName ? ` ในชื่อ “${workerName}”` : '';
    return `${changed ? 'บันทึกแล้ว และ' : ''}เชื่อมต่อสำเร็จ${name}`;
  });
});

showSaved();
