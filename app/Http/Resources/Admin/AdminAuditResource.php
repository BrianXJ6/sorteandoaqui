<?php

namespace App\Http\Resources\Admin;

use App\Models\Company;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OwenIt\Auditing\Models\Audit;

/**
 * What the Admin sees of an entry of the audit trail: when, who did it, what was done, to what, and what changed with the reason when
 * there is one. It never carries the address or the browser of the person. The audit must come with its user and its subject loaded, and
 * a subject that does not exist anymore is shown as removed.
 *
 * @property Audit $resource
 */
class AdminAuditResource extends JsonResource
{
    /**
     * Transform the audit into a row of the trail.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $audit = $this->resource;
        $user = $audit->getRelation('user');
        $subject = $audit->getRelation('auditable');
        $kind = $audit->auditable_type === (new Company())->getMorphClass() ? 'company' : 'raffle';

        return [
            'id' => $audit->id,
            'when' => $audit->created_at?->toIso8601String(),
            'who' => $user instanceof User ? $user->name : null,
            'event' => __('admin.audit.events.'.$kind.'.'.$audit->event) === 'admin.audit.events.'.$kind.'.'.$audit->event
                ? $audit->event
                : __('admin.audit.events.'.$kind.'.'.$audit->event),
            'kind' => $kind,
            'subject' => match (true) {
                $subject instanceof Company => ['name' => $subject->name, 'detail' => null],
                $subject instanceof Raffle => ['name' => $subject->prize_name, 'detail' => $subject->getRelation('company')->name],
                default => ['name' => __('admin.audit.removed'), 'detail' => null],
            },
            'before' => $audit->old_values,
            'after' => collect($audit->new_values)->except('reason')->all(),
            'reason' => $audit->new_values['reason'] ?? ($audit->new_values['status_reason'] ?? null),
        ];
    }
}
