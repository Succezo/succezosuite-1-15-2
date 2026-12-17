"""Logical restore drill for a quiescent, explicitly disposable local test database.

Requires MySQL client/dump binaries and a private BOOKME_BACKUP_DIR. Run after
other DB-mutating tests, never concurrently. Retains the dump/manifest for review.
This does not certify media/configuration recovery or an old-version migration.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import subprocess

env=os.environ.copy()
assert env.get('APP_ENV')=='test'
source=env.get('DB_NAME','')
assert source and source==env.get('BOOKME_TEST_DATABASE') and re.fullmatch(r'[a-zA-Z0-9_]+',source)
assert env.get('DB_HOST') in ('127.0.0.1','localhost','::1')
mysql=env['BOOKME_MYSQL_BINARY']; dump=env['BOOKME_MYSQLDUMP_BINARY']
backup_dir=Path(env['BOOKME_BACKUP_DIR']).resolve(strict=True)
assert backup_dir.is_dir()
destination='bookme_restoretest_'+secrets.token_hex(8)
assert re.fullmatch(r'bookme_restoretest_[a-f0-9]{16}',destination) and destination!=source
artifact=backup_dir/(destination+'.sql')
env['MYSQL_PWD']=env.get('DB_PASS','')
options=['--host='+env['DB_HOST'],'--port='+env.get('DB_PORT','3306'),'--user='+env['DB_USER']]

def query(sql,database=None):
    args=[mysql,*options,'--batch','--raw','--skip-column-names']
    if database: args.append('--database='+database)
    return subprocess.run([*args,'--execute='+sql],env=env,check=True,capture_output=True,text=True).stdout

def counts(database):
    rows=query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'",database).splitlines()
    tables=[row.split('\t')[0] for row in rows]
    assert tables and all(re.fullmatch(r'[a-zA-Z0-9_]+',table) for table in tables)
    result=query(' UNION ALL '.join("SELECT '"+table+"', COUNT(*) FROM `"+table+'`' for table in tables),database)
    return {row.split('\t')[0]:int(row.split('\t')[1]) for row in result.splitlines()}

created=False
try:
    before=counts(source)
    subprocess.run([dump,*options,'--single-transaction','--skip-lock-tables','--no-tablespaces','--set-gtid-purged=OFF','--hex-blob','--routines','--events','--triggers','--result-file='+str(artifact),source],env=env,check=True,capture_output=True)
    assert counts(source)==before,'Source changed during export; stop other fixture writers before retrying'
    query('CREATE DATABASE `'+destination+'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
    created=True
    with artifact.open('rb') as stream:
        subprocess.run([mysql,*options,'--binary-mode=1','--database='+destination],stdin=stream,env=env,check=True,capture_output=True)
    restored=counts(destination)
    assert restored==before,{'source':before,'restored':restored}
    def checksums(database):
        result=query('CHECKSUM TABLE '+','.join('`'+table+'`' for table in sorted(before))+' EXTENDED',database)
        values={row.split('\t')[0].split('.',1)[1]:row.split('\t')[1] for row in result.splitlines()}
        assert len(values)==len(before) and all(value!='NULL' for value in values.values()),'Table checksum unavailable'
        return values
    source_checksums=checksums(source)
    assert checksums(destination)==source_checksums,'Restored row contents differ'
    # Compare actual column definitions as well as table names and row counts.
    def columns(database):
        return query("SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COALESCE(COLUMN_DEFAULT,'<NULL>'),EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",database)
    assert columns(source)==columns(destination),'Restored column contract differs'
    with artifact.open('rb') as stream:
        digest=hashlib.file_digest(stream,'sha256').hexdigest()
    manifest={'source':source,'tables':len(restored),'row_counts':restored,'table_checksums':source_checksums,'sha256':digest,'scope':'Local disposable DB logical restore only; no media/configuration or deployment recovery claim'}
    artifact.with_suffix('.manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
    print(f'PASS logical export/restore: {len(restored)} tables, {sum(restored.values())} rows, matching columns, row counts and extended table checksums')
    print('Retained private backup and checksum manifest: '+str(artifact))
finally:
    if created:
        query('DROP DATABASE `'+destination+'`')
