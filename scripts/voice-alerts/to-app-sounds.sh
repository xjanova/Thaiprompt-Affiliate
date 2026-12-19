#!/usr/bin/env bash
# 🔊 แปลงคลิปน้องพร้อม (mp3 จาก render-nongprompt-voices.php) → เสียงแจ้งเตือนของแอป
#
#   bash scripts/voice-alerts/to-app-sounds.sh <โฟลเดอร์ mp3>
#
# ผลลัพธ์: thaiprompt/assets/sounds/np_{key}.wav
#   - เสียง "ติ๊ง-ต่อง" สั้นๆ นำหน้า (ให้หันมาฟังก่อนน้องพร้อมพูด) + เว้น 0.12 วิ
#   - WAV PCM 16-bit mono 22.05 kHz (Android res/raw + iOS เล่นได้ทั้งคู่ · iOS จำกัดเสียงแจ้งเตือน ≤ 30 วิ)
#   - ปรับความดังให้เท่ากันทุกคลิป (loudnorm −16 LUFS)
set -euo pipefail

SRC="${1:?ระบุโฟลเดอร์ไฟล์ np_*.mp3}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DEST="$ROOT/thaiprompt/assets/sounds"
mkdir -p "$DEST"

CHIME="$(mktemp -t np_chime_XXXX).wav"
trap 'rm -f "$CHIME"' EXIT

# ติ๊ง (E6) → ต่อง (C6) แบบระฆังนุ่มๆ
ffmpeg -hide_banner -loglevel error -y \
  -f lavfi -i "sine=frequency=1318.5:duration=0.22:sample_rate=22050" \
  -f lavfi -i "sine=frequency=1046.5:duration=0.34:sample_rate=22050" \
  -f lavfi -i "anullsrc=r=22050:cl=mono:d=0.12" \
  -filter_complex "[0]afade=t=out:st=0.04:d=0.18,volume=0.35[a];[1]afade=t=out:st=0.05:d=0.29,volume=0.35[b];[a][b][2]concat=n=3:v=0:a=1" \
  -ac 1 -ar 22050 -c:a pcm_s16le "$CHIME"

count=0
for mp3 in "$SRC"/np_*.mp3; do
  [ -e "$mp3" ] || continue
  name="$(basename "$mp3" .mp3)"
  ffmpeg -hide_banner -loglevel error -y -i "$CHIME" -i "$mp3" \
    -filter_complex "[1]aresample=22050,aformat=channel_layouts=mono,silenceremove=start_periods=1:start_threshold=-45dB,areverse,silenceremove=start_periods=1:start_threshold=-45dB,areverse,loudnorm=I=-16:TP=-1.5:LRA=11[v];[0][v]concat=n=2:v=0:a=1" \
    -ac 1 -ar 22050 -c:a pcm_s16le "$DEST/$name.wav"
  count=$((count + 1))
  echo "✓ $name.wav"
done

echo "แปลงแล้ว $count ไฟล์ → $DEST"
