<?php

namespace App\Services\Meeting;

use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Models\MeetingVote;
use App\Support\BoardVisibility;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * กิจกรรมในห้องประชุม: โพล วงล้อสุ่มชื่อ และจับเวลาพูด
 *
 * สถานะอยู่ในคอลัมน์ activities ของห้อง แล้วส่งให้ทุกเครื่องผ่าน metadata ของห้อง คนเข้าทีหลังจึงเห็นตรงกัน
 * เวลาทุกค่าเป็นมิลลิวินาทีของเซิร์ฟเวอร์ แต่ละเครื่องนับถอยหลังเอง
 */
final class MeetingActivities
{
    /** วงล้อหมุนกี่มิลลิวินาที และรอก่อนหมุนเท่าไรให้ทุกเครื่องได้ข่าวทัน */
    public const SPIN_MS = 6500;

    public const SPIN_WAIT_MS = 900;

    /** ชื่อบนวงล้อมากสุด (สุ่มจากทุกคนเสมอ เกินนี้แค่ไม่พอเขียนบนวง) */
    private const WHEEL_NAMES = 36;

    public function __construct(private readonly MeetingService $meetings) {}

    // ── โพล ──────────────────────────────

    /** @param array<int, string> $options */
    public function startPoll(MeetingRoom $room, string $question, array $options): void
    {
        $this->change($room, function (array $now) use ($room, $question, $options) {
            if ($now['poll']['open'] ?? false) {
                throw new HttpException(409, 'มีโพลเปิดอยู่แล้ว ปิดโหวตก่อนค่อยเริ่มโพลใหม่');
            }
            MeetingVote::where('meeting_room_id', $room->id)->delete();
            $now['poll'] = [
                'id' => max(MeetingClips::now(), ($now['poll']['id'] ?? 0) + 1),
                'question' => $question,
                'options' => array_values($options),
                'votes' => array_fill(0, count($options), 0),
                'open' => true,
            ];

            return $now;
        });
    }

    /** โหวตหรือเปลี่ยนใจ (คนหนึ่งคนนับหนึ่งเสียง แม้เปิดหลายเครื่อง) */
    public function vote(MeetingRoom $room, MeetingParticipant $person, int $poll, int $choice): void
    {
        $this->change($room, function (array $now) use ($room, $person, $poll, $choice) {
            $current = $now['poll'] ?? null;
            if (! $current || $current['id'] !== $poll || ! $current['open']) {
                throw new HttpException(409, 'โพลนี้ปิดโหวตแล้ว');
            }
            if (! isset($current['options'][$choice])) {
                throw new HttpException(422, 'เลือกคำตอบจากรายการ');
            }
            MeetingVote::updateOrCreate(
                ['meeting_participant_id' => $person->id, 'poll' => $poll],
                ['meeting_room_id' => $room->id, 'choice' => $choice],
            );
            $counts = MeetingVote::where('meeting_room_id', $room->id)->where('poll', $poll)
                ->selectRaw('choice, count(*) as total')->groupBy('choice')->pluck('total', 'choice');
            $now['poll']['votes'] = array_map(fn (int $i) => (int) ($counts[$i] ?? 0), array_keys($current['options']));

            return $now;
        }, false);

        // โหวตพร้อมกันทั้งห้อง: ส่งผลรวมไม่เกินวินาทีละครั้ง ที่เหลือรอบถามคนรอเข้าห้องของหัวห้องส่งต่อให้
        if (Cache::add('meeting.votes.sent.'.$room->id, 1, 1)) {
            $this->meetings->publishState($room);
        } else {
            Cache::put('meeting.votes.wait.'.$room->id, 1, 60);
        }
    }

    /** ส่งผลโหวตที่ค้างอยู่ให้ทุกเครื่อง */
    public function flushVotes(MeetingRoom $room): void
    {
        if (Cache::pull('meeting.votes.wait.'.$room->id)) {
            $this->meetings->publishState($room);
        }
    }

    public function closePoll(MeetingRoom $room): void
    {
        $this->change($room, function (array $now) {
            if (isset($now['poll'])) {
                $now['poll']['open'] = false;
            }

            return $now;
        });
    }

    public function clearPoll(MeetingRoom $room): void
    {
        $this->change($room, function (array $now) use ($room) {
            MeetingVote::where('meeting_room_id', $room->id)->delete();
            unset($now['poll']);

            return $now;
        });
    }

    /** ตัวเลือกที่คนนี้โหวตไว้ในโพลปัจจุบัน */
    public function myVote(MeetingRoom $room, MeetingParticipant $person): ?array
    {
        $poll = $room->activities['poll']['id'] ?? null;
        $choice = $poll ? MeetingVote::where('meeting_participant_id', $person->id)->where('poll', $poll)->value('choice') : null;

        return $choice === null ? null : ['poll' => $poll, 'choice' => $choice];
    }

    // ── วงล้อสุ่มชื่อ ──────────────────────────────

