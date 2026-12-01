<?php

namespace App\Actions\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes one line of the HIPAA audit trail: who (the signed-in user), from where (IP), did what to
 * which record and, when it is about a patient, which patient. The clinic is the record's own clinic,
 * else the current one. `changes` is encrypted at rest; pass field names, never values that are not
 * needed to understand the event.
 */
class RecordAuditEvent
{
    /** @param  array<string, mixed>  $changes */
    public function handle(AuditAction $action, ?Model $subject = null, array $changes = [], ?int $organizationId = null): AuditLog
    {
        return AuditLog::create([
            'organization_id' => $organizationId ?? self::column($subject, 'organization_id') ?? tenant_id(),
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'patient_id' => $subject instanceof Patient ? $subject->getKey() : self::column($subject, 'patient_id'),
            'ip_address' => request()->ip(),
            'changes' => $changes ?: null,
        ]);
    }

    /** A column the record has (not every model has organization_id or patient_id). */
    private static function column(?Model $subject, string $column): mixed
    {
        return $subject?->getAttributes()[$column] ?? null;
    }
}
