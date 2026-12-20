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

    private function sendReply(User $user, array $data)
    {
        return $this->actingAs($user)
            ->from(route('posts.show', $this->post))
            ->post(route('replies.store', $this->post), $data);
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

    // ---- リプライの送信 ----

    public function test_reply_is_saved_and_redirects_to_show_page(): void
    {
        $this->sendReply($this->other, ['content' => 'いいですね！'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.show', $this->post));

        $this->assertSame(1, Reply::count());
        $this->assertDatabaseHas('replies', [
            'post_id' => $this->post->id,
            'user_id' => $this->other->id,
            'content' => 'いいですね！',
        ]);

        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertSee('いいですね！');
    }

    public function test_empty_reply_is_rejected(): void
    {
        $this->sendReply($this->other, ['content' => ''])
            ->assertRedirect(route('posts.show', $this->post))
            ->assertSessionHasErrors(['content' => '本文を入力してください。']);

        $this->assertSame(0, Reply::count());
    }

    public function test_empty_reply_error_is_displayed_on_show_page(): void
    {
        $this->followingRedirects()
            ->sendReply($this->other, ['content' => ''])
            ->assertOk()
            ->assertSee('本文を入力してください。');

        $this->assertSame(0, Reply::count());
    }

    public function test_whitespace_only_reply_is_rejected(): void
    {
        foreach (['   ', "\r\n\r\n", '　　', " 　\n"] as $content) {
            $this->sendReply($this->other, ['content' => $content])
                ->assertSessionHasErrors(['content' => '本文を入力してください。']);
        }

        $this->assertSame(0, Reply::count());
    }

    public function test_non_string_reply_is_rejected(): void
    {
        $this->sendReply($this->other, ['content' => ['配列']])
            ->assertSessionHasErrors(['content' => '本文は文字列で入力してください。']);

        $this->assertSame(0, Reply::count());
    }

    public function test_reply_with_255_characters_can_be_saved(): void
    {
        $content = str_repeat('あ', 255);

        $this->sendReply($this->other, ['content' => $content])
            ->assertSessionHasNoErrors();

        $this->assertSame($content, Reply::sole()->content);
    }

    public function test_reply_with_256_characters_is_rejected(): void
    {
        $this->sendReply($this->other, ['content' => str_repeat('あ', 256)])
            ->assertSessionHasErrors(['content' => '本文は255字以内で入力してください。']);

        $this->assertSame(0, Reply::count());
    }

    public function test_reply_longer_than_post_limit_can_be_saved(): void
    {
        $content = str_repeat('あ', Post::CONTENT_MAX_LENGTH + 1);

        $this->sendReply($this->other, ['content' => $content])
            ->assertSessionHasNoErrors();

        $this->assertSame($content, Reply::sole()->content);
    }

    public function test_user_id_in_request_is_ignored(): void
    {
        $this->sendReply($this->other, ['content' => 'なりすまし', 'user_id' => $this->author->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->other->id, Reply::sole()->user_id);
    }

    public function test_guest_cannot_send_reply(): void
    {
        $this->post(route('replies.store', $this->post), ['content' => 'ゲストです'])
            ->assertRedirect(route('login'));

        $this->assertSame(0, Reply::count());
    }

    // ---- リプライの削除 ----

    public function test_user_can_delete_own_reply(): void
    {
        $reply = $this->createReply($this->other, '自分のリプライ');

        $this->actingAs($this->other)
            ->delete(route('replies.destroy', $reply))
            ->assertRedirect(route('posts.show', $this->post));

        $this->assertModelMissing($reply);
    }

    public function test_user_cannot_delete_others_reply(): void
    {
        $reply = $this->createReply($this->other, 'ほかの人のリプライ');
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->delete(route('replies.destroy', $reply))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }

    public function test_post_owner_cannot_delete_others_reply_on_own_post(): void
    {
        $reply = $this->createReply($this->other, 'ほかの人のリプライ');

        $this->actingAs($this->author)
            ->delete(route('replies.destroy', $reply))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }

    public function test_delete_button_is_shown_only_for_own_replies(): void
    {
        $own = $this->createReply($this->other, '自分のリプライ');
        $others = $this->createReply($this->author, 'ほかの人のリプライ');

        $this->actingAs($this->other)
            ->get(route('posts.show', $this->post))
            ->assertSee(route('replies.destroy', $own))
            ->assertDontSee(route('replies.destroy', $others));
    }

    public function test_guest_cannot_delete_reply(): void
    {
        $reply = $this->createReply($this->other, 'リプライ');

        $this->delete(route('replies.destroy', $reply))
            ->assertRedirect(route('login'));

        $this->assertModelExists($reply);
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
