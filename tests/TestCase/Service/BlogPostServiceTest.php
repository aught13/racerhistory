<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BlogPostService;
use App\Test\TestCase\Support\TaggingServiceFactoryTestTrait;
use Cake\TestSuite\TestCase;
use DateTimeImmutable;

class BlogPostServiceTest extends TestCase
{
    use TaggingServiceFactoryTestTrait;

    protected array $fixtures = [
        'app.BlogPosts',
        'app.BlogTags',
        'app.BlogPostsBlogTags',
    ];

    private BlogPostService $service;

    /**
     * Sets up the test case.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->service = new BlogPostService($this->taggingServiceFactory());
    }

    /**
     * Tears down the test case.
     */
    public function tearDown(): void
    {
        unset($this->service);
        parent::tearDown();
    }

    /**
     * Tests create published sets slug and published at.
     */
    public function testCreatePublishedSetsSlugAndPublishedAt(): void
    {
        $data = [
            'title' => 'First Post', // duplicate slug base
            'body' => 'New body',
            'is_published' => true,
            'status' => 'published',
            'tags' => 'News',
        ];
        $post = $this->service->createPost($data);
        $this->assertNotFalse($post);
        $this->assertStringStartsWith('first-post', (string)$post->slug);
        $this->assertNotEquals('first-post', $post->slug, 'Slug should de-dupe existing slug');
        $this->assertNotEmpty($post->published_at);
        $this->assertTrue((bool)$post->is_published);
    }

    /**
     * Future-dated published posts remain hidden from public queries until their publish time.
     */
    public function testFuturePublishedPostsAreHiddenFromPublicQueries(): void
    {
        $post = $this->service->createPost([
            'title' => 'Scheduled Post',
            'slug' => 'scheduled-post',
            'body' => 'Scheduled body',
            'is_published' => true,
            'published_at' => (new DateTimeImmutable('+1 day'))->format('Y-m-d H:i:s'),
        ]);
        $this->assertNotFalse($post);
        $this->blogPostTaggingService()->replaceTags((int)$post->id, ['future-only']);

        $publishedSlugs = array_map(
            static fn($publishedPost): string => (string)$publishedPost->slug,
            $this->service->getPublishedPosts(),
        );
        $page = $this->service->getPublishedPostsPage(20);
        $pageSlugs = array_map(
            static fn($publishedPost): string => (string)$publishedPost->slug,
            $page['posts'],
        );
        $popularTagSlugs = array_map(
            static fn($tag): string => (string)$tag->get('slug'),
            $this->service->getPopularTags(),
        );

        $this->assertSame(['first-post'], $publishedSlugs);
        $this->assertSame(['first-post'], $pageSlugs);
        $this->assertSame(1, $page['total']);
        $this->assertNull($this->service->getPublishedBySlug('scheduled-post'));
        $this->assertSame([], $this->service->getPublishedByTag('future-only', null));
        $this->assertNotContains('future-only', $popularTagSlugs);
    }

    /**
     * Expired pins no longer outrank ordinary posts, while current pins retain rank ordering.
     */
    public function testExpiredPinsDoNotAffectPublicPostOrdering(): void
    {
        $now = new DateTimeImmutable();
        $posts = [
            [
                'title' => 'Future Pin',
                'slug' => 'future-pin',
                'body' => 'Future pin body',
                'is_published' => true,
                'published_at' => $now->modify('-10 days')->format('Y-m-d H:i:s'),
                'is_pinned' => true,
                'pinned_rank' => 10,
                'pinned_until' => $now->modify('+1 day')->format('Y-m-d H:i:s'),
            ],
            [
                'title' => 'Indefinite Pin',
                'slug' => 'indefinite-pin',
                'body' => 'Indefinite pin body',
                'is_published' => true,
                'published_at' => $now->modify('-20 days')->format('Y-m-d H:i:s'),
                'is_pinned' => true,
                'pinned_rank' => 5,
            ],
            [
                'title' => 'Regular Post',
                'slug' => 'regular-post',
                'body' => 'Regular post body',
                'is_published' => true,
                'published_at' => $now->modify('-2 days')->format('Y-m-d H:i:s'),
            ],
            [
                'title' => 'Expired Pin',
                'slug' => 'expired-pin',
                'body' => 'Expired pin body',
                'is_published' => true,
                'published_at' => $now->modify('-3 days')->format('Y-m-d H:i:s'),
                'is_pinned' => true,
                'pinned_rank' => 100,
                'pinned_until' => $now->modify('-1 day')->format('Y-m-d H:i:s'),
            ],
        ];
        foreach ($posts as $data) {
            $this->assertNotFalse($this->service->createPost($data));
        }

        $slugs = array_map(
            static fn($post): string => (string)$post->slug,
            $this->service->getPublishedPosts(),
        );
        $regularPosition = array_search('regular-post', $slugs, true);
        $expiredPosition = array_search('expired-pin', $slugs, true);

        $this->assertSame('future-pin', $slugs[0]);
        $this->assertSame('indefinite-pin', $slugs[1]);
        $this->assertIsInt($regularPosition);
        $this->assertIsInt($expiredPosition);
        $this->assertLessThan($expiredPosition, $regularPosition);
    }

