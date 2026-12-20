# ZA-PharmaCare Workspace Rules

1. **Read `skills.md` First:** Before implementing any new feature, bugfix, database change, or UI page in this repository, read `skills.md` and `za_pharmacare_mobile_design_system.md` to match the project's MySQL/InnoDB PDO architecture, RBAC guards (`requireLogin()`, `requireAdmin()`), offline local assets (`assets/`), and Excel-compatible CSV report helpers (`sync*Excel($pdo)`).
2. **Mandatory Auto-Update of `skills.md`:** Whenever you add, rename, delete, or modify any feature, PHP page, API endpoint, database table/column, helper function, config/env setting, or asset:
   - Update the relevant feature, schema, and architecture sections in `skills.md` in the same task.
   - Run `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/sync_skills.ps1` to refresh the `<!-- AUTO-STRUCTURE:START --> ... <!-- AUTO-STRUCTURE:END -->` inventory in `skills.md`.
3. **Never Break Security or RBAC:** Preserve `checkSystemLock()`, `triggerSecurityLock()`, `requireAdmin()`, `e()` XSS escaping, MySQL transaction boundaries and row locks, and the request-wide lock that serializes stock changes.
