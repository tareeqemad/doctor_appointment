-- Before migrate: the task types for a client who turned 18 and for a safety answer on a questionnaire (000550 edited in place).
-- Guarded: running it twice changes nothing; it covers coming-of-age-before.sql too, run or not.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'tasks_task_type_enum' AND pg_get_constraintdef(oid) LIKE '%measure_alert%') THEN
        ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_task_type_enum;
        ALTER TABLE tasks ADD CONSTRAINT tasks_task_type_enum CHECK (task_type IN ('agent_handoff', 'booking_approval', 'callback', 'waitlist_offer', 'follow_up_outreach', 'import_review', 'portal_intake', 'coming_of_age', 'measure_alert'));
    END IF;
END $$;
COMMENT ON COLUMN tasks.task_type IS 'agent_handoff | booking_approval | callback | waitlist_offer | follow_up_outreach | import_review | portal_intake | coming_of_age | measure_alert …';
COMMENT ON SCHEMA clinical_pkg IS 'Clinical records: who may read them, a signed progress note is final, the diagnoses of a merged chart move, a measure is scored';
