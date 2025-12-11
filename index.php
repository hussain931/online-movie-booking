<?php
require_once 'config.php';

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] == 'get_shows') {
        $movie_id = intval($_GET['movie_id']);
        $sql = "SELECT s.*, t.name as theater_name, DATE_FORMAT(s.show_date, '%Y-%m-%d') as show_date_formatted,
                DATE_FORMAT(s.show_time, '%h:%i %p') as show_time_formatted 
                FROM shows s 
                JOIN theaters t ON s.theater_id = t.id 
                WHERE s.movie_id = $movie_id AND s.show_date >= CURDATE()
                ORDER BY s.show_date, s.show_time";
        $result = $conn->query($sql);
        $shows = [];
        while ($row = $result->fetch_assoc()) {
            $shows[] = $row;
        }
        echo json_encode($shows);
        exit;
    }
    
    if ($_GET['ajax'] == 'get_reviews') {
        $movie_id = intval($_GET['movie_id']);
        $sql = "SELECT r.*, u.username, DATE_FORMAT(r.review_date, '%M %d, %Y') as review_date_formatted 
                FROM reviews r 
                JOIN users u ON r.user_id = u.id 
                WHERE r.movie_id = $movie_id 
                ORDER BY r.review_date DESC";
        $result = $conn->query($sql);
        $reviews = [];
        while ($row = $result->fetch_assoc()) {
            $reviews[] = $row;
        }
        echo json_encode($reviews);
        exit;
    }
}

// Check login status
$isLoggedIn = isset($_SESSION['user_id']);
$user_id = $isLoggedIn ? $_SESSION['user_id'] : null;
$isAdmin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// Handle Registration
if (isset($_POST['register'])) {
    $username = $conn->real_escape_string($_POST['username']);
    $email = $conn->real_escape_string($_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $full_name = $conn->real_escape_string($_POST['full_name']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $age = intval($_POST['age']);
    
    $check_sql = "SELECT id FROM users WHERE username='$username' OR email='$email'";
    $check_result = $conn->query($check_sql);
    
    if ($check_result->num_rows > 0) {
        $_SESSION['error'] = "Username or email already exists!";
    } else {
        $sql = "INSERT INTO users (username, email, password, full_name, phone, age) 
                VALUES ('$username', '$email', '$password', '$full_name', '$phone', '$age')";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "Registration successful! Please login.";
            header("Location: index.php");
            exit();
        } else {
            $_SESSION['error'] = "Registration failed!";
        }
    }
}

// Handle Login
if (isset($_POST['login'])) {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];
    
    $sql = "SELECT * FROM users WHERE username='$username' OR email='$username'";
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['age'] = $user['age'];
            $_SESSION['is_admin'] = $user['is_admin'];
            $_SESSION['success'] = "Login successful!";
            header("Location: index.php");
            exit();
        } else {
            $_SESSION['error'] = "Invalid password!";
        }
    } else {
        $_SESSION['error'] = "User not found!";
    }
}

// Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

// Handle Booking
if (isset($_POST['book_ticket']) && $isLoggedIn) {
    $show_id = intval($_POST['show_id']);
    $seat_class = $conn->real_escape_string($_POST['seat_class']);
    $seat_count = intval($_POST['seat_count']);
    $user_age = $_SESSION['age'];
    
    // Get show details
    $show_sql = "SELECT * FROM shows WHERE id=$show_id";
    $show_result = $conn->query($show_sql);
    
    if ($show_result->num_rows > 0) {
        $show = $show_result->fetch_assoc();
        
        // Calculate price based on seat class
        $price_column = $seat_class . '_price';
        $base_price = $show[$price_column];
        
        // Apply discount for kids (3-12 years)
        if ($user_age >= 3 && $user_age <= 12) {
            $base_price = $base_price * 0.7; // 30% discount for kids
        }
        
        $total_amount = $base_price * $seat_count;
        
        // Check available seats
        if ($show['available_seats'] >= $seat_count) {
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Create booking
                $booking_sql = "INSERT INTO bookings (user_id, show_id, seat_class, seat_count, total_amount) 
                                VALUES ($user_id, $show_id, '$seat_class', $seat_count, $total_amount)";
                $conn->query($booking_sql);
                
                // Update available seats
                $update_sql = "UPDATE shows SET available_seats = available_seats - $seat_count WHERE id = $show_id";
                $conn->query($update_sql);
                
                $conn->commit();
                
                // Get movie title for success message
                $movie_sql = "SELECT m.title FROM movies m JOIN shows s ON m.id = s.movie_id WHERE s.id = $show_id";
                $movie_result = $conn->query($movie_sql);
                $movie_title = $movie_result->fetch_assoc()['title'];
                
                echo "<script>
                    alert('Ticket booked successfully for \\'$movie_title\\'!\\\\n\\\\nSeats: $seat_count\\\\nClass: " . ucfirst($seat_class) . "\\\\nTotal Amount: PKR " . number_format($total_amount, 2) . "\\\\n\\\\nBooking confirmed!');
                    window.location.href = 'index.php?booking_success=1';
                </script>";
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['error'] = "Booking failed: " . $e->getMessage();
            }
        } else {
            $_SESSION['error'] = "Not enough seats available!";
        }
    }
}

// Handle Review Submission
if (isset($_POST['submit_review']) && $isLoggedIn) {
    $movie_id = intval($_POST['movie_id']);
    $rating = intval($_POST['rating']);
    $comment = $conn->real_escape_string($_POST['comment']);
    
    $sql = "INSERT INTO reviews (movie_id, user_id, rating, comment) 
            VALUES ($movie_id, $user_id, $rating, '$comment')";
    
    if ($conn->query($sql) === TRUE) {
        $_SESSION['success'] = "Review submitted successfully!";
        header("Location: index.php");
        exit();
    } else {
        $_SESSION['error'] = "Failed to submit review!";
    }
}

// Get movies (all or horror)
$genreFilter = isset($_GET['genre']) && $_GET['genre'] == 'horror' ? "WHERE is_horror = TRUE" : "";
$movies_sql = "SELECT * FROM movies $genreFilter ORDER BY release_date DESC LIMIT 20";
$movies_result = $conn->query($movies_sql);

