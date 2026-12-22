<?php

namespace App\Services;

/**
 * เช็คสาขาแบบสดไม่สำเร็จ — ข้อความเป็นภาษาไทยที่แสดงให้ผู้ใช้ได้ และ code คือ HTTP status
 */
class LiveBranchException extends \RuntimeException {}
