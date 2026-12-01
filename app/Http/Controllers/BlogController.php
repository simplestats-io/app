<?php

namespace App\Http\Controllers;

use App\Http\DataProviders\BlogIndexDataProvider;
use App\Services\BlogService;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    public function index(BlogIndexDataProvider $dataProvider): Response
    {
        return Inertia::render('Blog/Index', $dataProvider->toArray());
    }

    public function show(string $slug, BlogService $blogService): Response
    {
        $page = $blogService->postPage($slug);

        abort_if($page === null, 404);

        return Inertia::render('Blog/Show', $page);
    }
}
