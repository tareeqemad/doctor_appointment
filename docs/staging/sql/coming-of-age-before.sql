-- Before migrate: the task for a client who turned 18 (000550 edited in place). Guarded: running it twice changes nothing.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'tasks_task_type_enum' AND pg_get_constraintdef(oid) LIKE '%coming_of_age%') THEN
        ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_task_type_enum;
        ALTER TABLE tasks ADD CONSTRAINT tasks_task_type_enum CHECK (task_type IN ('agent_handoff', 'booking_approval', 'callback', 'waitlist_offer', 'follow_up_outreach', 'import_review', 'portal_intake', 'coming_of_age'));
    END IF;
END $$;
COMMENT ON COLUMN tasks.task_type IS 'agent_handoff | booking_approval | callback | waitlist_offer | follow_up_outreach | import_review | portal_intake | coming_of_age …';
