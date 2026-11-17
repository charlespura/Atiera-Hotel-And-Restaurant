#!/bin/bash
# Runs once, on the first start with an empty database volume, after 01-hr3.sql.
# Applies database/migrations/*.sql to the main HR3 database in filename order.
for migration in /hr3-migrations/*.sql; do
    [ -e "$migration" ] || continue
    echo "hr3: applying $(basename "$migration")"
    mariadb --protocol=socket -uroot hr3_maindbhr3 < "$migration"
done
