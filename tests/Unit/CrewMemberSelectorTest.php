<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\TeamMember;
use App\Models\User;
use App\Services\CrewMemberSelector;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class CrewMemberSelectorTest extends TestCase
{
    public function test_one_membership_per_user_is_selected_deterministically(): void
    {
        $members = $this->members();
        $selector = new CrewMemberSelector;

        $this->assertSame(['a', 'c'], $selector->uniqueMembers($members)->pluck('id')->all());
        $this->assertSame(['a', 'c'], $selector->uniqueMembers($members->reverse())->pluck('id')->all());
    }

    public function test_membership_in_the_entry_team_is_preferred(): void
    {
        $selected = (new CrewMemberSelector)->uniqueMembers($this->members(), 'team-b');

        $this->assertSame('b', $selected->firstWhere('user_id', 'user-1')->id);
        $this->assertCount(2, $selected);
    }

    public function test_existing_selection_is_preserved_even_in_another_team(): void
    {
        $selected = (new CrewMemberSelector)->uniqueMembers($this->members(), 'team-b', ['a']);

        $this->assertSame('a', $selected->firstWhere('user_id', 'user-1')->id);
        $this->assertCount(2, $selected);
    }

    public function test_different_users_with_the_same_name_are_not_merged(): void
    {
        $members = $this->members();
        foreach ($members as $member) {
            $member->setRelation('user', new User(['name' => 'Одинаковое ФИО']));
        }

        $this->assertCount(2, (new CrewMemberSelector)->uniqueMembers($members));
    }

    /** @return Collection<int, TeamMember> */
    private function members(): Collection
    {
        return collect([
            (new TeamMember)->forceFill(['id' => 'b', 'user_id' => 'user-1', 'team_id' => 'team-b']),
            (new TeamMember)->forceFill(['id' => 'c', 'user_id' => 'user-2', 'team_id' => 'team-a']),
            (new TeamMember)->forceFill(['id' => 'a', 'user_id' => 'user-1', 'team_id' => 'team-a']),
        ]);
    }
}
