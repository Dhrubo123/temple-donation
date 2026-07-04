<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\Temple;
use App\Models\User;
use App\Services\FirebaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $chattogramAdmin;
    private User $restrictedAdmin;
    private User $donor;
    private Temple $chattogramTemple;

    protected function setUp(): void
    {
        parent::setUp();

        // Create Temple
        $this->chattogramTemple = Temple::create([
            'name' => 'Chattogram Buddha Bihar',
            'location' => 'Chattogram, Bangladesh',
        ]);

        // Create Temple Admins
        $this->chattogramAdmin = User::factory()->create([
            'email' => 'chattogram@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_send_notifications' => true,
            ]
        ]);

        $this->restrictedAdmin = User::factory()->create([
            'email' => 'restricted@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_send_notifications' => false,
            ]
        ]);

        // Create Donor User
        $this->donor = User::factory()->create([
            'role' => 'donor',
        ]);
    }

    /**
     * Test mobile user can register device tokens.
     */
    public function test_user_can_register_device_token()
    {
        $response = $this->actingAs($this->donor)
            ->postJson('/api/register-device-token', [
                'token' => 'fcm_token_123456'
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Device token registered successfully.'
            ]);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $this->donor->id,
            'token' => 'fcm_token_123456'
        ]);
    }

    /**
     * Test public donors can fetch notifications.
     */
    public function test_public_user_can_fetch_notifications()
    {
        Notification::create([
            'temple_id' => $this->chattogramTemple->id,
            'title'     => 'Program Invitation',
            'message'   => 'Join us for prayers tomorrow.',
        ]);

        $response = $this->getJson('/api/notifications');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => ['id', 'temple_id', 'title', 'message', 'created_at', 'updated_at', 'temple']
                ]
            ]);

        $this->assertCount(1, $response->json('data'));
    }

    /**
     * Test temple admin can create a notification and trigger FCM broadcast.
     */
    public function test_temple_admin_can_create_and_broadcast_notification()
    {
        // Register some device tokens for testing FCM
        DeviceToken::create(['user_id' => $this->donor->id, 'token' => 'token_donor_1']);

        // Mock FirebaseService to ensure FCM is called
        $this->mock(FirebaseService::class, function ($mock) {
            $mock->shouldReceive('sendPushNotification')
                ->once()
                ->with(['token_donor_1'], 'Kathina Chibar Dan', 'Starts tomorrow at 9 AM', ['temple_id' => (string) $this->chattogramTemple->id], null)
                ->andReturn(true);
        });

        $response = $this->actingAs($this->chattogramAdmin)
            ->postJson('/api/temple-admin/notifications', [
                'title'   => 'Kathina Chibar Dan',
                'message' => 'Starts tomorrow at 9 AM',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Notification created and broadcasted successfully.'
            ]);

        $this->assertDatabaseHas('notifications', [
            'temple_id' => $this->chattogramTemple->id,
            'title' => 'Kathina Chibar Dan',
        ]);
    }

    /**
     * Test restricted admin cannot send notifications.
     */
    public function test_restricted_admin_cannot_send_notifications()
    {
        $response = $this->actingAs($this->restrictedAdmin)
            ->postJson('/api/temple-admin/notifications', [
                'title'   => 'Kathina Chibar Dan',
                'message' => 'Starts tomorrow at 9 AM',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to send notifications.'
            ]);
    }

    /**
     * Test temple admin can delete own notifications.
     */
    public function test_temple_admin_can_delete_notification()
    {
        $notification = Notification::create([
            'temple_id' => $this->chattogramTemple->id,
            'title'     => 'Delete Me',
            'message'   => 'This notification will be deleted.',
        ]);

        $response = $this->actingAs($this->chattogramAdmin)
            ->deleteJson('/api/temple-admin/notifications/' . $notification->id);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    /**
     * Test temple admin can send notification with image upload.
     */
    public function test_temple_admin_can_send_notification_with_image_upload()
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $file = \Illuminate\Http\UploadedFile::fake()->image('temple_prog.jpg');

        $this->mock(FirebaseService::class, function ($mock) {
            $mock->shouldReceive('sendPushNotification')
                ->once()
                ->andReturn(true);
        });

        $response = $this->actingAs($this->chattogramAdmin)
            ->postJson('/api/temple-admin/notifications', [
                'title'   => 'Program With Image',
                'message' => 'Detail of the program.',
                'image'   => $file,
            ]);

        $response->assertStatus(201);
        
        $notification = Notification::where('title', 'Program With Image')->first();
        $this->assertNotNull($notification->image_url);
        
        $filename = basename($notification->image_url);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('notifications/' . $filename);
    }
}
