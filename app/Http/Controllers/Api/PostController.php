<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PostController extends Controller
{
    /**
     * Public feed for mobile application (returns all posts from all temples)
     */
    public function getMobileFeed(Request $request)
    {
        $posts = Post::with(['temple:id,name,location', 'images:id,post_id,image_url'])
            ->withCount('comments')
            ->latest()
            ->get();

        // Optionally check if user is authenticated via Sanctum to see their reaction state
        $user = Auth::guard('sanctum')->user();

        // Map reactions summary to each post
        $posts->map(function ($post) use ($user) {
            // Count reactions grouped by type
            $reactionsSummary = $post->reactions()
                ->select('type', DB::raw('count(*) as count'))
                ->groupBy('type')
                ->pluck('count', 'type')
                ->all();

            $post->reactions_summary = [
                'like'  => $reactionsSummary['like'] ?? 0,
                'love'  => $reactionsSummary['love'] ?? 0,
                'haha'  => $reactionsSummary['haha'] ?? 0,
                'wow'   => $reactionsSummary['wow'] ?? 0,
                'sad'   => $reactionsSummary['sad'] ?? 0,
                'angry' => $reactionsSummary['angry'] ?? 0,
                'total' => array_sum($reactionsSummary),
            ];

            // User's active reaction (if logged in)
            $post->user_reaction = null;
            if ($user) {
                $activeReaction = $post->reactions()
                    ->where('user_id', $user->id)
                    ->first();
                if ($activeReaction) {
                    $post->user_reaction = $activeReaction->type;
                }
            }

            return $post;
        });

        return response()->json([
            'success' => true,
            'data' => $posts
        ], 200);
    }

    /**
     * Helper to verify if the authenticated temple admin has permission to manage posts.
     */
    private function hasPostPermission(): bool
    {
        $user = Auth::user();
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->permissions) {
            return isset($user->permissions['can_manage_posts']) && $user->permissions['can_manage_posts'] === true;
        }

        return true;
    }

    /**
     * Dashboard list of posts for the authenticated Temple Admin's temple
     */
    public function index()
    {
        $user = Auth::user();
        $templeId = $user->temple_id;

        if ($user->role === 'super_admin') {
            $posts = Post::with('temple:id,name')->latest()->get();
        } else {
            $posts = Post::where('temple_id', $templeId)->latest()->get();
        }

        return response()->json([
            'success' => true,
            'data' => $posts
        ], 200);
    }

    /**
     * Create a new post with multiple photos
     */
    public function store(Request $request)
    {
        if (!$this->hasPostPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage posts.'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'content'   => 'required_without:images|nullable|string',
            'images'    => 'nullable|array',
            'images.*'  => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048', // 2MB max per image
            'temple_id' => 'sometimes|required|exists:temples,id', // Super Admin can pass temple_id
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $templeId = $user->role === 'super_admin' ? $request->temple_id : $user->temple_id;

        if (!$templeId) {
            return response()->json([
                'success' => false,
                'message' => 'The temple_id is required.'
            ], 400);
        }

        // Create the Post record
        $post = Post::create([
            'temple_id' => $templeId,
            'content'   => $request->content,
        ]);

        // Handle multiple image uploads
        $imageUrls = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $imageFile) {
                $path = $imageFile->store('posts', 'public');
                $url = asset('storage/' . $path);
                
                PostImage::create([
                    'post_id' => $post->id,
                    'image_url' => $url,
                ]);

                $imageUrls[] = $url;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Post created successfully.',
            'data'    => $post->load('images'),
        ], 201);
    }

    /**
     * Update post text content
     */
    public function update(Request $request, $id)
    {
        if (!$this->hasPostPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage posts.'
            ], 403);
        }

        $user = Auth::user();
        if ($user->role === 'super_admin') {
            $post = Post::findOrFail($id);
        } else {
            $post = Post::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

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

        $post->update(['content' => $request->content]);

        return response()->json([
            'success' => true,
            'message' => 'Post updated successfully.',
            'data'    => $post->load('images')
        ], 200);
    }

    /**
     * Delete a post and its associated photos on disk
     */
    public function destroy($id)
    {
        if (!$this->hasPostPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage posts.'
            ], 403);
        }

        $user = Auth::user();
        if ($user->role === 'super_admin') {
            $post = Post::findOrFail($id);
        } else {
            $post = Post::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

        // Delete associated files from storage disk
        foreach ($post->images as $image) {
            if (str_contains($image->image_url, '/storage/posts/')) {
                $path = str_replace(asset('storage/'), '', $image->image_url);
                Storage::disk('public')->delete($path);
            }
        }

        $post->delete();

        return response()->json([
            'success' => true,
            'message' => 'Post deleted successfully.'
        ], 200);
    }
}
