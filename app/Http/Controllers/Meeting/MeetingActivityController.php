<?php

namespace App\Http\Controllers\Meeting;

use App\Http\Controllers\Controller;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Services\Meeting\MeetingActivities;
use App\Services\Meeting\MeetingClips;
use App\Services\Meeting\MeetingReminders;
use App\Services\Meeting\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** โพล วงล้อสุ่มชื่อ จับเวลาพูด และปุ่มเตือนก่อนประชุม */
class MeetingActivityController extends Controller
{
    public function __construct(private readonly MeetingService $meetings, private readonly MeetingActivities $activities) {}

    /** คำสั่งของหัวห้องและผู้ช่วย */
    public function command(Request $request, MeetingRoom $room): JsonResponse
    {
        $me = $this->person($request, $room);
        abort_unless($me->isModerator(), 403, 'เฉพาะหัวห้องเท่านั้น');
        $data = $request->validate([
            'action' => ['required', Rule::in([
                'poll_start', 'poll_close', 'poll_clear', 'draw', 'draw_clear',
                'timer_start', 'timer_add', 'timer_pause', 'timer_resume', 'timer_stop',
            ])],
            'question' => ['required_if:action,poll_start', 'string', 'max:200'],
            'options' => ['required_if:action,poll_start', 'array', 'between:2,6'],
            'options.*' => ['required', 'string', 'max:80', 'distinct'],
            'topic' => ['nullable', 'string', 'max:80'],
            'again' => ['sometimes', 'boolean'],
            'seconds' => ['required_if:action,timer_start', 'integer', 'between:10,10800'],
            'who' => ['nullable', 'integer'],
        ], [
            'question.required_if' => 'พิมพ์คำถามก่อน',
            'question.max' => 'คำถามยาวเกิน 200 ตัวอักษร',
            'options.*' => 'ใส่คำตอบให้เลือก 2 ถึง 6 ข้อ',
            'options.*.required' => 'ใส่คำตอบให้ครบทุกช่อง',
            'options.*.max' => 'คำตอบยาวเกิน 80 ตัวอักษร',
            'options.*.distinct' => 'มีคำตอบซ้ำกัน',
            'topic.max' => 'ชื่อรางวัลหรือหัวข้อยาวเกิน 80 ตัวอักษร',
            'seconds.*' => 'ตั้งเวลาได้ตั้งแต่ 10 วินาทีถึง 3 ชั่วโมง',
        ]);

        match ($data['action']) {
            'poll_start' => $this->activities->startPoll($room, $data['question'], $data['options']),
            'poll_close' => $this->activities->closePoll($room),
            'poll_clear' => $this->activities->clearPoll($room),
            'draw' => $this->activities->draw($room, $data['topic'] ?? null, $request->boolean('again')),
            'draw_clear' => $this->activities->clearDraw($room),
            'timer_start' => $this->activities->startTimer($room, (int) $data['seconds'], $data['who'] ?? null),
            'timer_add' => $this->activities->addTime($room, 60),
            'timer_pause' => $this->activities->pauseTimer($room, true),
            'timer_resume' => $this->activities->pauseTimer($room, false),
            'timer_stop' => $this->activities->stopTimer($room),
        };

        return $this->state($room, $me);
    }

    public function vote(Request $request, MeetingRoom $room): JsonResponse
    {
        $me = $this->person($request, $room);
        $data = $request->validate(['poll' => ['required', 'integer'], 'choice' => ['required', 'integer', 'between:0,5']]);
        $this->activities->vote($room, $me, (int) $data['poll'], (int) $data['choice']);

        return $this->state($room, $me);
    }

    /** เตือนฉันก่อนเริ่ม 15 นาที (หน้าก่อนเข้าห้อง) */
    public function remind(Request $request, MeetingRoom $room, MeetingReminders $reminders): JsonResponse
    {
        abort_unless($reminders->canKeep($room), 409, 'ใกล้ถึงเวลาแล้ว เปิดหน้านี้ค้างไว้ได้เลย');
        $state = $this->meetings->participantFor($room, $request->user())?->state;
        abort_if(in_array($state, [MeetingParticipant::DENIED, MeetingParticipant::REMOVED], true), 403, 'หัวห้องยังไม่ให้เข้าห้องนี้');
        $reminders->keep($room, $request->user());

        return response()->json(['ok' => true]);
    }

    private function state(MeetingRoom $room, MeetingParticipant $me): JsonResponse
    {
        return response()->json(['room' => $room->sharedState(), 'vote' => $this->activities->myVote($room, $me), 'now' => MeetingClips::now()]);
    }

    private function person(Request $request, MeetingRoom $room): MeetingParticipant
    {
        $me = $this->meetings->participantFor($room, $request->user());
        abort_unless($me?->state === MeetingParticipant::ADMITTED, 403, 'เข้าห้องก่อนจึงร่วมกิจกรรมได้');
        abort_if($room->isEnded(), 409, 'ห้องนี้จบไปแล้ว');

        return $me;
    }
}
