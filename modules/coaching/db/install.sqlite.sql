CREATE TABLE IF NOT EXISTS coaching_engagements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    title TEXT NOT NULL,
    coaching_type TEXT NOT NULL DEFAULT 'personal',
    status TEXT NOT NULL DEFAULT 'active',
    objective TEXT NULL,
    coach_user_id INTEGER NULL,
    progress_percent INTEGER NOT NULL DEFAULT 0,
    start_date TEXT NULL,
    target_date TEXT NULL,
    next_review_date TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_coaching_engagements_client ON coaching_engagements(client_id);
CREATE INDEX IF NOT EXISTS idx_coaching_engagements_prospect ON coaching_engagements(prospect_id);
CREATE INDEX IF NOT EXISTS idx_coaching_engagements_status ON coaching_engagements(status);
CREATE INDEX IF NOT EXISTS idx_coaching_engagements_review ON coaching_engagements(next_review_date);

CREATE TABLE IF NOT EXISTS coaching_goals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    engagement_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    metric_label TEXT NULL,
    progress_percent INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active',
    due_date TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_coaching_goals_engagement ON coaching_goals(engagement_id);
CREATE INDEX IF NOT EXISTS idx_coaching_goals_status ON coaching_goals(status);

CREATE TABLE IF NOT EXISTS coaching_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    engagement_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NULL,
    status TEXT NOT NULL DEFAULT 'scheduled',
    notes TEXT NULL,
    agenda TEXT NULL,
    private_notes TEXT NULL,
    shared_summary TEXT NULL,
    decisions TEXT NULL,
    next_steps TEXT NULL,
    session_rating INTEGER NULL,
    attendance_status TEXT NOT NULL DEFAULT 'pending',
    completed_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_coaching_sessions_engagement ON coaching_sessions(engagement_id);
CREATE INDEX IF NOT EXISTS idx_coaching_sessions_dates ON coaching_sessions(start_at, end_at);

CREATE TABLE IF NOT EXISTS coaching_actions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    engagement_id INTEGER NOT NULL,
    goal_id INTEGER NULL,
    session_id INTEGER NULL,
    task_id INTEGER NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    priority TEXT NOT NULL DEFAULT 'medium',
    due_at TEXT NULL,
    owner_user_id INTEGER NULL,
    completed_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
    FOREIGN KEY (goal_id) REFERENCES coaching_goals(id) ON DELETE SET NULL,
    FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_coaching_actions_engagement ON coaching_actions(engagement_id);
CREATE INDEX IF NOT EXISTS idx_coaching_actions_goal ON coaching_actions(goal_id);
CREATE INDEX IF NOT EXISTS idx_coaching_actions_status_due ON coaching_actions(status, due_at);

CREATE TABLE IF NOT EXISTS coaching_checkins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    engagement_id INTEGER NOT NULL,
    session_id INTEGER NULL,
    form_id INTEGER NOT NULL,
    form_version_id INTEGER NULL,
    public_link_id INTEGER NULL,
    title TEXT NOT NULL,
    checkin_type TEXT NOT NULL DEFAULT 'weekly',
    due_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_coaching_checkins_engagement ON coaching_checkins(engagement_id);
CREATE INDEX IF NOT EXISTS idx_coaching_checkins_form ON coaching_checkins(form_id);
