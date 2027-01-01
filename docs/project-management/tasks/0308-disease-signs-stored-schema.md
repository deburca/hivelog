---
type: task
tags: [hivelog/task]
status: done
priority: medium
project:
area: entity
created: 2027-01-01
branch: fix/0308-disease-signs-schema-record
release: 4.5.2
depends-on: []
blocked-by:
---
# Task: Restore the stored schema of `disease_signs` after `hivelog_update_10043`

## Context
On hivelog.ddev.site the status report showed "Mismatched entity and/or field definitions: The Disease signs field needs to be updated". The table was correct, but `entity.storage_schema.sql` had no `hive_inspection.field_schema_data.disease_signs` record.

`hivelog_update_10043` uninstalls the single-valued field and installs the multi-valued one under the same name. When the old field held data, core queues it for purging, and the later purge (cron) deletes the schema record by field name, which is the new field's. Sites with no disease signs recorded are not affected.

## Acceptance criteria
- [x] `hivelog_update_10044` finishes the queued purge, then writes the stored schema again; values are kept
- [x] Works both before and after cron has purged (`DiseaseSignsSchemaUpdateTest`)
- [x] phpcs clean; new kernel tests pass
- [x] phpstan and the full kernel suite (CI)
- [ ] Released and applied on hivelog.eu (tracked in the [[4.5.2]] release note)

## Related
- [[0279-quick-inspection-and-colony-strength]]
