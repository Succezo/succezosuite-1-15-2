"""Build the canonical fresh-install schema from the legacy module definitions.

No database is accessed. Existing databases must be migrated separately.
"""
import re
from pathlib import Path

root = Path(__file__).resolve().parents[1]
sources = ['config/schema.sql', 'install/schema.php', 'install/schema.sql',
           'database/schema_enhanced.sql', 'database/schema.sql',
           'database/schema_pos.sql', 'database/missing_tables.sql']
tables = {}
for source in sources:
    text = (root / source).read_text(encoding='utf-8-sig')
    for match in re.finditer(r'CREATE TABLE IF NOT EXISTS\s+`?(\w+)`?\s*\((.*?)\)\s*ENGINE\s*=\s*InnoDB', text, re.S | re.I):
        name, body = match.groups()
        columns, indexes = tables.setdefault(name, ({}, []))
        for raw in body.splitlines():
            line = raw.strip().rstrip(',')
            col = re.match(r'`?(\w+)`?\s+(VARCHAR|CHAR|TEXT|LONGTEXT|MEDIUMTEXT|TINYTEXT|JSON|INT|INTEGER|BIGINT|SMALLINT|TINYINT|DECIMAL|FLOAT|DOUBLE|DATETIME|DATE|TIME|TIMESTAMP|ENUM|BOOLEAN)\b', line, re.I)
            if col:
                key, kind = col.groups()
                if key in columns:
                    continue
                # IDs from all modules share one representation.
                if (key == 'id' or key.endswith('_id')) and kind.upper() in ('VARCHAR', 'CHAR'):
                    line = re.sub(r'\b(?:VARCHAR|CHAR)\(\d+\)', 'VARCHAR(64)', line, count=1, flags=re.I)
                line = re.sub(r"\bDEFAULT\s+('(?:\[\]|\{\})')", r'DEFAULT (\1)', line, flags=re.I)
                if kind.upper() in ('TEXT', 'LONGTEXT', 'MEDIUMTEXT', 'TINYTEXT'):
                    line = re.sub(r"\bDEFAULT\s+('(?:[^']*)')", r'DEFAULT (\1)', line, flags=re.I)
                if columns and 'PRIMARY KEY' not in line and 'NOT NULL' in line and 'DEFAULT' not in line:
                    # A field introduced by another module cannot require a value
                    # from every older producer of this record.
                    line = line.replace('NOT NULL', 'NULL')
                line = re.sub(r'^`?\w+`?', '`' + key + '`', line, count=1)
                columns[key] = line
            elif re.match(r'(?:UNIQUE\s+)?(?:INDEX|KEY)\b', line, re.I):
                idx = re.search(r'(?:INDEX|KEY)\s+`?(\w+)', line, re.I)
                if idx and not any(re.search(r'\b' + re.escape(idx[1]) + r'\b', x) for x in indexes):
                    indexes.append(line)
            elif line.upper().startswith('PRIMARY KEY') and not any('PRIMARY KEY' in value.upper() for value in columns.values()):
                if line not in indexes: indexes.append(line)

# Keep the settings contract consistent for global and per-admin preferences.
tables['settings'] = ({
    'id': 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE',
    'key_name': 'key_name VARCHAR(100) NOT NULL',
    'value': 'value TEXT',
    'admin_id': "admin_id VARCHAR(64) NOT NULL DEFAULT 'global'",
    'updated_at': 'updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
}, ['PRIMARY KEY (admin_id, key_name)'])
for table in ('services', 'staff'):
    cols = tables[table][0]
    cols['admin_id'] = 'admin_id VARCHAR(64) NULL'
for key, definition in {
    'customer_name': "customer_name VARCHAR(255) DEFAULT ''",
    'time': 'time TIME NULL',
    'status': "status VARCHAR(30) DEFAULT 'pending'",
}.items():
    tables['bookings'][0][key] = definition
for column, definition in {'customer_id':'VARCHAR(64) NULL','courier':'VARCHAR(50) NULL','tracking_id':'VARCHAR(255) NULL','awb_number':'VARCHAR(255) NULL','origin':'VARCHAR(30) NULL','destination':'VARCHAR(30) NULL','declared_value':'DECIMAL(12,2) DEFAULT 0','cod_amount':'DECIMAL(12,2) DEFAULT 0','tracking_url':'TEXT NULL','last_tracked_at':'DATETIME NULL','cancelled_at':'DATETIME NULL'}.items():
    tables['shipments'][0][column] = column+' '+definition

tables['payment_refunds'][0]['admin_id'] = 'admin_id VARCHAR(64) NULL'

for name, identifiers in {'gmail_contacts':['google_id'], 'outlook_contacts':['outlook_id','microsoft_id']}.items():
    tables[name][0]['provider_account'] = 'provider_account VARCHAR(255) NULL'
    tables[name][0]['phone'] = 'phone VARCHAR(255) NULL'
    for identifier in identifiers:
        tables[name][0][identifier] = identifier + ' VARCHAR(512) NULL'
tables['gmail_contacts'][0]['company'] = 'company VARCHAR(255) NULL'
tables['payment_refunds'][0]['gateway_refund_id'] = 'gateway_refund_id VARCHAR(100) NULL'
tables['invoices'][0]['public_token'] = 'public_token VARCHAR(64) NULL UNIQUE'

tables['admins'][0]['role'] = "role VARCHAR(30) DEFAULT 'admin'"
tables['products'][0]['selling_price'] = 'selling_price DECIMAL(10,2) DEFAULT 0'
tables['landing_pages'][0]['is_default'] = 'is_default TINYINT DEFAULT 0'
tables['staff'][0]['available'] = 'available TINYINT DEFAULT 1'
tables['staff'][0]['max_attendees'] = 'max_attendees INT DEFAULT 1'
tables['services'][0]['sort_order'] = 'sort_order INT DEFAULT 0'
for name in ['services', 'staff', 'bookings', 'contacts', 'landing_pages']:
    tables[name][0]['deleted_at'] = 'deleted_at DATETIME NULL'
tables['contacts'][0]['message'] = 'message TEXT NULL'
tables['notifications'][0]['recipient_id'] = 'recipient_id VARCHAR(64) NULL'
tables['notifications'][0]['meta'] = 'meta JSON NULL'
tables['shipments'][0]['invoice_id'] = 'invoice_id VARCHAR(64) NULL'
tables['forms'][0]['title'] = "title VARCHAR(255) DEFAULT ''"
tables['forms'][0]['submit_button'] = "submit_button VARCHAR(100) DEFAULT 'Submit'"
tables['forms'][0]['success_message'] = "success_message TEXT DEFAULT ('Thank you!')"
tables['forms'][0]['is_active'] = 'is_active TINYINT DEFAULT 1'

out = ['-- BookMe canonical fresh-install schema: PHP 8.5 / MySQL 26.7',
       '-- Generated by scripts/build-schema.py. Do not import over a live database.',
       'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;', '']
for name, (columns, indexes) in tables.items():
    if any('PRIMARY KEY' in value.upper() for value in columns.values()):
        indexes = [re.sub(r'^PRIMARY KEY', 'UNIQUE KEY legacy_primary', value, flags=re.I) for value in indexes]
    out.append(f'CREATE TABLE IF NOT EXISTS `{name}` (\n    ' + ',\n    '.join([*columns.values(), *indexes]) + '\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n')
(root / 'database/schema_current.sql').write_text('\n'.join(out), encoding='utf-8')
print(f'Generated {len(tables)} tables')
