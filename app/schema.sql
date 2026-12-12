CREATE TABLE IF NOT EXISTS users (
 id TEXT PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password TEXT NOT NULL,
 role TEXT NOT NULL CHECK(role IN ('user','teacher','admin')), active INTEGER NOT NULL DEFAULT 1,
 features TEXT NOT NULL DEFAULT '{}', auth_version INTEGER NOT NULL DEFAULT 1,
 must_change_password INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, last_login TEXT
);
CREATE TABLE IF NOT EXISTS groups (id TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', features TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS group_preferences (group_id TEXT PRIMARY KEY REFERENCES groups(id) ON DELETE CASCADE, address_mode TEXT NOT NULL DEFAULT 'formal' CHECK(address_mode IN ('formal','informal')));
CREATE TABLE IF NOT EXISTS group_members (group_id TEXT REFERENCES groups(id) ON DELETE CASCADE, user_id TEXT REFERENCES users(id) ON DELETE CASCADE, PRIMARY KEY(group_id,user_id));
CREATE TABLE IF NOT EXISTS group_periods (
 group_id TEXT PRIMARY KEY REFERENCES groups(id) ON DELETE CASCADE,
 access_start TEXT, access_end TEXT, course_start TEXT, course_end TEXT,
 access_start_at INTEGER, access_end_before INTEGER,
 CHECK(access_start IS NULL OR access_end IS NULL OR access_start<=access_end),
 CHECK((course_start IS NULL AND course_end IS NULL) OR (course_start IS NOT NULL AND course_end IS NOT NULL AND course_start<=course_end)),
 CHECK(access_start IS NULL OR course_start IS NULL OR access_start<=course_start),
 CHECK(access_end IS NULL OR course_end IS NULL OR course_end<=access_end)
);
CREATE TABLE IF NOT EXISTS group_revisions (group_id TEXT PRIMARY KEY REFERENCES groups(id) ON DELETE CASCADE, version INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS projects (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE, group_id TEXT REFERENCES groups(id) ON DELETE CASCADE, created_by TEXT REFERENCES users(id) ON DELETE SET NULL, name TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, CHECK ((user_id IS NULL) != (group_id IS NULL)));
CREATE TABLE IF NOT EXISTS files (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE, path TEXT NOT NULL, kind TEXT NOT NULL DEFAULT 'file', content TEXT NOT NULL DEFAULT '', version INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL, UNIQUE(project_id,path));
CREATE TABLE IF NOT EXISTS project_types (id TEXT PRIMARY KEY, name TEXT NOT NULL UNIQUE COLLATE NOCASE, description TEXT NOT NULL DEFAULT '', language TEXT NOT NULL CHECK(language IN ('web','php','python')), active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)), version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS project_type_files (type_id TEXT REFERENCES project_types(id) ON DELETE CASCADE, path TEXT NOT NULL, content TEXT NOT NULL DEFAULT '', PRIMARY KEY(type_id,path));
CREATE TABLE IF NOT EXISTS file_updates (file_id TEXT REFERENCES files(id) ON DELETE CASCADE, version INTEGER NOT NULL, client_id TEXT NOT NULL, changes TEXT NOT NULL, PRIMARY KEY(file_id,version));
CREATE TABLE IF NOT EXISTS file_editors (file_id TEXT REFERENCES files(id) ON DELETE CASCADE, client_id TEXT NOT NULL, user_id TEXT REFERENCES users(id) ON DELETE CASCADE, touched INTEGER NOT NULL, PRIMARY KEY(file_id,client_id));
CREATE TABLE IF NOT EXISTS messages (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id TEXT NOT NULL REFERENCES groups(id) ON DELETE CASCADE, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, body TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS messages_group ON messages(group_id,id);
CREATE TABLE IF NOT EXISTS connections (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, host TEXT NOT NULL, db_name TEXT NOT NULL, username TEXT NOT NULL, secret TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS scim_accounts (
 external_id TEXT PRIMARY KEY,
 user_id TEXT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
 version INTEGER NOT NULL DEFAULT 1,
 invitation TEXT NOT NULL DEFAULT 'none',
 retry_at INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS scim_invitations_due ON scim_accounts(invitation,retry_at);

CREATE TABLE IF NOT EXISTS events (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT REFERENCES users(id) ON DELETE SET NULL, event TEXT NOT NULL, details TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS events_date ON events(created_at);
CREATE TABLE IF NOT EXISTS rate_limits (key TEXT PRIMARY KEY, hits INTEGER NOT NULL, expires INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS password_resets (token_hash TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, email TEXT NOT NULL, auth_version INTEGER NOT NULL, expires_at INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS password_resets_user ON password_resets(user_id);
CREATE INDEX IF NOT EXISTS password_resets_expiry ON password_resets(expires_at);
INSERT OR IGNORE INTO settings(key,value) VALUES('features','{"files":true,"editor":true,"html":true,"php":true,"python":true,"database":true,"chat":true}');
INSERT OR IGNORE INTO settings(key,value) VALUES('converter_formats','["csv","tsv","json","xml","jsonl","yaml","md"]');

CREATE TABLE IF NOT EXISTS chat_attachments (id TEXT PRIMARY KEY,message_id INTEGER NOT NULL UNIQUE REFERENCES messages(id) ON DELETE CASCADE,name TEXT NOT NULL,extension TEXT NOT NULL,size INTEGER NOT NULL,content BLOB NOT NULL);
CREATE TABLE IF NOT EXISTS chat_state (group_id TEXT PRIMARY KEY REFERENCES groups(id) ON DELETE CASCADE,revision INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS chat_presence (group_id TEXT REFERENCES groups(id) ON DELETE CASCADE,user_id TEXT REFERENCES users(id) ON DELETE CASCADE,touched INTEGER NOT NULL,PRIMARY KEY(group_id,user_id));

CREATE INDEX IF NOT EXISTS group_members_user ON group_members(user_id,group_id);

CREATE TABLE IF NOT EXISTS workspace_uploads (file_id TEXT PRIMARY KEY REFERENCES files(id) ON DELETE CASCADE,extension TEXT NOT NULL,size INTEGER NOT NULL,content BLOB NOT NULL);
CREATE TABLE IF NOT EXISTS mail_templates (id TEXT PRIMARY KEY, name TEXT NOT NULL UNIQUE COLLATE NOCASE, subject TEXT NOT NULL, body TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS welcome_mails (id TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, created_by TEXT REFERENCES users(id) ON DELETE SET NULL, request_key TEXT NOT NULL UNIQUE, recipient TEXT NOT NULL, template_name TEXT NOT NULL, auth_version INTEGER NOT NULL, payload TEXT, status TEXT NOT NULL CHECK(status IN ('pending','sending','sent','failed','uncertain','expired','cancelled')), error TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS welcome_mails_created ON welcome_mails(created_at);
CREATE TABLE IF NOT EXISTS user_profiles (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, first_name TEXT NOT NULL DEFAULT '', last_name TEXT NOT NULL DEFAULT '', bio TEXT NOT NULL DEFAULT '', urls TEXT NOT NULL DEFAULT '[]', picture BLOB, picture_mime TEXT, picture_version INTEGER NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL);

CREATE TABLE IF NOT EXISTS profile_sharing (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, consent_version TEXT NOT NULL, consent_text TEXT NOT NULL, granted_at TEXT NOT NULL);

CREATE TABLE IF NOT EXISTS lab_type_config (type_id TEXT PRIMARY KEY REFERENCES project_types(id) ON DELETE CASCADE, config TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS lab_project_config (project_id TEXT PRIMARY KEY REFERENCES projects(id) ON DELETE CASCADE, config TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS lab_objects (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE, kind TEXT NOT NULL CHECK(kind IN ('graph','dataset','network','prompt','rag','conversation','assistant','evaluation','reasoning','visualization','journey','landscape','readiness','statistics','geo','agent','archive','pipeline','governance','rollout')), name TEXT NOT NULL, content TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS lab_objects_project ON lab_objects(project_id,kind);
CREATE TABLE IF NOT EXISTS readiness_revisions (object_id TEXT NOT NULL REFERENCES lab_objects(id) ON DELETE CASCADE, version INTEGER NOT NULL, actor_id TEXT REFERENCES users(id) ON DELETE SET NULL, content TEXT NOT NULL, saved_at TEXT NOT NULL, PRIMARY KEY(object_id,version));
CREATE INDEX IF NOT EXISTS readiness_revisions_actor ON readiness_revisions(actor_id,object_id);
CREATE TABLE IF NOT EXISTS learning_presence (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, context TEXT NOT NULL, touched INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS ai_connections (id TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, name TEXT NOT NULL, provider TEXT NOT NULL, base_url TEXT NOT NULL, model TEXT NOT NULL, capability TEXT NOT NULL, secret TEXT NOT NULL, shared INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS ai_grants (project_id TEXT REFERENCES projects(id) ON DELETE CASCADE, connection_id TEXT REFERENCES ai_connections(id) ON DELETE CASCADE, max_calls INTEGER NOT NULL DEFAULT 100, PRIMARY KEY(project_id,connection_id));
CREATE TABLE IF NOT EXISTS ai_calls (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE SET NULL, project_id TEXT REFERENCES projects(id) ON DELETE CASCADE, connection_id TEXT REFERENCES ai_connections(id) ON DELETE CASCADE, state TEXT NOT NULL, result TEXT, tokens INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL, UNIQUE(user_id,id));
CREATE INDEX IF NOT EXISTS ai_calls_connection ON ai_calls(connection_id,project_id,created);
CREATE TABLE IF NOT EXISTS project_connections (project_id TEXT PRIMARY KEY REFERENCES projects(id) ON DELETE CASCADE, host TEXT NOT NULL, db_name TEXT NOT NULL, username TEXT NOT NULL, secret TEXT NOT NULL);

CREATE TABLE IF NOT EXISTS lab_personas (
    id TEXT PRIMARY KEY,
    project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    content TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1,
    archived INTEGER NOT NULL DEFAULT 0 CHECK (archived IN (0,1)),
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS lab_personas_project ON lab_personas(project_id,archived,name);

-- Standalone private/group boards; scope is immutable. Sharing creates an explicit copy.
CREATE TABLE IF NOT EXISTS canvases (id TEXT PRIMARY KEY,owner_id TEXT REFERENCES users(id) ON DELETE CASCADE,group_id TEXT REFERENCES groups(id) ON DELETE CASCADE,created_by TEXT REFERENCES users(id) ON DELETE SET NULL,kind TEXT NOT NULL CHECK(kind IN ('business','value','lean','empathy','experiment','smart','swot','pestel')),name TEXT NOT NULL,content TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1,archived INTEGER NOT NULL DEFAULT 0,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,CHECK ((owner_id IS NULL)!=(group_id IS NULL)));
CREATE INDEX IF NOT EXISTS canvases_owner ON canvases(owner_id,updated_at);
CREATE INDEX IF NOT EXISTS canvases_group ON canvases(group_id,updated_at);
CREATE TABLE IF NOT EXISTS canvas_mutations (canvas_id TEXT NOT NULL REFERENCES canvases(id) ON DELETE CASCADE,id TEXT NOT NULL,user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,request_hash TEXT NOT NULL,PRIMARY KEY(canvas_id,id));

CREATE TABLE IF NOT EXISTS canvas_removed_cards (canvas_id TEXT NOT NULL REFERENCES canvases(id) ON DELETE CASCADE,card_id TEXT NOT NULL,PRIMARY KEY(canvas_id,card_id));

CREATE TABLE IF NOT EXISTS canvas_trash (canvas_id TEXT PRIMARY KEY REFERENCES canvases(id) ON DELETE CASCADE,deleted_at TEXT NOT NULL,deleted_by TEXT REFERENCES users(id) ON DELETE SET NULL);

CREATE TABLE IF NOT EXISTS ai_group_grants (group_id TEXT NOT NULL REFERENCES groups(id) ON DELETE CASCADE, connection_id TEXT NOT NULL REFERENCES ai_connections(id) ON DELETE CASCADE, max_calls INTEGER NOT NULL, max_tokens INTEGER NOT NULL, max_output_tokens INTEGER NOT NULL DEFAULT 2048, version INTEGER NOT NULL DEFAULT 1, PRIMARY KEY(group_id,connection_id));
CREATE TABLE IF NOT EXISTS ai_call_groups (call_id TEXT PRIMARY KEY REFERENCES ai_calls(id) ON DELETE CASCADE, group_id TEXT REFERENCES groups(id) ON DELETE SET NULL, reserved_tokens INTEGER NOT NULL, estimated INTEGER NOT NULL DEFAULT 1);
CREATE INDEX IF NOT EXISTS ai_call_groups_group ON ai_call_groups(group_id);

CREATE TABLE IF NOT EXISTS agent_runs (id TEXT PRIMARY KEY, object_id TEXT NOT NULL REFERENCES lab_objects(id) ON DELETE CASCADE, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, config TEXT NOT NULL, runtime TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, lease TEXT, lease_at INTEGER, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS agent_runs_object ON agent_runs(object_id);
CREATE TABLE IF NOT EXISTS agent_actions (request TEXT PRIMARY KEY, run_id TEXT NOT NULL REFERENCES agent_runs(id) ON DELETE CASCADE, fingerprint TEXT NOT NULL, state TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS agent_mcp_profiles (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, project_id TEXT REFERENCES projects(id) ON DELETE CASCADE, selection TEXT NOT NULL DEFAULT '{}', max_rows INTEGER NOT NULL DEFAULT 25, enabled INTEGER NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1, token_hash TEXT UNIQUE, token_expires INTEGER, token_auth_version INTEGER, connection_hash TEXT, updated_at TEXT NOT NULL, write_selection TEXT NOT NULL DEFAULT '{}');
CREATE TABLE IF NOT EXISTS agent_mcp_log (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, tool TEXT NOT NULL, status TEXT NOT NULL, row_count INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS mcp_oauth_clients (id TEXT PRIMARY KEY, name TEXT NOT NULL, redirects TEXT NOT NULL, created INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS mcp_oauth_codes (hash TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, client_id TEXT NOT NULL REFERENCES mcp_oauth_clients(id) ON DELETE CASCADE, redirect TEXT NOT NULL, challenge TEXT NOT NULL, resource TEXT NOT NULL, profile_version INTEGER NOT NULL, auth_version INTEGER NOT NULL, expires INTEGER NOT NULL, scope TEXT NOT NULL DEFAULT 'db:read');
CREATE TABLE IF NOT EXISTS mcp_oauth_grants (id TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, client_id TEXT NOT NULL REFERENCES mcp_oauth_clients(id) ON DELETE CASCADE, profile_version INTEGER NOT NULL, auth_version INTEGER NOT NULL, connection_hash TEXT NOT NULL, resource TEXT NOT NULL, refresh_hash TEXT UNIQUE, expires INTEGER NOT NULL, revoked INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL, scope TEXT NOT NULL DEFAULT 'db:read');
CREATE TABLE IF NOT EXISTS mcp_oauth_access (hash TEXT PRIMARY KEY, grant_id TEXT NOT NULL REFERENCES mcp_oauth_grants(id) ON DELETE CASCADE, expires INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS mcp_oauth_refresh_used (hash TEXT PRIMARY KEY, grant_id TEXT NOT NULL REFERENCES mcp_oauth_grants(id) ON DELETE CASCADE);

CREATE TABLE IF NOT EXISTS loop_runs (id TEXT PRIMARY KEY, object_id TEXT NOT NULL REFERENCES lab_objects(id) ON DELETE CASCADE, user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, config TEXT NOT NULL, runtime TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, lease TEXT, lease_at INTEGER, halt INTEGER NOT NULL DEFAULT 0 CHECK(halt IN(0,1,2)), created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS loop_runs_object ON loop_runs(object_id);
CREATE TABLE IF NOT EXISTS loop_requests (request TEXT PRIMARY KEY, run_id TEXT NOT NULL REFERENCES loop_runs(id) ON DELETE CASCADE, fingerprint TEXT NOT NULL, state TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS materials (id TEXT PRIMARY KEY,title TEXT NOT NULL,description TEXT NOT NULL DEFAULT '',category TEXT NOT NULL DEFAULT '',kind TEXT NOT NULL CHECK(kind IN ('document','link')),url TEXT NOT NULL DEFAULT '',enabled INTEGER NOT NULL DEFAULT 1,version INTEGER NOT NULL DEFAULT 1,created_by TEXT REFERENCES users(id) ON DELETE SET NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS material_files (material_id TEXT PRIMARY KEY REFERENCES materials(id) ON DELETE CASCADE,filename TEXT NOT NULL,size INTEGER NOT NULL,content BLOB NOT NULL);
CREATE TABLE IF NOT EXISTS material_groups (material_id TEXT NOT NULL REFERENCES materials(id) ON DELETE CASCADE,group_id TEXT NOT NULL REFERENCES groups(id) ON DELETE CASCADE,PRIMARY KEY(material_id,group_id));
CREATE INDEX IF NOT EXISTS material_groups_group ON material_groups(group_id,material_id);

CREATE TABLE IF NOT EXISTS agent_mcp_changes (id TEXT PRIMARY KEY,user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,profile_version INTEGER NOT NULL,connection_hash TEXT NOT NULL,payload TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',expires INTEGER NOT NULL,result TEXT);
CREATE INDEX IF NOT EXISTS agent_mcp_changes_user ON agent_mcp_changes(user_id,expires);

CREATE TABLE IF NOT EXISTS mcp_oauth_consents (hash TEXT PRIMARY KEY,user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,profile_version INTEGER NOT NULL,auth_version INTEGER NOT NULL,fingerprint TEXT NOT NULL,payload TEXT NOT NULL,created INTEGER NOT NULL,expires INTEGER NOT NULL,completed INTEGER NOT NULL DEFAULT 0);
CREATE INDEX IF NOT EXISTS mcp_oauth_consents_user ON mcp_oauth_consents(user_id,expires);

CREATE TABLE IF NOT EXISTS lab_states (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE, kind TEXT NOT NULL CHECK(kind IN ('landscape','readiness','governance')), source_id TEXT REFERENCES lab_objects(id) ON DELETE SET NULL, source_version INTEGER NOT NULL, name TEXT NOT NULL, content TEXT NOT NULL, created_by TEXT REFERENCES users(id) ON DELETE SET NULL, created_at TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS lab_states_project ON lab_states(project_id,kind);

CREATE TABLE IF NOT EXISTS academy_leads (
 id TEXT PRIMARY KEY, source TEXT NOT NULL, email TEXT NOT NULL, name TEXT NOT NULL DEFAULT '',
 company TEXT NOT NULL DEFAULT '', interest TEXT NOT NULL, lang TEXT NOT NULL, message TEXT NOT NULL DEFAULT '',
 created_at TEXT NOT NULL, requested_at TEXT NOT NULL, consent TEXT NOT NULL,
 status TEXT NOT NULL DEFAULT 'new', notes TEXT NOT NULL DEFAULT '', version INTEGER NOT NULL DEFAULT 1,
 notification TEXT NOT NULL DEFAULT 'pending'
);
CREATE INDEX IF NOT EXISTS academy_leads_created ON academy_leads(created_at DESC,id);

CREATE TABLE IF NOT EXISTS academy_crm_outbox (
 lead_id TEXT PRIMARY KEY, version INTEGER NOT NULL, revoked INTEGER NOT NULL,
 delivered INTEGER NOT NULL DEFAULT 0, attempts INTEGER NOT NULL DEFAULT 0,
 retry_at INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS academy_crm_outbox_due ON academy_crm_outbox(revoked DESC, retry_at, lead_id)
 WHERE delivered < version;

CREATE TRIGGER IF NOT EXISTS academy_crm_queue_insert AFTER INSERT ON academy_leads BEGIN
 INSERT INTO academy_crm_outbox(lead_id,version,revoked)
 VALUES(NEW.id,NEW.version,NEW.status='withdrawn') ON CONFLICT(lead_id) DO NOTHING;
END;
CREATE TRIGGER IF NOT EXISTS academy_crm_queue_status AFTER UPDATE OF status ON academy_leads
 WHEN OLD.status <> NEW.status BEGIN
 INSERT INTO academy_crm_outbox(lead_id,version,revoked)
 VALUES(NEW.id,NEW.version,NEW.status='withdrawn')
 ON CONFLICT(lead_id) DO UPDATE SET
 version=excluded.version,revoked=excluded.revoked,attempts=0,retry_at=0;
END;
CREATE TRIGGER IF NOT EXISTS academy_crm_queue_delete AFTER DELETE ON academy_leads BEGIN
 INSERT INTO academy_crm_outbox(lead_id,version,revoked) VALUES(OLD.id,OLD.version+1,1)
 ON CONFLICT(lead_id) DO UPDATE SET
 version=excluded.version,revoked=1,attempts=0,retry_at=0;
END;

CREATE TABLE IF NOT EXISTS team_check_rounds (
 id TEXT PRIMARY KEY,
 group_id TEXT NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
 owner_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 title TEXT NOT NULL,
 language TEXT NOT NULL CHECK(language IN ('de','en')),
 state TEXT NOT NULL DEFAULT 'open' CHECK(state IN ('open','closed','published')),
 created_at TEXT NOT NULL,
 closed_at TEXT,
 published_at TEXT,
 tally TEXT,
 result TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS team_check_group_open ON team_check_rounds(group_id) WHERE state='open';
CREATE INDEX IF NOT EXISTS team_check_owner ON team_check_rounds(owner_id,created_at);
CREATE TABLE IF NOT EXISTS team_check_invitations (
 round_id TEXT NOT NULL REFERENCES team_check_rounds(id) ON DELETE CASCADE,
 user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 address_hash TEXT NOT NULL,
 token_hash TEXT UNIQUE,
 expires_at INTEGER,
 accepted INTEGER NOT NULL DEFAULT 0 CHECK(accepted IN (0,1)),
 used INTEGER NOT NULL DEFAULT 0 CHECK(used IN (0,1)),
 mail_state TEXT NOT NULL DEFAULT 'queued' CHECK(mail_state IN ('queued','sending','sent','failed','uncertain','unavailable')),
 mail_attempt TEXT,
 mail_updated INTEGER,
 PRIMARY KEY(round_id,user_id)
);
CREATE INDEX IF NOT EXISTS team_check_invited_user ON team_check_invitations(user_id,round_id);
CREATE INDEX IF NOT EXISTS team_check_mail_queue ON team_check_invitations(round_id,mail_state,user_id);
