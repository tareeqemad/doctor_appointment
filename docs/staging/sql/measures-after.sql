-- After migrate (it creates measures): a clinic's form may be a standard questionnaire (000270 edited in place).
-- Guarded: running it twice changes nothing. InstallDefaultConstants then gives every clinic its PHQ-9 and GAD-7 forms.
ALTER TABLE form_templates ADD COLUMN IF NOT EXISTS measure_id bigint;
COMMENT ON COLUMN form_templates.measure_id IS 'a standard questionnaire (PHQ-9): its questions are the platform''s, scored when completed, never edited here; one form per measure in a clinic';
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'form_templates_measure_id_foreign') THEN
        ALTER TABLE form_templates ADD CONSTRAINT form_templates_measure_id_foreign FOREIGN KEY (measure_id) REFERENCES measures (id) ON DELETE RESTRICT;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'form_templates_organization_id_measure_id_unique') THEN
        ALTER TABLE form_templates ADD CONSTRAINT form_templates_organization_id_measure_id_unique UNIQUE (organization_id, measure_id);
    END IF;
END $$;
