-- Phase 1: member preferences, onboarding state, and welcome-bonus tracking.
CREATE TABLE IF NOT EXISTS member_prefs (
    user_id             INT UNSIGNED NOT NULL,
    goals               TEXT        NULL,
    interests           TEXT        NULL,
    budget              VARCHAR(40) NULL,
    email_prefs         TEXT        NULL,
    onboarding_step     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    onboarding_done     TINYINT(1)  NOT NULL DEFAULT 0,
    onboarding_skipped  TINYINT(1)  NOT NULL DEFAULT 0,
    checklist_dismissed TINYINT(1)  NOT NULL DEFAULT 0,
    drops_viewed        TINYINT(1)  NOT NULL DEFAULT 0,
    bonus_started_at    DATETIME    NULL,
    bonus_expires_at    DATETIME    NULL,
    updated_at          TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_mp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
