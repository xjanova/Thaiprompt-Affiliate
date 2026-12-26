package expo.modules.juntralink

import android.content.Intent
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition

/**
 * ให้หน้า juntra-link (JS) อ่านตั๋วที่ผ่านการตรวจแล้ว และพาลูกค้ากลับแอพจันทราหลังกดเสร็จ
 */
class JuntraLinkModule : Module() {
  override fun definition() = ModuleDefinition {
    Name("JuntraLink")

    // ตั๋วที่รอให้ลูกค้ากดอนุญาต (null = ไม่มีคำขอ / หมดอายุ)
    Function("pendingTicket") {
      JuntraLinkStore.peek()
    }

    // ตั๋วถูกส่งให้เซิร์ฟเวอร์แล้ว หรือลูกค้าไม่อนุญาต — ห้ามใช้ซ้ำ
    Function("clear") {
      JuntraLinkStore.clear()
    }

    // เปิดแอพจันทรากลับขึ้นมา (แอพจันทราถามผลกับเว็บเองตอนกลับมาอยู่หน้าจอ)
    Function("returnToJuntra") {
      val context = appContext.reactContext ?: return@Function false
      val launch = context.packageManager.getLaunchIntentForPackage(JuntraLinkActivity.JUNTRA_PACKAGE)
        ?: return@Function false
      launch.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
      try {
        (appContext.currentActivity ?: context).startActivity(launch)
        true
      } catch (e: Exception) {
        false
      }
    }
  }
}
