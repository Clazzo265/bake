<?php

// Database connection parameters
$host = "localhost";
$user = "root";
$password = ""; 
$database = "bakery_db"; 

// Establish a new MySQLi connection
// The @ suppresses the default PHP error output, allowing us to handle it gracefully
$conn = @new mysqli($host, $user, $password, $database);

// Check if the connection was successful
if ($conn->connect_error) {
    // If connection fails, display an error message and terminate the script
    die("Connection failed: " . $conn->connect_error);
}

// Optional: Set character set to UTF-8 for proper handling of various characters
// $conn->set_charset("utf8mb4");

// No 'else' block needed, if connection is successful, the script will simply continue
// after this 'if' block.

?>