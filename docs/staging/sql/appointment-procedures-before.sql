-- Before migrate: appointment_procedures (a session's codes move from appointments into their own table).
-- Every step is guarded: running it twice changes nothing.

-- 000290 edited in place: a visit type's fee is billed as a code (a free consultation needs none).
-- Fails, and the deploy stops, if a type has a fee without a code: give it one first.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'appointment_types_fee_has_a_code') THEN
        ALTER TABLE appointment_types ADD CONSTRAINT appointment_types_fee_has_a_code
            CHECK (procedure_code IS NOT NULL OR coalesce(fee_cents, 0) = 0);
    END IF;
    -- and is a main code, never an add-on (Constant::ADD_ON_PROCEDURE_CODES, same list as the migration)
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'appointment_types_main_code') THEN
        ALTER TABLE appointment_types ADD CONSTRAINT appointment_types_main_code
            CHECK (procedure_code IS NULL OR procedure_code NOT IN ('90785', '90833', '90836', '90838', '90840'));
    END IF;
END $$;

-- 000430 edited in place: the BEFORE INSERT trigger that copied the type's code onto the appointment goes.
-- 000435 creates the AFTER INSERT trigger of the same name (and replaces its function), so the old one
-- must be gone before migrate.
DROP TRIGGER IF EXISTS appointments_take_the_billing ON appointments;
