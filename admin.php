<?php
require_once 'config.php';
session_start();

// Check if user is admin
if (!isset($_SESSION['is_admin']) || $_SESSION['is_admin'] !== true) {
    header("Location: index.php");
    exit();
}

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle CRUD operations
if (isset($_POST['add_movie'])) {
    $title = $conn->real_escape_string($_POST['title']);
    $description = $conn->real_escape_string($_POST['description']);
    $genre = $conn->real_escape_string($_POST['genre']);
    $duration = intval($_POST['duration']);
    $release_date = $conn->real_escape_string($_POST['release_date']);
    $rating = floatval($_POST['rating']);
    $trailer_url = $conn->real_escape_string($_POST['trailer_url']);
    $poster_url = $conn->real_escape_string($_POST['poster_url']);
    $is_horror = isset($_POST['is_horror']) ? 1 : 0;
    
    $sql = "INSERT INTO movies (title, description, genre, duration_minutes, release_date, rating, trailer_url, poster_url, is_horror) 
            VALUES ('$title', '$description', '$genre', $duration, '$release_date', $rating, '$trailer_url', '$poster_url', $is_horror)";
    
    if ($conn->query($sql) === TRUE) {
        $_SESSION['success'] = "Movie added successfully!";
    } else {
        $_SESSION['error'] = "Error adding movie: " . $conn->error;
    }
}

// Delete movie
if (isset($_GET['delete_movie'])) {
    $id = intval($_GET['delete_movie']);
    $sql = "DELETE FROM movies WHERE id = $id";
    if ($conn->query($sql) === TRUE) {
        $_SESSION['success'] = "Movie deleted successfully!";
    } else {
        $_SESSION['error'] = "Error deleting movie: " . $conn->error;
    }
    header("Location: admin.php");
    exit();
}

// Get statistics
$total_users = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
$total_movies = $conn->query("SELECT COUNT(*) as count FROM movies")->fetch_assoc()['count'];
$total_bookings = $conn->query("SELECT COUNT(*) as count FROM bookings")->fetch_assoc()['count'];
$total_revenue = $conn->query("SELECT SUM(total_amount) as total FROM bookings")->fetch_assoc()['total'];

// Get all movies for listing
$movies = $conn->query("SELECT * FROM movies ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Movie Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .sidebar a {
            color: white;
            text-decoration: none;
            display: block;
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .sidebar a:hover {
            background: rgba(255,255,255,0.1);
        }
        .sidebar a.active {
            background: rgba(255,255,255,0.2);
        }
        .stat-card {
            border: none;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            color: white;
        }
        .stat-card.users { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stat-card.movies { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-card.bookings { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stat-card.revenue { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 p-0 sidebar">
                <div class="p-3">
                    <h4><i class="fas fa-film me-2"></i>Admin Panel</h4>
                    <hr class="bg-light">
                </div>
                <div class="nav flex-column">
                    <a href="admin.php" class="active"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
                    <a href="?section=movies"><i class="fas fa-film me-2"></i>Movies</a>
                    <a href="?section=theaters"><i class="fas fa-building me-2"></i>Theaters</a>
                    <a href="?section=shows"><i class="fas fa-calendar-alt me-2"></i>Shows</a>
                    <a href="?section=bookings"><i class="fas fa-ticket-alt me-2"></i>Bookings</a>
                    <a href="?section=users"><i class="fas fa-users me-2"></i>Users</a>
                    <hr class="bg-light">
                    <a href="index.php"><i class="fas fa-home me-2"></i>Back to Site</a>
                    <a href="?logout=true"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-10 p-0">
                <nav class="navbar navbar-light bg-light shadow-sm">
                    <div class="container-fluid">
                        <span class="navbar-brand">Welcome, <?php echo $_SESSION['full_name']; ?> (Admin)</span>
                    </div>
                </nav>
                
                <div class="p-4">
                    <!-- Messages -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Dashboard -->
                    <?php if (!isset($_GET['section'])): ?>
                    <h2 class="mb-4">Dashboard Overview</h2>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="stat-card users">
                                <h3><i class="fas fa-users"></i></h3>
                                <h5><?php echo $total_users; ?> Users</h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card movies">
                                <h3><i class="fas fa-film"></i></h3>
                                <h5><?php echo $total_movies; ?> Movies</h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card bookings">
                                <h3><i class="fas fa-ticket-alt"></i></h3>
                                <h5><?php echo $total_bookings; ?> Bookings</h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card revenue">
                                <h3><i class="fas fa-money-bill-wave"></i></h3>
                                <h5>PKR <?php echo number_format($total_revenue ?: 0, 2); ?></h5>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row mt-4">
                        <div class="col-md-8">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Recent Movies</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-striped">
                                            <thead>
                                                <tr>
                                                    <th>ID</th>
                                                    <th>Title</th>
                                                    <th>Genre</th>
                                                    <th>Duration</th>
                                                    <th>Rating</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while($movie = $movies->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo $movie['id']; ?></td>
                                                    <td><?php echo $movie['title']; ?></td>
                                                    <td><span class="badge bg-info"><?php echo $movie['genre']; ?></span></td>
                                                    <td><?php echo $movie['duration_minutes']; ?> min</td>
                                                    <td><?php echo $movie['rating']; ?>/10</td>
                                                    <td>
                                                        <a href="?section=movies&edit=<?php echo $movie['id']; ?>" class="btn btn-sm btn-primary">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="?delete_movie=<?php echo $movie['id']; ?>" 
                                                           class="btn btn-sm btn-danger"
                                                           onclick="return confirm('Delete this movie?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Add New Movie</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label class="form-label">Movie Title</label>
                                            <input type="text" name="title" class="form-control" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Description</label>
                                            <textarea name="description" class="form-control" rows="3" required></textarea>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Genre</label>
                                                <input type="text" name="genre" class="form-control" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Duration (minutes)</label>
                                                <input type="number" name="duration" class="form-control" required>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="is_horror" id="is_horror">
                                                <label class="form-check-label" for="is_horror">Horror Movie</label>
                                            </div>
                                        </div>
                                        <button type="submit" name="add_movie" class="btn btn-primary">Add Movie</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $conn->close(); ?>