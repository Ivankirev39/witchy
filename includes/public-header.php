<?php
require_once __DIR__ . "/../config/bootstrap.php";

$pageTitle = $pageTitle ?? "Witchy";
$currentPage = basename($_SERVER["PHP_SELF"]);
$isLoggedIn = isset($_SESSION["user_id"]) && !($isLandingPreview ?? false);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8") ?></title>
    <!-- Apply the saved theme before the page is displayed -->
    <script>
    (function () {
        let savedTheme = null;

        try {
            savedTheme = localStorage.getItem("theme")
                ?? localStorage.getItem("witchy-theme");

            // Transfer the old public theme preference.
            if (
                savedTheme !== null &&
                localStorage.getItem("theme") === null
            ) {
                localStorage.setItem("theme", savedTheme);
            }

        } catch (error) {
            // Continue if browser storage is unavailable.
        }

        const prefersDark = window.matchMedia(
            "(prefers-color-scheme: dark)"
        ).matches;

        const isDark = savedTheme === "dark" ||
            (savedTheme === null && prefersDark);

        document.documentElement.classList.toggle(
            "dark-mode",
            isDark
        );
    })();
    </script>

    <!-- MAIN STYLES -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">

    <!-- PUBLIC HEADER STYLES -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/header.css">

    <!-- PAGE-SPECIFIC STYLES -->
    <?php if (!empty($pageCss)): ?>
        <link
            rel="stylesheet"
            href="<?= BASE_URL ?>assets/css/<?= htmlspecialchars($pageCss, ENT_QUOTES, "UTF-8") ?>">
    <?php endif; ?>

    <!-- MOBILE NAVIGATION -->
    <script src="<?= BASE_URL ?>assets/js/mobile-nav.js" defer></script>

</head>

<body>
    <script>
     document.body.classList.toggle(
        "dark-mode",
        document.documentElement.classList.contains("dark-mode"));
    </script>

    <header class="site-header">

        <!-- LOGO -->
        <a
            href="<?= BASE_URL ?>index.php"
            class="site-logo"
            aria-label="Witchy home">
            <img
                src="<?= BASE_URL ?>images/horizontal_black.svg"
                alt="Witchy"
                class="logo-light">

            <img
                src="<?= BASE_URL ?>images/horizontal_white.svg"
                alt=""
                class="logo-dark"
                aria-hidden="true">
        </a>

        <nav class="site-nav" id="site-navigation" aria-label="Main navigation">
            <a href="<?= BASE_URL ?>index.php"
                class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a>

            <a href="<?= BASE_URL ?>public-explore.php"
                class="<?= $currentPage === 'public-explore.php' ? 'active' : '' ?>">Explore</a>

            <a href="<?= BASE_URL ?>community.php"
                class="<?= $currentPage === 'community.php' ? 'active' : '' ?>">Community</a>

            <?php if (!$isLoggedIn && $currentPage !== "login.php"): ?>
                <a href="<?= BASE_URL ?>login.php" class="mobile-login-link">
                    Log in
                </a>
            <?php endif; ?>

            <?php if ($currentPage !== "register.php"): ?>
            <a href="<?= BASE_URL ?>register.php" class="mobile-join-link">
                Join Witchy
            </a>
            <?php endif; ?>

        </nav>

        <!-- HEADER ACTIONS -->
        <div class="site-header-actions">

            <!-- DARK MODE -->
            <button
                type="button"
                class="theme-toggle site-theme-toggle"
                id="theme-toggle"
                aria-label="Switch to dark mode"
                title="Switch theme">
                ☾
            </button>

            <!-- LOG IN -->
            <?php if (!$isLoggedIn && $currentPage !== "login.php"): ?>
                <a
                    href="<?= BASE_URL ?>login.php"
                    class="button button-secondary">
                    Log in
                </a>
            <?php endif; ?>

            <!-- REGISTER -->
            <?php if (!$isLoggedIn && $currentPage !== "register.php"): ?>
                <a
                    href="<?= BASE_URL ?>register.php"
                    class="button button-primary">
                    Join Witchy
                </a>
            <?php endif; ?>

        </div>

        <!-- MOBILE MENU BUTTON -->
        <button
            type="button"
            class="mobile-menu-toggle"
            id="mobile-menu-toggle"
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="site-navigation">
            <span></span>
            <span></span>
            <span></span>
        </button>

    </header>
