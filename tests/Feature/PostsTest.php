<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostImage;
use App\Models\PostReaction;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostsTest extends TestCase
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
                'can_manage_posts' => true,
            ]
        ]);

        $this->restrictedAdmin = User::factory()->create([
            'email' => 'restricted@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_manage_posts' => false,
            ]
        ]);

        // Create Donor User
        $this->donor = User::factory()->create([
            'role' => 'donor',
        ]);
    }

    /**
     * Test public timeline feed for mobile.
     */
    public function test_public_user_can_fetch_timeline_feed()
    {
        $post = Post::create([
            'temple_id' => $this->chattogramTemple->id,
            'content'   => 'Check out our festival photos!',
        ]);

        PostImage::create([
            'post_id'   => $post->id,
            'image_url' => 'http://localhost/storage/posts/fake1.jpg',
        ]);

        PostReaction::create([
            'user_id' => $this->donor->id,
            'post_id' => $post->id,
            'type'    => 'love',
        ]);

        PostComment::create([
            'user_id' => $this->donor->id,
            'post_id' => $post->id,
            'content' => 'Beautiful celebration.',
        ]);

        // Hit public timeline endpoint
        $response = $this->getJson('/api/posts');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id', 'temple_id', 'content', 'created_at', 'updated_at',
                        'comments_count', 'images', 'temple', 'reactions_summary'
                    ]
                ]
            ]);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals(1, $data[0]['comments_count']);
        $this->assertEquals(1, $data[0]['reactions_summary']['love']);
        $this->assertEquals(1, $data[0]['reactions_summary']['total']);
    }

    /**
     * Test temple admin can CRUD timeline posts with multiple image file uploads.
     */
    public function test_temple_admin_can_create_post_with_multiple_images()
    {
        Storage::fake('public');

        $image1 = UploadedFile::fake()->image('festival1.jpg');
        $image2 = UploadedFile::fake()->image('festival2.jpg');

        $response = $this->actingAs($this->chattogramAdmin)
            ->postJson('/api/temple-admin/posts', [
                'content' => 'Meditation camp today.',
                'images' => [$image1, $image2],
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Post created successfully.'
            ]);

        $this->assertDatabaseHas('posts', [
            'temple_id' => $this->chattogramTemple->id,
            'content' => 'Meditation camp today.',
        ]);

        $post = Post::where('content', 'Meditation camp today.')->first();
        $this->assertCount(2, $post->images);

        // Assert file storage
        $storedFilename = basename($post->images[0]->image_url);
        Storage::disk('public')->assertExists('posts/' . $storedFilename);
    }

    /**
     * Test restricted temple admin cannot create posts.
     */
    public function test_restricted_temple_admin_cannot_create_posts()
    {
        $response = $this->actingAs($this->restrictedAdmin)
            ->postJson('/api/temple-admin/posts', [
                'content' => 'Attempting unauthorized post.',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage posts.'
            ]);
    }

    /**
     * Test users can comment on timeline posts.
     */
    public function test_users_can_post_comments_on_timeline_posts()
    {
        $post = Post::create([
            'temple_id' => $this->chattogramTemple->id,
            'content'   => 'Sample timeline post.',
        ]);

        $response = $this->actingAs($this->donor)
            ->postJson("/api/posts/{$post->id}/comments", [
                'content' => 'This is a test comment.'
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('post_comments', [
            'post_id' => $post->id,
            'user_id' => $this->donor->id,
            'content' => 'This is a test comment.',
        ]);
    }

    /**
     * Test users can toggle and change reactions.
     */
    public function test_users_can_react_and_toggle_reactions()
    {
        $post = Post::create([
            'temple_id' => $this->chattogramTemple->id,
            'content'   => 'Sample timeline post.',
        ]);

        // 1. React with 'love'
        $response = $this->actingAs($this->donor)
            ->postJson("/api/posts/{$post->id}/react", [
                'type' => 'love'
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'status'  => 'reacted'
            ]);

        $this->assertDatabaseHas('post_reactions', [
            'post_id' => $post->id,
            'user_id' => $this->donor->id,
            'type'    => 'love',
        ]);

        // 2. Tapping 'love' again removes the reaction (toggle off)
        $response = $this->actingAs($this->donor)
            ->postJson("/api/posts/{$post->id}/react", [
                'type' => 'love'
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status'  => 'unreacted'
            ]);

        $this->assertDatabaseMissing('post_reactions', [
            'post_id' => $post->id,
            'user_id' => $this->donor->id,
        ]);
    }
}