    /**
     * สุ่มหนึ่งคนจากสมาชิกที่อยู่ในห้องตอนนี้ เซิร์ฟเวอร์เป็นคนสุ่ม หน้าจอแค่หมุนไปหยุดที่ชื่อนั้น
     *
     * ไม่รวมหัวห้อง ผู้ช่วย บัญชีที่ห้ามขึ้นบอร์ด (CEO และผู้ดูแลระบบสูงสุด) และคนที่ได้ไปแล้ว
     */
    public function draw(MeetingRoom $room, ?string $topic, bool $again): void
    {
        try {
            $online = $this->meetings->online($room, true);
        } catch (Throwable $e) {
            report($e);
            throw new HttpException(503, 'ดูรายชื่อคนในห้องไม่ได้ ลองใหม่อีกครั้ง');
        }
        $here = array_unique(array_map([MeetingParticipant::class, 'idFromIdentity'], array_column($online, 'identity')));
        $pool = BoardVisibility::exclude($room->participants()->with('user')->whereKey($here)
            ->where('role', 'member')->where('state', MeetingParticipant::ADMITTED))->get()
            ->filter(fn (MeetingParticipant $p) => $p->user !== null);
        if ($pool->isEmpty()) {
            throw new HttpException(422, 'ยังไม่มีสมาชิกในห้องให้สุ่ม วงล้อไม่นับหัวห้องและผู้ช่วย');
        }

        $this->change($room, function (array $now) use ($pool, $topic, $again) {
            $last = $now['draw'] ?? null;
            // กดซ้ำระหว่างวงล้อยังหมุน = รอบเดิม
            if ($last && MeetingClips::now() < $last['at'] + self::SPIN_MS) {
                return $now;
            }
            $won = $again ? [] : ($now['won'] ?? []);
            $left = $pool->whereNotIn('id', array_column($won, 'id'))->values();
            if ($left->isEmpty()) {
                throw new HttpException(422, 'ทุกคนในห้องได้ไปแล้ว เลือก "ให้คนที่ได้ไปแล้วลุ้นใหม่" เพื่อเริ่มรอบใหม่');
            }
            $winner = $left[random_int(0, $left->count() - 1)];
            $name = $this->meetings->displayName($winner->user);
            // วงเขียนชื่อได้จำกัด คนที่ได้ต้องอยู่บนวงเสมอ
            $wheel = $left->reject(fn (MeetingParticipant $p) => $p->is($winner))->shuffle()
                ->take(self::WHEEL_NAMES - 1)->push($winner)->shuffle()->values();
            $now['won'] = [...$won, ['id' => $winner->id, 'name' => $name]];
            $now['draw'] = [
                'seq' => max(MeetingClips::now(), ($last['seq'] ?? 0) + 1),
                'topic' => $topic,
                'names' => $wheel->map(fn (MeetingParticipant $p) => mb_substr($this->meetings->displayName($p->user), 0, 24))->all(),
                'win' => $wheel->search(fn (MeetingParticipant $p) => $p->is($winner)),
                'name' => $name,
                'total' => $left->count(),
                'at' => MeetingClips::now() + self::SPIN_WAIT_MS,
                'spin' => self::SPIN_MS,
            ];

            return $now;
        });
    }

    /** เก็บวงล้อ (ยังจำคนที่ได้ไปแล้วไว้ จนกว่าจะเริ่มรอบใหม่หรือจบประชุม) */
    public function clearDraw(MeetingRoom $room): void
    {
        $this->change($room, fn (array $now) => array_diff_key($now, ['draw' => 1]));
    }

    // ── จับเวลาพูด ──────────────────────────────

    public function startTimer(MeetingRoom $room, int $seconds, ?int $who): void
    {
        $person = $who ? $room->participants()->with('user')->where('state', MeetingParticipant::ADMITTED)->find($who) : null;
        $this->change($room, function (array $now) use ($seconds, $person) {
            $now['timer'] = [
                'seq' => max(MeetingClips::now(), ($now['timer']['seq'] ?? 0) + 1),
                'who' => $person?->user ? $this->meetings->displayName($person->user) : null,
                'ends' => MeetingClips::now() + $seconds * 1000,
                'left' => null, // มีค่า = พักอยู่ เหลือกี่มิลลิวินาที
            ];

            return $now;
        });
    }

    /** เพิ่มเวลา: หมดเวลาไปแล้ว = นับจากตอนนี้ */
    public function addTime(MeetingRoom $room, int $seconds): void
    {
        $this->timer($room, function (array $timer) use ($seconds) {
            if ($timer['left'] !== null) {
                $timer['left'] = max(0, $timer['left']) + $seconds * 1000;
            } else {
                $timer['ends'] = max($timer['ends'], MeetingClips::now()) + $seconds * 1000;
            }

            return $timer;
        });
    }

    public function pauseTimer(MeetingRoom $room, bool $paused): void
    {
        $this->timer($room, function (array $timer) use ($paused) {
            if ($paused && $timer['left'] === null) {
                $timer['left'] = $timer['ends'] - MeetingClips::now();
            } elseif (! $paused && $timer['left'] !== null) {
                $timer['ends'] = MeetingClips::now() + $timer['left'];
                $timer['left'] = null;
            }

            return $timer;
        });
    }

    public function stopTimer(MeetingRoom $room): void
    {
        $this->change($room, fn (array $now) => array_diff_key($now, ['timer' => 1]));
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $make */
    private function timer(MeetingRoom $room, callable $make): void
    {
        $this->change($room, fn (array $now) => isset($now['timer']) ? ['timer' => $make($now['timer'])] + $now : $now);
    }

    /**
     * แก้กิจกรรมทีละคำสั่งต่อห้อง (ล็อกแถวห้อง) แล้วส่งสถานะใหม่ให้ทุกเครื่อง
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $make
     */
    private function change(MeetingRoom $room, callable $make, bool $publish = true): void
    {
        $changed = DB::transaction(function () use ($room, $make) {
            $current = MeetingRoom::lockForUpdate()->findOrFail($room->id);
            abort_if($current->isEnded(), 409, 'ห้องนี้จบไปแล้ว');
            $before = $current->activities ?? [];
            $next = $make($before);
            if ($next === $before) {
                return false;
            }
            $current->update(['activities' => $next ?: null]);

            return true;
        });
        $room->refresh();
        if ($changed && $publish) {
            $this->meetings->publishState($room);
        }
    }
}
