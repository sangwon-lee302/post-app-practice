<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Reply;
use Illuminate\Http\Request;

class ReplyController extends Controller
{
    public function store(Request $request, Post $post)
    {
        // 上限は replies.content（varchar(255)）に収めるためのもの
        $validated = $request->validate([
            'content' => 'required|string|max:255',
        ], [
            'content.required' => '本文を入力してください。',
            'content.string' => '本文は文字列で入力してください。',
            'content.max' => '本文は255字以内で入力してください。',
        ]);

        // 投稿者はフォームからではなく、ログイン中のユーザーから決める
        $post->replies()->create([
            'user_id' => $request->user()->id,
            'content' => $validated['content'],
        ]);

        return redirect()->route('posts.show', $post);
    }

    public function destroy(Reply $reply)
    {
        $this->authorize('delete', $reply);

        $reply->delete();

        return redirect()->route('posts.show', $reply->post_id);
    }
}
