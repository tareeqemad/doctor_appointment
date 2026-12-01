<?php

namespace App\Models\Concerns;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;

/**
 * For the patient file and appointments: every create, change and delete writes an audit line
 * with the names of the fields involved (not their values: the record itself holds those).
 */
trait RecordsAuditTrail
{
    /** Bookkeeping columns that say nothing about what changed. */
    private const AUDIT_IGNORED = ['id', 'ulid', 'organization_id', 'created_at', 'updated_at', 'created_by_user_id', 'updated_by_user_id'];

    protected static function bootRecordsAuditTrail(): void
    {
        $record = fn (AuditAction $action, Model $model, array $columns = []) => app(RecordAuditEvent::class)->handle(
            $action,
            $model,
            $columns === [] ? [] : ['fields' => array_values(array_diff($columns, self::AUDIT_IGNORED))],
        );

        static::created(fn (Model $model) => $record(AuditAction::Create, $model, array_keys($model->getAttributes())));
        static::updated(fn (Model $model) => $record(AuditAction::Update, $model, array_keys($model->getChanges())));
        static::deleted(fn (Model $model) => $record(AuditAction::Delete, $model));
    }
}
