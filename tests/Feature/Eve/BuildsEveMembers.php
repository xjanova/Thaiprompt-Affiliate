<?php

namespace Tests\Feature\Eve;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\Eve\EveActor;
use Illuminate\Http\Request;

/**
 * ตัวช่วยสร้างสมาชิกและสายงานสำหรับเทสต์น้อง Eve
 */
trait BuildsEveMembers
{
    private ?MlmPlan $evePlan = null;

    private function eveUser(array $attrs = []): User
    {
        $user = User::factory()->create(array_intersect_key($attrs, ['name' => 1, 'email' => 1]));
        $user->forceFill(array_diff_key($attrs, ['name' => 1, 'email' => 1]) + ['role' => 'user'])->save();

        return $user->fresh();
    }

    private function eveMember(string $name, string $code, ?MlmMember $sponsor = null, array $attrs = []): MlmMember
    {
        $this->evePlan ??= MlmPlan::create([
            'name' => 'Eve Plan', 'name_th' => 'แผนทดสอบ', 'slug' => 'eve-plan-'.uniqid(),
            'type' => 'unilevel', 'is_active' => true, 'is_default' => true,
        ]);

        $member = MlmMember::create([
            'user_id' => $this->eveUser(['name' => $name])->id,
            'mlm_plan_id' => $this->evePlan->id,
            'member_code' => $code,
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now(),
        ]);
        $member->forceFill([
            'unilevel_sponsor_id' => $sponsor?->id,
            'original_sponsor_id' => $sponsor?->id,
        ] + $attrs)->save();

        return $member->fresh();
    }

    private function eveActor(?User $user): EveActor
    {
        $request = Request::create('/eve/chat', 'POST');
        $request->setUserResolver(fn () => $user);

        return EveActor::fromRequest($request);
    }
}
