<?php

namespace App\Services\Meeting;

use App\Models\MarketingMaterial;
use App\Models\MeetingRoom;
use App\Services\Classroom\YouTubeId;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * ฉายคลิป YouTube ในห้องประชุม
 *
 * ทุกเครื่องเล่นคลิปจาก YouTube เอง เซิร์ฟเวอร์เก็บแค่ว่าเปิดคลิปไหน เริ่มเมื่อไร → ภาพชัดและไม่กินเน็ตของรีเลย์
 * ตำแหน่งที่กำลังฉาย = pos + เวลาที่ผ่านไปตั้งแต่ at (หยุดอยู่ = pos)
 */
final class MeetingClips
{
    private const CACHE = 'meeting.clips.channel';

    public function __construct(private readonly MeetingService $meetings) {}

    /**
     * คลิปที่เลือกได้ของทุกช่อง · ช่องไทยพร้อมต่อท้ายด้วยคลิปในคลังสื่อที่เปิดให้สมาชิกทุกคน
     *
     * @return array<int, array{id: string, title: string, seconds: int, channel: string}>
     */
    public function catalog(?string $channel = null): array
    {
        $library = MarketingMaterial::active()->ordered()->where('kind', MarketingMaterial::KIND_CLIP)
            ->whereNotNull('youtube_id')->whereJsonContains('audiences', 'member')->get()
            ->mapWithKeys(fn (MarketingMaterial $m) => [$m->youtube_id => [
                'id' => $m->youtube_id, 'title' => $m->title, 'seconds' => (int) $m->duration_seconds, 'channel' => 'thaiprompt',
            ]])->all();

        $clips = [];
        foreach (array_keys(config('meeting.clip_channels')) as $key) {
            foreach ($this->newest($key) as $id => $title) {
                $clips[$id] = ['id' => (string) $id, 'title' => $title, 'seconds' => $library[$id]['seconds'] ?? 0, 'channel' => $key];
            }
        }

        return array_values(array_filter($clips + $library, fn (array $c) => ! $channel || $c['channel'] === $channel));
    }

    /** เปิดคลิปที่เลือกจากรายการ หรือจากลิงก์ที่วาง (กำลังฉายสุ่มอยู่ = จบคลิปนี้แล้วสุ่มต่อ) */
    public function play(MeetingRoom $room, string $link): void
    {
        $id = YouTubeId::parse($link);
        if (! $id) {
            throw new HttpException(422, 'ลิงก์นี้ไม่ใช่คลิป YouTube คัดลอกลิงก์จากปุ่มแชร์ของ YouTube แล้ววางใหม่');
        }
        $title = collect($this->catalog())->firstWhere('id', $id)['title'] ?? $this->titleOf($id);
        $this->change($room, fn (?array $now) => $this->start($now, $id, $title, (bool) ($now['shuffle'] ?? false)));
    }

    /** ฉายสุ่มต่อเนื่อง (ระบุช่อง = สุ่มเฉพาะช่องนั้น) */
    public function shuffle(MeetingRoom $room, ?string $channel = null): void
    {
        $clips = $this->catalog($channel);
        if ($clips === []) {
            throw new HttpException(503, 'ยังโหลดรายการคลิปไม่ได้ ลองใหม่ หรือวางลิงก์คลิปแทน');
        }
        $this->change($room, fn (?array $now) => $this->random(['channel' => $channel] + ($now ?? []), $clips));
    }

    /**
     * คลิปจบหรือกดข้าม — ระบุเลขรอบที่เห็นอยู่ หลายเครื่องแจ้งพร้อมกันจึงเลื่อนแค่ครั้งเดียว
     */
    public function next(MeetingRoom $room, int $seq): void
    {
        // โหลดรายการก่อนล็อกแถวห้อง ไม่ให้คำสั่งอื่นของห้องรอ YouTube
        $clips = $this->catalog($room->clip['channel'] ?? null);
        $this->change($room, function (?array $now) use ($seq, $clips) {
            if (! $now || $now['seq'] !== $seq) {
                return $now;
            }

            return $now['shuffle'] && $clips !== [] ? $this->random($now, $clips) : null;
        });
    }

    public function pause(MeetingRoom $room, bool $paused): void
    {
        $this->change($room, function (?array $now) use ($paused) {
            if (! $now || $now['paused'] === $paused) {
                return $now;
            }
            $pos = $now['paused'] ? $now['pos'] : $now['pos'] + max(0, self::now() - $now['at']) / 1000;

            return ['paused' => $paused, 'pos' => round($pos, 1), 'at' => self::now()] + $now;
        });
    }

    public function stop(MeetingRoom $room): void
    {
        $this->change($room, fn () => null);
    }

    /** เวลาเซิร์ฟเวอร์เป็นมิลลิวินาที (หน้าห้องใช้เทียบนาฬิกาเครื่องผู้ใช้) */
    public static function now(): int
    {
        return (int) now()->getTimestampMs();
    }

