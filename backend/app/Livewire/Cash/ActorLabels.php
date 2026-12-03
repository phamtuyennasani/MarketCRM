<?php

namespace App\Livewire\Cash;

use App\Models\User;
use LogicException;

/** CRM labels for actor IDs already exposed by the proven, authorized cash workflow DTO. */
final class ActorLabels
{
    /** @param list<mixed> $ids
     * @return array<string,string>
     */
    public function resolve(array $ids): array
    {
        if (count($ids) > 512) {
            throw new LogicException('Actor labels require a bounded visible cash workflow history.');
        }
        $unique = [];
        foreach ($ids as $id) {
            if ($id === null) {
                continue;
            }
            if (! is_string($id) || preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z/D', $id) !== 1) {
                throw new LogicException('Only proven user IDs may be resolved for cash workflow actor labels.');
            }
            $unique[$id] = true;
        }
        if ($unique === []) {
            return [];
        }
        $labels = [];
        foreach (User::query()->whereIn('id', array_keys($unique))->limit(count($unique))->get(['id', 'name']) as $actor) {
            $labels[$actor->id] = $actor->name;
        }

        return $labels;
    }
}
