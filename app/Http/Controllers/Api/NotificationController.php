<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Services\FirebaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    protected FirebaseService $firebaseService;

    /**
     * Inject FirebaseService dependency
     */
    public function __construct(FirebaseService $firebaseService)
    {
        $this->firebaseService = $firebaseService;
    }

    /**
     * Register a mobile device FCM token for push notifications
     */
    public function registerDeviceToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        // Save or update token
        DeviceToken::updateOrCreate([
            'user_id' => Auth::id(),
            'token'   => $request->token,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Device token registered successfully.'
        ], 200);
    }

    /**
     * Public feed of notifications for mobile donors
     */
    public function getMobileNotifications()
    {
        $notifications = Notification::with('temple:id,name,location')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $notifications
        ], 200);
    }

    /**
     * Helper to verify if the authenticated temple admin has permission to send notifications.
     */
    private function hasNotificationPermission(): bool
    {
        $user = Auth::user();
        if ($user->role === 'super_admin') {
            return true;
        }

        if ($user->permissions) {
            return isset($user->permissions['can_send_notifications']) && $user->permissions['can_send_notifications'] === true;
        }

        return true;
    }

    /**
     * Dashboard list of notifications for the authenticated Temple Admin's temple
     */
    public function index()
    {
        $user = Auth::user();
        $templeId = $user->temple_id;

        if ($user->role === 'super_admin') {
            $notifications = Notification::with('temple:id,name')->latest()->get();
        } else {
            $notifications = Notification::where('temple_id', $templeId)->latest()->get();
        }

        return response()->json([
            'success' => true,
            'data' => $notifications
        ], 200);
    }

    /**
     * Create and broadcast a new notification
     */
    public function store(Request $request)
    {
        if (!$this->hasNotificationPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to send notifications.'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'title'     => 'required|string|max:255',
            'message'   => 'required|string',
            'image'     => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048', // 2MB Max
            'image_url' => 'nullable|string',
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
            $path = $request->file('image')->store('notifications', 'public');
            $imageUrl = asset('storage/' . $path);
        }

        // 1. Create in database
        $notification = Notification::create([
            'temple_id' => $templeId,
            'title'     => $request->title,
            'message'   => $request->message,
            'image_url' => $imageUrl,
        ]);

        // 2. Fetch all registered device tokens (donors) to send FCM pushes
        $tokens = DeviceToken::pluck('token')->toArray();

        // 3. Broadcast real-time push notification using Firebase FCM
        $this->firebaseService->sendPushNotification(
            $tokens,
            $request->title,
            $request->message,
            ['temple_id' => (string) $templeId],
            $imageUrl
        );

        return response()->json([
            'success' => true,
            'message' => 'Notification created and broadcasted successfully.',
            'data'    => $notification
        ], 201);
    }

    /**
     * Delete/recall a notification
     */
    public function destroy($id)
    {
        if (!$this->hasNotificationPermission()) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage notifications.'
            ], 403);
        }

        $user = Auth::user();
        if ($user->role === 'super_admin') {
            $notification = Notification::findOrFail($id);
        } else {
            $notification = Notification::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

        $notification->delete();

        return response()->json([
            'success' => true,
            'message' => 'Notification deleted successfully.'
        ], 200);
    }
}
