/**
 * เดินหน้าในแท็บทำงานทีละหน้า พร้อมหยุดเมื่อ Lazada ขอยืนยันตัวตนหรือหลุดจากระบบ
 */
import { JobError, sleep } from '../lib/util.js';
import { openInWorkerTab } from '../lib/tab.js';

const POLL_MS = 500;

export function createWalker({ classifyUrl, isLazadaUrl }) {
  /** @param {number} deadline เวลาที่ต้องเลิกรอ */
  return function walker(deadline) {
    let tabId = null;

    async function guard() {
      let tab;
      try {
        tab = await chrome.tabs.get(tabId);
      } catch {
        throw new JobError('network', 'แท็บทำงานถูกปิดระหว่างทำงาน');
      }
      if (classifyUrl(tab.url) === 'captcha') {
        throw new JobError('captcha', 'Lazada ขอให้ยืนยันตัวตน', 'https://www.lazada.co.th/');
      }
      if (/\/user\/login|\/login/.test(new URL(tab.url || 'about:blank').pathname)) {
        throw new JobError('login', 'Lazada บนเครื่องนี้หลุดออกจากระบบ กรุณาล็อกอินใหม่');
      }
      return tab;
    }

    async function run(func, ...args) {
      const job = chrome.scripting.executeScript({ target: { tabId }, world: 'MAIN', func, args }).catch(() => null);
      return (await Promise.race([job, sleep(8_000)]))?.[0]?.result ?? null;
    }

    return {
      async open(url) {
        tabId = await openInWorkerTab(url, isLazadaUrl);
        // หน้าที่ซ่อนอยู่ถูก Chrome หน่วงจนเมนูเลือกไม่เปิด
        await chrome.tabs.update(tabId, { active: true });
      },
      guard,
      run,
      /** รอจนฟังก์ชันคืนค่าที่ผ่านเงื่อนไข */
      async until(func, args, accept, failure, timeoutMs = 20_000) {
        const end = Math.min(deadline, Date.now() + timeoutMs);
        while (Date.now() < end) {
          await guard();
          const value = await run(func, ...args);
          if (value !== null && accept(value)) return value;
          await sleep(POLL_MS);
        }
        throw failure;
      },
    };
  };
}
