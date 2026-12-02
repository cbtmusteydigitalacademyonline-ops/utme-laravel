<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Blog posts are Markdown files in resources/posts. The file name is the address:
 *   resources/posts/my-article.md  ->  /blog/my-article
 * Each file starts with a short header:
 *   ---
 *   title: ...
 *   description: ...
 *   date: 2026-11-29
 *   updated: 2026-12-02     (optional)
 *   ---
 */
class Posts
{
    /** Splits "---\nheader\n---\nbody" into [meta array, body string]. */
    public static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        if (!preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $m)) return [[], $raw];

        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            if (preg_match('/^([a-z_]+):\s*(.*)$/i', trim($line), $kv)) $meta[strtolower($kv[1])] = trim($kv[2], " \t\"'");
        }
        return [$meta, $m[2]];
    }

    private static function build(string $file, bool $withHtml): ?array
    {
        [$meta, $body] = self::split((string) file_get_contents($file));
        if (empty($meta['title']) || empty($meta['date'])) return null;   // unfinished draft: skip

        $words = str_word_count(strip_tags($body));

        return [
            'slug' => basename($file, '.md'),
            'title' => $meta['title'],
            'description' => $meta['description'] ?? '',
            'date' => $meta['date'],
            'updated' => $meta['updated'] ?? $meta['date'],
            'minutes' => max(1, (int) ceil($words / 200)),
            'html' => $withHtml ? Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) : '',
        ];
    }

    public static function dir(): string
    {
        return resource_path('posts');
    }

    /** All published posts, newest first (without the article text, to stay fast). */
    public static function all(): array
    {
        $posts = [];
        foreach (glob(self::dir() . '/*.md') ?: [] as $file) {
            if ($p = self::build($file, false)) $posts[] = $p;
        }
        usort($posts, fn ($a, $b) => strcmp($b['date'], $a['date']));
        return $posts;
    }

    public static function find(string $slug): ?array
    {
        if (!preg_match('/\A[a-z0-9\-]+\z/', $slug)) return null;   // no path tricks
        $file = self::dir() . '/' . $slug . '.md';
        return is_file($file) ? self::build($file, true) : null;
    }
}
