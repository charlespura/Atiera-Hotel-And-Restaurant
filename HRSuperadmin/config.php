<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
$conn = new mysqli("localhost","root","REMOVED_DB_PASSWORD","hr3_maindbhr3");
if($conn->connect_error) die("DB Error");
session_start();
