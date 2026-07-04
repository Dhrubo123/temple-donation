<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostComment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PostCommentController extends Controller
{
    /**
     * Get comments for a specific post (paginated, newest first)
     */
    public function index($postId)
    {
        // Ensure post exists
        Post::findOrFail($postId);

        $comments = PostComment::where('post_id', $postId)
            ->with('user:id,name,role')
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $comments
        ], 200);
    }

    /**
     * Store a comment on a specific post
     */
    public function store(Request $request, $postId)
    {
        // Ensure post exists
        Post::findOrFail($postId);

        $validator = Validator::make($request->all(), [
            'content' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $comment = PostComment::create([
            'user_id' => Auth::id(),
            'post_id' => $postId,
            'content' => $request->content,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Comment posted successfully.',
            'data'    => $comment->load('user:id,name,role'),
        ], 201);
    }

    /**
     * Delete a comment (either by the author of the comment or the temple admin of the post)
     */
    public function destroy($id)
    {
        $comment = PostComment::findOrFail($id);
        $user = Auth::user();

        // Allow deletion if the authenticated user is:
        // 1. The author of the comment
        // 2. A Super Admin
        // 3. The Temple Admin of the temple that owns the post
        $post = $comment->post;
        $isPostOwner = ($user->role === 'temple_admin' && $post->temple_id === $user->temple_id);

        if ($comment->user_id === $user->id || $user->role === 'super_admin' || $isPostOwner) {
            $comment->delete();
            return response()->json([
                'success' => true,
                'message' => 'Comment deleted successfully.'
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'Access Denied: You cannot delete this comment.'
        ], 403);
    }
}
