<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/models/Post.php";
require_once __DIR__ . "/includes/text_formatting.php";


$pageTitle = "Saved | Witchy";
$pageCss = "saved.css";

$user_id = (int) $_SESSION["user_id"];

$sort = $_GET["sort"] ?? "newest_saved";
$topic = trim($_GET["topic"] ?? "");

$postModel = new Post($conn);
$savedPosts = $postModel->getSavedPosts($user_id, $topic, $sort);
$sortUrl = "saved.php?topic=" . urlencode($topic) . "&sort=";

require_once __DIR__ . "/includes/user_header.php";
?>

<section class="saved-page">
    <header class="saved-header">
        <h1>Saved</h1>
        <p>
            <?php
            $savedCount = count($savedPosts);
            echo $savedCount === 1 ? "1 saved post." : $savedCount . " saved posts.";
            ?>
        </p>
    </header>

    <nav class="saved-topics" aria-label="Saved post topics">
        <a href="saved.php?sort=<?= urlencode($sort) ?>" class="<?= $topic === "" ? "active" : "" ?>">
            All
        </a>
        <a href="saved.php?topic=Spells&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Spells" ? "active" : "" ?>">
            Spells
        </a>
        <a href="saved.php?topic=Altars&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Altars" ? "active" : "" ?>">
            Altars
        </a>
        <a href="saved.php?topic=Tarot&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Tarot" ? "active" : "" ?>">
            Tarot
        </a>
        <a href="saved.php?topic=Herbs&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Herbs" ? "active" : "" ?>">
            Herbs
        </a>
        <a href="saved.php?topic=Crystals&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Crystals" ? "active" : "" ?>">
            Crystals
        </a>
        <a href="saved.php?topic=Books&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Books" ? "active" : "" ?>">
            Books
        </a>
        <a href="saved.php?topic=Artwork&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Artwork" ? "active" : "" ?>">
            Artwork
        </a>
        <a href="saved.php?topic=Occult%20Studies&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Occult Studies" ? "active" : "" ?>">
            Occult Studies
        </a>
        <a href="saved.php?topic=Others&sort=<?= urlencode($sort) ?>" class="<?= $topic === "Others" ? "active" : "" ?>">
            Others
        </a>
    </nav>

    <div class="saved-sort">
        <label for="saved-sort">Sort by:</label>
        <select id="saved-sort" onchange="window.location.href=this.value">
            <option value="<?= $sortUrl ?>newest_saved" <?= $sort === "newest_saved" ? "selected" : "" ?>>
                Recently saved
            </option>
            <option value="<?= $sortUrl ?>oldest_saved" <?= $sort === "oldest_saved" ? "selected" : "" ?>>
                Oldest saved
            </option>
            <option value="<?= $sortUrl ?>newest_post" <?= $sort === "newest_post" ? "selected" : "" ?>>
                Newest post
            </option>
            <option value="<?= $sortUrl ?>oldest_post" <?= $sort === "oldest_post" ? "selected" : "" ?>>
                Oldest post
            </option>
            <option value="<?= $sortUrl ?>title_asc" <?= $sort === "title_asc" ? "selected" : "" ?>>
                Title A–Z
            </option>
        </select>
    </div>

    <section class="saved-content">
        <?php if (empty($savedPosts)): ?>
            <div class="saved-empty">
                <h2>No saved posts yet</h2>
                <p>Posts you save will appear here.</p>
                <a href="explore.php" class="saved-empty-button">
                    Explore posts
                </a>
            </div>
        <?php else: ?>
            <div class="saved-grid">
                <?php foreach ($savedPosts as $post): ?>
                    <article
                        class="saved-card"
                        role="link"
                        tabindex="0"
                        onclick="window.location.href='post.php?id=<?= (int) $post["post_id"] ?>'"
                        onkeydown="if (event.key === 'Enter' || event.key === ' ') { window.location.href='post.php?id=<?= (int) $post["post_id"] ?>'; }">
                        <form action="actions/save_post.php" method="POST" class="saved-card-unsave-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") ?>">
                            <input
                                type="hidden"
                                name="post_id"
                                value="<?= (int) $post["post_id"] ?>">
                            <input
                                type="hidden"
                                name="redirect"
                                value="saved.php">
                            <button
                                type="submit"
                                class="saved-card-unsave"
                                aria-label="Remove from saved"
                                title="Remove from saved"
                                onclick="event.stopPropagation();">
                                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
                                    <path d="M6 3.75A1.75 1.75 0 0 1 7.75 2h8.5A1.75 1.75 0 0 1 18 3.75v17l-6-3.75-6 3.75v-17Z" />
                                </svg>
                            </button>
                        </form>
                        <div class="saved-card-image">
                            <?php if (!empty($post["media_file"])): ?>
                                <?php $mediaPath = "uploads/posts/" . rawurlencode(basename($post["media_file"])); ?>

                                <?php if ($post["media_type"] === "video"): ?>
                                    <video
                                        class="saved-card-media"
                                        muted
                                        playsinline
                                        preload="metadata"
                                        onclick="event.stopPropagation();">
                                        <source src="<?= $mediaPath ?>">
                                    </video>
                                <?php else: ?>
                                    <img
                                        class="saved-card-media"
                                        src="<?= $mediaPath ?>"
                                        alt="<?= htmlspecialchars($post["title"], ENT_QUOTES, "UTF-8") ?>"
                                        loading="lazy">
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="saved-card-placeholder">
                                    <span>✦</span>
                                    No media
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="saved-card-body">
                            <p class="saved-card-author">
                                @<?= htmlspecialchars($post["username"], ENT_QUOTES, "UTF-8") ?>
                            </p>
                            <h2 class="saved-card-title">
                                <?= htmlspecialchars($post["title"], ENT_QUOTES, "UTF-8") ?>
                            </h2>

                            <?php if (!empty($post["description"])): ?>
                                <p class="saved-card-description">
                                    <?= htmlspecialchars(
                                        witchyPostDescriptionPreview($post["description"], 140),
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($post["topic"])): ?>
                                <p class="saved-card-topic">
                                    <a
                                        href="explore.php?topic=<?= urlencode($post["topic"]) ?>"
                                        onclick="event.stopPropagation();">
                                        <?= htmlspecialchars($post["topic"], ENT_QUOTES, "UTF-8") ?>
                                    </a>
                                </p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>

<?php
require_once __DIR__ . "/includes/user_footer.php";
?>