#!/bin/bash
# Runs once, on the first start with an empty database volume, after 01-atiera_db.sql.
# Applies database/migrations/*.sql in filename order to the one database (MARIADB_DATABASE, atiera_db).
for migration in /hr3-migrations/*.sql; do
    [ -e "$migration" ] || continue
    echo "atiera: applying $(basename "$migration")"
    mariadb --protocol=socket -uroot "${MARIADB_DATABASE:-atiera_db}" < "$migration"
done
