<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index()
    {
        // 新しい順。作成日時が同じときは id の大きい（後から作った）方を先にする
        $posts = Post::with(['user', 'category'])->latest()->latest('id')->get();

        return view('posts.index', compact('posts'));
    }

    public function create()
    {
        $categories = Category::orderBy('id')->get();

        return view('posts.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatePost($request);

        // 投稿者はリクエストの値ではなく、ログイン中のユーザーにする
        $request->user()->posts()->create($validated);

        return redirect()->route('posts.index');
    }

    public function show(Post $post)
    {
        $post->load(['user', 'category']);

        // 古い順。作成日時が同じときは id 順にする
        $replies = $post->replies()->with('user')->oldest()->oldest('id')->get();

        return view('posts.show', compact('post', 'replies'));
    }

    public function edit(Post $post)
    {
        $this->authorize('update', $post);

        $categories = Category::orderBy('id')->get();

        return view('posts.edit', compact('post', 'categories'));
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);

        $post->update($this->validatePost($request));

        return redirect()->route('posts.index');
    }

    public function destroy(Post $post)
    {
        $this->authorize('delete', $post);

        $post->delete();

        return redirect()->route('posts.index');
    }

    /**
     * 作成・更新で共通の入力チェック
     */
    private function validatePost(Request $request): array
    {
        // ブラウザは改行を \r\n で送るため、\n にそろえて改行を 1 字として数える
        if (is_string($request->input('content'))) {
            $request->merge([
                'content' => str_replace(["\r\n", "\r"], "\n", $request->input('content')),
            ]);
        }

        return $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:'.Post::CONTENT_MAX_LENGTH,
            'category_id' => 'required|exists:categories,id',
        ], [
            'content.max' => '本文は'.Post::CONTENT_MAX_LENGTH.'字以内で入力してください。',
        ]);
    }
}
