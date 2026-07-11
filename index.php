<!DOCTYPE html>
<html>

<head>
    <title>Waste Management System</title>
    <link rel="stylesheet" href="css/theme.css?v=<?php echo urlencode((string)filemtime(__DIR__ . '/css/theme.css')); ?>">
</head>

<body>
    <main class="page home-page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav home-sidebar">
                <div class="nav-links">
                    <a class="btn" href="login.php">Login</a>
                    <a class="btn" href="register.php">Create Account</a>
                </div>
            </aside>

            <section class="card content-panel home-landing">
                <div class="home-hero">
                    <p class="home-kicker">Smart Community Operations</p>
                    <h1>Cleaner Streets, Faster Response</h1>
                    <p class="home-lead">Submit waste reports with image, division, road, and landmark details, then follow status updates through officer review, collector collection, and final closure.</p>

                    <div class="home-hero-actions">
                        <a class="btn" href="register.php">Get Started</a>
                        <a class="btn btn-secondary" href="login.php">I Already Have an Account</a>
                    </div>
                </div>

                <div class="home-impact">
                    <div class="impact-chip">
                        <span class="label">Report Tracking</span>
                        <span class="value">View report status from submission to closure</span>
                    </div>
                    <div class="impact-chip">
                        <span class="label">Coordinated Roles</span>
                        <span class="value">Community members, officers, collectors, admin</span>
                    </div>
                    <div class="impact-chip">
                        <span class="label">Notifications & Rewards</span>
                        <span class="value">Role-based alerts and points for valid reports</span>
                    </div>
                </div>

                <h2>Waste Management Guide</h2>
                <div class="metrics home-journey">
                    <div class="metric journey-card">
                        <img class="journey-thumb" src="images/h1.png" alt="Waste separation at source">
                        <span class="label">1. Separate Waste at Source</span>
                        <span class="value">Sort organic, recyclable, and hazardous items</span>
                        <p class="small-muted">Use separate bins at home or work to reduce contamination and improve recovery of reusable materials.</p>
                    </div>
                    <div class="metric journey-card">
                        <img class="journey-thumb" src="images/h2.png" alt="Planned community collection">
                        <span class="label">2. Use Safe Collection Points</span>
                        <span class="value">Dispose at approved pickup areas on schedule</span>
                        <p class="small-muted">Take waste to designated pickup points and avoid open dumping to keep roads, drainage, and public spaces clean.</p>
                    </div>
                    <div class="metric journey-card">
                        <img class="journey-thumb" src="images/h3.png" alt="Clean environment outcomes">
                        <span class="label">3. Support Reduction and Reuse</span>
                        <span class="value">Cut single-use waste and promote recycling</span>
                        <p class="small-muted">Choose reusable items, compost biodegradable waste where possible, and support local cleanup and recycling programs.</p>
                    </div>
                </div>
            </section>
        </div>
    </main>
</body>

</html>