    /** @param  callable(?array<string, mixed>): ?array<string, mixed>  $make */
    private function change(MeetingRoom $room, callable $make): void
    {
        $changed = DB::transaction(function () use ($room, $make) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            $next = $make($current->clip);
            if ($next === $current->clip) {
                return false;
            }
            $current->update(['clip' => $next]);

            return true;
        });
        $room->refresh();
        if ($changed) {
            $this->meetings->publishState($room);
        }
    }

    /** @return array<string, mixed> */
    private function start(?array $now, string $id, string $title, bool $shuffle): array
    {
        return [
            'id' => $id,
            'title' => mb_substr($title, 0, 150),
            // เลขรอบต้องไม่ซ้ำแม้หยุดฉายแล้วเปิดใหม่
            'seq' => max(self::now(), ($now['seq'] ?? 0) + 1),
            'shuffle' => $shuffle,
            'channel' => $shuffle ? ($now['channel'] ?? null) : null,
            'paused' => false,
            'pos' => 0,
            'at' => self::now(),
            'seen' => array_slice([...array_diff($now['seen'] ?? [], [$id]), $id], -100),
        ];
    }

    /** สุ่มคลิปที่ยังไม่ได้ฉาย ครบทุกคลิปแล้วเริ่มรอบใหม่โดยไม่ซ้ำคลิปล่าสุด */
    private function random(?array $now, array $clips): array
    {
        $seen = $now['seen'] ?? [];
        $left = array_filter($clips, fn (array $c) => ! in_array($c['id'], $seen, true));
        if ($left === []) {
            $last = $now['id'] ?? null;
            $now = ['seen' => []] + ($now ?? []);
            $left = array_filter($clips, fn (array $c) => $c['id'] !== $last) ?: $clips;
        }
        $clip = $left[array_rand($left)];

        return $this->start($now, $clip['id'], $clip['title'], true);
    }

    /**
     * คลิปของช่องจากฟีดสาธารณะ (ไม่ต้องมีกุญแจ API) — ดึงไม่ได้ใช้รายการล่าสุดที่เคยได้
     *
     * ฟีดหนึ่งให้ครั้งละ 15 คลิป จึงรวมรายการย่อยที่ YouTube ทำให้ทุกช่อง:
     * UU ล่าสุด · UULF คลิปยาว · UULP คลิปยาวยอดนิยม · UUSH Shorts · UUPS Shorts ยอดนิยม
     *
     * @return array<string, string> รหัสคลิป => ชื่อ
     */
    private function newest(string $channel): array
    {
        $key = self::CACHE.'.'.$channel;

        $saved = Cache::get($key);
        if (is_array($saved)) {
            return $saved;
        }
        $id = substr((string) (config("meeting.clip_channels.$channel.id") ?? config('marketing_library.channel.id')), 2);
        $clips = [];
        try {
            $feeds = Http::pool(fn (Pool $pool) => array_map(
                fn (string $list) => $pool->timeout(6)->get('https://www.youtube.com/feeds/videos.xml', ['playlist_id' => $list.$id]),
                ['UU', 'UULF', 'UULP', 'UUSH', 'UUPS'],
            ));
            foreach ($feeds as $feed) {
                // ฟีดที่ต่อไม่ได้เป็น exception ไม่ใช่คำตอบ ข้ามแล้วใช้ฟีดที่เหลือ
                $xml = $feed instanceof Response && $feed->successful()
                    ? simplexml_load_string($feed->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) : false;
                foreach ($xml ? $xml->entry : [] as $entry) {
                    $video = YouTubeId::parse((string) $entry->children('yt', true)->videoId);
                    if ($video) {
                        $clips[$video] ??= trim((string) $entry->title);
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
        if ($clips === []) {
            // YouTube ไม่ตอบ: ใช้รายการเดิมไปก่อน แล้วลองใหม่ในหนึ่งนาที
            $clips = Cache::get($key.'.last', []);
            Cache::put($key, $clips, 60);

            return $clips;
        }
        Cache::forever($key.'.last', $clips);
        Cache::put($key, $clips, now()->addMinutes(30));

        return $clips;
    }

    /** ชื่อคลิปจากลิงก์ที่วาง และบอกทันทีถ้าคลิปนั้นเปิดในเว็บอื่นไม่ได้ */
    private function titleOf(string $id): string
    {
        try {
            $res = Http::timeout(5)->get('https://www.youtube.com/oembed', ['url' => YouTubeId::watchUrl($id), 'format' => 'json']);
        } catch (Throwable) {
            return 'คลิปจาก YouTube';
        }
        if (in_array($res->status(), [400, 401, 403, 404], true)) {
            throw new HttpException(422, in_array($res->status(), [400, 404], true)
                ? 'ไม่พบคลิปนี้ อาจถูกลบหรือเป็นคลิปส่วนตัว'
                : 'เจ้าของคลิปไม่ให้เปิดในเว็บอื่น ใช้ "เปิดคลิปให้ดู พร้อมเสียง" แชร์จากแท็บแทน');
        }

        return (string) ($res->json('title') ?: 'คลิปจาก YouTube');
    }
}
