<?php

namespace App\Http\Resources\Api\V1;

use App\Support\BlogAuthors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class BlogPostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'author' => $this->author,
            'authorProfile' => $this->whenHas('body', fn () => BlogAuthors::byName($this->author)),
            'updatedAt' => $this->whenHas('updated_at', fn () => $this->updated_at?->toIso8601String()),
            'category' => $this->category,
            'excerpt' => $this->excerpt,
            'coverUrl' => $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null,
            'publishedAt' => $this->published_at->toIso8601String(),
            'bodyHtml' => $this->whenHas('body', $this->cleanBody(...)),
        ];
    }

    private function cleanBody(string $body): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['http', 'https'])
            ->allowRelativeLinks();

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'] as $tag) {
            $config = $config->allowElement($tag);
        }

        return (new HtmlSanitizer($config))->sanitize($body);
    }
}
