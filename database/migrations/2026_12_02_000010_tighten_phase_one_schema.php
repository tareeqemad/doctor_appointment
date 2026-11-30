<?php

use App\Enums;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Review of the phase 1 schema: the database itself now refuses data the app should never write.
 *
 *  1. One link instead of two: a follow-up and the visit that fulfils it are linked only by
 *     follow_up_requests.appointment_id (appointments.follow_up_request_id could disagree with it).
 *  2. appointments.cancelled_by → cancelled_by_party (patient | clinic), so it can't be confused
 *     with cancelled_by_user_id.
 *  3. Every column with a fixed set of values only accepts the values of its PHP enum.
 *  4. Rows that point at a shared row (roles, ai_prompts) can't point at another clinic's row.
 *  5. Missing unique rules (one primary phone, one active primary insurance, …).
 *  6. Missing checks (date ranges, statuses that need their timestamp, …).
 */
return new class extends Migration
{
    /** @var array<string, array<string, class-string<BackedEnum>>> table → column → enum */
    private const ENUM_COLUMNS = [
        'providers' => ['accepts_new_patients_from' => Enums\NewPatientPolicy::class],
        'patients' => ['sex_at_birth' => Enums\SexAtBirth::class, 'status' => Enums\PatientStatus::class, 'preferred_contact_channel' => Enums\Channel::class],
        'patient_identifiers' => ['identifier_type' => Enums\IdentifierType::class],
        'patient_documents' => ['category' => Enums\DocumentCategory::class, 'source' => Enums\DocumentSource::class],
        'patient_consents' => ['consent_type' => Enums\ConsentType::class, 'purpose' => Enums\ConsentPurpose::class, 'source' => Enums\ConsentSource::class],
        'insurance_policies' => ['priority' => Enums\CoveragePriority::class, 'subscriber_relationship' => Enums\SubscriberRelationship::class],
        'appointment_types' => ['category' => Enums\AppointmentCategory::class, 'visit_mode' => Enums\VisitMode::class],
        'visit_reasons' => ['urgency' => Enums\Urgency::class],
        'schedule_template_blocks' => ['block_kind' => Enums\BlockKind::class],
        'scheduling_rules' => ['rule_type' => Enums\SchedulingRuleType::class, 'per_period' => Enums\RulePeriod::class],
        'appointments' => [
            'status' => Enums\AppointmentStatus::class,
            'visit_mode' => Enums\VisitMode::class,
            'booked_via' => Enums\BookedVia::class,
            'cancelled_by_party' => Enums\CancellationParty::class,
            'continuity_match' => Enums\ContinuityMatch::class,
            'checked_in_via' => Enums\CheckInMethod::class,
            'confirmed_via' => Enums\ConfirmationMethod::class,
        ],
        'appointment_rule_overrides' => ['rule_code' => Enums\OverriddenRule::class],
        'appointment_status_changes' => ['from_status' => Enums\AppointmentStatus::class, 'to_status' => Enums\AppointmentStatus::class, 'changed_via' => Enums\Actor::class],
        'appointment_reminders' => ['channel' => Enums\Channel::class, 'status' => Enums\ReminderStatus::class],
        'waitlist_entries' => ['status' => Enums\WaitlistStatus::class],
        'waitlist_offers' => ['channel' => Enums\Channel::class, 'response' => Enums\OfferResponse::class],
        'follow_up_requests' => ['source' => Enums\FollowUpSource::class, 'priority' => Enums\Urgency::class, 'status' => Enums\FollowUpStatus::class],
        'follow_up_outreach_attempts' => ['channel' => Enums\Channel::class, 'outcome' => Enums\OutreachOutcome::class, 'attempted_via' => Enums\Actor::class],
        'tasks' => ['task_type' => Enums\TaskType::class, 'status' => Enums\TaskStatus::class, 'priority' => Enums\TaskPriority::class, 'created_via' => Enums\Actor::class],
        'task_events' => ['event_type' => Enums\TaskEventType::class],
        'agent_conversations' => [
            'channel' => Enums\Channel::class,
            'direction' => Enums\Direction::class,
            'status' => Enums\ConversationStatus::class,
            'outcome' => Enums\ConversationOutcome::class,
        ],
        'agent_messages' => ['role' => Enums\MessageRole::class],
        'agent_tool_calls' => ['tool_name' => Enums\AgentTool::class, 'status' => Enums\ToolCallStatus::class],
        'agent_escalation_rules' => ['rule_kind' => Enums\EscalationRuleKind::class, 'action' => Enums\EscalationAction::class],
        'agent_handoffs' => ['handoff_mode' => Enums\HandoffMode::class, 'reason_code' => Enums\HandoffReason::class, 'urgency' => Enums\TaskPriority::class],
        'identity_verifications' => ['method' => Enums\VerificationMethod::class],
        'patient_access_tokens' => ['purpose' => Enums\TokenPurpose::class, 'created_via' => Enums\Actor::class],
        'form_requests' => ['status' => Enums\FormRequestStatus::class],
        'patient_messages' => [
            'direction' => Enums\Direction::class,
            'channel' => Enums\Channel::class,
            'author_type' => Enums\MessageAuthor::class,
            'status' => Enums\MessageStatus::class,
        ],
        'data_imports' => ['entity' => Enums\ImportEntity::class, 'status' => Enums\ImportStatus::class],
        'data_import_rows' => ['status' => Enums\ImportRowStatus::class],
        'import_column_mappings' => ['entity' => Enums\ImportEntity::class, 'transform' => Enums\ImportTransform::class],
        'import_value_mappings' => ['field' => Enums\ImportField::class],
        'audit_logs' => ['action' => Enums\AuditAction::class],
    ];

    /** @var array<string, list<string>> CHECK name → condition */
    private const CHECKS = [
        'appointments' => [
            "status <> 'cancelled' OR cancelled_at IS NOT NULL",
            "status <> 'checked_in' OR checked_in_at IS NOT NULL",
        ],
        'tasks' => [
            "status <> 'claimed' OR (claimed_by_user_id IS NOT NULL AND claimed_at IS NOT NULL)",
            "status <> 'done' OR completed_at IS NOT NULL",
        ],
        'follow_up_requests' => ["status NOT IN ('scheduled', 'completed') OR appointment_id IS NOT NULL"],
        'agent_conversation_reviews' => ['score BETWEEN 1 AND 5'],
        'patient_access_tokens' => ['max_uses IS NULL OR use_count <= max_uses'],
        'appointment_types' => ['default_duration_minutes > 0', 'buffer_before_minutes >= 0 AND buffer_after_minutes >= 0', 'max_days_ahead > 0 AND min_notice_minutes >= 0'],
        'appointment_type_provider' => ['duration_minutes IS NULL OR duration_minutes > 0'],
        'schedule_templates' => ['ends_on IS NULL OR ends_on >= starts_on', 'repeat_every_weeks >= 1'],
        'schedule_template_blocks' => ['release_minutes_before IS NULL OR release_minutes_before >= 0'],
        'patient_addresses' => ['ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on'],
        'payer_provider' => ['ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on'],
        'insurance_policies' => ['ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on'],
        'waitlist_entries' => [
            'latest_on IS NULL OR latest_on >= earliest_on',
            'preferred_end_time IS NULL OR preferred_start_time IS NULL OR preferred_end_time > preferred_start_time',
        ],
        'constant_details' => ['sort_order >= 0'],
        'queue_stages' => ['sort_order >= 0'],
    ];

    /** Rows pointing at a shared row: [table, column, referenced table]. */
    private const SHARED_REFERENCES = [
        ['organization_user_role', 'role_id', 'roles'],
        ['work_queues', 'role_id', 'roles'],
        ['agent_conversations', 'ai_prompt_id', 'ai_prompts'],
    ];

    public function up(): void
    {
        // 1. One link between a follow-up and its visit.
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('follow_up_request_id');
        });
        Schema::table('follow_up_requests', function (Blueprint $table) {
            $table->unique('appointment_id');
        });

        // 2. Clearer name.
        Schema::table('appointments', function (Blueprint $table) {
            $table->renameColumn('cancelled_by', 'cancelled_by_party');
        });

        // 3. Fixed values.
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_status_check');
        foreach (self::ENUM_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $enum) {
                $values = implode(', ', array_map(fn (BackedEnum $case) => "'{$case->value}'", $enum::cases()));
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_enum CHECK ({$column} IN ({$values}))");
            }
        }

        // 4. Shared rows (organization_id NULL) or the same organization only. SECURITY DEFINER so the
        //    check also sees rows that RLS hides from app_runtime.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION guard_shared_reference() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE
                referenced_id bigint := (to_jsonb(NEW) ->> TG_ARGV[0])::bigint;
                referenced_organization_id bigint;
            BEGIN
                IF referenced_id IS NULL THEN
                    RETURN NEW;
                END IF;

                EXECUTE format('SELECT organization_id FROM %I WHERE id = $1', TG_ARGV[1])
                    INTO referenced_organization_id USING referenced_id;

                IF referenced_organization_id IS NOT NULL AND referenced_organization_id <> NEW.organization_id THEN
                    RAISE EXCEPTION '%.% points at % % of another organization', TG_TABLE_NAME, TG_ARGV[0], TG_ARGV[1], referenced_id
                        USING ERRCODE = '23503';
                END IF;

                RETURN NEW;
            END $$
        SQL);
        foreach (self::SHARED_REFERENCES as [$table, $column, $referenced]) {
            DB::statement("CREATE TRIGGER {$table}_{$column}_same_organization BEFORE INSERT OR UPDATE OF {$column} ON {$table}
                FOR EACH ROW EXECUTE FUNCTION guard_shared_reference('{$column}', '{$referenced}')");
        }

        // 5. Unique rules.
        DB::statement('CREATE UNIQUE INDEX patient_phones_one_primary ON patient_phones (patient_id) WHERE is_primary');
        DB::statement('CREATE UNIQUE INDEX patient_emails_one_primary ON patient_emails (patient_id) WHERE is_primary');
        DB::statement('CREATE UNIQUE INDEX patient_addresses_one_primary ON patient_addresses (patient_id) WHERE is_primary');
        DB::statement('CREATE UNIQUE INDEX insurance_policies_one_active_per_priority ON insurance_policies (patient_id, priority) WHERE deleted_at IS NULL AND ends_on IS NULL');
        DB::statement('CREATE UNIQUE INDEX providers_one_per_user ON providers (organization_id, user_id) WHERE user_id IS NOT NULL');
        Schema::table('locations', fn (Blueprint $table) => $table->unique(['organization_id', 'name']));
        Schema::table('payers', fn (Blueprint $table) => $table->unique(['organization_id', 'name']));
        Schema::table('work_queues', fn (Blueprint $table) => $table->unique(['organization_id', 'name']));
        Schema::table('visit_reasons', fn (Blueprint $table) => $table->unique(['organization_id', 'name']));
        Schema::table('form_templates', fn (Blueprint $table) => $table->unique(['organization_id', 'name', 'version']));
        Schema::table('queue_stages', fn (Blueprint $table) => $table->unique(['organization_id', 'location_id', 'name'])->nullsNotDistinct());
        Schema::table('waitlist_offers', fn (Blueprint $table) => $table->unique(['waitlist_entry_id', 'starts_at']));

        // 6. Checks.
        foreach (self::CHECKS as $table => $conditions) {
            foreach ($conditions as $index => $condition) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_rule_{$index} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        foreach (self::CHECKS as $table => $conditions) {
            foreach (array_keys($conditions) as $index) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_rule_{$index}");
            }
        }

        Schema::table('waitlist_offers', fn (Blueprint $table) => $table->dropUnique(['waitlist_entry_id', 'starts_at']));
        Schema::table('queue_stages', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'location_id', 'name']));
        Schema::table('form_templates', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'name', 'version']));
        Schema::table('visit_reasons', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'name']));
        Schema::table('work_queues', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'name']));
        Schema::table('payers', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'name']));
        Schema::table('locations', fn (Blueprint $table) => $table->dropUnique(['organization_id', 'name']));
        foreach (['patient_phones_one_primary', 'patient_emails_one_primary', 'patient_addresses_one_primary', 'insurance_policies_one_active_per_priority', 'providers_one_per_user'] as $index) {
            DB::statement("DROP INDEX {$index}");
        }

        foreach (self::SHARED_REFERENCES as [$table, $column]) {
            DB::statement("DROP TRIGGER {$table}_{$column}_same_organization ON {$table}");
        }
        DB::statement('DROP FUNCTION guard_shared_reference()');

        foreach (self::ENUM_COLUMNS as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_{$column}_enum");
            }
        }
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_check CHECK (status IN (
            'requested', 'pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show', 'expired'))");

        Schema::table('appointments', function (Blueprint $table) {
            $table->renameColumn('cancelled_by_party', 'cancelled_by');
        });
        Schema::table('follow_up_requests', function (Blueprint $table) {
            $table->dropUnique(['appointment_id']);
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedBigInteger('follow_up_request_id')->nullable();
            $table->foreign(['organization_id', 'follow_up_request_id'])
                ->references(['organization_id', 'id'])->on('follow_up_requests')->restrictOnDelete();
        });
    }
};
