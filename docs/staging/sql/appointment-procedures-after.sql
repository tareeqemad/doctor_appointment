-- After migrate (000435 created appointment_procedures): each session's code and fee become its first line,
-- then appointments loses the columns. Guarded: once the columns are gone it does nothing.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                    WHERE table_schema = 'public' AND table_name = 'appointments' AND column_name = 'procedure_code') THEN
        RETURN;
    END IF;

    -- a fee with no code would be lost: stop and look (the transaction undoes nothing else here)
    IF EXISTS (SELECT 1 FROM appointments WHERE procedure_code IS NULL AND coalesce(fee_cents, 0) > 0) THEN
        RAISE EXCEPTION 'An appointment has a fee but no procedure code: give it a code first';
    END IF;

    -- a session booked between migrate and now already has its line (the new trigger)
    INSERT INTO appointment_procedures (organization_id, appointment_id, position, procedure_code, fee_cents)
    SELECT a.organization_id, a.id, 1, a.procedure_code, a.fee_cents
      FROM appointments a
     WHERE a.procedure_code IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM appointment_procedures p
                        WHERE p.organization_id = a.organization_id AND p.appointment_id = a.id);

    ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_valid_fee;
    ALTER TABLE appointments DROP COLUMN procedure_code, DROP COLUMN fee_cents;
END $$;

SELECT 'appointment_procedures lines: ' || count(*) FROM appointment_procedures;
