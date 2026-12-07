<?php

function witchyRenderPostDescription(string $description): string
{
    $tags = [
        "b" => "strong",
        "i" => "em",
        "u" => "u",
        "s" => "s"
    ];

    $tokens = preg_split(
        '/(\[\/?(?:b|i|u|s)\])/i',
        $description,
        -1,
        PREG_SPLIT_DELIM_CAPTURE
    );

    if ($tokens === false) {
        return nl2br(
            htmlspecialchars($description, ENT_QUOTES, "UTF-8")
        );
    }

    $html = "";
    $stack = [];

    foreach ($tokens as $token) {
        if (preg_match('/^\[(b|i|u|s)\]$/i', $token, $match)) {
            $format = strtolower($match[1]);
            $tag = $tags[$format];

            $html .= "<{$tag}>";
            $stack[] = $format;

            continue;
        }

        if (preg_match('/^\[\/(b|i|u|s)\]$/i', $token, $match)) {
            $format = strtolower($match[1]);
            $position = array_search($format, $stack, true);

            if ($position === false) {
                continue;
            }

            $reopen = [];

            while (count($stack) - 1 > $position) {
                $nestedFormat = array_pop($stack);
                $html .= "</{$tags[$nestedFormat]}>";
                $reopen[] = $nestedFormat;
            }

            array_pop($stack);
            $html .= "</{$tags[$format]}>";

            foreach (array_reverse($reopen) as $nestedFormat) {
                $html .= "<{$tags[$nestedFormat]}>";
                $stack[] = $nestedFormat;
            }

            continue;
        }

        $html .= htmlspecialchars(
            $token,
            ENT_QUOTES,
            "UTF-8"
        );
    }

    while ($stack !== []) {
        $format = array_pop($stack);
        $html .= "</{$tags[$format]}>";
    }

    return nl2br($html);
}

function witchyPostDescriptionPreview(
    string $description,
    int $limit = 140
): string {
    $plainText = preg_replace(
        '/\[\/?(?:b|i|u|s)\]/i',
        '',
        $description
    );

    $plainText = trim($plainText ?? "");

    if (function_exists("mb_strimwidth")) {
        return mb_strimwidth(
            $plainText,
            0,
            $limit,
            "...",
            "UTF-8"
        );
    }

    return strlen($plainText) > $limit
        ? substr($plainText, 0, $limit - 3) . "..."
        : $plainText;
}
