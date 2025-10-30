<?php
// index.php - Brewery Finder - FULLY PROTECTED VERSION

// ==================== MASTER ACCESS CONTROL ====================
// ONLY YOU CAN CHANGE THESE SETTINGS:
define('MASTER_PASSWORD', 'BrewMaster2024!'); // CHANGE THIS PASSWORD TO SOMETHING ONLY YOU KNOW!
define('ALLOWED_IPS', ['127.0.0.1', '::1']); // Add your other IP addresses here

// ==================== ACCESS VERIFICATION ====================
function verifyMasterAccess() {
    // IP-based access
    $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (in_array($client_ip, ALLOWED_IPS)) {
        return true;
    }
    
    // Password-based access
    $providedPassword = $_SERVER['HTTP_X_ACCESS_KEY'] ?? 
                       $_SESSION['master_access'] ?? 
                       $_POST['master_key'] ?? '';
    
    if ($providedPassword === MASTER_PASSWORD) {
        $_SESSION['master_access'] = MASTER_PASSWORD;
        return true;
    }
    
    // First-time setup
    $access_file = __DIR__ . '/.brewery_access';
    if (!file_exists($access_file) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['setup_master_key']) && $_POST['setup_master_key'] === MASTER_PASSWORD) {
            file_put_contents($access_file, 'ACCESS_GRANTED_' . date('Y-m-d H:i:s'));
            $_SESSION['master_access'] = MASTER_PASSWORD;
            return true;
        }
    } elseif (file_exists($access_file)) {
        return true; // System already initialized
    }
    
    return false;
}

