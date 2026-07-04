<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostReaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PostReactionController extends Controller
{
    /**
     * Add, update, or remove a reaction on a post.
     */
    public function toggleReaction(Request $request, $postId)
    {
        // Ensure post exists
        Post::findOrFail($postId);

        $validator = Validator::make($request->all(), [
            'type' => 'required|string|in:like,love,haha,wow,sad,angry',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $userId = Auth::id();
        $reactionType = $request->type;

        // Check if user has already reacted to this post
        $existingReaction = PostReaction::where('user_id', $userId)
            ->where('post_id', $postId)
            ->first();

        if ($existingReaction) {
            if ($existingReaction->type === $reactionType) {
                // If the user taps the same reaction again, remove it (toggle off)
                $existingReaction->delete();
                return response()->json([
                    'success' => true,
                    'message' => 'Reaction removed successfully.',
                    'status'  => 'unreacted',
                ], 200);
            } else {
                // If it is a different reaction, update it
                $existingReaction->update(['type' => $reactionType]);
                return response()->json([
                    'success' => true,
                    'message' => 'Reaction updated successfully.',
                    'status'  => 'updated',
                    'data'    => $existingReaction
                ], 200);
            }
        }

        // Create new reaction
        $reaction = PostReaction::create([
            'user_id' => $userId,
            'post_id' => $postId,
            'type'    => $reactionType,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reaction added successfully.',
            'status'  => 'reacted',
            'data'    => $reaction
        ], 201);
    }
}
