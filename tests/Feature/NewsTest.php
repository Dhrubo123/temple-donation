<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    private User $chattogramAdmin;
    private User $ramuAdmin;
    private User $restrictedAdmin;
    private Temple $chattogramTemple;
    private Temple $ramuTemple;

    protected function setUp(): void
    {
        parent::setUp();

        // Create Temples
        $this->chattogramTemple = Temple::create([
            'name' => 'Chattogram Buddha Bihar',
            'location' => 'Chattogram, Bangladesh',
        ]);

        $this->ramuTemple = Temple::create([
            'name' => 'Ramu Bihar',
            'location' => 'Ramu, Bangladesh',
        ]);

        // Create Temple Admins
        $this->chattogramAdmin = User::factory()->create([
            'email' => 'chattogram@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_manage_news' => true,
            ]
        ]);

        $this->ramuAdmin = User::factory()->create([
            'email' => 'ramu@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->ramuTemple->id,
            'permissions' => [
                'can_manage_news' => true,
            ]
        ]);

        // Create Admin with no news permission
        $this->restrictedAdmin = User::factory()->create([
            'email' => 'restricted@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_manage_news' => false,
            ]
        ]);

        // Seed some news
        News::create([
            'temple_id' => $this->chattogramTemple->id,
            'title' => 'Chattogram Event',
            'content' => 'Content for Chattogram event',
        ]);

        News::create([
            'temple_id' => $this->ramuTemple->id,
            'title' => 'Ramu Event',
            'content' => 'Content for Ramu event',
        ]);
    }

    /**
     * Test mobile users can fetch all news articles.
     */
    public function test_public_user_can_fetch_mobile_news_feed()
    {
        $response = $this->getJson('/api/news');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id', 'temple_id', 'title', 'content', 'image_url', 'created_at', 'updated_at',
                        'temple' => ['id', 'name', 'location']
                    ]
                ]
            ]);

        $this->assertCount(2, $response->json('data'));
    }

    /**
     * Test temple admin can view their own news.
     */
    public function test_temple_admin_can_view_own_news_list()
    {
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/news');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('Chattogram Event', $response->json('data.0.title'));
    }

    /**
     * Test temple admin can create a news item.
     */
    public function test_temple_admin_can_create_news()
    {
        $response = $this->actingAs($this->chattogramAdmin)
            ->postJson('/api/temple-admin/news', [
                'title' => 'New Meditation Session',
                'content' => 'We are starting a new session on Saturday.',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'News posted successfully.'
            ]);

        $this->assertDatabaseHas('news', [
            'temple_id' => $this->chattogramTemple->id,
            'title' => 'New Meditation Session',
        ]);
    }

    /**
     * Test temple admin cannot manage news if restricted.
     */
    public function test_restricted_admin_cannot_create_news()
    {
        $response = $this->actingAs($this->restrictedAdmin)
            ->postJson('/api/temple-admin/news', [
                'title' => 'Illegal Event',
                'content' => 'Admin has no permission.',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to manage news.'
            ]);
    }

    /**
     * Test temple admin can update their own news.
     */
    public function test_temple_admin_can_update_own_news()
    {
        $news = News::where('temple_id', $this->chattogramTemple->id)->first();

        $response = $this->actingAs($this->chattogramAdmin)
            ->putJson('/api/temple-admin/news/' . $news->id, [
                'title' => 'Updated Chattogram Event',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'News updated successfully.'
            ]);

        $news->refresh();
        $this->assertEquals('Updated Chattogram Event', $news->title);
    }

    /**
     * Test temple admin cannot update other temple's news.
     */
    public function test_temple_admin_cannot_update_other_temple_news()
    {
        $news = News::where('temple_id', $this->ramuTemple->id)->first();

        $response = $this->actingAs($this->chattogramAdmin)
            ->putJson('/api/temple-admin/news/' . $news->id, [
                'title' => 'Malicious Update',
            ]);

        $response->assertStatus(404);
    }

    /**
     * Test temple admin can delete their own news.
     */
    public function test_temple_admin_can_delete_own_news()
    {
        $news = News::where('temple_id', $this->chattogramTemple->id)->first();

        $response = $this->actingAs($this->chattogramAdmin)
            ->deleteJson('/api/temple-admin/news/' . $news->id);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('news', ['id' => $news->id]);
    }

    /**
     * Test temple admin can create a news item with an uploaded image file.
     */
    public function test_temple_admin_can_create_news_with_image_upload()
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $file = \Illuminate\Http\UploadedFile::fake()->image('meditation.jpg');

        $response = $this->actingAs($this->chattogramAdmin)
            ->postJson('/api/temple-admin/news', [
                'title' => 'Session with Image',
                'content' => 'Content describing the session.',
                'image' => $file,
            ]);

        $response->assertStatus(201);
        
        $news = News::where('title', 'Session with Image')->first();
        $this->assertNotNull($news->image_url);
        $this->assertStringContainsString('news/', $news->image_url);

        // Assert file was stored
        $storedFilename = basename($news->image_url);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('news/' . $storedFilename);
    }
}
