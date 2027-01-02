<?php

namespace App\Http\Controllers\Meeting;

use App\Http\Controllers\Controller;
use App\Models\MeetingParticipant;
use App\Models\MeetingRoom;
use App\Services\Meeting\MeetingClips;
use App\Services\Meeting\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ฉายคลิป YouTube ให้ทั้งห้องประชุมดู (หัวห้องและผู้ช่วยสั่ง) */
class MeetingClipController extends Controller
{
    public function __construct(private readonly MeetingService $meetings, private readonly MeetingClips $clips) {}

    /** คลิปของช่องไทยพร้อมให้เลือก */
    public function index(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->guard($request, $room);

        return response()->json([
            'channels' => array_map(fn (array $c) => $c['label'], config('meeting.clip_channels')),
            'clips' => $this->clips->catalog(),
        ]);
    }

    public function command(Request $request, MeetingRoom $room): JsonResponse
    {
        $this->guard($request, $room);
        $data = $request->validate([
            'action' => ['required', Rule::in(['play', 'shuffle', 'next', 'pause', 'resume', 'stop'])],
            'link' => ['required_if:action,play', 'string', 'max:500'],
            'channel' => ['nullable', Rule::in(array_keys(config('meeting.clip_channels')))],
            'seq' => ['required_if:action,next', 'integer'],
        ], ['link.required_if' => 'วางลิงก์คลิปก่อน']);

        match ($data['action']) {
            'play' => $this->clips->play($room, $data['link']),
            'shuffle' => $this->clips->shuffle($room, $data['channel'] ?? null),
            'next' => $this->clips->next($room, (int) $data['seq']),
            'pause' => $this->clips->pause($room, true),
            'resume' => $this->clips->pause($room, false),
            'stop' => $this->clips->stop($room),
        };

        return response()->json(['room' => $room->sharedState(), 'now' => MeetingClips::now()]);
    }

    private function guard(Request $request, MeetingRoom $room): void
    {
        $me = $this->meetings->participantFor($room, $request->user());
        abort_unless($me?->isModerator() && $me->state === MeetingParticipant::ADMITTED, 403, 'เฉพาะหัวห้องเท่านั้น');
        abort_if($room->isEnded(), 409, 'ห้องนี้จบไปแล้ว');
    }
}
