<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TeamMember;
use Illuminate\Support\Collection;

class CrewMemberSelector
{
    /**
     * Одна опция на пользователя. Выбранное членство важнее команды заявки,
     * чтобы открытие и сохранение формы не меняли существующие связи.
     *
     * @param  Collection<int, TeamMember>  $members
     * @param  array<int, string>  $selectedMemberIds
     * @return Collection<int, TeamMember>
     */
    public function uniqueMembers(Collection $members, ?string $preferredTeamId = null, array $selectedMemberIds = []): Collection
    {
        return $members
            ->sortBy(fn (TeamMember $member): array => [
                in_array($member->id, $selectedMemberIds, true) ? 0 : 1,
                $preferredTeamId !== null && $member->team_id === $preferredTeamId ? 0 : 1,
                (string) $member->id,
            ])
            ->unique('user_id')
            ->values();
    }
}
