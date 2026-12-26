package expo.modules.juntralink

import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import java.security.MessageDigest

/**
 * แอพจันทราขออนุญาตเข้าสู่ระบบด้วยบัญชี Thaiprompt (เรียกด้วย startActivityForResult + extra "ticket")
 *
 * ตรวจผู้เรียกจากระบบปฏิบัติการเอง (callingPackage / launchedFromPackage — ปลอมจากฝั่งผู้เรียกไม่ได้)
 * แล้วตรวจลายเซ็นของแพ็กเกจนั้นกับคีย์จริงของแอพจันทรา · ผ่านแล้วจึงเก็บตั๋วไว้ในหน่วยความจำ
 * และเปิดหน้า thaiprompt://juntra-link ให้ลูกค้ากดอนุญาต
 *
 * หน้า juntra-link อ่านตั๋วจาก [JuntraLinkStore] เท่านั้น — ลิงก์ thaiprompt://juntra-link ที่เปิดจากเว็บ
 * จึงใส่ตั๋วของคนร้ายเข้ามาไม่ได้ (กันการหลอกให้ลูกค้ากดอนุญาตให้เครื่องของคนอื่น)
 */
class JuntraLinkActivity : Activity() {
  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)

    val ticket = intent?.getStringExtra(EXTRA_TICKET)
    val caller = callerPackage()
    if (ticket == null || !TICKET_PATTERN.matches(ticket) || caller == null || !isTrustedJuntra(caller)) {
      setResult(RESULT_CANCELED)
      finish()
      return
    }

    JuntraLinkStore.put(ticket)
    val open = Intent(Intent.ACTION_VIEW, Uri.parse("thaiprompt://juntra-link"))
      .setPackage(packageName)
      .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    try {
      startActivity(open)
      setResult(RESULT_OK)
    } catch (e: Exception) {
      JuntraLinkStore.clear()
      setResult(RESULT_CANCELED)
    }
    finish()
  }

  /** แพ็กเกจที่เปิดหน้านี้ ตามที่ระบบบอก — แอพจันทราใช้ startActivityForResult จึงได้ callingPackage เสมอ */
  private fun callerPackage(): String? {
    callingPackage?.let { return it }
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
      return launchedFromPackage
    }
    return null
  }

  private fun isTrustedJuntra(pkg: String): Boolean {
    if (pkg != JUNTRA_PACKAGE) return false
    return try {
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
        JUNTRA_CERT_SHA256.any {
          packageManager.hasSigningCertificate(pkg, hexToBytes(it), PackageManager.CERT_INPUT_SHA256)
        }
      } else {
        @Suppress("DEPRECATION")
        val signatures = packageManager.getPackageInfo(pkg, PackageManager.GET_SIGNATURES).signatures
        signatures != null && signatures.size == 1 &&
          JUNTRA_CERT_SHA256.any { MessageDigest.getInstance("SHA-256").digest(signatures[0].toByteArray()).contentEquals(hexToBytes(it)) }
      }
    } catch (e: PackageManager.NameNotFoundException) {
      false
    }
  }

  companion object {
    const val EXTRA_TICKET = "ticket"
    const val JUNTRA_PACKAGE = "com.xjanova.juntra"

    /**
     * ใบรับรองที่เซ็นแอพจันทรา (upload-keystore.jks alias juntra-upload — ใช้ทั้ง APK ตรงและ Play
     * เพราะตั้ง Play App Signing เป็น "ใช้คีย์ของตัวเอง" ดู juntra/docs/GOOGLE_PLAY.md)
     * เปลี่ยนคีย์เซ็นของแอพจันทราเมื่อไร ต้องเพิ่มค่าใหม่ที่นี่ก่อนปล่อยแอพจันทรารุ่นนั้น
     */
    val JUNTRA_CERT_SHA256 = listOf(
      "C71B0C9B328D8FE67A5F16163FC710108414560A2823FAF3460877CCCB059EDB",
    )

    private val TICKET_PATTERN = Regex("^[a-f0-9]{64}$")

    private fun hexToBytes(hex: String): ByteArray =
      ByteArray(hex.length / 2) { i -> hex.substring(i * 2, i * 2 + 2).toInt(16).toByte() }
  }
}