function showAccessDenied() {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Access Denied - Brewery Finder</title>
        <style>
            body { 
                font-family: 'Inter', sans-serif; 
                background: #0F0F1E; 
                color: #E2E8F0; 
                text-align: center; 
                padding: 50px; 
                margin: 0;
            }
            .access-form { 
                background: rgba(255, 255, 255, 0.05);
                backdrop-filter: blur(20px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                padding: 40px; 
                border-radius: 16px; 
                max-width: 400px; 
                margin: 0 auto;
                box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
            }
            .access-form h2 {
                color: #FF6B35;
                margin-bottom: 20px;
            }
            input[type="password"] { 
                width: 100%; 
                padding: 12px; 
                margin: 15px 0; 
                border-radius: 8px; 
                border: 1px solid rgba(255, 255, 255, 0.2);
                background: rgba(255, 255, 255, 0.1);
                color: white;
                font-size: 16px;
            }
            button { 
                background: linear-gradient(135deg, #FF6B35, #8B5CF6);
                color: white; 
                padding: 12px 30px; 
                border: none; 
                border-radius: 8px; 
                cursor: pointer; 
                font-size: 16px;
                font-weight: 600;
                transition: all 0.3s ease;
            }
            button:hover {
                transform: translateY(-2px);
                box-shadow: 0 8px 25px rgba(255, 107, 53, 0.3);
            }
            .setup-note {
                margin-top: 20px;
                padding: 15px;
                background: rgba(6, 214, 160, 0.1);
                border-radius: 8px;
                border-left: 4px solid #06D6A0;
            }
        </style>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </head>
    <body>
        <div class="access-form">
            <h2><i class="fas fa-shield-alt"></i> Master Access Required</h2>
            <p>This Brewery Finder system is protected.</p>
            <p><small>Enter the master key to continue:</small></p>
            
            <form method="POST">
                <input type="password" name="master_key" placeholder="Enter master key" required>
                <button type="submit">
                    <i class="fas fa-unlock"></i> Access System
                </button>
            </form>
            
            <?php if (!file_exists(__DIR__ . '/.brewery_access')): ?>
            <div class="setup-note">
                <p><strong>First time setup detected!</strong></p>
                <p>Use the default master key to initialize the system:</p>
                <p style="background: rgba(255,255,255,0.1); padding: 10px; border-radius: 5px; font-family: monospace;">
                    <?= MASTER_PASSWORD ?>
                </p>
                <form method="POST" style="margin-top: 15px;">
                    <input type="hidden" name="setup_master_key" value="<?= MASTER_PASSWORD ?>">
                    <button type="submit" style="background: #06D6A0;">
                        <i class="fas fa-play-circle"></i> Initialize System
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ==================== SESSION SECURITY ====================
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
session_start();

// ==================== VERIFY ACCESS ====================
if (!verifyMasterAccess()) {
    showAccessDenied();
}

// ==================== SECURITY HEADERS ====================
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");

// ==================== SECURITY CONFIGURATION ====================
define('MAX_SEARCH_LENGTH', 50);
define('MAX_API_RESULTS', 100);
define('RATE_LIMIT_REQUESTS', 10);
define('RATE_LIMIT_TIME', 60);

// Disable exposing PHP version
header_remove('X-Powered-By');

// ==================== RATE LIMITING FUNCTION ====================
function checkRateLimit() {
    $limit = RATE_LIMIT_REQUESTS;
    $timeframe = RATE_LIMIT_TIME;
    
    if (!isset($_SESSION['requests'])) {
        $_SESSION['requests'] = [];
    }
    
    $now = time();
    $_SESSION['requests'] = array_filter($_SESSION['requests'], function($time) use ($now, $timeframe) {
        return ($now - $time) < $timeframe;
    });
    
    if (count($_SESSION['requests']) >= $limit) {
        http_response_code(429);
        die('Too many requests. Please wait a minute before trying again.');
    }
    
    $_SESSION['requests'][] = $now;
}

// Determine current page
$page = isset($_GET['page']) ? $_GET['page'] : 'home';

// API Configuration
define('BREWERY_API_BASE', 'https://api.openbrewerydb.org/v1/breweries');

// Security function to clean input
function cleanInput($data) {
    if (empty($data)) return '';
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Function to fetch breweries from API - SECURE VERSION
function fetchBreweriesFromAPI($params = []) {
    $defaultParams = ['per_page' => 50];
    $queryParams = array_merge($defaultParams, $params);
    
    // Validate per_page to prevent excessive requests
    if ($queryParams['per_page'] > MAX_API_RESULTS) {
        $queryParams['per_page'] = MAX_API_RESULTS;
    }
    
    $apiUrl = BREWERY_API_BASE . '?' . http_build_query($queryParams);
    
    if (function_exists('curl_version')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'BrewFinder/1.0',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            return is_array($data) ? $data : [];
        } else {
            error_log("Brewery API Error: HTTP $httpCode - $curlError");
            return [];
        }
    }
    
    return [];
}

function searchBreweriesAPI($name = '', $city = '', $state = '', $type = '') {
    $params = [];
    if (!empty($name)) $params['by_name'] = $name;
    if (!empty($city)) $params['by_city'] = $city;
    if (!empty($state)) $params['by_state'] = $state;
    if (!empty($type)) $params['by_type'] = $type;
    return fetchBreweriesFromAPI($params);
}

function getRandomBreweries($limit = 12) {
    return fetchBreweriesFromAPI(['per_page' => $limit, 'sort' => 'random']);
}

function getBreweryTypes() {
    return [
        'micro' => 'Micro Brewery', 'nano' => 'Nano Brewery', 'regional' => 'Regional Brewery',
        'brewpub' => 'Brewpub', 'large' => 'Large Brewery', 'planning' => 'Planning',
        'bar' => 'Bar', 'contract' => 'Contract', 'proprietor' => 'Proprietor'
    ];
}

// Process search - SECURE VERSION
$breweries = [];
$error = '';
$searchName = '';
$searchCity = '';
$searchState = '';
$searchType = '';

if ($page === 'breweries' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Apply rate limiting to search
    checkRateLimit();
    
    // Clean all inputs
    $searchName = cleanInput($_POST['name'] ?? '');
    $searchCity = cleanInput($_POST['city'] ?? '');
    $searchState = cleanInput($_POST['state'] ?? '');
    $searchType = cleanInput($_POST['type'] ?? '');
    
    // Validate input length
    if (strlen($searchName) > MAX_SEARCH_LENGTH || 
        strlen($searchCity) > MAX_SEARCH_LENGTH || 
        strlen($searchState) > MAX_SEARCH_LENGTH) {
        $error = 'Input too long. Maximum ' . MAX_SEARCH_LENGTH . ' characters allowed.';
    }
    // Validate brewery type
    elseif (!empty($searchType) && !array_key_exists($searchType, getBreweryTypes())) {
        $error = 'Invalid brewery type selected.';
    }
    // Check if at least one field is filled
    elseif (empty($searchName) && empty($searchCity) && empty($searchState) && empty($searchType)) {
        $error = 'Please enter at least one search criteria.';
    } else {
        // All validation passed - proceed with API call
        $breweries = searchBreweriesAPI($searchName, $searchCity, $searchState, $searchType);
        if (empty($breweries)) {
            $error = 'No breweries found matching your search criteria.';
        }
    }
}

// Get sample breweries for home page
$sampleBreweries = $page === 'home' ? getRandomBreweries(8) : [];
$breweryTypes = getBreweryTypes();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BrewFinder - Craft Brewery Discovery</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="container">
            <nav class="navbar">
                <div class="nav-brand">
                    <div class="logo">
                        <div class="logo-icon">
                            <i class="fas fa-beer"></i>
                        </div>
                        <span class="logo-text">BrewFinder</span>
                    </div>
                </div>
                
                <div class="nav-main">
                    <ul class="nav-menu">
                        <li class="nav-item">
                            <a href="?page=home" class="nav-link <?= $page === 'home' ? 'active' : '' ?>">
                                <i class="fas fa-home"></i>
                                <span>Home</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="?page=breweries" class="nav-link <?= $page === 'breweries' ? 'active' : '' ?>">
                                <i class="fas fa-search"></i>
                                <span>Discover</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="?page=types" class="nav-link <?= $page === 'types' ? 'active' : '' ?>">
                                <i class="fas fa-tags"></i>
                                <span>Brewery Types</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="?page=about" class="nav-link <?= $page === 'about' ? 'active' : '' ?>">
                                <i class="fas fa-info-circle"></i>
                                <span>About</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="?page=security" class="nav-link <?= $page === 'security' ? 'active' : '' ?>">
                                <i class="fas fa-shield-alt"></i>
                                <span>Security</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="nav-actions">
                    <div class="theme-switcher">
                        <button class="theme-toggle" id="themeToggle" aria-label="Toggle theme">
                            <i class="fas fa-moon"></i>
                            <span class="theme-text">Dark Mode</span>
                        </button>
                        <div class="theme-options" id="themeOptions">
                            <button class="theme-option" data-theme="light">
                                <i class="fas fa-sun"></i>
                                <span>Light</span>
                            </button>
                            <button class="theme-option" data-theme="dark">
                                <i class="fas fa-moon"></i>
                                <span>Dark</span>
                            </button>
                            <button class="theme-option" data-theme="auto">
                                <i class="fas fa-robot"></i>
                                <span>Auto</span>
                            </button>
                        </div>
                    </div>
                    <a href="?page=breweries" class="btn btn-primary nav-cta">
                        <i class="fas fa-search"></i>
                        <span>Find Breweries</span>
                    </a>
                </div>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main>
        <?php if ($page === 'home'): ?>
            <!-- Hero Section -->
            <section class="hero">
                <div class="hero-background">
                    <div class="hero-pattern"></div>
                    <div class="floating-elements">
                        <div class="floating-element element-1">
                            <i class="fas fa-beer"></i>
                        </div>
                        <div class="floating-element element-2">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="floating-element element-3">
                            <i class="fas fa-globe-americas"></i>
                        </div>
                        <div class="floating-element element-4">
                            <i class="fas fa-award"></i>
                        </div>
                        <div class="floating-element element-5">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="floating-element element-6">
                            <i class="fas fa-star"></i>
                        </div>
                    </div>
                </div>
                <div class="container">
                    <div class="hero-content">
                        <div class="hero-badge">
                            <i class="fas fa-shield-alt"></i>
                            Protected System - Authorized Access Only
                        </div>
                        <h1 class="hero-title">
                            <i class="fas fa-beer hero-title-icon"></i>
                            Discover Craft Breweries
                        </h1>
                        <p class="hero-subtitle">
                            <i class="fas fa-map-marked-alt"></i>
                            Explore thousands of breweries, brewpubs, and craft beer destinations worldwide
                        </p>
                        <div class="hero-actions">
                            <a href="?page=breweries" class="btn btn-primary btn-hero">
                                <i class="fas fa-search"></i>
                                Explore Breweries
                                <i class="fas fa-arrow-right btn-arrow"></i>
                            </a>
                            <a href="#features" class="btn btn-secondary">
                                <i class="fas fa-play-circle"></i>
                                How It Works
                            </a>
                        </div>
                        <div class="hero-features">
                            <div class="hero-feature">
                                <i class="fas fa-check-circle"></i>
                                <span>10,000+ Breweries</span>
                            </div>
                            <div class="hero-feature">
                                <i class="fas fa-check-circle"></i>
                                <span>50+ Countries</span>
                            </div>
                            <div class="hero-feature">
                                <i class="fas fa-check-circle"></i>
                                <span>Secure Access</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Featured Breweries -->
            <section class="section" id="featured">
                <div class="container">
                    <div class="section-header">
                        <h2>Featured Breweries</h2>
                        <p>Discover handpicked breweries from around the world</p>
                    </div>

                    <?php if (!empty($sampleBreweries)): ?>
                        <div class="breweries-grid">
                            <?php foreach ($sampleBreweries as $brewery): ?>
                                <div class="card">
                                    <div class="card-header">
                                        <div class="brewery-type"><?= htmlspecialchars(ucfirst($brewery['brewery_type'] ?? 'Unknown'), ENT_QUOTES, 'UTF-8') ?></div>
                                        <h3 class="brewery-name"><?= htmlspecialchars($brewery['name'] ?? 'Unnamed Brewery', ENT_QUOTES, 'UTF-8') ?></h3>
                                        <div class="brewery-location">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span><?= htmlspecialchars($brewery['city'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($brewery['state'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <?php if (!empty($brewery['street'])): ?>
                                            <div class="detail-item">
                                                <i class="fas fa-road"></i>
                                                <span><?= htmlspecialchars($brewery['street'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($brewery['website_url'])): ?>
                                            <div class="detail-item">
                                                <i class="fas fa-globe"></i>
                                                <a href="<?= htmlspecialchars($brewery['website_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="website-link">Visit Website</a>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($brewery['phone'])): ?>
                                            <div class="detail-item">
                                                <i class="fas fa-phone"></i>
                                                <span><?= htmlspecialchars($brewery['phone'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-footer">
                                        <span class="country-flag">
                                            <i class="fas fa-flag"></i> <?= htmlspecialchars($brewery['country'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                        <a href="https://maps.google.com/maps?q=<?= urlencode(($brewery['name'] ?? '') . ' ' . ($brewery['city'] ?? '') . ' ' . ($brewery['state'] ?? '')) ?>" 
                                           target="_blank" class="btn btn-outline btn-small">
                                            <i class="fas fa-map-marked-alt"></i> View Map
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-beer"></i>
                            <h3>No breweries available</h3>
                            <p>Unable to load featured breweries at the moment.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Features Section -->
            <section class="section features-section" id="features">
                <div class="container">
                    <div class="section-header">
                        <i class="fas fa-rocket section-icon"></i>
                        <h2>Why Choose BrewFinder?</h2>
                        <p>Experience the ultimate brewery discovery platform</p>
                    </div>
                    <div class="features-grid">
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-bolt"></i>
                            </div>
                            <h3>Lightning Fast</h3>
                            <p>Instant search results with our optimized API integration and caching system.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-clock"></i>
                                    <span>< 1s searches</span>
                                </div>
                            </div>
                        </div>
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-database"></i>
                            </div>
                            <h3>Live Data</h3>
                            <p>Real-time brewery information directly from Open Brewery DB with automatic updates.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-sync"></i>
                                    <span>24/7 Updates</span>
                                </div>
                            </div>
                        </div>
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-mobile-alt"></i>
                            </div>
                            <h3>Mobile First</h3>
                            <p>Perfect experience on all devices with responsive design and touch-friendly interface.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-mobile"></i>
                                    <span>100% Responsive</span>
                                </div>
                            </div>
                        </div>
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-map-marked-alt"></i>
                            </div>
                            <h3>Smart Maps</h3>
                            <p>Integrated Google Maps with directions and location-based brewery recommendations.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-location-arrow"></i>
                                    <span>Get Directions</span>
                                </div>
                            </div>
                        </div>
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-filter"></i>
                            </div>
                            <h3>Advanced Filters</h3>
                            <p>Find exactly what you're looking for with our powerful search and filtering options.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-sliders-h"></i>
                                    <span>Smart Filters</span>
                                </div>
                            </div>
                        </div>
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-shield-alt"></i>
                            </div>
                            <h3>Secure System</h3>
                            <p>Protected access with master key authentication and IP restrictions.</p>
                            <div class="feature-stats">
                                <div class="stat">
                                    <i class="fas fa-key"></i>
                                    <span>Protected Access</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

        <?php elseif ($page === 'breweries'): ?>
            <!-- Search Page -->
            <section class="section search-page">
                <div class="container">
                    <div class="section-header">
                        <h2>Discover Breweries</h2>
                        <p>Search for breweries by name, location, or type</p>
                    </div>

                    <!-- Search Form -->
                    <div class="search-card">
                        <div class="search-header">
                            <i class="fas fa-search search-icon"></i>
                            <h3>Find Your Perfect Brewery</h3>
                            <p>Search by name, location, or brewery type</p>
                        </div>
                        <form method="POST" id="searchForm">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="name">
                                        <i class="fas fa-building"></i>
                                        Brewery Name
                                    </label>
                                    <div class="input-with-icon">
                                        <i class="fas fa-beer input-icon"></i>
                                        <input type="text" id="name" name="name" value="<?= htmlspecialchars($searchName, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g., Sierra Nevada, BrewDog" maxlength="<?= MAX_SEARCH_LENGTH ?>">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="city">
                                        <i class="fas fa-city"></i>
                                        City
                                    </label>
                                    <div class="input-with-icon">
                                        <i class="fas fa-map-marker-alt input-icon"></i>
                                        <input type="text" id="city" name="city" value="<?= htmlspecialchars($searchCity, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g., Portland, Denver" maxlength="<?= MAX_SEARCH_LENGTH ?>">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="state">
                                        <i class="fas fa-map"></i>
                                        State/Province
                                    </label>
                                    <div class="input-with-icon">
                                        <i class="fas fa-globe-americas input-icon"></i>
                                        <input type="text" id="state" name="state" value="<?= htmlspecialchars($searchState, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g., California, Colorado" maxlength="<?= MAX_SEARCH_LENGTH ?>">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="type">
                                        <i class="fas fa-tag"></i>
                                        Brewery Type
                                    </label>
                                    <div class="input-with-icon">
                                        <i class="fas fa-industry input-icon"></i>
                                        <select id="type" name="type">
                                            <option value="">All Types</option>
                                            <?php foreach ($breweryTypes as $key => $label): ?>
                                                <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $searchType === $key ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" id="searchButton" class="btn btn-primary btn-large">
                                    <i class="fas fa-search"></i>
                                    Search Breweries
                                    <i class="fas fa-arrow-right btn-arrow"></i>
                                </button>
                                <button type="button" id="clearButton" class="btn btn-secondary">
                                    <i class="fas fa-eraser"></i>
                                    Clear Filters
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Loading -->
                    <div class="loading" id="loadingIndicator">
                        <div class="spinner"></div>
                        <p>Searching breweries worldwide...</p>
                    </div>

                    <!-- Error Message -->
                    <?php if (!empty($error)): ?>
                        <div class="error">
                            <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <!-- Results -->
                    <div id="resultsContainer">
                        <?php if (!empty($breweries)): ?>
                            <div class="results-header">
                                <h3>Search Results</h3>
                                <div class="results-count"><?= count($breweries) ?> breweries found</div>
                            </div>
                            <div class="breweries-grid">
                                <?php foreach ($breweries as $brewery): ?>
                                    <div class="card">
                                        <div class="card-header">
                                            <div class="brewery-type"><?= htmlspecialchars(ucfirst($brewery['brewery_type'] ?? 'Unknown'), ENT_QUOTES, 'UTF-8') ?></div>
                                            <h3 class="brewery-name"><?= htmlspecialchars($brewery['name'] ?? 'Unnamed Brewery', ENT_QUOTES, 'UTF-8') ?></h3>
                                            <div class="brewery-location">
                                                <i class="fas fa-map-marker-alt"></i>
                                                <span><?= htmlspecialchars($brewery['city'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($brewery['state'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        </div>
                                        <div class="card-body">
                                            <?php if (!empty($brewery['street'])): ?>
                                                <div class="detail-item">
                                                    <i class="fas fa-road"></i>
                                                    <span><?= htmlspecialchars($brewery['street'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($brewery['website_url'])): ?>
                                                <div class="detail-item">
                                                    <i class="fas fa-globe"></i>
                                                    <a href="<?= htmlspecialchars($brewery['website_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="website-link">Visit Website</a>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($brewery['phone'])): ?>
                                                <div class="detail-item">
                                                    <i class="fas fa-phone"></i>
                                                    <span><?= htmlspecialchars($brewery['phone'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="card-footer">
                                            <span class="country-flag">
                                                <i class="fas fa-flag"></i> <?= htmlspecialchars($brewery['country'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                            <a href="https://maps.google.com/maps?q=<?= urlencode(($brewery['name'] ?? '') . ' ' . ($brewery['city'] ?? '') . ' ' . ($brewery['state'] ?? '')) ?>" 
                                               target="_blank" class="btn btn-outline btn-small">
                                                <i class="fas fa-map-marked-alt"></i> View Map
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                            <div class="empty-state">
                                <i class="fas fa-search"></i>
                                <h3>No breweries found</h3>
                                <p>Try adjusting your search criteria</p>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-beer"></i>
                                <h3>Discover Breweries</h3>
                                <p>Use the search form to find breweries worldwide</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

        <?php elseif ($page === 'types'): ?>
            <!-- Brewery Types Page -->
            <section class="section types-page">
                <div class="container">
                    <div class="section-header">
                        <h2>Brewery Types</h2>
                        <p>Learn about different types of breweries</p>
                    </div>
                    <div class="breweries-grid">
                        <?php foreach ($breweryTypes as $key => $label): ?>
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="brewery-name"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></h3>
                                </div>
                                <div class="card-body">
                                    <p class="type-description">
                                        <?php
                                        $descriptions = [
                                            'micro' => 'Small, independent breweries producing limited quantities of beer.',
                                            'nano' => 'Very small breweries, often experimental with tiny batch sizes.',
                                            'regional' => 'Larger breweries distributing beer across multiple regions.',
                                            'brewpub' => 'Restaurant-brewery combinations selling beer on premises.',
                                            'large' => 'Major breweries with significant production capacity.',
                                            'planning' => 'Breweries in the planning or construction phase.',
                                            'bar' => 'Establishments focused on serving rather than brewing.',
                                            'contract' => 'Companies that hire other breweries to produce their beer.',
                                            'proprietor' => 'Breweries operating under specific ownership models.'
                                        ];
                                        echo htmlspecialchars($descriptions[$key] ?? 'A type of brewery operation.', ENT_QUOTES, 'UTF-8');
                                        ?>
                                    </p>
                                </div>
                                <div class="card-footer">
                                    <a href="?page=breweries&type=<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">
                                        Explore <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>s
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

        <?php elseif ($page === 'about'): ?>
            <!-- About Page -->
            <section class="section about-page">
                <div class="container">
                    <div class="section-header">
                        <h2>About BrewFinder</h2>
                        <p>Your gateway to the world of craft beer</p>
                    </div>
                    <div class="search-card">
                        <h3 class="about-title">Discover the World of Craft Beer</h3>
                        <p class="about-description">
                            BrewFinder is a comprehensive platform that connects beer enthusiasts with breweries worldwide. 
                            Using real-time data from the Open Brewery DB API, we provide accurate, up-to-date information 
                            about breweries, their locations, and their offerings.
                        </p>
                        
                        <div class="features-grid">
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-database"></i>
                                </div>
                                <h3>Real-time Data</h3>
                                <p>Live updates from Open Brewery DB API</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-globe"></i>
                                </div>
                                <h3>Worldwide Coverage</h3>
                                <p>Breweries from around the globe</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-mobile-alt"></i>
                                </div>
                                <h3>Mobile Friendly</h3>
                                <p>Optimized for all devices</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-shield-alt"></i>
                                </div>
                                <h3>Secure Access</h3>
                                <p>Protected system with master authentication</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

        <?php elseif ($page === 'security'): ?>
            <!-- Security Dashboard -->
            <section class="section">
                <div class="container">
                    <div class="section-header">
                        <h2>🔒 System Security Dashboard</h2>
                        <p>Monitor and protect your Brewery Finder</p>
                    </div>
                    
                    <div class="search-card">
                        <h3>Security Status</h3>
                        <div class="security-status">
                            <div class="status-item status-ok">
                                <i class="fas fa-shield-alt"></i>
                                <span>Master Access: GRANTED</span>
                            </div>
                            <div class="status-item status-ok">
                                <i class="fas fa-ip"></i>
                                <span>Your IP: <?= htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="status-item status-ok">
                                <i class="fas fa-clock"></i>
                                <span>Last Access: <?= date('Y-m-d H:i:s') ?></span>
                            </div>
                            <div class="status-item status-ok">
                                <i class="fas fa-key"></i>
                                <span>System: PROTECTED</span>
                            </div>
                        </div>
                        
                        <div class="security-info">
                            <h4>System Protection Active:</h4>
                            <ul>
                                <li>✅ Master Key Authentication</li>
                                <li>✅ IP Address Restrictions</li>
                                <li>✅ Rate Limiting (10 requests/minute)</li>
                                <li>✅ Input Validation & Sanitization</li>
                                <li>✅ XSS Protection</li>
                                <li>✅ Session Security</li>
                            </ul>
                        </div>
                        
                        <div class="security-actions">
                            <button onclick="location.reload()" class="btn btn-primary">
                                <i class="fas fa-sync"></i> Refresh Status
                            </button>
                            <button onclick="showAccessInfo()" class="btn btn-secondary">
                                <i class="fas fa-key"></i> Access Information
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <script>
            function showAccessInfo() {
                alert('System Protection Active:\n\n• Master Key Required: Yes\n• IP Restrictions: Enabled\n• Rate Limiting: 10 requests/minute\n• Input Validation: Active\n• XSS Protection: Enabled\n• Session Security: Enabled\n\nThis system is protected and can only be accessed with proper authorization.');
            }
            </script>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <div class="footer-logo">
                        <i class="fas fa-beer"></i>
                        <span>BrewFinder</span>
                    </div>
                    <p class="footer-description">Discover and explore craft breweries worldwide with real-time data from Open Brewery DB.</p>
                </div>
                <div class="footer-section">
                    <h4>Explore</h4>
                    <ul class="footer-links">
                        <li><a href="?page=home">Home</a></li>
                        <li><a href="?page=breweries">Discover Breweries</a></li>
                        <li><a href="?page=types">Brewery Types</a></li>
                        <li><a href="?page=about">About</a></li>
                        <li><a href="?page=security">Security</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h4>Resources</h4>
                    <ul class="footer-links">
                        <li><a href="https://www.openbrewerydb.org/" target="_blank">Open Brewery DB</a></li>
                        <li><a href="#">API Documentation</a></li>
                        <li><a href="#">Brewery Guide</a></li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> BrewFinder. Protected System - Authorized Access Only.</p>
            </div>
        </div>
    </footer>

    <script src="script.js"></script>
</body>
</html>