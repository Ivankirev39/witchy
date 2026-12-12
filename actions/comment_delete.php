<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../models/DBConnector.php";
require_once __DIR__ . "/../models/Comment.php";
require_once __DIR__ . "/../includes/csrf.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . BASE_URL . "feed.php");
    exit;
}

if (!csrf_valid($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("Invalid security token. Please refresh the page and try again.");
}

$user_id = (int) $_SESSION["user_id"];
$comment_id = (int) ($_POST["comment_id"] ?? 0);
$post_id = (int) ($_POST["post_id"] ?? 0);

$isAjax =
    isset($_SERVER["HTTP_X_REQUESTED_WITH"]) &&
    strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) === "xmlhttprequest";

$connector = new \DataAccess\DB\DBConnector();
$pdo = $connector->connectToDB();

$commentModel = new Comment($pdo);

$deletedComment = $commentModel->deleteComment(
    $comment_id,
    $user_id
);

$deleted = $deletedComment !== null;

if ($deleted) {
    $filesToDelete = array_merge(
        [$deletedComment["media_file"]],
        $deletedComment["deleted_reply_files"] ?? []
    );

    foreach ($filesToDelete as $file) {
        if (empty($file)) {
            continue;
        }

        $commentFile = __DIR__ . "/../uploads/comments/"
            . basename($file);

        if (is_file($commentFile) && !unlink($commentFile)) {
            error_log("Could not remove comment image: " . $commentFile);
        }
    }
}

$commentCount = $commentModel->getCommentCountByPostId($post_id);

if ($isAjax) {
    header("Content-Type: application/json");

    echo json_encode([
        "success" => $deleted,
        "comment_count" => $commentCount
    ]);

    exit;
}

if (($_POST["return_to"] ?? "") === "post" && $post_id > 0) {
    header("Location: " . BASE_URL . "post.php?id=" . $post_id);
} else {
    header("Location: " . BASE_URL . "feed.php#post-" . $post_id);
}

exit;
