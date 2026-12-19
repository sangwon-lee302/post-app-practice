<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Reply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplyTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $other;

    private Category $category;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['name' => 'ポスト主']);
        $this->other = User::factory()->create(['name' => 'ほかの人']);
        $this->category = Category::create(['name' => 'お知らせ']);
        $this->post = $this->createPost($this->author, 'ポストのタイトル', 'ポストの本文');
    }

    private function createPost(User $user, string $title, string $content): Post
    {
        return Post::create([
            'user_id' => $user->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'content' => $content,
        ]);
    }

    private function createReply(User $user, string $content, ?Post $post = null): Reply
    {
        return Reply::factory()
            ->for($post ?? $this->post)
            ->for($user)
            ->create(['content' => $content]);
    }

    // ---- 消したときの扱い ----

    public function test_deleting_post_deletes_its_replies(): void
    {
        $reply = $this->createReply($this->other, 'リプライ');

        $this->actingAs($this->author)
            ->delete(route('posts.destroy', $this->post))
            ->assertRedirect(route('posts.index'));

        $this->assertModelMissing($reply);
    }

    public function test_deleting_user_deletes_their_replies(): void
    {
        $otherPost = $this->createPost($this->author, '別のポスト', '別のポストの本文');
        $reply = $this->createReply($this->other, 'リプライ', $otherPost);
        $kept = $this->createReply($this->author, '残るリプライ');

        $this->other->delete();

        $this->assertModelMissing($reply);
        $this->assertModelExists($kept);
    }
}
