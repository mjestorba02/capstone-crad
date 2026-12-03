"""Builds docker/seed/crad_seed.sql from sql/crad_full_database.sql.

The seed is what a brand-new production database is loaded with on first boot
(see docker/init-db.php). It keeps the schema and the realistic sample records,
and removes what must not travel to production:
  - CREATE DATABASE / USE (the managed database has its own generated name)
  - view DEFINER clauses (the managed DB user cannot create views as root)
  - local audit-log rows from testing
  - the local app_secret (production generates its own) and reminder sweep marker

Usage (from the project root):  python docker/build_seed.py
"""
import os
import re

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, 'sql', 'crad_full_database.sql')
DST = os.path.join(ROOT, 'docker', 'seed', 'crad_seed.sql')

with open(SRC, encoding='utf-8') as fh:
    lines = fh.read().splitlines()

out = []
for line in lines:
    if line.startswith('CREATE DATABASE ') or line.startswith('USE `'):
        continue
    if line.startswith('/*!50013 DEFINER='):
        continue
    if line.startswith('INSERT INTO `audit_logs`'):
        continue
    if line.startswith('INSERT INTO `system_settings`'):
        line = re.sub(r",?\('(app_secret|last_reminder_sweep)',[^)]*\)", '', line)
        line = line.replace('VALUES ,(', 'VALUES (')
    out.append(line)

os.makedirs(os.path.dirname(DST), exist_ok=True)
with open(DST, 'w', encoding='utf-8', newline='\n') as fh:
    fh.write('\n'.join(out) + '\n')

print('Wrote', os.path.relpath(DST, ROOT), len(out), 'lines')
