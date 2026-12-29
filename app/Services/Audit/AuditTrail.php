<?php

namespace App\Services\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Events\AuditCustom;

class AuditTrail
{
    /**
     * Record an event of its own in the audit trail, with the values before and after, for the model that it is about. The person who is signed in
     * is the author, and there is none when the system does it. It is how the actions leave the trace of what moves money or changes who gets it, without
     * every edit of the model being audited. The model must be auditable and must not audit any event by itself, so nothing is recorded twice.
     *
     * @param \Illuminate\Database\Eloquent\Model&\OwenIt\Auditing\Contracts\Auditable $model
     * @param string $event the name of the event, which the screen of the Admin translates
     * @param array<string, mixed> $old what was there before, or nothing for a creation
     * @param array<string, mixed> $new what is there now, or nothing for a removal
     *
     * @return void
     */
    public function record(Model&Auditable $model, string $event, array $old, array $new): void
    {
        // The package declares these as public properties of its trait, which the static analysis cannot see through the contract.
        $model->auditEvent = $event; // @phpstan-ignore property.notFound
        $model->isCustomEvent = true; // @phpstan-ignore property.notFound
        $model->auditCustomOld = $old; // @phpstan-ignore property.notFound
        $model->auditCustomNew = $new; // @phpstan-ignore property.notFound

        Event::dispatch(new AuditCustom($model));

        $model->isCustomEvent = false;
        $model->auditCustomOld = $model->auditCustomNew = null;
    }
}
