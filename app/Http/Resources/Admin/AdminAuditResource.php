<?php

namespace App\Http\Resources\Admin;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OwenIt\Auditing\Models\Audit;

/**
 * What the Admin sees of an entry of the audit trail: when, who did it, what was done, to what, and what changed with the reason when
 * there is one. It never carries the address or the browser of the person, and a purchase is never described by who bought it. The audit must come
 * with its user and its subject loaded, with what the subject needs to be described, and a subject that does not exist anymore is shown by the
 * name that the trail kept of it, or as removed.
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
        $kind = $this->kindOf($audit->auditable_type);

        return [
            'id' => $audit->id,
            'when' => $audit->created_at?->toIso8601String(),
            'who' => $user instanceof User ? $user->name : null,
            'event' => $this->labelOf($kind, $audit->event),
            'kind' => $kind,
            'subject' => match (true) {
                $subject instanceof Company => ['name' => $subject->name, 'detail' => null],
                $subject instanceof Raffle => ['name' => $subject->prize_name, 'detail' => $subject->getRelation('company')->name],
                $subject instanceof Purchase => [
                    'name' => __('admin.audit.purchase', ['number' => $subject->id]),
                    'detail' => $subject->getRelation('raffle')->prize_name.' ('.$subject->getRelation('raffle')->getRelation('company')->name.')',
                ],
                $subject instanceof ReceivingAccount => ['name' => $subject->name, 'detail' => $subject->getRelation('company')->name],
                default => ['name' => $audit->old_values['name'] ?? __('admin.audit.removed'), 'detail' => null],
            },
            'before' => $audit->old_values,
            'after' => collect($audit->new_values)->except('reason')->all(),
            'reason' => $audit->new_values['reason'] ?? ($audit->new_values['status_reason'] ?? null),
        ];
    }

    /**
     * Get the kind of subject that an audit is about, from the name that the trail kept of its class.
     *
     * @param string $type
     *
     * @return string
     */
    private function kindOf(string $type): string
    {
        return match ($type) {
            (new Company())->getMorphClass() => 'company',
            (new Purchase())->getMorphClass() => 'purchase',
            (new ReceivingAccount())->getMorphClass() => 'receiving_account',
            default => 'raffle',
        };
    }

    /**
     * Get the words that name an event of a kind of subject, or the name of the event itself when it has no translation.
     *
     * @param string $kind
     * @param string $event
     *
     * @return string
     */
    private function labelOf(string $kind, string $event): string
    {
        $key = 'admin.audit.events.'.$kind.'.'.$event;
        $label = __($key);

        return $label === $key ? $event : $label;
    }
}
