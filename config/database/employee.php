<?php
/**
 * Kept for older pages that include "the employee database": since every table moved into one database
 * (atiera_db), this is the same connection as config/database/main.php (config/database/connection.php).
 *
 *   include 'config/database/employee.php';             // connects and sets $conn
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/employee.php';   // settings only: host, user, pass, db
 */
return require __DIR__ . '/connection.php';
