<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TempleDonationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $chattogramAdmin;
    private User $ramuAdmin;
    private Temple $chattogramTemple;
    private Temple $ramuTemple;

    protected function setUp(): void
    {
        parent::setUp();

        // Travel to fixed date to avoid calendar month boundary issues
        $this->travelTo('2026-07-15 12:00:00');

        // 1. Create Super Admin
        $this->superAdmin = User::factory()->create([
            'email' => 'superadmin@temple.com',
            'role' => 'super_admin',
        ]);

        // 2. Create Temples
        $this->chattogramTemple = Temple::create([
            'name' => 'Chattogram Buddha Bihar',
            'location' => 'Chattogram, Bangladesh',
        ]);

        $this->ramuTemple = Temple::create([
            'name' => 'Ramu Bihar',
            'location' => 'Ramu, Bangladesh',
        ]);

        // 3. Create Temple Admins
        $this->chattogramAdmin = User::factory()->create([
            'email' => 'chattogram@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
        ]);

        $this->ramuAdmin = User::factory()->create([
            'email' => 'ramu@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->ramuTemple->id,
        ]);

        // 4. Create Sample Donations for Chattogram Buddha Bihar
        // Today
        Donation::factory()->count(2)->create([
            'temple_id' => $this->chattogramTemple->id,
            'amount' => 100.00,
            'status' => 'completed',
            'created_at' => now(),
        ]);
        // This Week (but not today, e.g. Tuesday)
        Donation::factory()->count(3)->create([
            'temple_id' => $this->chattogramTemple->id,
            'amount' => 150.00,
            'status' => 'completed',
            'created_at' => now()->subDays(1),
        ]);
        // Older (but in the same calendar month of July, e.g. 10 days ago)
        Donation::factory()->count(1)->create([
            'temple_id' => $this->chattogramTemple->id,
            'amount' => 200.00,
            'status' => 'completed',
            'created_at' => now()->subDays(10),
        ]);
    }

    /**
     * Test Auth flow.
     */
    public function test_user_can_login_and_receive_token()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'chattogram@temple.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'token',
                'user' => ['id', 'name', 'email', 'role', 'temple_id']
            ]);
    }

    /**
     * Test Super Admin endpoints.
     */
    public function test_super_admin_can_access_global_overview()
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/global-overview');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'total_temples',
                    'total_registered_donors',
                    'total_global_collections',
                    'highest_single_donation' => ['amount', 'donor_name', 'temple_name'],
                    'temple_with_highest_collection' => ['temple_id', 'name', 'total_collected']
                ]
            ]);
    }

    public function test_temple_admin_cannot_access_super_admin_endpoints()
    {
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/admin/global-overview');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: Unauthorized role.'
            ]);
    }

    public function test_super_admin_can_view_temple_overview_with_parameter()
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/temple-admin/overview?temple_id=' . $this->chattogramTemple->id);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'temple_total_collected' => 850.00,
                    'temple_total_donations_count' => 6,
                ]
            ]);
    }

    public function test_super_admin_fails_if_no_temple_id_parameter()
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/temple-admin/overview');

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'The temple_id parameter is required for super admin access.'
            ]);
    }

    /**
     * Test Temple Admin overview stats.
     */
    public function test_temple_admin_can_view_own_overview()
    {
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/overview');

        // Total collection: (2 * 100) + (3 * 150) + (1 * 200) = 200 + 450 + 200 = 850
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'temple_total_collected' => 850.00,
                    'temple_total_donations_count' => 6,
                ]
            ]);
    }

    /**
     * Test Temple Admin donation list with timeframe filters.
     */
    public function test_temple_admin_can_filter_donations_by_timeframe()
    {
        // 1. Daily (Today)
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/donations?timeframe=daily');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));

        // 2. Weekly (This week)
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/donations?timeframe=weekly');

        $response->assertStatus(200);
        // Today (2) + SubDays(3) (3) = 5
        $this->assertCount(5, $response->json('data'));

        // 3. Monthly (This month)
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/donations?timeframe=monthly');

        $response->assertStatus(200);
        // All 6 are within the last 30 days
        $this->assertCount(6, $response->json('data'));
    }

    /**
     * Test Daily wise report for temple admin.
     */
    public function test_temple_admin_can_view_daily_report()
    {
        $response = $this->actingAs($this->chattogramAdmin)
            ->getJson('/api/temple-admin/report?timeframe=monthly');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'timeframe',
                'data' => [
                    '*' => ['date', 'total_amount', 'donation_count']
                ]
            ]);

        // There should be 3 distinct dates in the report data
        $this->assertCount(3, $response->json('data'));
    }

    public function test_super_admin_can_view_temples_list_ranked_by_donations()
    {
        // Add a donation for Ramu Bihar (lower amount) so we have rankings
        Donation::factory()->create([
            'temple_id' => $this->ramuTemple->id,
            'amount' => 50.00,
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/temples-list');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => ['id', 'name', 'total_donations', 'donations_count', 'users_count']
                ]
            ]);

        // Chattogram has 850, Ramu has 50. Chattogram should be first.
        $data = $response->json('data');
        $this->assertEquals($this->chattogramTemple->id, $data[0]['id']);
        $this->assertEquals(850.00, $data[0]['total_donations']);
        $this->assertEquals($this->ramuTemple->id, $data[1]['id']);
        $this->assertEquals(50.00, $data[1]['total_donations']);
    }

    /**
     * Test temple admin permissions restrictions.
     */
    public function test_temple_admin_restricted_without_permissions()
    {
        // Create an admin with NO permissions (empty array or all false)
        $restrictedAdmin = User::factory()->create([
            'email' => 'restricted@temple.com',
            'role' => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
            'permissions' => [
                'can_view_donations' => false,
                'can_view_reports' => false,
            ]
        ]);

        // 1. Trying to view donations -> Should return 403
        $response = $this->actingAs($restrictedAdmin)
            ->getJson('/api/temple-admin/donations');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to view donations.'
            ]);

        // 2. Trying to view reports -> Should return 403
        $response = $this->actingAs($restrictedAdmin)
            ->getJson('/api/temple-admin/report');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to view reports.'
            ]);
    }

    /**
     * Test Super Admin updating temple admin permissions and password.
     */
    public function test_super_admin_can_update_temple_admin_details_and_permissions()
    {
        $response = $this->actingAs($this->superAdmin)
            ->putJson('/api/admin/temple-admins/' . $this->chattogramAdmin->id, [
                'email' => 'newchattogram@temple.com',
                'password' => 'newpassword123',
                'permissions' => [
                    'can_view_donations' => true,
                    'can_view_reports' => false,
                ]
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Temple Admin updated successfully.'
            ]);

        // Verify changes in database
        $this->chattogramAdmin->refresh();
        $this->assertEquals('newchattogram@temple.com', $this->chattogramAdmin->email);
        $this->assertTrue(Hash::check('newpassword123', $this->chattogramAdmin->password));
        $this->assertFalse($this->chattogramAdmin->permissions['can_view_reports']);
        $this->assertTrue($this->chattogramAdmin->permissions['can_view_donations']);
    }

    /**
     * Test Super Admin can create another Super Admin.
     */
    public function test_super_admin_can_create_another_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/temple-admins', [
                'name'                  => 'Co-Super Admin',
                'email'                 => 'cosuper@temple.com',
                'mobile'                => '01999999999',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'role'                  => 'super_admin',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Super Admin account provisioned successfully!'
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'cosuper@temple.com',
            'role'  => 'super_admin',
            'temple_id' => null,
        ]);
    }

    /**
     * Test multiple temple admins can be assigned to the same temple.
     */
    public function test_multiple_temple_admins_for_same_temple()
    {
        // Add a second admin to Chattogram temple
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/temple-admins', [
                'name'                  => 'Chattogram Co-Admin',
                'email'                 => 'chattogram2@temple.com',
                'mobile'                => '01722222222',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'role'                  => 'temple_admin',
                'temple_id'             => $this->chattogramTemple->id,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Temple Admin member account provisioned successfully!'
            ]);

        $this->assertDatabaseHas('users', [
            'email'     => 'chattogram@temple.com',
            'temple_id' => $this->chattogramTemple->id,
        ]);

        $this->assertDatabaseHas('users', [
            'email'     => 'chattogram2@temple.com',
            'temple_id' => $this->chattogramTemple->id,
        ]);
    }
}
