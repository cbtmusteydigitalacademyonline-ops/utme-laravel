<?php

namespace App\Http\Controllers;

use App\Services\Posts;
use App\Services\SitePage;
use Illuminate\Http\Response;

class BlogController extends Controller
{
    private function page(string $html, string $type = 'text/html; charset=utf-8'): Response
    {
        return response($html, 200)->header('Content-Type', $type)->header('Cache-Control', 'public, max-age=300');
    }

    public function index(): Response
    {
        return $this->page(SitePage::indexPage(Posts::all()));
    }

    public function show(string $slug): Response
    {
        $post = Posts::find($slug);
        abort_unless($post, 404);

        $related = array_slice(array_values(array_filter(Posts::all(), fn ($p) => $p['slug'] !== $slug)), 0, 3);

        return $this->page(SitePage::postPage($post, $related));
    }

    public function sitemap(): Response
    {
        return $this->page(SitePage::sitemap(Posts::all()), 'application/xml; charset=utf-8');
    }
}