// Get 15 upcoming shows
$shows_sql = "SELECT s.*, m.title as movie_title, m.poster_url, t.name as theater_name, 
              DATE_FORMAT(s.show_date, '%W, %M %d, %Y') as formatted_date,
              DATE_FORMAT(s.show_time, '%h:%i %p') as formatted_time
              FROM shows s 
              JOIN movies m ON s.movie_id = m.id 
              JOIN theaters t ON s.theater_id = t.id 
              WHERE s.show_date >= CURDATE() 
              ORDER BY s.show_date, s.show_time 
              LIMIT 15";
$shows_result = $conn->query($shows_sql);

// Get random reviews for homepage
$reviews_sql = "SELECT r.*, m.title as movie_title, u.username 
                FROM reviews r 
                JOIN movies m ON r.movie_id = m.id 
                JOIN users u ON r.user_id = u.id 
                ORDER BY RAND() LIMIT 6";
$reviews_result = $conn->query($reviews_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BloodRed Cinemas | Online Movie Ticket Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary: #8B0000; /* Dark Red */
            --secondary: #000000; /* Black */
            --accent: #FF0000; /* Bright Red */
            --gold: #FFD700;
            --silver: #C0C0C0;
            --platinum: #E5E4E2;
            --diamond: #b9f2ff;
        }
        
        body {
            background-color: #000;
            color: #fff;
            font-family: 'Arial', sans-serif;
            background-image: linear-gradient(rgba(0,0,0,0.9), rgba(139,0,0,0.1));
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%) !important;
            box-shadow: 0 4px 20px rgba(255, 0, 0, 0.3);
        }
        
        .navbar-brand {
            font-weight: bold;
            font-size: 1.8rem;
            color: #fff !important;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
        }
        
        .nav-link {
            color: #fff !important;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .nav-link:hover {
            color: var(--accent) !important;
            transform: translateY(-2px);
        }
        
        .card {
            background: linear-gradient(135deg, #222 0%, #111 100%);
            border: 1px solid var(--primary);
            border-radius: 15px;
            overflow: hidden;
            transition: all 0.3s;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(139,0,0,0.2);
        }
        
        .card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 15px 30px rgba(255,0,0,0.3);
            border-color: var(--accent);
        }
        
        .movie-poster {
            height: 500px;
            object-fit: cover;
            width: 100%;
            border-bottom: 3px solid var(--primary);
            image-rendering: -webkit-optimize-contrast;
            image-rendering: crisp-edges;
        }
        
        .movie-card .card-body {
            padding: 20px;
        }
        
        .seat-class {
            border-radius: 10px;
            padding: 12px;
            margin: 5px;
            text-align: center;
            color: #000;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        
        .seat-class:hover {
            transform: scale(1.05);
            border-color: #fff;
        }
        
        .seat-class.selected {
            border: 3px solid #fff;
            box-shadow: 0 0 15px rgba(255,255,255,0.5);
        }
        
        .silver { 
            background: linear-gradient(135deg, var(--silver) 0%, #a0a0a0 100%);
            color: #000;
        }
        .gold { 
            background: linear-gradient(135deg, var(--gold) 0%, #FFA500 100%);
            color: #000;
        }
        .platinum { 
            background: linear-gradient(135deg, var(--platinum) 0%, #BFC1C2 100%);
            color: #000;
        }
        .diamond { 
            background: linear-gradient(135deg, var(--diamond) 0%, #0892d0 100%);
            color: #000;
        }
        
        .hero-section {
            background: linear-gradient(rgba(0,0,0,0.8), rgba(139,0,0,0.4)), 
                        url('https://images.unsplash.com/photo-1536440136628-849c177e76a1?ixlib=rb-1.2.1&auto=format&fit=crop&w=1600&q=80');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 120px 0;
            margin-bottom: 60px;
            position: relative;
            overflow: hidden;
        }
        
        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(circle at center, transparent 0%, rgba(139,0,0,0.1) 100%);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
            border: none;
            padding: 12px 35px;
            border-radius: 25px;
            font-weight: bold;
            letter-spacing: 1px;
            transition: all 0.3s;
            box-shadow: 0 5px 15px rgba(139,0,0,0.4);
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(255,0,0,0.6);
            background: linear-gradient(135deg, var(--accent) 0%, var(--primary) 100%);
        }
        
        .btn-outline-light {
            border: 2px solid #fff;
            color: #fff;
            transition: all 0.3s;
        }
        
        .btn-outline-light:hover {
            background: var(--primary);
            border-color: var(--primary);
            transform: translateY(-3px);
        }
        
        .badge-horror {
            background: linear-gradient(135deg, #8B0000 0%, #FF0000 100%);
            font-size: 0.9rem;
            padding: 8px 15px;
            border-radius: 20px;
            box-shadow: 0 3px 10px rgba(255,0,0,0.3);
        }
        
        .rating-stars {
            color: var(--gold);
            text-shadow: 0 0 10px rgba(255,215,0,0.5);
        }
        
        .footer {
            background: linear-gradient(135deg, #111 0%, #000 100%);
            color: #fff;
            padding: 50px 0 20px;
            margin-top: 80px;
            border-top: 3px solid var(--primary);
        }
        
        .show-card {
            border-left: 5px solid var(--accent);
            background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%);
        }
        
        .price-tag {
            font-size: 1.3rem;
            font-weight: bold;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.5);
        }
        
        .section-title {
            color: #fff;
            text-align: center;
            margin-bottom: 50px;
            position: relative;
            font-size: 2.5rem;
            text-shadow: 2px 2px 5px rgba(0,0,0,0.5);
        }
        
        .section-title::after {
            content: '';
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 4px;
            background: linear-gradient(90deg, transparent, var(--primary), transparent);
        }
        
        .review-card {
            background: linear-gradient(135deg, #222 0%, #1a1a1a 100%);
            border: 1px solid #333;
            transition: all 0.3s;
        }
        
        .review-card:hover {
            border-color: var(--primary);
            box-shadow: 0 5px 15px rgba(139,0,0,0.3);
        }
        
        .review-stars {
            color: var(--gold);
        }
        
        .modal-content {
            background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%);
            color: #fff;
            border: 1px solid var(--primary);
        }
        
        .modal-header {
            border-bottom: 1px solid var(--primary);
        }
        
        .modal-footer {
            border-top: 1px solid var(--primary);
        }
        
        .form-control {
            background: #222;
            border: 1px solid #444;
            color: #fff;
        }
        
        .form-control:focus {
            background: #333;
            border-color: var(--primary);
            color: #fff;
            box-shadow: 0 0 0 0.25rem rgba(139, 0, 0, 0.25);
        }
        
        .alert {
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .stat-card {
            background: linear-gradient(135deg, var(--primary) 0%, #000 100%);
            padding: 30px;
            border-radius: 15px;
            color: #fff;
            text-align: center;
            transition: all 0.3s;
            border: 1px solid #333;
        }
        
        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(139,0,0,0.3);
        }
        
        .stat-card i {
            font-size: 3rem;
            margin-bottom: 20px;
            color: #fff;
        }
        
        .movie-count {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--accent);
        }
        
        .feature-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: #fff;
            font-size: 1.5rem;
        }
        
        .feature-box {
            text-align: center;
            padding: 30px;
            border-radius: 15px;
            background: linear-gradient(135deg, #1a1a1a 0%, #111 100%);
            border: 1px solid #333;
            transition: all 0.3s;
            height: 100%;
        }
        
        .feature-box:hover {
            transform: translateY(-10px);
            border-color: var(--primary);
            box-shadow: 0 15px 30px rgba(139,0,0,0.2);
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 0, 0, 0.4); }
            70% { box-shadow: 0 0 0 20px rgba(255, 0, 0, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 0, 0, 0); }
        }
        
        .seat-availability {
            height: 10px;
            background: #333;
            border-radius: 5px;
            overflow: hidden;
            margin-top: 10px;
        }
        
        .seat-filled {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-skull-crossbones me-2"></i>BLOODRED CINEMAS
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i>Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="?genre=horror"><i class="fas fa-ghost me-1"></i>Horror Movies</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#upcoming"><i class="fas fa-fire me-1"></i>Hot Shows</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#features"><i class="fas fa-star me-1"></i>Features</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#reviews"><i class="fas fa-comment-alt me-1"></i>Reviews</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#about"><i class="fas fa-info-circle me-1"></i>About</a>
                    </li>
                </ul>
                
                <div class="d-flex">
                    <?php if ($isLoggedIn): ?>
                        <div class="dropdown">
                            <button class="btn btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                <i class="fas fa-user me-2"></i><?php echo $_SESSION['full_name']; ?>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-dark">
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#dashboardModal">
                                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                </a></li>
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#myBookingsModal">
                                    <i class="fas fa-ticket-alt me-2"></i>My Bookings (<?php 
                                        $booking_count = $conn->query("SELECT COUNT(*) as count FROM bookings WHERE user_id = $user_id")->fetch_assoc()['count'];
                                        echo $booking_count;
                                    ?>)
                                </a></li>
                                <?php if ($isAdmin): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="admin.php">
                                        <i class="fas fa-crown me-2"></i>Admin Panel
                                    </a></li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="?logout=true">
                                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                                </a></li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <button class="btn btn-outline-light me-2" data-bs-toggle="modal" data-bs-target="#loginModal">
                            <i class="fas fa-sign-in-alt me-2"></i>Login
                        </button>
                        <button class="btn btn-primary pulse" data-bs-toggle="modal" data-bs-target="#registerModal">
                            <i class="fas fa-user-plus me-2"></i>Join Now
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section text-center">
        <div class="container">
            <h1 class="display-3 fw-bold mb-4 text-uppercase">Experience Horror Like Never Before</h1>
            <p class="lead mb-4 fs-4">Book tickets for the scariest movies in Pakistan with 4 Premium seat classes</p>
            <div class="row justify-content-center mb-4">
                <div class="col-auto">
                    <span class="badge bg-dark fs-5 px-3 py-2 m-1"><i class="fas fa-chair me-2"></i>Silver: PKR 999</span>
                </div>
                <div class="col-auto">
                    <span class="badge bg-warning text-dark fs-5 px-3 py-2 m-1"><i class="fas fa-crown me-2"></i>Gold: PKR 1,499</span>
                </div>
                <div class="col-auto">
                    <span class="badge bg-light text-dark fs-5 px-3 py-2 m-1"><i class="fas fa-gem me-2"></i>Platinum: PKR 1,999</span>
                </div>
                <div class="col-auto">
                    <span class="badge bg-info text-dark fs-5 px-3 py-2 m-1"><i class="fas fa-diamond me-2"></i>Diamond: PKR 2,499</span>
                </div>
            </div>
            <a href="#movies" class="btn btn-primary btn-lg px-5 py-3">
                <i class="fas fa-play-circle me-2"></i>Book Now & Get 30% Off for Kids
            </a>
        </div>
    </section>

    <!-- Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="container mt-3">
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="container mt-3">
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Movies Section -->
    <section id="movies" class="py-5">
        <div class="container">
            <h2 class="section-title">
                <?php echo isset($_GET['genre']) && $_GET['genre'] == 'horror' ? 
                '<i class="fas fa-ghost me-2"></i>HORROR MOVIES' : 
                '<i class="fas fa-film me-2"></i>NOW SHOWING'; ?>
            </h2>
            
            <div class="row">
                <?php while($movie = $movies_result->fetch_assoc()): 
                    $available_shows = $conn->query("SELECT COUNT(*) as count FROM shows WHERE movie_id = {$movie['id']} AND show_date >= CURDATE()")->fetch_assoc()['count'];
                ?>
                    <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                        <div class="card movie-card">
                            <?php if($movie['is_horror']): ?>
                                <span class="badge badge-horror position-absolute m-3">
                                    <i class="fas fa-skull me-1"></i>HORROR
                                </span>
                            <?php endif; ?>
                            <img src="<?php echo $movie['poster_url']; ?>"
                                 class="movie-poster" alt="<?php echo $movie['title']; ?>"
                                 onerror="this.src='https://images.unsplash.com/photo-1536440136628-849c177e76a1?ixlib=rb-1.2.1&auto=format&fit=crop&w=1920&q=100'">
                            <div class="card-body">
                                <h5 class="card-title text-truncate"><?php echo $movie['title']; ?></h5>
                                <p class="card-text text-muted mb-2">
                                    <small>
                                        <i class="fas fa-clock me-1"></i><?php echo $movie['duration_minutes']; ?> min |
                                        <i class="fas fa-star rating-stars ms-2 me-1"></i><?php echo $movie['rating']; ?>/10
                                    </small>
                                </p>
                                <p class="card-text text-muted mb-3">
                                    <small class="badge bg-secondary">
                                        <i class="fas fa-calendar-alt me-1"></i><?php echo date('M d, Y', strtotime($movie['release_date'])); ?>
                                    </small>
                                    <small class="badge bg-info ms-2">
                                        <i class="fas fa-ticket-alt me-1"></i><?php echo $available_shows; ?> shows
                                    </small>
                                </p>
                                <p class="card-text"><small><?php echo substr($movie['description'], 0, 80) . '...'; ?></small></p>
                                <div class="d-flex justify-content-between align-items-center mt-3">
                                    <button class="btn btn-sm btn-outline-danger trailer-btn"
                                            data-bs-toggle="modal" 
                                            data-bs-target="#trailerModal"
                                            data-title="<?php echo $movie['title']; ?>"
                                            data-trailer="<?php echo $movie['trailer_url']; ?>">
                                        <i class="fas fa-play me-1"></i>Trailer
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary review-btn"
                                            data-movie-id="<?php echo $movie['id']; ?>"
                                            data-movie-title="<?php echo $movie['title']; ?>">
                                        <i class="fas fa-comment me-1"></i>Reviews
                                    </button>
                                    <button class="btn btn-sm btn-primary book-movie-btn"
                                            data-movie-id="<?php echo $movie['id']; ?>"
                                            data-movie-title="<?php echo $movie['title']; ?>">
                                        <i class="fas fa-ticket-alt me-1"></i>Book
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
            
            <?php if(isset($_GET['genre']) && $_GET['genre'] == 'horror'): ?>
                <div class="text-center mt-5">
                    <div class="stat-card d-inline-block px-5">
                        <i class="fas fa-ghost"></i>
                        <h3 class="movie-count">10+</h3>
                        <p class="mb-0">Horror Movies Available</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Upcoming Shows (15 Shows) -->
    <section id="upcoming" class="py-5" style="background: linear-gradient(135deg, #111 0%, #1a1a1a 100%);">
        <div class="container">
            <h2 class="section-title">
                <i class="fas fa-fire me-2"></i>HOT UPCOMING SHOWS
            </h2>
            <div class="row">
                <?php while($show = $shows_result->fetch_assoc()): 
                    $percentage_filled = 100 - $show['available_seats'];
                ?>
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="card show-card">
                            <div class="row g-0">
                                <div class="col-md-4">
                                    <img src="<?php echo $show['poster_url']; ?>" 
                                         class="img-fluid rounded-start h-100" 
                                         alt="<?php echo $show['movie_title']; ?>"
                                         style="object-fit: cover;">
                                </div>
                                <div class="col-md-8">
                                    <div class="card-body">
                                        <h6 class="card-title mb-1"><?php echo $show['movie_title']; ?></h6>
                                        <p class="card-text text-muted mb-2">
                                            <small><i class="fas fa-map-marker-alt me-1"></i><?php echo $show['theater_name']; ?></small>
                                        </p>
                                        <p class="card-text mb-2">
                                            <small class="text-warning">
                                                <i class="fas fa-calendar me-1"></i><?php echo $show['formatted_date']; ?>
                                                <br>
                                                <i class="fas fa-clock ms-1 me-1"></i><?php echo $show['formatted_time']; ?>
                                            </small>
                                        </p>
                                        
                                        <div class="row text-center g-1 mb-3">
                                            <div class="col-6">
                                                <div class="seat-class silver">
                                                    <small>Silver</small><br>
                                                    <strong class="price-tag">PKR 999</strong>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="seat-class gold">
                                                    <small>Gold</small><br>
                                                    <strong class="price-tag">PKR 1,499</strong>
                                                </div>
                                            </div>
                                            <div class="col-6 mt-2">
                                                <div class="seat-class platinum">
                                                    <small>Platinum</small><br>
                                                    <strong class="price-tag">PKR 1,999</strong>
                                                </div>
                                            </div>
                                            <div class="col-6 mt-2">
                                                <div class="seat-class diamond">
                                                    <small>Diamond</small><br>
                                                    <strong class="price-tag">PKR 2,499</strong>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between mb-1">
                                                <small>Seats Available</small>
                                                <small><strong><?php echo $show['available_seats']; ?>/100</strong></small>
                                            </div>
                                            <div class="seat-availability">
                                                <div class="seat-filled" style="width: <?php echo $percentage_filled; ?>%"></div>
                                            </div>
                                        </div>
                                        
                                        <?php if ($isLoggedIn): ?>
                                            <button class="btn btn-primary btn-sm w-100 book-show-btn"
                                                    data-show-id="<?php echo $show['id']; ?>"
                                                    data-movie-title="<?php echo $show['movie_title']; ?>">
                                                <i class="fas fa-bolt me-1"></i>Quick Book
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-outline-danger btn-sm w-100" data-bs-toggle="modal" data-bs-target="#loginModal">
                                                <i class="fas fa-lock me-1"></i>Login to Book
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="py-5">
        <div class="container">
            <h2 class="section-title">
                <i class="fas fa-star me-2"></i>WHY CHOOSE US
            </h2>
            <div class="row g-4">
                <div class="col-md-3">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-ticket-alt"></i>
                        </div>
                        <h5>Easy Booking</h5>
                        <p class="text-muted">Book tickets in 3 clicks from anywhere in Pakistan</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-video"></i>
                        </div>
                        <h5>Trailers</h5>
                        <p class="text-muted">Watch trailers before booking your tickets</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-comments"></i>
                        </div>
                        <h5>Reviews</h5>
                        <p class="text-muted">Read reviews from other movie lovers</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-child"></i>
                        </div>
                        <h5>Kids Discount</h5>
                        <p class="text-muted">30% special discount for children (3-12 years)</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Reviews Section -->
    <section id="reviews" class="py-5" style="background: linear-gradient(135deg, #1a1a1a 0%, #111 100%);">
        <div class="container">
            <h2 class="section-title">
                <i class="fas fa-comment-alt me-2"></i>WHAT MOVIEGOERS SAY
            </h2>
            <div class="row">
                <?php while($review = $reviews_result->fetch_assoc()): ?>
                    <div class="col-md-4 mb-4">
                        <div class="card review-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center mb-3">
                                    <div class="bg-primary rounded-circle p-3 me-3">
                                        <i class="fas fa-user fa-lg"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-0"><?php echo $review['username']; ?></h6>
                                        <small class="text-muted"><?php echo date('M d, Y', strtotime($review['review_date'])); ?></small>
                                    </div>
                                </div>
                                <h6 class="text-primary mb-2"><?php echo $review['movie_title']; ?></h6>
                                <div class="review-stars mb-3">
                                    <?php for($i = 1; $i <= 5; $i++): ?>
                                        <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                    <?php endfor; ?>
                                    <span class="ms-2"><?php echo $review['rating']; ?>/5</span>
                                </div>
                                <p class="card-text">"<?php echo $review['comment']; ?>"</p>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="py-5">
        <div class="container">
            <h2 class="section-title">
                <i class="fas fa-info-circle me-2"></i>ABOUT BLOODRED CINEMAS
            </h2>
            <div class="row align-items-center">
                <div class="col-md-6">
                    <div class="card bg-dark border-primary">
                        <div class="card-body">
                            <h4 class="card-title text-primary mb-4">Pakistan's #1 Horror Movie Platform</h4>
                            <p class="card-text">Established in 2024, BloodRed Cinemas is Pakistan's premier destination for horror movie enthusiasts. We specialize in bringing the scariest and most thrilling cinematic experiences to your screens.</p>
                            <p class="card-text">With our state-of-the-art booking system, you can easily browse through our collection of horror movies, watch trailers, read reviews, and book tickets with just a few clicks.</p>
                            <p class="card-text">We offer four premium seating classes to suit every budget:</p>
                            <ul class="list-unstyled">
                                <li class="mb-2"><i class="fas fa-chair text-silver me-2"></i><strong>Silver Class:</strong> Comfortable seating at PKR 999</li>
                                <li class="mb-2"><i class="fas fa-crown text-warning me-2"></i><strong>Gold Class:</strong> Premium seating at PKR 1,499</li>
                                <li class="mb-2"><i class="fas fa-gem text-light me-2"></i><strong>Platinum Class:</strong> Luxury seating at PKR 1,999</li>
                                <li class="mb-2"><i class="fas fa-diamond text-info me-2"></i><strong>Diamond Class:</strong> VIP experience at PKR 2,499</li>
                            </ul>
                            <div class="mt-4">
                                <h5 class="text-primary">Our Mission</h5>
                                <p>To revolutionize movie ticket booking in Pakistan by providing a seamless, user-friendly platform that caters specifically to horror movie fans while offering the best prices and premium services.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="stat-card">
                                <i class="fas fa-film"></i>
                                <h3 class="movie-count">20+</h3>
                                <p>Movies Available</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card">
                                <i class="fas fa-users"></i>
                                <h3 class="movie-count">500+</h3>
                                <p>Happy Customers</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card">
                                <i class="fas fa-ticket-alt"></i>
                                <h3 class="movie-count">1000+</h3>
                                <p>Tickets Booked</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card">
                                <i class="fas fa-star"></i>
                                <h3 class="movie-count">4.8/5</h3>
                                <p>Customer Rating</p>
                            </div>
                        </div>
                    </div>
                    <div class="card bg-dark border-danger mt-4">
                        <div class="card-body">
                            <h5 class="card-title text-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>Special Offer
                            </h5>
                            <p class="card-text">Children aged 3-12 years get <strong>30% DISCOUNT</strong> on all seat classes! Perfect for family horror movie nights.</p>
                            <a href="#" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#registerModal">
                                <i class="fas fa-gift me-2"></i>Claim Your Discount
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4 mb-4">
                    <h4 class="text-danger mb-4">
                        <i class="fas fa-skull-crossbones me-2"></i>BLOODRED CINEMAS
                    </h4>
                    <p class="text-muted">Pakistan's premier horror movie ticket booking platform. Experience fear like never before with our premium seating and exclusive horror collection.</p>
                    <div class="mt-4">
                        <a href="#" class="btn btn-outline-light btn-sm me-2"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="btn btn-outline-light btn-sm me-2"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="btn btn-outline-light btn-sm me-2"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="btn btn-outline-light btn-sm"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 mb-4">
                    <h5 class="text-light mb-4">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li class="mb-3"><a href="index.php" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2 text-danger"></i>Home</a></li>
                        <li class="mb-3"><a href="?genre=horror" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2 text-danger"></i>Horror Movies</a></li>
                        <li class="mb-3"><a href="#upcoming" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2 text-danger"></i>Upcoming Shows</a></li>
                        <li class="mb-3"><a href="#about" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2 text-danger"></i>About Us</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-4 mb-4">
                    <h5 class="text-light mb-4">Seat Classes</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><span class="badge bg-secondary me-2">S</span> Silver: PKR 999</li>
                        <li class="mb-2"><span class="badge bg-warning text-dark me-2">G</span> Gold: PKR 1,499</li>
                        <li class="mb-2"><span class="badge bg-light text-dark me-2">P</span> Platinum: PKR 1,999</li>
                        <li class="mb-2"><span class="badge bg-info text-dark me-2">D</span> Diamond: PKR 2,499</li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-4 mb-4">
                    <h5 class="text-light mb-4">Contact Info</h5>
                    <p class="text-muted mb-3"><i class="fas fa-map-marker-alt text-danger me-2"></i> Lahore, Karachi, Islamabad</p>
                    <p class="text-muted mb-3"><i class="fas fa-phone text-danger me-2"></i> +92 300 123 4567</p>
                    <p class="text-muted mb-3"><i class="fas fa-envelope text-danger me-2"></i> support@bloodredcinemas.pk</p>
                    <p class="text-muted"><i class="fas fa-clock text-danger me-2"></i> 24/7 Customer Support</p>
                </div>
            </div>
            <hr class="bg-danger">
            <div class="text-center pt-3">
                <p class="text-muted mb-0">&copy; 2024 BloodRed Cinemas. All rights reserved. | Designed with <i class="fas fa-heart text-danger"></i> for horror movie lovers in Pakistan</p>
            </div>
        </div>
    </footer>

    <!-- Login Modal -->
    <div class="modal fade" id="loginModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger"><i class="fas fa-sign-in-alt me-2"></i>Login</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Username or Email</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <p class="text-muted small">
                                <i class="fas fa-info-circle me-1"></i>Demo: admin / admin123
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer border-danger">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="login" class="btn btn-danger">Login</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Register Modal -->
    <div class="modal fade" id="registerModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger"><i class="fas fa-user-plus me-2"></i>Join BloodRed Cinemas</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="full_name" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" name="phone" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Age</label>
                                <input type="number" name="age" class="form-control" min="3" value="25" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" name="password" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Confirm Password</label>
                                <input type="password" name="confirm_password" class="form-control" required>
                            </div>
                        </div>
                        <div class="alert alert-dark">
                            <i class="fas fa-gift text-danger me-2"></i>
                            Get <strong>30% discount</strong> for kids aged 3-12 years!
                        </div>
                    </div>
                    <div class="modal-footer border-danger">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="register" class="btn btn-danger">Register Now</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Booking Modal -->
    <div class="modal fade" id="bookingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger" id="bookingModalTitle">Book Tickets</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="bookingForm">
                    <div class="modal-body">
                        <input type="hidden" name="show_id" id="bookingShowId">
                        <input type="hidden" name="user_age" value="<?php echo isset($_SESSION['age']) ? $_SESSION['age'] : 25; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Movie</label>
                            <input type="text" id="bookingMovieTitle" class="form-control" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Select Show</label>
                            <select class="form-control" id="showSelect" name="show_id" required>
                                <option value="">Loading shows...</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Seat Class</label>
                            <div class="row text-center g-2" id="seatClassSelection">
                                <div class="col-3">
                                    <div class="seat-class silver" data-class="silver">
                                        <small>Silver</small><br>
                                        <strong>PKR <span id="silverPrice">999</span></strong>
                                    </div>
                                </div>
                                <div class="col-3">
                                    <div class="seat-class gold" data-class="gold">
                                        <small>Gold</small><br>
                                        <strong>PKR <span id="goldPrice">1499</span></strong>
                                    </div>
                                </div>
                                <div class="col-3">
                                    <div class="seat-class platinum" data-class="platinum">
                                        <small>Platinum</small><br>
                                        <strong>PKR <span id="platinumPrice">1999</span></strong>
                                    </div>
                                </div>
                                <div class="col-3">
                                    <div class="seat-class diamond" data-class="diamond">
                                        <small>Diamond</small><br>
                                        <strong>PKR <span id="diamondPrice">2499</span></strong>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="seat_class" id="selectedSeatClass" value="silver" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Number of Tickets (Max 10)</label>
                            <input type="number" name="seat_count" class="form-control" min="1" max="10" value="1" required>
                        </div>
                        
                        <div class="alert alert-dark">
                            <i class="fas fa-info-circle text-danger me-2"></i>
                            <span id="discountInfo">Kids (3-12 years) get 30% discount!</span>
                        </div>
                        
                        <div class="alert alert-success" id="totalPriceDisplay">
                            <h6 class="mb-0">
                                <i class="fas fa-money-bill-wave me-2"></i>
                                Total Price: <span id="totalPrice">999</span> PKR
                            </h6>
                        </div>
                    </div>
                    <div class="modal-footer border-danger">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="book_ticket" class="btn btn-danger">
                            <i class="fas fa-ticket-alt me-1"></i>Confirm Booking
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Trailer Modal -->
    <div class="modal fade" id="trailerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger" id="trailerModalTitle">Movie Trailer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <div id="trailerContainer">
                        <iframe width="100%" height="400" src="" frameborder="0" 
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" 
                                allowfullscreen id="trailerIframe">
                        </iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Reviews Modal -->
    <div class="modal fade" id="reviewsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger" id="reviewsModalTitle">Movie Reviews</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="reviewsContainer">
                        <!-- Reviews will be loaded here -->
                    </div>
                    <hr class="bg-danger">
                    <?php if ($isLoggedIn): ?>
                    <div id="addReviewSection">
                        <h6 class="text-danger mb-3">Add Your Review</h6>
                        <form id="reviewForm">
                            <input type="hidden" id="reviewMovieId" name="movie_id">
                            <div class="mb-3">
                                <label class="form-label">Rating</label>
                                <div class="rating-input mb-3">
                                    <?php for($i = 1; $i <= 5; $i++): ?>
                                        <i class="fas fa-star fa-2x me-2 text-warning" data-rating="<?php echo $i; ?>" style="cursor: pointer;"></i>
                                    <?php endfor; ?>
                                </div>
                                <input type="hidden" name="rating" id="selectedRating" value="5">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Your Review</label>
                                <textarea name="comment" class="form-control" rows="3" placeholder="Share your thoughts about this movie..." required></textarea>
                            </div>
                            <button type="submit" class="btn btn-danger">
                                <i class="fas fa-paper-plane me-1"></i>Submit Review
                            </button>
                        </form>
                    </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-lock fa-3x text-danger mb-3"></i>
                            <p>Please login to submit a review</p>
                            <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#loginModal">
                                <i class="fas fa-sign-in-alt me-1"></i>Login Now
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- My Bookings Modal -->
    <?php if ($isLoggedIn): ?>
    <div class="modal fade" id="myBookingsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header border-danger">
                    <h5 class="modal-title text-danger"><i class="fas fa-ticket-alt me-2"></i>My Bookings</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php
                    $bookings_sql = "SELECT b.*, m.title, m.poster_url, s.show_date, s.show_time, t.name as theater_name,
                                    DATE_FORMAT(b.booking_date, '%Y-%m-%d %h:%i %p') as booking_time,
                                    DATE_FORMAT(s.show_date, '%M %d, %Y') as show_date_formatted
                                    FROM bookings b 
                                    JOIN shows s ON b.show_id = s.id 
                                    JOIN movies m ON s.movie_id = m.id 
                                    JOIN theaters t ON s.theater_id = t.id 
                                    WHERE b.user_id = $user_id 
                                    ORDER BY b.booking_date DESC";
                    $bookings_result = $conn->query($bookings_sql);
                    
                    if ($bookings_result->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-dark table-striped">
                                <thead class="bg-danger">
                                    <tr>
                                        <th>Movie</th>
                                        <th>Theater</th>
                                        <th>Show Date & Time</th>
                                        <th>Seat Class</th>
                                        <th>Tickets</th>
                                        <th>Total Amount</th>
                                        <th>Booked On</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($booking = $bookings_result->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <img src="<?php echo $booking['poster_url']; ?>" 
                                                         class="rounded me-2" 
                                                         width="40" height="60" 
                                                         style="object-fit: cover;"
                                                         onerror="this.src='https://images.unsplash.com/photo-1536440136628-849c177e76a1?ixlib=rb-1.2.1&auto=format&fit=crop&w=100&q=80'">
                                                    <div><?php echo $booking['title']; ?></div>
                                                </div>
                                            </td>
                                            <td><?php echo $booking['theater_name']; ?></td>
                                            <td>
                                                <?php echo $booking['show_date_formatted']; ?><br>
                                                <small class="text-muted"><?php echo date('h:i A', strtotime($booking['show_time'])); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge 
                                                    <?php echo $booking['seat_class'] == 'silver' ? 'bg-secondary' : 
                                                           ($booking['seat_class'] == 'gold' ? 'bg-warning text-dark' : 
                                                           ($booking['seat_class'] == 'platinum' ? 'bg-light text-dark' : 'bg-info text-dark')); ?>">
                                                    <i class="fas fa-<?php echo $booking['seat_class'] == 'silver' ? 'chair' : 
                                                                       ($booking['seat_class'] == 'gold' ? 'crown' : 
                                                                       ($booking['seat_class'] == 'platinum' ? 'gem' : 'diamond')); ?> me-1"></i>
                                                    <?php echo ucfirst($booking['seat_class']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $booking['seat_count']; ?></td>
                                            <td class="text-success fw-bold">PKR <?php echo number_format($booking['total_amount'], 2); ?></td>
                                            <td><?php echo $booking['booking_time']; ?></td>
                                            <td>
                                                <span class="badge bg-success">
                                                    <?php echo ucfirst($booking['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php
                        // Calculate total spent
                        $total_spent_sql = "SELECT SUM(total_amount) as total FROM bookings WHERE user_id = $user_id";
                        $total_spent = $conn->query($total_spent_sql)->fetch_assoc()['total'];
                        ?>
                        
                        <div class="alert alert-dark mt-3">
                            <div class="row">
                                <div class="col-md-4">
                                    <h6 class="text-danger">Total Bookings: <span class="text-white"><?php echo $booking_count; ?></span></h6>
                                </div>
                                <div class="col-md-4">
                                    <h6 class="text-danger">Total Tickets: <span class="text-white">
                                        <?php 
                                            $total_tickets = $conn->query("SELECT SUM(seat_count) as total FROM bookings WHERE user_id = $user_id")->fetch_assoc()['total'];
                                            echo $total_tickets;
                                        ?>
                                    </span></h6>
                                </div>
                                <div class="col-md-4">
                                    <h6 class="text-danger">Total Spent: <span class="text-white">PKR <?php echo number_format($total_spent, 2); ?></span></h6>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-ticket-alt fa-4x text-danger mb-3"></i>
                            <h5 class="text-danger mb-3">No Bookings Yet</h5>
                            <p class="text-muted">You haven't booked any tickets yet.</p>
                            <button class="btn btn-danger" data-bs-dismiss="modal" onclick="window.location.href='#movies'">
                                <i class="fas fa-film me-1"></i>Browse Movies
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle trailer button clicks
        document.querySelectorAll('.trailer-btn').forEach(button => {
            button.addEventListener('click', function() {
                const title = this.getAttribute('data-title');
                const trailerUrl = this.getAttribute('data-trailer');
                
                document.getElementById('trailerModalTitle').textContent = title + ' - Trailer';
                document.getElementById('trailerIframe').src = trailerUrl;
            });
        });

        // Handle trailer modal close - stop video
        document.getElementById('trailerModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('trailerIframe').src = '';
        });

        // Handle review button clicks
        document.querySelectorAll('.review-btn').forEach(button => {
            button.addEventListener('click', function() {
                const movieId = this.getAttribute('data-movie-id');
                const movieTitle = this.getAttribute('data-movie-title');
                
                document.getElementById('reviewsModalTitle').textContent = 'Reviews - ' + movieTitle;
                document.getElementById('reviewMovieId').value = movieId;
                
                // Load reviews for this movie
                fetch(`index.php?ajax=get_reviews&movie_id=${movieId}`)
                    .then(response => response.json())
                    .then(reviews => {
                        const reviewsContainer = document.getElementById('reviewsContainer');
                        reviewsContainer.innerHTML = '';
                        
                        if (reviews.length > 0) {
                            reviews.forEach(review => {
                                const reviewHTML = `
                                    <div class="card bg-dark mb-3">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="bg-danger rounded-circle p-2 me-3">
                                                    <i class="fas fa-user"></i>
                                                </div>
                                                <div>
                                                    <h6 class="mb-0">${review.username}</h6>
                                                    <small class="text-muted">${review.review_date_formatted}</small>
                                                </div>
                                                <div class="ms-auto">
                                                    ${'★'.repeat(review.rating)}${'☆'.repeat(5-review.rating)}
                                                    <span class="ms-2">${review.rating}/5</span>
                                                </div>
                                            </div>
                                            <p class="mb-0">"${review.comment}"</p>
                                        </div>
                                    </div>
                                `;
                                reviewsContainer.innerHTML += reviewHTML;
                            });
                        } else {
                            reviewsContainer.innerHTML = `
                                <div class="text-center py-4">
                                    <i class="fas fa-comment-slash fa-3x text-danger mb-3"></i>
                                    <p class="text-muted">No reviews yet. Be the first to review!</p>
                                </div>
                            `;
                        }
                    });
                
                const reviewsModal = new bootstrap.Modal(document.getElementById('reviewsModal'));
                reviewsModal.show();
            });
        });

        // Handle review form submission
        document.getElementById('reviewForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('submit_review', '1');
            
            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (response.ok) {
                    alert('Review submitted successfully!');
                    location.reload();
                } else {
                    alert('Failed to submit review');
                }
            });
        });

        // Handle rating stars click
        document.querySelectorAll('.rating-input .fa-star').forEach(star => {
            star.addEventListener('click', function() {
                const rating = this.getAttribute('data-rating');
                document.getElementById('selectedRating').value = rating;
                
                // Update star display
                document.querySelectorAll('.rating-input .fa-star').forEach((s, index) => {
                    if (index < rating) {
                        s.classList.remove('far');
                        s.classList.add('fas', 'text-warning');
                    } else {
                        s.classList.remove('fas', 'text-warning');
                        s.classList.add('far', 'text-muted');
                    }
                });
            });
        });

        // Handle book movie button
        document.querySelectorAll('.book-movie-btn').forEach(button => {
            button.addEventListener('click', function() {
                const movieId = this.getAttribute('data-movie-id');
                const movieTitle = this.getAttribute('data-movie-title');
                
                document.getElementById('bookingMovieTitle').value = movieTitle;
                document.getElementById('bookingModalTitle').textContent = 'Book Tickets - ' + movieTitle;
                
                // Load shows for this movie
                fetch(`index.php?ajax=get_shows&movie_id=${movieId}`)
                    .then(response => response.json())
                    .then(shows => {
                        const showSelect = document.getElementById('showSelect');
                        showSelect.innerHTML = '';
                        
                        if (shows.length > 0) {
                            shows.forEach(show => {
                                const option = document.createElement('option');
                                option.value = show.id;
                                option.textContent = `${show.theater_name} - ${show.show_date_formatted} ${show.show_time_formatted}`;
                                showSelect.appendChild(option);
                            });
                            
                            document.getElementById('bookingShowId').value = shows[0].id;
                            updateTotalPrice();
                        } else {
                            const option = document.createElement('option');
                            option.textContent = 'No upcoming shows available';
                            option.disabled = true;
                            showSelect.appendChild(option);
                        }
                    });
                
                const bookingModal = new bootstrap.Modal(document.getElementById('bookingModal'));
                bookingModal.show();
            });
        });

        // Handle book show button from upcoming shows
        document.querySelectorAll('.book-show-btn').forEach(button => {
            button.addEventListener('click', function() {
                const showId = this.getAttribute('data-show-id');
                const movieTitle = this.getAttribute('data-movie-title');
                
                document.getElementById('bookingMovieTitle').value = movieTitle;
                document.getElementById('bookingModalTitle').textContent = 'Book Tickets - ' + movieTitle;
                document.getElementById('bookingShowId').value = showId;
                
                // Since we already know the show, we'll create a dummy option
                const showSelect = document.getElementById('showSelect');
                showSelect.innerHTML = '<option value="' + showId + '">Selected Show</option>';
                
                updateTotalPrice();
                
                const bookingModal = new bootstrap.Modal(document.getElementById('bookingModal'));
                bookingModal.show();
            });
        });

        // Update prices when show is selected
        document.getElementById('showSelect').addEventListener('change', function() {
            const showId = this.value;
            document.getElementById('bookingShowId').value = showId;
            updateTotalPrice();
        });

        // Handle seat class selection
        document.querySelectorAll('.seat-class').forEach(seat => {
            seat.addEventListener('click', function() {
                const seatClass = this.getAttribute('data-class');
                selectSeatClass(seatClass);
            });
        });

        // Initialize with silver selected
        selectSeatClass('silver');

        function selectSeatClass(seatClass) {
            // Remove selected class from all
            document.querySelectorAll('.seat-class').forEach(s => {
                s.classList.remove('selected');
            });
            
            // Add selected class to clicked
            document.querySelector(`.seat-class[data-class="${seatClass}"]`).classList.add('selected');
            
            // Update hidden input
            document.getElementById('selectedSeatClass').value = seatClass;
            
            // Update total price
            updateTotalPrice();
        }

        // Handle ticket count change
        document.querySelector('input[name="seat_count"]')?.addEventListener('input', updateTotalPrice);

        function updateTotalPrice() {
            const seatCount = parseInt(document.querySelector('input[name="seat_count"]')?.value || 1);
            const selectedSeatClass = document.getElementById('selectedSeatClass')?.value || 'silver';
            const userAge = <?php echo isset($_SESSION['age']) ? $_SESSION['age'] : 25; ?>;
            
            const prices = {
                'silver': 999,
                'gold': 1499,
                'platinum': 1999,
                'diamond': 2499
            };
            
            if (selectedSeatClass && seatCount > 0) {
                const price = prices[selectedSeatClass];
                let finalPrice = price * seatCount;
                
                // Apply discount for kids
                if (userAge >= 3 && userAge <= 12) {
                    finalPrice = finalPrice * 0.7; // 30% discount
                    document.getElementById('discountInfo').textContent = `Kids discount applied! 30% off - Original: PKR ${(price * seatCount).toFixed(2)}`;
                } else {
                    document.getElementById('discountInfo').textContent = 'Kids (3-12 years) get 30% discount!';
                }
                
                document.getElementById('totalPrice').textContent = finalPrice.toFixed(2);
                document.getElementById('totalPriceDisplay').style.display = 'block';
            }
        }

        // Alert for successful booking if redirected from booking
        <?php if (isset($_GET['booking_success'])): ?>
            setTimeout(() => {
                const successModal = new bootstrap.Modal(document.getElementById('myBookingsModal'));
                successModal.show();
            }, 1000);
            window.history.replaceState({}, document.title, window.location.pathname);
        <?php endif; ?>

        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                if(this.getAttribute('href') !== '#') {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if(target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                }
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>