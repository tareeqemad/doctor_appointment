-- Before migrate: a video session's own link (000430 edited in place). Guarded: running it twice changes nothing.
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS video_url varchar(255);
COMMENT ON COLUMN appointments.video_url IS 'the link of a video session made for it alone (a meeting); empty: the room of its provider (providers.telehealth_url)';
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'appointments_valid_video_url') THEN
        ALTER TABLE appointments ADD CONSTRAINT appointments_valid_video_url CHECK (video_url IS NULL OR video_url ~ '^https://');
    END IF;
END $$;
