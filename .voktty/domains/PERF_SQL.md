# SQL Perf Checklist (Vanilla PHP CRM)

## 1) Apply indexes (staging first)

Preferred path (migration pipeline):

```bash
php bin/migrate_core_and_modules.php
```

Fallback (manual SQL if required):

```bash
mysql -h <host> -u <user> -p <db_name> < db/sql/mysql/20260521_perf_phase2_indexes.sql
```

## 2) Capture baseline and after

Measure p95 response time (or median + p95) for:
- `router.php?view=prospectos&modo=lista`
- `router.php?view=tareas&modo=lista`
- `router.php?view=notas&modo=lista`
- bell stream/read endpoints (`notifications` usage)

Keep at least 30 samples per route before and after.

## 3) Verify query plans

Run `EXPLAIN`/`EXPLAIN ANALYZE` for hot queries and confirm index usage (`type=range/ref`, low rows):

```sql
EXPLAIN SELECT id, user_id, is_read, created_at
FROM notifications
WHERE user_id = 1 AND is_read = 0
ORDER BY created_at DESC
LIMIT 20;
```

```sql
EXPLAIN SELECT SUM(CASE WHEN next_step_at IS NOT NULL AND DATE(next_step_at) < CURDATE() THEN 1 ELSE 0 END)
FROM crm_interactions
WHERE prospect_id IS NOT NULL;
```

```sql
EXPLAIN SELECT id, due_at, status
FROM tasks
WHERE prospect_id = 123
ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC
LIMIT 50;
```

```sql
EXPLAIN SELECT n.id, n.created_at
FROM core_notes n
WHERE n.source_type = 'manual' AND n.client_id = 10
ORDER BY n.created_at DESC
LIMIT 100;
```

## 4) Validate side-effects

- Check insert/update latency on `tasks`, `core_notes`, `crm_interactions`.
- Track index size growth (`SHOW TABLE STATUS`, `information_schema.statistics`).
- If write latency regresses, remove the least-used index first.

## 5) Slow query loop

Enable slow query log temporarily and iterate:
- `long_query_time = 0.3` (or `0.5`)
- collect top offenders
- add/refine index only when query appears repeatedly
