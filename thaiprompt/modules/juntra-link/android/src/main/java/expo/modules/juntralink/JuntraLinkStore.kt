package expo.modules.juntralink

import android.os.SystemClock

/**
 * ตั๋วจากแอพจันทราที่ผ่านการตรวจผู้เรียกแล้ว — อยู่ในหน่วยความจำเท่านั้น ครั้งละใบ อายุ 5 นาที
 * (เท่าอายุตั๋วฝั่งเว็บจันทรา) ไม่ลงดิสก์ เพราะหลุดไปแล้วใครถือก็กดอนุญาตแทนได้
 */
object JuntraLinkStore {
  private const val TTL_MS = 5 * 60 * 1000L

  private var ticket: String? = null
  private var storedAt = 0L

  @Synchronized
  fun put(value: String) {
    ticket = value
    storedAt = SystemClock.elapsedRealtime()
  }

  @Synchronized
  fun peek(): String? {
    if (ticket != null && SystemClock.elapsedRealtime() - storedAt > TTL_MS) {
      ticket = null
    }
    return ticket
  }

  @Synchronized
  fun clear() {
    ticket = null
  }
}
