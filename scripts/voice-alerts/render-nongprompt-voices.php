<?php

/**
 * 🔊 สร้างคลิปเสียงน้องพร้อม (ElevenLabs เสียง Mira) ของแจ้งเตือนในแอป — รันบนเซิร์ฟเวอร์ที่มี key ElevenLabs
 *
 *   php artisan tinker scripts/voice-alerts/render-nongprompt-voices.php
 *
 * ตัวแปรสภาพแวดล้อม (ไม่บังคับ):
 *   NP_CLIPS_JSON = ไฟล์ JSON {key: text} (ใช้แทน App\Support\NongPromptVoice::CLIPS ตอนที่เซิร์ฟเวอร์ยังไม่มีคลาสนี้)
 *   NP_ONLY       = key คั่นด้วยจุลภาค (สร้างเฉพาะบางคลิป)
 *   NP_OUT        = โฟลเดอร์ผลลัพธ์ (ค่าเริ่มต้น storage/app/voice-alerts)
 *
 * ⚠️ เสียเครดิต ElevenLabs ตามจำนวนตัวอักษร — สคริปต์เช็คโควต้าก่อน ไม่พอ = ไม่สร้างสักคลิป
 * ได้ไฟล์ mp3 แล้ว → แปลงเป็น wav ในเครื่องด้วย scripts/voice-alerts/to-app-sounds.sh
 */

use App\Services\Tts\ElevenLabsTtsProvider;

/** เสียงน้องพร้อม = "Mira - Natural Young Thai Female" (บัญชี Thaiprompt — ใช้เชิงพาณิชย์ได้) */
$voiceId = '0DvLL27RgqOF54UAnhGx';

$clips = [];
$json = getenv('NP_CLIPS_JSON');
if ($json && is_file($json)) {
    $clips = json_decode((string) file_get_contents($json), true) ?: [];
} elseif (class_exists(\App\Support\NongPromptVoice::class)) {
    foreach (\App\Support\NongPromptVoice::CLIPS as $key => $clip) {
        $clips[$key] = $clip['text'];
    }
}

$only = array_filter(array_map('trim', explode(',', (string) getenv('NP_ONLY'))));
if ($only !== []) {
    $clips = array_intersect_key($clips, array_flip($only));
}

if ($clips === []) {
    echo "ไม่มีคลิปให้สร้าง\n";

    return;
}

$out = rtrim((string) (getenv('NP_OUT') ?: storage_path('app/voice-alerts')), '/');
@mkdir($out, 0775, true);

$tts = app(ElevenLabsTtsProvider::class)->withModel('eleven_v3');
$need = array_sum(array_map(fn ($t) => mb_strlen($t), $clips));
$credits = $tts->credits();
echo "ต้องใช้ {$need} ตัวอักษร · เหลือ ".json_encode($credits['balance'])."\n";
if (is_int($credits['balance']) && $credits['balance'] < $need) {
    echo "โควต้าไม่พอ — ไม่สร้าง\n";

    return;
}

foreach ($clips as $key => $text) {
    $path = "{$out}/np_{$key}.mp3";
    if (is_file($path) && filesize($path) > 1000) {
        echo "ข้าม {$key} (มีแล้ว)\n";

        continue;
    }

    $result = $tts->synthesize($text, [
        'voice' => $voiceId,
        'output_path' => $path,
        'tuning' => ['language_code' => 'th', 'stability' => 0.5, 'similarity_boost' => 0.8],
    ]);
    echo ($result['success'] ? 'OK ' : 'FAIL ')."{$key} ".($result['error'] ?? '')."\n";
}
