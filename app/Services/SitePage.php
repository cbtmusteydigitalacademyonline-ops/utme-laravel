<?php

namespace App\Services;

/** Builds the public HTML pages (blog index, articles, sitemap). Plain PHP, no JavaScript, very light. */
class SitePage
{
    public static function h(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function site(): string
    {
        return config('content.site_url');
    }

    private static function nice(string $date): string
    {
        return date('j F Y', strtotime($date));
    }

    private static function css(): string
    {
        return <<<'CSS'
:root{--bg:#0b1a12;--card:#12261b;--fg:#eaf5ee;--mut:#9bb8a8;--acc:#3ecf8e;--bd:#245a3f}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:17px/1.7 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
a{color:var(--acc)}header,footer,main{max-width:760px;margin:0 auto;padding:16px}
header{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
header a.brand{color:var(--fg);font-weight:700;text-decoration:none}nav a{margin-left:14px;text-decoration:none}
.btn{display:inline-block;background:var(--acc);color:#06210f;font-weight:700;padding:10px 18px;border-radius:10px;text-decoration:none}
h1{font-size:2rem;line-height:1.25;margin:.4em 0}h2{margin-top:1.8em;font-size:1.35rem}
.meta{color:var(--mut);font-size:.9rem}.card{background:var(--card);border:1px solid var(--bd);border-radius:14px;padding:16px 20px;margin:14px 0}
.card h2,.card h3{margin:.1em 0}.card a.t{color:var(--fg);text-decoration:none}.cta{text-align:center;padding:22px}
article li{margin:.35em 0}footer{color:var(--mut);font-size:.9rem;border-top:1px solid var(--bd);margin-top:32px}
CSS;
    }

    /** $o: title, description, canonical, type, jsonld (optional array) */
    public static function wrap(array $o, string $body): string
    {
        $site = self::site();
        $name = config('content.site_name');
        $title = self::h($o['title']);
        $desc = self::h($o['description']);
        $url = self::h($o['canonical']);
        $type = self::h($o['type'] ?? 'website');
        $ld = isset($o['jsonld'])
            ? '<script type="application/ld+json">' . json_encode($o['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>'
            : '';
        $css = self::css();
        $year = date('Y');

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title}</title>
<meta name="description" content="{$desc}">
<link rel="canonical" href="{$url}">
<meta property="og:type" content="{$type}">
<meta property="og:site_name" content="{$name}">
<meta property="og:title" content="{$title}">
<meta property="og:description" content="{$desc}">
<meta property="og:url" content="{$url}">
<meta property="og:image" content="{$site}/og-image.png">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#1f9d6a">
<link rel="icon" href="/icons/icon-192.png">
{$ld}
<style>{$css}</style>
</head>
<body>
<header>
  <a class="brand" href="/">{$name}</a>
  <nav><a href="/blog">Blog</a><a class="btn" href="/">Practise now</a></nav>
</header>
<main>
{$body}
</main>
<footer>
  <p><a href="/">Home</a> · <a href="/blog">Blog</a> · <a href="/privacy">Privacy</a> · <a href="/terms">Terms</a></p>
  <p>{$name} is an independent practice tool. It is not affiliated with or endorsed by JAMB. Always confirm registration rules and requirements on jamb.gov.ng. &copy; {$year}</p>
</footer>
</body>
</html>
HTML;
    }

    public static function cta(): string
    {
        return '<div class="card cta"><h2>Practise what you just read</h2>'
            . '<p>Timed CBT-style exams, answers with explanations and a progress chart. Free to start.</p>'
            . '<a class="btn" href="/">Start practising</a></div>';
    }

    public static function indexPage(array $posts): string
    {
        $cards = '';
        foreach ($posts as $p) {
            $cards .= '<div class="card"><h2><a class="t" href="/blog/' . self::h($p['slug']) . '">' . self::h($p['title']) . '</a></h2>'
                . '<p class="meta">' . self::h(self::nice($p['date'])) . ' · ' . (int) $p['minutes'] . ' min read</p>'
                . '<p>' . self::h($p['description']) . '</p></div>';
        }
        if ($cards === '') $cards = '<p>No articles yet. Please check back soon.</p>';

        $body = '<h1>UTME tips, guides and study advice</h1>'
            . '<p>Practical help for UTME computer-based test preparation: study plans, exam-day advice, subject combinations and how scoring works.</p>'
            . $cards . self::cta();

        return self::wrap([
            'title' => 'UTME Tips, Study Guides and Exam Advice | ' . config('content.site_name'),
            'description' => 'Practical UTME preparation help: study plans, exam-day checklist, choosing a subject combination, how the score out of 400 works and CBT time management.',
            'canonical' => self::site() . '/blog',
        ], $body);
    }

    public static function postPage(array $post, array $related): string
    {
        $url = self::site() . '/blog/' . $post['slug'];

        $more = '';
        foreach ($related as $r) {
            $more .= '<li><a href="/blog/' . self::h($r['slug']) . '">' . self::h($r['title']) . '</a></li>';
        }
        if ($more !== '') $more = '<h2>More guides</h2><ul>' . $more . '</ul>';

        $body = '<p class="meta"><a href="/blog">&larr; All articles</a></p>'
            . '<article><h1>' . self::h($post['title']) . '</h1>'
            . '<p class="meta">Published ' . self::h(self::nice($post['date']))
            . ($post['updated'] !== $post['date'] ? ' · Updated ' . self::h(self::nice($post['updated'])) : '')
            . ' · ' . (int) $post['minutes'] . ' min read</p>'
            . $post['html'] . '</article>' . self::cta() . $more;

        return self::wrap([
            'title' => $post['title'] . ' | ' . config('content.site_name'),
            'description' => $post['description'],
            'canonical' => $url,
            'type' => 'article',
            'jsonld' => [
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => $post['title'],
                'description' => $post['description'],
                'datePublished' => $post['date'],
                'dateModified' => $post['updated'],
                'mainEntityOfPage' => $url,
                'image' => self::site() . '/og-image.png',
                'author' => ['@type' => 'Organization', 'name' => config('content.publisher')],
                'publisher' => ['@type' => 'Organization', 'name' => config('content.publisher')],
            ],
        ], $body);
    }

    public static function sitemap(array $posts): string
    {
        $site = self::site();
        $urls = "<url><loc>{$site}/</loc></url><url><loc>{$site}/blog</loc></url>";
        foreach ($posts as $p) {
            $urls .= '<url><loc>' . self::h($site . '/blog/' . $p['slug']) . '</loc><lastmod>' . self::h($p['updated']) . '</lastmod></url>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $urls . '</urlset>';
    }
}
