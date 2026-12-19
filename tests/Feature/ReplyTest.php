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

    // ---- 詳細ページの表示 ----

    public function test_show_page_displays_post_title_and_content(): void
    {
        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertOk()
            ->assertSee('ポストのタイトル')
            ->assertSee('ポストの本文');
    }

    public function test_show_page_lists_replies_in_oldest_first_order(): void
    {
        $first = $this->createReply($this->other, '1番目のリプライ');
        $first->forceFill(['created_at' => now()->subMinutes(10)])->save();
        $second = $this->createReply($this->author, '2番目のリプライ');
        $second->forceFill(['created_at' => now()->subMinutes(5)])->save();
        $this->createReply($this->other, '3番目のリプライ');

        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertOk()
            ->assertSeeInOrder(['1番目のリプライ', '2番目のリプライ', '3番目のリプライ']);
    }

    public function test_show_page_does_not_list_replies_of_other_posts(): void
    {
        $otherPost = $this->createPost($this->other, '別のポスト', '別のポストの本文');
        $this->createReply($this->author, 'このポストへのリプライ');
        $this->createReply($this->author, '別のポストへのリプライ', $otherPost);

        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertSee('このポストへのリプライ')
            ->assertDontSee('別のポストへのリプライ');
    }

    public function test_show_page_displays_message_when_there_are_no_replies(): void
    {
        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertSee('まだリプライがありません。');
    }

    public function test_index_page_links_each_post_title_to_its_show_page(): void
    {
        $otherPost = $this->createPost($this->other, '別のポスト', '別のポストの本文');

        // 自分のポストには編集リンク（/posts/{id}/edit）もあるので、閉じ引用符まで含めて詳細ページの URL だけを確かめる
        $this->actingAs($this->author)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSee('href="'.route('posts.show', $this->post).'"', false)
            ->assertSee('href="'.route('posts.show', $otherPost).'"', false);
    }

    public function test_guest_is_redirected_to_login_from_show_page(): void
    {
        $this->get(route('posts.show', $this->post))
            ->assertRedirect(route('login'));
    }

    public function test_show_page_returns_404_for_missing_post(): void
    {
        $this->actingAs($this->other)
            ->get('/posts/999999')
            ->assertNotFound();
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
