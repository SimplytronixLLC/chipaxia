# MEDHORYN staging release gates

No production merge, migration, activation or deployment without explicit approval.

## Before staging

- Confirm integration branch HEAD and clean isolated worktree.
- Run composer check-platform-reqs using the target PHP binary.
- Run npm ci, npm run build, full Pest suite and PHPStan; review formatting and frontend checks.
- Inspect all changes since verified baseline 8c83d50.
- Verify migrations on a disposable database and a sanitized production-shaped staging database.
- Verify admin route authorization, CSRF, suppression precedence, idempotency and attachment integrity.
- Confirm BigRock resource limits, cron cadence, outbound IMAP policy, PHP IMAP extension and optional PDF binaries.

## Staging defaults

Use isolated database, storage and application URL. Disable outgoing mail delivery using log transport. Keep MEDHORYN_ENABLED, MEDHORYN_SCHEDULE_ENABLED, MEDHORYN_HISTORICAL_SYNC_ENABLED, MEDHORYN_REPLY_EXCERPT_ENABLED, MEDHORYN_SHADOW_TRAINING_ENABLED, MEDHORYN_PDF_EXTRACTION_ENABLED and MEDHORYN_DEFERRED_RECOVERY_ENABLED false initially. Outreach remains hard-disabled. Never copy credentials into Git.

## Pilot

Enable only the engine on staging after migration verification. Test synthetic imports, then authorized small samples before the 5000-contact import. Verify PWA polling, audit records, file limits, checkpoint resume and suppression preservation. Authorize mailbox access separately; use read-only connection and verify UID checkpoints. Do not activate scheduled jobs until resource measurements are reviewed.

## Production approval

Record exact tested commit, test results, resource observations and unresolved issues. Back up database, application and relevant assets; verify backup checksums and rehearse rollback. Require explicit production approval. Deploy with all automation disabled initially. Enable individual capabilities only after smoke tests and approval. Never assume down migrations safely preserve newly collected data.

## Scope

Foundation release is not autonomous MEDHORYN V1. Contact discovery, continuous inbox processing, compliant outreach, RFQ automation, model promotion and rollback require separate implementation and acceptance.
