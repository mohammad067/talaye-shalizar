<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Models\BlogPost;
use App\Models\User;
use App\Support\BlogAuthors;
use Database\Seeders\BlogPostSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BlogPostTest extends TestCase
{
    use RefreshDatabase;

    private function article(array $attributes = []): BlogPost
    {
        return BlogPost::create(array_merge([
            'title' => 'پخت برنج',
            'excerpt' => 'خلاصه مقاله',
            'author' => 'تحریریه',
            'body' => '<p>متن مقاله</p>',
        ], $attributes));
    }

    public function test_only_published_articles_are_public_and_scheduled_posts_become_visible_on_time(): void
    {
        $this->freezeTime();
        $draft = $this->article(['published_at' => now()->subDay()]);
        $later = $this->article(['is_published' => true, 'published_at' => now()->addHour()]);
        $current = $this->article(['is_published' => true]);
        $this->assertSame('پخت-برنج', $draft->slug);
        $this->assertNotSame($draft->slug, $later->slug);
        $this->getJson('/api/v1/blog')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', $current->slug)->assertJsonMissingPath('data.0.bodyHtml');
        foreach ([$draft, $later] as $post) {
            $this->getJson('/api/v1/blog/'.rawurlencode($post->slug))->assertNotFound();
        }
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/blog')->assertOk()->assertJsonPath('data.0.slug', $later->slug);
        $this->getJson('/api/v1/blog/'.rawurlencode($later->slug))->assertOk();
        $this->getJson('/api/v1/blog?page=0')->assertUnprocessable();
    }

    public function test_rich_text_retains_formatting_but_cannot_inject_scripts_or_event_handlers(): void
    {
        $post = $this->article([
            'is_published' => true,
            'body' => '<h2>عنوان</h2><p onclick="evil()">متن</p><script>evil()</script><a href="javascript:evil()">bad</a><a href="/products">خرید</a>',
        ]);
        $html = $this->getJson('/api/v1/blog/'.rawurlencode($post->slug))->assertOk()->json('data.bodyHtml');
        $this->assertStringContainsString('<h2>عنوان</h2>', $html);
        $this->assertStringContainsString('href="/products"', $html);
        $this->assertDoesNotMatchRegularExpression('/script|onclick|evil/i', $html);
    }

    public function test_admin_can_create_a_draft_with_cover_then_publish_edit_and_unpublish(): void
    {
        Storage::fake('public');
        $this->get('/admin/blog-posts/create')->assertRedirect();
        $this->actingAs(User::factory()->admin()->create());
        filament()->setCurrentPanel(filament()->getPanel('admin'));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII=', true);

        Livewire::test(CreateBlogPost::class)
            ->fillForm([
                'title' => 'روش پخت',
                'excerpt' => 'خلاصه',
                'body' => '<p>مرحلهٔ اول</p>',
                'cover_path' => UploadedFile::fake()->createWithContent('rice.png', $png),
            ])->call('create')->assertHasNoFormErrors();

        $post = BlogPost::sole();
        $this->assertFalse($post->is_published);
        Storage::disk('public')->assertExists($post->cover_path);
        $url = '/api/v1/blog/'.rawurlencode($post->slug);
        $this->getJson($url)->assertNotFound();
        Livewire::test(EditBlogPost::class, ['record' => $post->getKey()])
            ->fillForm(['title' => 'روش پخت برنج', 'is_published' => true])
            ->call('save')->assertHasNoFormErrors();
        $this->getJson($url)->assertOk()->assertJsonPath('data.title', 'روش پخت برنج')
            ->assertJsonPath('data.coverUrl', Storage::disk('public')->url($post->cover_path));
        $this->get('/admin/blog-posts')->assertOk()->assertSee('روش پخت برنج');
        Livewire::test(EditBlogPost::class, ['record' => $post->getKey()])
            ->fillForm(['is_published' => false])->call('save')->assertHasNoFormErrors();
        $this->getJson($url)->assertNotFound();
    }

    public function test_author_profile_only_lists_its_own_published_articles(): void
    {
        $this->seed(BlogPostSeeder::class);
        $other = $this->article(['is_published' => true]);
        $this->article(['author' => BlogAuthors::DEFAULT_NAME]);
        $path = '/api/v1/blog';
        $this->getJson($path.'?author=mohammad-mehdi-rezaei')->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonPath('author.name', BlogAuthors::DEFAULT_NAME);
        $this->getJson($path.'/first-and-second-harvest')->assertOk()
            ->assertJsonPath('data.authorProfile.slug', 'mohammad-mehdi-rezaei');
        $this->getJson($path.'/'.rawurlencode($other->slug))->assertOk()->assertJsonPath('data.authorProfile', null);
        $this->getJson($path.'?author=missing')->assertNotFound();
    }

    public function test_reimport_keeps_local_edits(): void
    {
        $this->seed(BlogPostSeeder::class);
        $post = BlogPost::firstOrFail();
        $post->update(['title' => 'عنوان ویرایش شده']);
        $this->seed(BlogPostSeeder::class);
        $this->assertSame('عنوان ویرایش شده', $post->fresh()->title);
        $this->assertDatabaseCount('blog_posts', 3);
    }
}
