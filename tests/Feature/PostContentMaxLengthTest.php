<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostContentMaxLengthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->category = Category::create(['name' => 'お知らせ']);
        $this->post = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '元のタイトル',
            'content' => '元の本文',
        ]);
    }

    private function updateContent(string $content)
    {
        return $this->actingAs($this->user)
            ->from(route('posts.edit', $this->post))
            ->put(route('posts.update', $this->post), [
                'title' => '元のタイトル',
                'category_id' => $this->category->id,
                'content' => $content,
            ]);
    }

    public function test_content_with_140_characters_can_be_saved(): void
    {
        $content = str_repeat('あ', 140);

        $this->updateContent($content)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->assertSame($content, $this->post->fresh()->content);
    }

    public function test_content_with_141_characters_is_rejected_and_not_saved(): void
    {
        $this->updateContent(str_repeat('あ', 141))
            ->assertSessionHasErrors(['content' => '本文は140字以内で入力してください。'])
            ->assertRedirect(route('posts.edit', $this->post));

        $this->assertSame('元の本文', $this->post->fresh()->content);
    }

    public function test_line_break_counts_as_one_character(): void
    {
        // 138字 + 改行(\r\n) + 1字 = 140字
        $content = str_repeat('あ', 138)."\r\n".'い';

        $this->updateContent($content)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->assertSame(str_repeat('あ', 138)."\n".'い', $this->post->fresh()->content);
    }

    public function test_edit_page_shows_remaining_characters(): void
    {
        // 「元の本文」は4字なので、残りは136文字
        $this->actingAs($this->user)
            ->get(route('posts.edit', $this->post))
            ->assertOk()
            ->assertSee('残り 136 文字');
    }

    public function test_edit_page_shows_overflow_after_rejected_update(): void
    {
        $this->updateContent(str_repeat('あ', 145));

        $this->actingAs($this->user)
            ->get(route('posts.edit', $this->post))
            ->assertSee('5 文字オーバー')
            ->assertSee('本文は140字以内で入力してください。');
    }
}
