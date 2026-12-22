#!/bin/sh

set -eu

if [ -z "${MYSQL_ROOT_PASSWORD:-}" ]; then
    echo "MYSQL_ROOT_PASSWORD is required for MySQL grant metadata checks." >&2
    exit 1
fi

grant_counts="$(MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --batch --skip-column-names --user=root -e "
    SELECT CONCAT(
        (SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = 'sozluk' AND table_type = 'BASE TABLE'),
        ',',
        (SELECT COUNT(*) FROM information_schema.views WHERE table_schema = 'sozluk'),
        ',',
        (SELECT COUNT(*) FROM information_schema.routines
         WHERE routine_schema = 'sozluk' AND routine_type = 'PROCEDURE'),
        ',',
        (SELECT COUNT(*) FROM information_schema.routines
         WHERE routine_schema = 'sozluk' AND routine_type = 'FUNCTION'),
        ',',
        (SELECT COUNT(*)
         FROM mysql.tables_priv
         WHERE User = 'sozluk_report_reader'
           AND Db = 'sozluk'
           AND Table_name IN ('vw_users_masked', 'vw_admin_dashboard_stats')
           AND FIND_IN_SET('Select', Table_priv) > 0),
        ',',
        (SELECT COUNT(*)
         FROM mysql.tables_priv
         WHERE User = 'sozluk_report_reader'
           AND Db = 'sozluk'
           AND Table_name NOT IN ('vw_users_masked', 'vw_admin_dashboard_stats')),
        ',',
        (SELECT COUNT(*)
         FROM mysql.db
         WHERE User IN ('sozluk_application', 'sozluk_app', 'sozluk_report_reader')
           AND Db = 'sozluk'
           AND (Select_priv = 'Y' OR Insert_priv = 'Y' OR Update_priv = 'Y' OR Delete_priv = 'Y'
                OR Create_priv = 'Y' OR Drop_priv = 'Y' OR Grant_priv = 'Y' OR References_priv = 'Y'
                OR Index_priv = 'Y' OR Alter_priv = 'Y' OR Create_tmp_table_priv = 'Y'
                OR Lock_tables_priv = 'Y' OR Create_view_priv = 'Y' OR Show_view_priv = 'Y'
                OR Create_routine_priv = 'Y' OR Alter_routine_priv = 'Y' OR Execute_priv = 'Y'
                OR Event_priv = 'Y' OR Trigger_priv = 'Y')),
        ',',
        (SELECT COUNT(*)
         FROM mysql.procs_priv
         WHERE User = 'sozluk_report_reader'
           AND Db = 'sozluk'),
        ',',
        (SELECT COUNT(*)
         FROM mysql.procs_priv
         WHERE User = 'sozluk_application'
           AND Db = 'sozluk'),
        ',',
        (SELECT COUNT(*)
         FROM mysql.tables_priv
         WHERE User = 'sozluk_application'
           AND Db = 'sozluk'
           AND Table_name = 'users'
           AND (FIND_IN_SET('Insert', Table_priv) > 0 OR FIND_IN_SET('Update', Table_priv) > 0)),
        ',',
        (SELECT COUNT(*)
         FROM mysql.columns_priv
         WHERE User = 'sozluk_application'
           AND Db = 'sozluk'
           AND Table_name = 'users'
           AND Column_name = 'status'
           AND FIND_IN_SET('Update', Column_priv) > 0),
        ',',
        (SELECT COUNT(*)
         FROM mysql.columns_priv
         WHERE User = 'sozluk_application'
           AND Db = 'sozluk'
           AND Table_name = 'users'
           AND NOT (Column_name = 'user_id' AND FIND_IN_SET('Select', Column_priv) > 0)
           AND NOT (Column_name = 'status' AND FIND_IN_SET('Update', Column_priv) > 0)),
        ',',
        (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = 'sozluk' AND constraint_type = 'CHECK'),
        ',',
        (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = 'sozluk' AND constraint_type = 'FOREIGN KEY'),
        ',',
        (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = 'sozluk' AND constraint_type = 'PRIMARY KEY'),
        ',',
        (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = 'sozluk' AND constraint_type = 'UNIQUE')
    );
")"

if [ "$grant_counts" != "19,8,6,2,2,0,0,0,8,0,1,0,19,29,19,12" ]; then
    echo "Database schema inventory or role grants differ from the approved allowlist." >&2
    exit 1
fi

echo "Database role grant metadata checks passed."
