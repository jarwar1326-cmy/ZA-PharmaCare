---
name: update-project-skills
description: >-
  Use this skill whenever adding, modifying, or removing features, pages, APIs,
  database tables, or helpers in ZA-PharmaCare so that skills.md stays
  automatically synchronized with the codebase.
---

# Update ZA-PharmaCare `skills.md`

Keep `skills.md` accurate after any structural or feature change in `ZA-PharmaCare`.

## Steps

1. Inspect the modified or newly added files (PHP pages, `api_*.php`, `config.php`, `includes/`, `database/`, `assets/`).
2. Update the narrative sections in `skills.md`:
   - **Section 2 (Environment & Configuration):** Add any new `ZA_*` environment variables.
   - **Section 3 (Core Architecture & Subsystems):** Document new helpers, auth/security rules, or CSV sync functions.
   - **Section 4 (Database Schema):** Document new tables or columns in `includes/csv_database.php::CsvBackedPDO::createSchema()` and their canonical CSV headers.
   - **Section 5 (Pages, APIs & Feature Modules):** Add/update the route, auth guard, and GET/POST/JSON responsibilities.
3. Run the deterministic structure scanner to refresh the auto-generated directory tree, route table, functions list, and tables list:
   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/sync_skills.ps1
   ```
4. Verify `skills.md` has valid Markdown and no stale file paths or symbol names.
