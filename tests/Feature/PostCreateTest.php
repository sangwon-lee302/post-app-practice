<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostCreateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $other;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => '書く人']);
        $this->other = User::factory()->create(['name' => 'ほかの人']);
        $this->category = Category::create(['name' => '技術メモ']);
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'title' => '新しいポストのタイトル',
            'category_id' => $this->category->id,
            'content' => '新しいポストの本文',
        ], $overrides);
    }

    private function sendPost(array $data)
    {
        return $this->actingAs($this->user)
            ->from(route('posts.create'))
            ->post(route('posts.store'), $data);
    }

    // ---- 入口と作成画面 ----

    public function test_timeline_has_link_to_create_page(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSee('href="'.route('posts.create').'"', false)
            ->assertSee('ポストする');
    }

    public function test_create_page_shows_form_with_title_topic_and_content(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.create'))
            ->assertOk()
            ->assertSee('action="'.route('posts.store').'"', false)
            ->assertSee('name="title"', false)
            ->assertSee('name="category_id"', false)
            ->assertSee('name="content"', false)
            ->assertSee('技術メモ');
    }

    // ---- 送信 ----

    public function test_post_is_saved_with_logged_in_user_as_author(): void
    {
        $this->sendPost($this->validData())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '新しいポストのタイトル',
            'content' => '新しいポストの本文',
        ]);
    }

    public function test_user_id_in_request_is_ignored(): void
    {
        $this->sendPost($this->validData(['user_id' => $this->other->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->user->id, Post::sole()->user_id);
    }

    public function test_new_post_appears_at_top_of_timeline_with_author_name(): void
    {
        $old = Post::create([
            'user_id' => $this->other->id,
            'category_id' => $this->category->id,
            'title' => '前からあるポスト',
            'content' => '前からある本文',
        ]);
        $old->forceFill(['created_at' => now()->subHour()])->save();

        $this->sendPost($this->validData());

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSeeInOrder(['書く人', '新しいポストのタイトル', '新しいポストの本文', '前からあるポスト']);
    }

    public function test_new_post_created_in_same_second_still_appears_first(): void
    {
        $this->freezeTime();

        Post::create([
            'user_id' => $this->other->id,
            'category_id' => $this->category->id,
            'title' => '同じ時刻のポスト',
            'content' => '同じ時刻の本文',
        ]);

        $this->sendPost($this->validData());

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['新しいポストのタイトル', '同じ時刻のポスト']);
    }

    public function test_new_post_shows_edit_and_delete_actions_to_author(): void
    {
        $this->sendPost($this->validData());
        $post = Post::sole();

        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('href="'.route('posts.edit', $post).'"', false)
            ->assertSee('action="'.route('posts.destroy', $post).'"', false);
    }

    public function test_new_post_does_not_show_edit_and_delete_actions_to_others(): void
    {
        $this->sendPost($this->validData());
        $post = Post::sole();

        $this->actingAs($this->other)
            ->get(route('posts.index'))
            ->assertSee('新しいポストのタイトル')
            ->assertDontSee('href="'.route('posts.edit', $post).'"', false)
            ->assertDontSee('action="'.route('posts.destroy', $post).'"', false);
    }

    // ---- 入力エラー ----

    public function test_empty_content_is_rejected_and_error_is_shown(): void
    {
        $this->sendPost($this->validData(['content' => '']))
            ->assertRedirect(route('posts.create'))
            ->assertSessionHasErrors('content');

        $this->assertDatabaseCount('posts', 0);

        // 戻った作成画面にエラーと入力済みのタイトルが表示される
        $this->actingAs($this->user)
            ->get(route('posts.create'))
            ->assertSee('class="error"', false)
            ->assertSee('value="新しいポストのタイトル"', false);
    }

    public function test_empty_title_is_rejected(): void
    {
        $this->sendPost($this->validData(['title' => '']))
            ->assertSessionHasErrors('title');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_missing_or_unknown_category_is_rejected(): void
    {
        $this->sendPost($this->validData(['category_id' => '']))
            ->assertSessionHasErrors('category_id');
        $this->sendPost($this->validData(['category_id' => 9999]))
            ->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_content_over_max_length_is_rejected(): void
    {
        $this->sendPost($this->validData(['content' => str_repeat('あ', Post::CONTENT_MAX_LENGTH + 1)]))
            ->assertSessionHasErrors(['content' => '本文は'.Post::CONTENT_MAX_LENGTH.'字以内で入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_content_at_max_length_with_crlf_newlines_is_accepted(): void
    {
        // 改行 (\r\n) は 1 字と数える。末尾の改行は TrimStrings で消えるので途中に置く
        $half = str_repeat('あ', intdiv(Post::CONTENT_MAX_LENGTH - 1, 2));
        $tail = str_repeat('あ', Post::CONTENT_MAX_LENGTH - 1 - mb_strlen($half));

        $this->sendPost($this->validData(['content' => $half."\r\n".$tail]))
            ->assertSessionHasNoErrors();

        $this->assertSame($half."\n".$tail, Post::sole()->content);
    }

    // ---- ログインしていないとき ----

    public function test_guest_is_redirected_to_login_from_create_page(): void
    {
        $this->get(route('posts.create'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_store_post(): void
    {
        $this->post(route('posts.store'), $this->validData())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_after_logout_create_page_redirects_to_login(): void
    {
        $this->actingAs($this->user)
            ->post(route('logout'))
            ->assertRedirect();

        $this->get(route('posts.create'))
            ->assertRedirect(route('login'));
    }
}
