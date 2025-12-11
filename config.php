<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'movies_bookings');

// Site configuration
define('SITE_NAME', 'Movie Booking System');
define('SITE_URL', 'http://localhost/movie_booking/');

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>