    /**
     * Tests update post changes title.
     */
    public function testUpdatePostChangesTitle(): void
    {
        $updated = $this->service->updatePost(1, [
            'title' => 'Updated Title',
            'body' => 'Updated body',
        ]);
        $this->assertNotFalse($updated);
        $this->assertSame('Updated Title', $updated->title);
        $this->assertSame(
            ['news'],
            array_map(static fn($tag): string => (string)$tag->slug, $updated->blog_tags),
        );
    }

    /**
     * Explicitly submitting an empty tag selection clears existing tags.
     */
    public function testUpdatePostWithEmptyTagSelectionClearsTags(): void
    {
        $this->blogPostTaggingService()->replaceTags(1, ['news']);

        $updated = $this->service->updatePost(1, [
            'title' => 'Updated without tags',
            'body' => 'Updated body',
            'tags' => '',
        ]);

        $this->assertNotFalse($updated);
        $this->assertSame([], $updated->blog_tags);
    }

    /**
     * Published game posts are separated into previews, recaps, and stories.
     */
    public function testGetPublishedForGameSeparatesRecapsAndStories(): void
    {
        $tagging = $this->blogPostTaggingService();
        $tagging->replaceTags(1, ['game-1', 'recap']);

        $story = $this->service->createPost([
            'title' => 'Game Story',
            'slug' => 'game-story',
            'body' => 'Story body',
            'is_published' => true,
        ]);
        $this->assertNotFalse($story);
        $tagging->replaceTags((int)$story->id, ['game-1']);

        $preview = $this->service->createPost([
            'title' => 'Game Preview',
            'slug' => 'game-preview',
            'body' => 'Preview body',
            'is_published' => true,
        ]);
        $this->assertNotFalse($preview);
        $tagging->replaceTags((int)$preview->id, ['game-1', 'preview']);

        $posts = $this->service->getPublishedForGame(1);

        $this->assertSame(
            ['first-post'],
            array_map(static fn($post): string => (string)$post->slug, $posts['recaps']),
        );
        $this->assertSame(
            ['game-preview'],
            array_map(static fn($post): string => (string)$post->slug, $posts['previews']),
        );
        $this->assertSame(
            ['game-story'],
            array_map(static fn($post): string => (string)$post->slug, $posts['stories']),
        );
    }

    /**
     * Person biography posts are separated from all published stories.
     */
    public function testGetPublishedForPersonSeparatesBioPostsAndStories(): void
    {
        $this->blogPostTaggingService()->replaceTags(1, [
            'person-1',
            ['slug' => 'Bio', 'name' => 'Bio'],
        ]);

        for ($index = 1; $index <= 11; $index++) {
            $post = $this->service->createPost([
                'title' => 'Person Story ' . $index,
                'slug' => 'person-story-' . $index,
                'body' => 'Story body',
                'is_published' => true,
                'tags' => 'person-1',
            ]);
            $this->assertNotFalse($post);
        }

        $draft = $this->service->createPost([
            'title' => 'Unpublished Person Story',
            'slug' => 'unpublished-person-story',
            'body' => 'Draft body',
            'is_published' => false,
            'tags' => 'person-1',
        ]);
        $this->assertNotFalse($draft);

        $posts = $this->service->getPublishedForPerson(1);

        $this->assertCount(1, $posts['bioPosts']);
        $this->assertSame('first-post', (string)$posts['bioPosts'][0]->slug);
        $this->assertCount(11, $posts['stories']);
        $storySlugs = array_map(
            static fn($story): string => (string)$story->slug,
            $posts['stories'],
        );
        $expectedSlugs = array_map(
            static fn(int $index): string => 'person-story-' . $index,
            range(1, 11),
        );
        $this->assertEqualsCanonicalizing($expectedSlugs, $storySlugs);
        $this->assertNotContains('unpublished-person-story', $storySlugs);
    }
}
