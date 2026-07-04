<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class NewsController extends Controller
{
    /**
     * Public feed for mobile application (returns all news from all temples)
     */
    public function getMobileFeed()
    {
        $news = News::with('temple:id,name,location')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $news
        ], 200);
    }

    /**
     * Helper to verify if the authenticated temple admin has permission to manage news.
     * Super Admin has absolute bypass.
     */
    private function hasNewsPermission(): bool
    {
        $user = Auth::user();
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->permissions) {
            return isset($user->permissions['can_manage_news']) && $user->permissions['can_manage_news'] === true;
        }

        return true; // default fallback
    }

    /**
     * Dashboard list of news for the authenticated Temple Admin's temple
     */
    public function index()
    {
        $user = Auth::user();
        $templeId = $user->temple_id;

        // If Super Admin, they must specify temple_id, or they see all news
        if ($user->role === 'super_admin') {
            $news = News::with('temple:id,name')->latest()->get();
        } else {
            $news = News::where('temple_id', $templeId)->latest()->get();
        }

        return response()->json([
            'success' => true,
            'data' => $news
        ], 200);
    }

    /**
     * Store a new news article for the admin's temple (Supports local image upload)
     */
    public function store(Request $request)
    {
        if (!$this->hasNewsPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage news.'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'title'     => 'required|string|max:255',
            'content'   => 'required|string',
            'image'     => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048', // 2MB Max
            'image_url' => 'nullable|string', // Fallback for raw URLs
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

        // Handle image upload from local device
        $imageUrl = $request->image_url;
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('news', 'public');
            $imageUrl = asset('storage/' . $path);
        }

        $news = News::create([
            'temple_id' => $templeId,
            'title'     => $request->title,
            'content'   => $request->content,
            'image_url' => $imageUrl,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'News posted successfully.',
            'data'    => $news
        ], 201);
    }

    /**
     * Update an existing news article (Supports changing local images)
     */
    public function update(Request $request, $id)
    {
        if (!$this->hasNewsPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage news.'
            ], 403);
        }

        $user = Auth::user();
        
        if ($user->role === 'super_admin') {
            $news = News::findOrFail($id);
        } else {
            $news = News::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

        $validator = Validator::make($request->all(), [
            'title'     => 'sometimes|required|string|max:255',
            'content'   => 'sometimes|required|string',
            'image'     => 'sometimes|nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_url' => 'sometimes|nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $data = $request->only(['title', 'content', 'image_url']);

        // Handle updated image upload
        if ($request->hasFile('image')) {
            // Delete the old local image file from disk to save space
            if ($news->image_url && str_contains($news->image_url, '/storage/news/')) {
                $oldPath = str_replace(asset('storage/'), '', $news->image_url);
                \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPath);
            }
            
            $path = $request->file('image')->store('news', 'public');
            $data['image_url'] = asset('storage/' . $path);
        }

        $news->update($data);

        return response()->json([
            'success' => true,
            'message' => 'News updated successfully.',
            'data'    => $news
        ], 200);
    }

    /**
     * Delete a news article (restricted to own temple)
     */
    public function destroy($id)
    {
        if (!$this->hasNewsPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage news.'
            ], 403);
        }

        $user = Auth::user();

        if ($user->role === 'super_admin') {
            $news = News::findOrFail($id);
        } else {
            $news = News::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

        $news->delete();

        return response()->json([
            'success' => true,
            'message' => 'News deleted successfully.'
        ], 200);
    }
}
