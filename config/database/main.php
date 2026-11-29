<?php
/**
 * The database connection (atiera_db), decided in config/database/connection.php from .env (LOCAL_DB_* / PROD_DB_*).
 *
 *   include 'config/database/main.php';             // connects and sets $conn
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/main.php';   // settings only: host, user, pass, db
 */
return require __DIR__ . '/connection.php';
