<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BlogPostResource;
use App\Models\BlogPost;
use App\Support\BlogAuthors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlogPostController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'author' => ['sometimes', 'string', 'max:120'],
        ]);
        $author = null;
        if ($request->has('author')) {
            $author = BlogAuthors::bySlug($request->input('author'));
            abort_if(! $author, 404);
        }

        $posts = BlogPost::published()
            ->when($author, fn ($query, $profile) => $query->where('author', $profile['name']))
            ->select(['id', 'slug', 'title', 'author', 'category', 'excerpt', 'cover_path', 'published_at'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(9)->appends($request->only('author'));

        $collection = BlogPostResource::collection($posts);

        return $author ? $collection->additional(['author' => $author]) : $collection;
    }

    public function show(string $slug): BlogPostResource
    {
        return new BlogPostResource(BlogPost::published()->where('slug', $slug)->firstOrFail());
    }
}
