-- Kit (ConvertKit) mailing-list sync columns on users.
ALTER TABLE users
    ADD COLUMN email_optout_at DATETIME    DEFAULT NULL,
    ADD COLUMN email_paused_at DATETIME    DEFAULT NULL,
    ADD COLUMN kit_synced_at   DATETIME    DEFAULT NULL,
    ADD COLUMN kit_status      VARCHAR(32) DEFAULT NULL;
